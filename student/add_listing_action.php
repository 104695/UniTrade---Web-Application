<?php
/**
 * CREATE HANDLER (POST)
 * Input: title, description, category, price, delivery options, shipping_fee, item_condition, photo and CSRF token.
 * Database: INSERTs one row into listings; seller_id is taken from the authenticated session.
 * Result: redirects to my_listings.php on success, or back to add_listing.php on validation/error.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    listing_redirect('add_listing.php');
}
listing_verify_csrf();

[$values, $errors] = listing_validate_form($_POST);
if ($errors) {
    listing_store_old_input($_POST);
    listing_set_flash('error', implode(' ', $errors));
    listing_redirect('add_listing.php');
}

$photoPath = null;
try {
    $photoPath = listing_store_photo($_FILES['photo'] ?? [], true);

    // seller_id comes from the authenticated session, never from the submitted form.
    $sql = "INSERT INTO listings
        (seller_id, category, title, description, price, shipping_fee,
         delivery_options, item_condition, photo_path, approval_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        listing_current_user_id(),
        $values['category'],
        $values['title'],
        $values['description'],
        $values['price'],
        $values['shipping_fee'],
        $values['delivery_options'],
        $values['item_condition'],
        $photoPath,
    ]);

    listing_set_flash('success', 'Your listing has been submitted and is now PENDING administrator approval.');
    listing_redirect('my_listings.php');
} catch (Throwable $e) {
    if ($photoPath !== null) {
        listing_remove_photo($photoPath);
    }
    error_log('UniTrade add listing error: ' . $e->getMessage());
    listing_store_old_input($_POST);
    listing_set_flash('error', $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Your listing could not be saved. Please try again or contact your group administrator.');
    listing_redirect('add_listing.php');
}
