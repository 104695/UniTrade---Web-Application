<?php
/**
 * cart.php  (Member 4)  - VIEW CART page
 * Who:     logged-in Student
 * Request: GET
 * SQL:     SELECT cart JOIN listings JOIN users (seller name). Prices come from the DB.
 *          "purchasable" uses Member 3's PURCHASABLE_SQL so the rule is identical.
 * Result:  list of cart items; selected items are POSTed to checkout.php
 */
require_once __DIR__ . '/includes/student_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/listing_rules.php';
require_once __DIR__ . '/includes/cart_helpers.php';

$studentId = (int)$_SESSION['user_id'];

$sql = "SELECT c.cart_id, l.listing_id, l.title, l.price, l.shipping_fee, l.delivery_options, l.photo_path,
               u.full_name AS seller_name,
               (" . PURCHASABLE_SQL . ") AS purchasable
        FROM cart c
        JOIN listings l ON l.listing_id = c.listing_id
        JOIN users u    ON u.user_id = l.seller_id
        WHERE c.student_id = ?
        ORDER BY c.added_at DESC, c.cart_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$studentId]);
$items = $stmt->fetchAll();

$flash = cart_flash_get();
$hasBuyable = false;
foreach ($items as $it) {
    if ((int)$it['purchasable'] === 1) { $hasBuyable = true; break; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Cart | UniTrade</title>
    <link rel="stylesheet" href="css/cart.css">
    <link rel="stylesheet" href="css/navigation.css">
</head>
<body>
<?php include 'includes/nav.php'; ?>
<main class="cart-page">
    <h1>My Cart</h1>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div>
    <?php endif; ?>

    <?php if (!$items): ?>
        <p>Your cart is empty. <a href="catalogue.php">Browse the marketplace</a></p>
    <?php else: ?>
        <!-- One form: "Proceed to Checkout" and each "Remove" button (via formaction) -->
        <form method="post" action="checkout.php">
            <input type="hidden" name="csrf_token" value="<?= e(cart_csrf_token()) ?>">

            <?php foreach ($items as $it): $ok = ((int)$it['purchasable'] === 1); ?>
                <div class="cart-item <?= $ok ? '' : 'unavailable' ?>">
                    <input type="checkbox" name="cart_ids[]" value="<?= (int)$it['cart_id'] ?>"
                           aria-label="Select <?= e($it['title']) ?>" <?= $ok ? 'checked' : 'disabled' ?>>
                    <img src="<?= e(app_photo_url($it['photo_path'])) ?>" alt="<?= e($it['title']) ?>">
                    <div class="cart-info">
                        <a href="item.php?id=<?= (int)$it['listing_id'] ?>"><strong><?= e($it['title']) ?></strong></a>
                        <div>Seller: <?= e($it['seller_name']) ?></div>
                        <div>Delivery: <?= e(LISTING_DELIVERY_OPTIONS[$it['delivery_options']]) ?></div>
                        <div><?= e(cart_money($it['price'])) ?>
                            <?php if (listing_supports_delivery($it['delivery_options'], 'SHIPPING')): ?>
                                <small>(shipping fee if shipped: <?= e(cart_money($it['shipping_fee'])) ?>)</small>
                            <?php endif; ?>
                        </div>
                        <?php if (!$ok): ?><div class="badge">No longer available</div><?php endif; ?>
                    </div>
                    <button type="submit" class="btn-remove" formaction="cart_remove.php"
                            name="cart_id" value="<?= (int)$it['cart_id'] ?>">Remove</button>
                </div>
            <?php endforeach; ?>

            <?php if ($hasBuyable): ?>
                <button type="submit" class="btn-primary">Proceed to Checkout</button>
            <?php else: ?>
                <p>None of the items in your cart can be bought right now. Remove them or browse for others.</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
