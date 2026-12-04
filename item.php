<?php
// Item details page
require 'includes/student_check.php';
require 'config/db.php';
require 'includes/listing_rules.php';
require_once __DIR__ . '/includes/cart_helpers.php';

// check listing id from URL
$listingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$item = false;
if ($listingId) {
    $item = get_listing($pdo, $listingId);
}

if (!$item) {
    http_response_code(404);
}

// students can't buy their own item
$isOwnListing = $item && (int) $item['seller_id'] === (int) $_SESSION['user_id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $item ? e($item['title']) : 'Item not available' ?> | UniTrade</title>
    <link rel="stylesheet" href="css/catalogue.css">
    <link rel="stylesheet" href="css/navigation.css">
</head>
<body>
<?php include 'includes/nav.php'; ?>

<main class="container">
    <a class="back" href="catalogue.php">&larr; Back to catalogue</a>

    <?php if (!$item): ?>
        <p class="message">Sorry, this item is not available.</p>
    <?php else: ?>
        <div class="details">
            <img src="<?= e(app_photo_url($item['photo_path'])) ?>" alt="<?= e($item['title']) ?>">

            <div class="details-info">
                <h1><?= e($item['title']) ?></h1>
                <p class="price">RM <?= number_format($item['price'], 2) ?></p>
                <!-- UniTrade seller delivery options -->
                <p>Delivery: <?= e(LISTING_DELIVERY_OPTIONS[$item['delivery_options']]) ?></p>
                <?php if (listing_supports_delivery($item['delivery_options'], 'SHIPPING')): ?>
                <p>Shipping fee (kota samarahan area only): RM <?= number_format($item['shipping_fee'], 2) ?><?php if (listing_supports_delivery($item['delivery_options'], 'MEETUP')): ?> Meetup is free.<?php endif; ?></p>
                <?php endif; ?>
                <p>Category: <?= e($item['category']) ?></p>
                <p>Condition: <?= e(CONDITION_LABELS[$item['item_condition']] ?? $item['item_condition']) ?></p>
                <p>Posted: <?= e(date('d M Y', strtotime($item['created_at']))) ?></p>

                <h2>Description</h2>
                <p class="description"><?= nl2br(e($item['description'])) ?></p>

                <h2>Seller</h2>
                <p><?= e($item['seller_name']) ?></p>
                <p>For meetup orders, the seller’s phone number is available in Order Details after checkout.</p>

                <?php if ($isOwnListing): ?>
                    <p class="message">This is your own listing.</p>
                <?php else: ?>
                    <!-- goes to Member 4's cart -->
                    <form method="post" action="cart_add.php">
                        <input type="hidden" name="csrf_token" value="<?= e(cart_csrf_token()) ?>">
                        <input type="hidden" name="listing_id" value="<?= (int) $item['listing_id'] ?>">
                        <button type="submit">Add to Cart</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
