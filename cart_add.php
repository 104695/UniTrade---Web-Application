<?php
/**
 * cart_add.php  (Member 4)  - ADD TO CART handler
 * Who:     logged-in Student
 * Request: POST listing_id (sent by the Add to Cart button on item.php)
 * Checks:  listing is purchasable (same rule as Member 3), not the student's own
 *          listing, and not already in the cart.
 * SQL:     SELECT listings (PURCHASABLE_SQL), then INSERT INTO cart
 * Result:  redirect to cart.php with a flash message
 */
require_once __DIR__ . '/includes/student_check.php';    // login + STUDENT role
require_once __DIR__ . '/config/db.php';                 // $pdo
require_once __DIR__ . '/includes/listing_rules.php';    // PURCHASABLE_SQL, e()
require_once __DIR__ . '/includes/cart_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cart_redirect('catalogue.php');
}

cart_verify_csrf();

$studentId = (int)$_SESSION['user_id'];
$idRaw     = (string)($_POST['listing_id'] ?? '');

if (!ctype_digit($idRaw) || (int)$idRaw < 1) {
    cart_flash_set('error', 'Invalid listing.');
    cart_redirect('cart.php');
}
$listingId = (int)$idRaw;

try {
    // 1. Listing must exist and be purchasable right now
    $stmt = $pdo->prepare("SELECT l.seller_id FROM listings l WHERE l.listing_id = ? AND " . PURCHASABLE_SQL);
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch();

    if (!$listing) {
        cart_flash_set('error', 'This item is no longer available.');
        cart_redirect('cart.php');
    }

    // 2. No self-purchase
    if ((int)$listing['seller_id'] === $studentId) {
        cart_flash_set('error', 'You cannot buy your own listing.');
        cart_redirect('cart.php');
    }

    // 3. No duplicate cart entry
    $stmt = $pdo->prepare("SELECT 1 FROM cart WHERE student_id = ? AND listing_id = ?");
    $stmt->execute([$studentId, $listingId]);
    if ($stmt->fetchColumn()) {
        cart_flash_set('error', 'This item is already in your cart.');
        cart_redirect('cart.php');
    }

    // 4. Insert (UNIQUE(student_id, listing_id) is the final safety net)
    $stmt = $pdo->prepare("INSERT INTO cart (student_id, listing_id) VALUES (?, ?)");
    $stmt->execute([$studentId, $listingId]);

    cart_flash_set('success', 'Item added to your cart.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        cart_flash_set('error', 'This item is already in your cart.');   // two clicks at once
    } else {
        error_log('cart_add error: ' . $e->getMessage());
        cart_flash_set('error', 'Could not add the item. Please try again.');
    }
}
cart_redirect('cart.php');
