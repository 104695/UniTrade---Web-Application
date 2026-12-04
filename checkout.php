<?php
/**
 * checkout.php  (Member 4)  - CHECKOUT FORM page
 * Who:     logged-in Student
 * Request: POST cart_ids[] (from cart.php)
 * SQL:     SELECT the student's selected cart rows JOIN listings (PURCHASABLE_SQL),
 *          SELECT the student's name/phone to pre-fill the shipping form.
 * Result:  summary + Meetup/Shipping choice. The form submits to checkout_process.php,
 *          which does the real (transaction) work. Nothing is saved on this page.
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
$cartIds   = cart_ids_from_post();
if (!$cartIds) {
    cart_flash_set('error', 'Please select at least one item to check out.');
    cart_redirect('cart.php');
}

// Only the student's own cart rows whose listing is still purchasable
$ph  = implode(',', array_fill(0, count($cartIds), '?'));
$sql = "SELECT c.cart_id, l.title, l.price, l.shipping_fee, l.delivery_options, l.photo_path, u.full_name AS seller_name
        FROM cart c
        JOIN listings l ON l.listing_id = c.listing_id
        JOIN users u    ON u.user_id = l.seller_id
        WHERE c.student_id = ? AND c.cart_id IN ($ph) AND " . PURCHASABLE_SQL . "
        ORDER BY c.cart_id";
$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge([$studentId], $cartIds));
$items = $stmt->fetchAll();

if (count($items) !== count($cartIds)) {
    cart_flash_set('error', 'Some selected items are no longer available. Please review your cart.');
    cart_redirect('cart.php');
}

$canMeetup = $canShip = true;
$meetupTotal = 0.0;
$shipTotal   = 0.0;
foreach ($items as $it) {
    $canMeetup = $canMeetup && listing_supports_delivery($it['delivery_options'], 'MEETUP');
    $canShip = $canShip && listing_supports_delivery($it['delivery_options'], 'SHIPPING');
    $meetupTotal += (float)$it['price'];
    $shipTotal   += (float)$it['price'] + (float)$it['shipping_fee'];
}

if (!$canMeetup && !$canShip) {
    cart_flash_set('error', 'These items have no shared delivery method. Check out Meetup-only and Shipping-only items separately.');
    cart_redirect('cart.php');
}

// Pre-fill shipping name and phone from the profile (the student can change them)
$stmt = $pdo->prepare("SELECT full_name, phone_number FROM users WHERE user_id = ?");
$stmt->execute([$studentId]);
$me = $stmt->fetch() ?: ['full_name' => '', 'phone_number' => ''];

$flash = cart_flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout | UniTrade</title>
    <link rel="stylesheet" href="css/cart.css">
    <link rel="stylesheet" href="css/navigation.css">
</head>
<body>
<?php include 'includes/nav.php'; ?>
<main class="cart-page">
    <h1>Checkout</h1>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>" role="alert"><?= e($flash['msg']) ?></div>
    <?php endif; ?>

    <?php foreach ($items as $it): ?>
        <div class="cart-item">
            <img src="<?= e(app_photo_url($it['photo_path'])) ?>" alt="<?= e($it['title']) ?>">
            <div class="cart-info">
                <strong><?= e($it['title']) ?></strong>
                <div>Seller: <?= e($it['seller_name']) ?></div>
                <div><?= e(cart_money($it['price'])) ?>
                    <?php if ($canShip): ?>
                        <small>(+ <?= e(cart_money($it['shipping_fee'])) ?> if shipped)</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <p class="totals">
        <?php if ($canMeetup): ?>
            Meetup total: <strong><?= e(cart_money($meetupTotal)) ?></strong>
        <?php endif; ?>
        <?php if ($canMeetup && $canShip): ?><br><?php endif; ?>
        <?php if ($canShip): ?>
            Shipping total (includes shipping fees): <strong><?= e(cart_money($shipTotal)) ?></strong>
        <?php endif; ?>
    </p>

    <form method="post" action="checkout_process.php" class="checkout-form">
        <input type="hidden" name="csrf_token" value="<?= e(cart_csrf_token()) ?>">
        <?php foreach ($items as $it): ?>
            <input type="hidden" name="cart_ids[]" value="<?= (int)$it['cart_id'] ?>">
        <?php endforeach; ?>

        <fieldset>
            <legend>Delivery method</legend>
            <?php if ($canMeetup): ?>
                <label><input type="radio" name="delivery_method" value="MEETUP" checked>
                    Meetup (pay the seller in cash)</label>
            <?php endif; ?>
            <?php if ($canShip): ?>
                <label><input type="radio" name="delivery_method" value="SHIPPING" <?= $canMeetup ? '' : 'checked' ?>>
                    Shipping (simulated online payment)</label>
            <?php endif; ?>
        </fieldset>

        <div id="shippingBox" <?= $canMeetup ? 'hidden' : '' ?>>
            <label for="recipient_name">Recipient name</label>
            <input type="text" id="recipient_name" name="recipient_name" maxlength="100"
                   value="<?= e($me['full_name']) ?>">

            <label for="recipient_phone">Phone number</label>
            <input type="text" id="recipient_phone" name="recipient_phone" maxlength="20"
                   value="<?= e($me['phone_number']) ?>" placeholder="012-3456789">
            
           <label for="shipping_address">Street address</label>
           <textarea id="shipping_address" name="shipping_address"
                rows="3" maxlength="460"></textarea>
            
            <label for="shipping_postcode">Postcode (Kota Samarahan only)</label>
            <input type="text" id="shipping_postcode" name="shipping_postcode"
                inputmode="numeric" maxlength="5" placeholder="94300">
        </div>

        <button type="submit" class="btn-primary">Place Order</button>
        <a href="cart.php" class="btn-link">Back to cart</a>
    </form>
</main>

<script>
// Only shows/hides the address box. The server validates everything again.
(function () {
    var box = document.getElementById('shippingBox');
    var radios = document.querySelectorAll('input[name="delivery_method"]');
    function update() {
        var v = document.querySelector('input[name="delivery_method"]:checked').value;
        box.hidden = (v !== 'SHIPPING');
    }
    radios.forEach(function (r) { r.addEventListener('change', update); });
    update();
})();
</script>
</body>
</html>
