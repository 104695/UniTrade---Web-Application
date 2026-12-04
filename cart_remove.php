<?php
/**
 * cart_remove.php  (Member 4)  - REMOVE FROM CART handler
 * Who:     logged-in Student
 * Request: POST cart_id + csrf_token
 * SQL:     DELETE FROM cart WHERE cart_id = ? AND student_id = ?
 *          (student_id in WHERE = ownership check)
 * Result:  redirect to cart.php with a flash message
 */
require_once __DIR__ . '/includes/student_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/listing_rules.php';
require_once __DIR__ . '/includes/cart_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cart_redirect('cart.php');
}
cart_verify_csrf();

$studentId = (int)$_SESSION['user_id'];
$idRaw     = (string)($_POST['cart_id'] ?? '');

if (!ctype_digit($idRaw) || (int)$idRaw < 1) {
    cart_flash_set('error', 'Invalid cart item.');
    cart_redirect('cart.php');
}

try {
    $stmt = $pdo->prepare("DELETE FROM cart WHERE cart_id = ? AND student_id = ?");
    $stmt->execute([(int)$idRaw, $studentId]);

    if ($stmt->rowCount() === 1) {
        cart_flash_set('success', 'Item removed from your cart.');
    } else {
        cart_flash_set('error', 'That item was not found in your cart.');
    }
} catch (PDOException $e) {
    error_log('cart_remove error: ' . $e->getMessage());
    cart_flash_set('error', 'Could not remove the item. Please try again.');
}
cart_redirect('cart.php');
