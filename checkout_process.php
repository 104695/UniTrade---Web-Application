<?php
/**
 * checkout_process.php  (Member 4)  - PLACE ORDER handler (transaction)
 * Who:     logged-in Student
 * Request: POST cart_ids[], delivery_method, recipient_name/phone, shipping_address, csrf_token
 *
 * Flow:
 *  1. Validate input on the server (delivery method, shipping details).
 *  2. BEGIN transaction (READ COMMITTED so every read sees the latest committed data).
 *  3. Confirm the cart rows belong to this student.
 *  4. Lock the listing rows with SELECT ... FOR UPDATE (a second buyer waits here).
 *  5. Re-check availability with Member 3's PURCHASABLE_SQL and block self-purchase.
 *  6. For every item: INSERT one orders row + one payments row (both PENDING),
 *     using price and shipping fee from the database, then delete the cart row.
 *  7. COMMIT. If anything fails -> ROLLBACK, nothing is saved.
 *  8. Hand the order_id(s) to Member 5's pages.
 */
require_once __DIR__ . '/includes/student_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/listing_rules.php';   // PURCHASABLE_SQL
require_once __DIR__ . '/includes/cart_helpers.php';

// Member 5's pages. Change these two names if the team uses different file names.
const ORDER_DETAILS_PAGE   = 'order_details.php';     // gets ?order_id=
const PURCHASE_HISTORY_PAGE = 'order-history.php'; // gets ?placed=1,2,3

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cart_redirect('cart.php');
}
cart_verify_csrf();

$studentId = (int)$_SESSION['user_id'];

/** Save an error and send the student back to the cart. */
function checkout_fail(string $msg): never
{
    cart_flash_set('error', $msg);
    cart_redirect('cart.php');
}

// ---------- 1. Server-side validation ----------
$cartIds = cart_ids_from_post();
if (!$cartIds) {
    checkout_fail('Please select at least one item to check out.');
}

$method = (string)($_POST['delivery_method'] ?? '');
if (!in_array($method, ['MEETUP', 'SHIPPING'], true)) {
    checkout_fail('Please choose Meetup or Shipping.');
}

$recipientName = $recipientPhone = $shippingAddress = null;   // stay NULL for Meetup

if ($method === 'SHIPPING') {
    $shippingPostcode = trim(app_post_string('shipping_postcode'));
    $recipientName   = trim((string)($_POST['recipient_name'] ?? ''));
    $recipientPhone  = trim((string)($_POST['recipient_phone'] ?? ''));
    $shippingAddress = trim((string)($_POST['shipping_address'] ?? ''));

    // mbstring may be disabled on some servers, so fall back to strlen()
    $nameLen = function_exists('mb_strlen') ? mb_strlen($recipientName, 'UTF-8') : strlen($recipientName);
    $addrLen = function_exists('mb_strlen') ? mb_strlen($shippingAddress, 'UTF-8') : strlen($shippingAddress);

    if ($addrLen < 10 || $addrLen > 460) {
    checkout_fail('Enter your street address (10 to 460 characters).');
    }

    if (preg_match('/\A943[0-9]{2}\z/', $shippingPostcode) !== 1) {
    checkout_fail('Shipping is available for Kota Samarahan postcodes only.');
    }
    
    $shippingAddress .= "\n{$shippingPostcode} Kota Samarahan, Sarawak, Malaysia";
}
// ---------- 2-7. Transaction ----------
$orderIds = [];

try {
    // Must be set BEFORE beginTransaction(); applies to the next transaction only.
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();

    // 3. The selected cart rows must all belong to this student
    $phCart = implode(',', array_fill(0, count($cartIds), '?'));
    $stmt = $pdo->prepare("SELECT cart_id, listing_id FROM cart WHERE student_id = ? AND cart_id IN ($phCart)");
    $stmt->execute(array_merge([$studentId], $cartIds));
    $cartRows = $stmt->fetchAll();

    if (count($cartRows) !== count($cartIds)) {
        throw new DomainException('Some selected items are no longer in your cart.');
    }

    $listingIds = array_map('intval', array_column($cartRows, 'listing_id'));
    sort($listingIds);   // same lock order for every buyer = fewer deadlocks
    $phList = implode(',', array_fill(0, count($listingIds), '?'));

    // 4. Lock the listing rows. Another buyer for the same item waits until we commit.
    $stmt = $pdo->prepare(
        "SELECT listing_id, seller_id, price, shipping_fee, delivery_options
         FROM listings WHERE listing_id IN ($phList)
         ORDER BY listing_id FOR UPDATE"
    );
    $stmt->execute($listingIds);
    $listings = $stmt->fetchAll();

    if (count($listings) !== count($listingIds)) {
        throw new DomainException('One or more items no longer exist. No order was placed.');
    }

    // 5a. Re-check availability AFTER locking (approved, not withdrawn, no active/completed order)
    $stmt = $pdo->prepare("SELECT l.listing_id FROM listings l WHERE l.listing_id IN ($phList) AND " . PURCHASABLE_SQL);
    $stmt->execute($listingIds);
    if (count($stmt->fetchAll()) !== count($listingIds)) {
        throw new DomainException('One or more items were just sold or removed. No order was placed.');
    }

    // 5b. Validate the delivery method for each locked listing and block self-purchase.
    $byListing = [];
    foreach ($listings as $l) {
        if ((int)$l['seller_id'] === $studentId) {
            throw new DomainException('You cannot buy your own listing.');
        }
        if (!listing_supports_delivery($l['delivery_options'], $method)) {
            throw new DomainException('A selected item does not support this delivery method. Review your cart.');
        }
        $byListing[(int)$l['listing_id']] = $l;
    }

    // 6. Create one order + one payment per item
    $insOrder = $pdo->prepare(
        "INSERT INTO orders (listing_id, buyer_id, delivery_method, agreed_price, shipping_fee,
                             recipient_name, recipient_phone, shipping_address, order_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')"
    );
    $insPay  = $pdo->prepare(
        "INSERT INTO payments (order_id, payment_method, payment_status) VALUES (?, ?, 'PENDING')"
    );
    $delCart = $pdo->prepare("DELETE FROM cart WHERE cart_id = ? AND student_id = ?");

    foreach ($cartRows as $row) {
        $l = $byListing[(int)$row['listing_id']];

        // Price and fee always come from the listings table, never from the form.
        $price = $l['price'];
        $fee   = ($method === 'SHIPPING') ? $l['shipping_fee'] : '0.00';

        $insOrder->execute([
            (int)$row['listing_id'], $studentId, $method, $price, $fee,
            $recipientName, $recipientPhone, $shippingAddress,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        // Meetup is always cash. For Shipping the method is NULL until the buyer pays (Member 5).
        $payMethod = ($method === 'MEETUP') ? 'CASH' : null;
        $insPay->execute([$orderId, $payMethod]);

        $delCart->execute([(int)$row['cart_id'], $studentId]);
        $orderIds[] = $orderId;
    }

    $pdo->commit();
} catch (DomainException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();            // rule failed: nothing saved
    }
    checkout_fail($e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();            // database error: nothing saved
    }
    error_log('checkout_process error: ' . $e->getMessage());
    checkout_fail('Checkout failed and nothing was saved. Please try again.');
}

// ---------- 8. Handoff to Member 5 ----------
cart_flash_set('success', 'Order placed successfully.');
if (count($orderIds) === 1) {
    cart_redirect(ORDER_DETAILS_PAGE . '?order_id=' . $orderIds[0]);
}
cart_redirect(PURCHASE_HISTORY_PAGE . '?placed=' . implode(',', $orderIds));
