<?php
/**
 * DELETE / WITHDRAW HANDLER (POST)
 * Input: listing_id, action (delete or withdraw) and CSRF token.
 * Database: verifies ownership and reads orders; DELETEs listings only with zero orders,
 * or UPDATEs listings.withdrawn_at when order history exists and no PENDING/SHIPPED order remains.
 * Result: redirects to my_listings.php with a success or error message.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    listing_redirect('my_listings.php');
}
listing_verify_csrf();

$idRaw = (string)($_POST['listing_id'] ?? '');
$action = (string)($_POST['action'] ?? '');
if (!ctype_digit($idRaw) || (int)$idRaw < 1 || !in_array($action, ['delete', 'withdraw'], true)) {
    listing_set_flash('error', 'Invalid listing action.');
    listing_redirect('my_listings.php');
}
$listingId = (int)$idRaw;
$photoPath = null;

try {
    $pdo->beginTransaction();

    // Lock the listing before checking its orders to reduce conflicts with checkout/order changes.
    $listing = listing_get_owned($pdo, $listingId, listing_current_user_id(), true);
    if (!$listing) {
        throw new RuntimeException('Listing not found or you do not own this listing.');
    }
    if (!empty($listing['withdrawn_at'])) {
        throw new RuntimeException('This listing has already been withdrawn.');
    }

    $stats = listing_order_stats($pdo, $listingId, true);

    if ($action === 'delete') {
        if ($stats['total_orders'] > 0) {
            throw new RuntimeException('This listing has order history and cannot be permanently deleted. Use withdrawal if it is eligible.');
        }

        $photoPath = $listing['photo_path'];
        $stmt = $pdo->prepare('DELETE FROM listings WHERE listing_id = ? AND seller_id = ?');
        $stmt->execute([$listingId, listing_current_user_id()]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('The listing could not be deleted.');
        }
        $pdo->commit();
        listing_remove_photo($photoPath);
        listing_set_flash('success', 'Your listing was permanently deleted.');
        listing_redirect('my_listings.php');
    }

    // Withdrawal preserves the listing and its order history.
    if ($stats['total_orders'] === 0) {
        throw new RuntimeException('This listing has no order history. Use permanent deletion instead.');
    }
    if ($stats['active_withdrawal_orders'] > 0) {
        throw new RuntimeException('You cannot withdraw this listing while an order is PENDING or SHIPPED.');
    }

    $stmt = $pdo->prepare('UPDATE listings SET withdrawn_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE listing_id = ? AND seller_id = ? AND withdrawn_at IS NULL');
    $stmt->execute([$listingId, listing_current_user_id()]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('The listing could not be withdrawn. It may already have been withdrawn.');
    }

    $pdo->commit();
    listing_set_flash('success', 'Your listing has been withdrawn. Its order history has been preserved.');
    listing_redirect('my_listings.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('UniTrade delete/withdraw listing error: ' . $e->getMessage());
    listing_set_flash('error', $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'The listing action could not be completed. Please try again.');
    listing_redirect('my_listings.php');
}
