<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/student_check.php';
require_once __DIR__ . '/includes/cart_helpers.php';

$isSales = ($_GET['view'] ?? '') === 'sales';
$pageTitle = $isSales ? 'My Sales' : 'My Purchases';
$checkoutNotice = cart_flash_get();

$orders = [];
$error = '';

try {
    // GET reads the signed-in student’s purchases or sales and renders the matching history.
    require_once __DIR__ . '/config/db.php';
    $ownerColumn = $isSales ? 'l.seller_id' : 'o.buyer_id';
    $sql = <<<SQL
SELECT o.order_id, l.title, o.agreed_price, o.shipping_fee,
       (o.agreed_price + o.shipping_fee) AS total,
       o.delivery_method, o.order_status, p.payment_status
FROM orders AS o
JOIN listings AS l ON l.listing_id = o.listing_id
JOIN payments AS p ON p.order_id = o.order_id
WHERE $ownerColumn = :user_id
ORDER BY o.order_id DESC
SQL;
    $query = $pdo->prepare($sql);
    $query->bindValue(':user_id', (int) $_SESSION['user_id'], PDO::PARAM_INT);
    $query->execute();
    $orders = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    http_response_code(500);
    error_log('UniTrade order history: ' . $exception->getMessage());
    $error = 'Could not load the order history. Please try again later.';
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ringgit($amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($pageTitle) ?> | UniTrade</title>
    <link rel="stylesheet" href="css/navigation.css">
    <style>
        body { margin: 0; background: #f6f5ef; color: #172a28; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 44rem; margin: auto; padding: 2rem 1rem; }
        a { color: #13564b; }
        h1 { margin: 0.5rem 0 1rem; }
        article { margin-bottom: 1rem; padding: 1.25rem; background: white; border: 1px solid #c7d8d2; border-radius: 0.75rem; }
        article h2 { margin: 0.25rem 0 1rem; font-size: 1.2rem; overflow-wrap: anywhere; }
        .order-number { margin: 0; color: #465d57; }
        dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(8rem, 100%), 1fr)); gap: 0.75rem; margin: 0; }
        dt { font-weight: 600; }
        dd { margin: 0; }
        .error { color: #9b2424; }
    </style>
</head>
<body>
<?php require __DIR__ . '/includes/nav.php'; ?>
<main>
    <h1><?= escape($pageTitle) ?></h1>
    <?php if (!$isSales && $checkoutNotice && $checkoutNotice['type'] === 'success'): ?>
        <p role="status"><?= escape($checkoutNotice['msg']) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= escape($error) ?></p>
    <?php elseif ($orders === []): ?>
        <p><?= $isSales ? 'No sales yet.' : 'No purchases yet.' ?></p>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <article>
                <p class="order-number">Order #<?= (int) $order['order_id'] ?></p>
                <h2><?= escape($order['title']) ?></h2>
                <dl>
                    <div><dt>Item price</dt><dd><?= ringgit($order['agreed_price']) ?></dd></div>
                    <div><dt>Shipping fee</dt><dd><?= ringgit($order['shipping_fee']) ?></dd></div>
                    <div><dt>Total</dt><dd><?= ringgit($order['total']) ?></dd></div>
                    <div><dt>Delivery</dt><dd><?= escape($order['delivery_method']) ?></dd></div>
                    <div><dt>Order status</dt><dd><?= escape($order['order_status']) ?></dd></div>
                    <div><dt>Payment status</dt><dd><?= escape($order['payment_status']) ?></dd></div>
                </dl>
                <p><a href="order_details.php?order_id=<?= (int) $order['order_id'] ?>">View Details</a></p>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
