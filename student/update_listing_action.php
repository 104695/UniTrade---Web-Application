<?php
/**
 * UPDATE HANDLER (POST)
 * Input: listing_id, edited fields including delivery options, optional photo and CSRF token.
 * Database: locks/checks the owned listing and its orders, then UPDATEs listings and resets review fields.
 * Result: redirects to my_listings.php on success, or back to edit_listing.php?id=... on failure.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    listing_redirect('my_listings.php');
}
listing_verify_csrf();

$idRaw = (string)($_POST['listing_id'] ?? '');
if (!ctype_digit($idRaw) || (int)$idRaw < 1) {
    listing_set_flash('error', 'Invalid listing ID.');
    listing_redirect('my_listings.php');
}
$listingId = (int)$idRaw;
[$values, $errors] = listing_validate_form($_POST);
if ($errors) {
    listing_store_old_input($_POST);
    listing_set_flash('error', implode(' ', $errors));
    listing_redirect('edit_listing.php?id=' . $listingId);
}

$newPhotoPath = null;
$oldPhotoPath = null;
try {
    $pdo->beginTransaction();

    // Lock the owned listing first. All listing/order eligibility changes use this ordering.
    $listing = listing_get_owned($pdo, $listingId, listing_current_user_id(), true);
    if (!$listing) {
        throw new RuntimeException('Listing not found or you do not own this listing.');
    }
    if (!empty($listing['withdrawn_at'])) {
        throw new RuntimeException('A withdrawn listing cannot be edited.');
    }

    $stats = listing_order_stats($pdo, $listingId, true);
    if ($stats['non_cancelled_orders'] > 0) {
        throw new RuntimeException('This listing cannot be edited because it has a non-cancelled order.');
    }

    $oldPhotoPath = $listing['photo_path'];
    $newPhotoPath = listing_store_photo($_FILES['photo'] ?? [], false);
    $finalPhotoPath = $newPhotoPath ?? $oldPhotoPath;

    $sql = "UPDATE listings
            SET category = ?,
                title = ?,
                description = ?,
                price = ?,
                shipping_fee = ?,
                delivery_options = ?,
                item_condition = ?,
                photo_path = ?,
                approval_status = 'PENDING',
                reviewed_by = NULL,
                reviewed_at = NULL,
                rejection_reason = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE listing_id = ? AND seller_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $values['category'],
        $values['title'],
        $values['description'],
        $values['price'],
        $values['shipping_fee'],
        $values['delivery_options'],
        $values['item_condition'],
        $finalPhotoPath,
        $listingId,
        listing_current_user_id(),
    ]);

    if ($stmt->rowCount() < 1) {
        // MySQL can report 0 affected rows if values did not change; confirm the owned row still exists.
        if (!listing_get_owned($pdo, $listingId, listing_current_user_id())) {
            throw new RuntimeException('The listing could not be updated.');
        }
    }

    $pdo->commit();

    // Remove the previous image only after the database update has committed.
    if ($newPhotoPath !== null && $oldPhotoPath !== $newPhotoPath) {
        listing_remove_photo($oldPhotoPath);
    }

    listing_set_flash('success', 'Listing updated. Its approval status is now PENDING for a new administrator review.');
    listing_redirect('my_listings.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($newPhotoPath !== null) {
        listing_remove_photo($newPhotoPath);
    }
    error_log('UniTrade update listing error: ' . $e->getMessage());
    listing_store_old_input($_POST);
    listing_set_flash('error', $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Your changes could not be saved. Please try again.');
    listing_redirect('edit_listing.php?id=' . $listingId);
}
