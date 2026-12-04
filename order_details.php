<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/student_check.php';
require_once __DIR__ . '/includes/cart_helpers.php';
$checkoutNotice = cart_flash_get();

$viewerId = (int) $_SESSION['user_id'];
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$order = null;
$error = '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$action = $_POST['action'] ?? '';
$actionToken = $_SESSION['order_action_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? null;

if (!$orderId) {
    http_response_code(400);
    $error = 'Please select an order from My Purchases.';
} elseif ($isPost && ($actionToken === '' || !is_string($submittedToken)
    || !hash_equals($actionToken, $submittedToken))) {
    http_response_code(403);
    $error = 'This form has expired. Reopen the order and try again.';
} elseif ($isPost && !in_array($action, ['confirm_cash', 'mark_shipped', 'confirm_receipt', 'cancel_order'], true)) {
    http_response_code(400);
    $error = 'This order action is invalid.';
} else {
    try {
        require_once __DIR__ . '/config/db.php';

        if ($isPost && $action === 'confirm_cash') {
            // POST checks the seller and pending cash meetup order, updates orders and
            // payments in one transaction, then redirects to the same order detail.
            $pdo->beginTransaction();
            $completeOrder = $pdo->prepare(<<<'SQL'
UPDATE orders
SET order_status = 'COMPLETED', completed_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND delivery_method = 'MEETUP' AND order_status = 'PENDING'
  AND EXISTS (
      SELECT 1 FROM listings AS l
      WHERE l.listing_id = orders.listing_id AND l.seller_id = :seller_id
  )
SQL);
            $completeOrder->execute(['order_id' => $orderId, 'seller_id' => $viewerId]);

            if ($completeOrder->rowCount() === 1) {
                $recordPayment = $pdo->prepare(<<<'SQL'
UPDATE payments
SET payment_status = 'PAID', processed_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND payment_method = 'CASH' AND payment_status = 'PENDING'
SQL);
                $recordPayment->execute(['order_id' => $orderId]);
                if ($recordPayment->rowCount() === 1) {
                    $pdo->commit();
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: order_details.php?order_id=' . $orderId, true, 303);
            exit;
        }

        if ($isPost && $action === 'cancel_order') {
            // POST uses the order ID and signed-in buyer. Cancel orders and payments
            // together if both are pending, then return to Order Details.
            $pdo->beginTransaction();
            $cancelOrder = $pdo->prepare(<<<'SQL'
UPDATE orders
SET order_status = 'CANCELLED', cancelled_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND buyer_id = :buyer_id AND order_status = 'PENDING'
SQL);
            $cancelOrder->execute(['order_id' => $orderId, 'buyer_id' => $viewerId]);

            if ($cancelOrder->rowCount() === 1) {
                $cancelPayment = $pdo->prepare(<<<'SQL'
UPDATE payments
SET payment_status = 'CANCELLED', processed_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND payment_status = 'PENDING'
  AND (payment_method IS NULL OR payment_method = 'CASH')
SQL);
                $cancelPayment->execute(['order_id' => $orderId]);
                if ($cancelPayment->rowCount() === 1) {
                    $pdo->commit();
                    header('Location: order_details.php?order_id=' . $orderId, true, 303);
                    exit;
                }
            }

            $pdo->rollBack();
            http_response_code(409);
            $error = 'Only your unpaid, pending orders can be cancelled.';
        }

        if ($isPost && in_array($action, ['mark_shipped', 'confirm_receipt'], true)) {
            // POST supplies the shipping action. Update orders only if the signed-in
            // actor and current order/payment states allow it, then return to Details.
            if ($action === 'mark_shipped') {
                $changeOrder = $pdo->prepare(<<<'SQL'
UPDATE orders
SET order_status = 'SHIPPED', shipped_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND delivery_method = 'SHIPPING' AND order_status = 'PENDING'
  AND EXISTS (
      SELECT 1 FROM listings AS l
      WHERE l.listing_id = orders.listing_id AND l.seller_id = :viewer_id
  )
  AND EXISTS (
      SELECT 1 FROM payments AS p
      WHERE p.order_id = orders.order_id AND p.payment_status = 'PAID'
        AND p.payment_method IN ('MOCK_CARD', 'MOCK_BANK')
  )
SQL);
            } else {
                $changeOrder = $pdo->prepare(<<<'SQL'
UPDATE orders
SET order_status = 'COMPLETED', completed_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND buyer_id = :viewer_id
  AND delivery_method = 'SHIPPING' AND order_status = 'SHIPPED' AND shipped_at IS NOT NULL
  AND EXISTS (
      SELECT 1 FROM payments AS p
      WHERE p.order_id = orders.order_id AND p.payment_status = 'PAID'
        AND p.payment_method IN ('MOCK_CARD', 'MOCK_BANK')
  )
SQL);
            }
            $changeOrder->execute(['order_id' => $orderId, 'viewer_id' => $viewerId]);
            header('Location: order_details.php?order_id=' . $orderId, true, 303);
            exit;
        }

        // GET supplies the order ID. Read orders, listings, payments and users.
        // Render the details only if the signed-in student is the buyer or seller.
        $sql = <<<'SQL'
SELECT o.order_id, o.buyer_id, l.title, o.agreed_price, o.shipping_fee,
       (o.agreed_price + o.shipping_fee) AS total, o.delivery_method,
       o.order_status, o.shipped_at, p.payment_status, p.payment_method,
       buyer.full_name AS buyer_name, seller.full_name AS seller_name,
       seller.phone_number AS seller_phone,
       o.recipient_name, o.recipient_phone, o.shipping_address
FROM orders AS o
JOIN listings AS l ON l.listing_id = o.listing_id
JOIN payments AS p ON p.order_id = o.order_id
JOIN users AS buyer ON buyer.user_id = o.buyer_id
JOIN users AS seller ON seller.user_id = l.seller_id
WHERE o.order_id = :order_id
  AND (o.buyer_id = :buyer_id OR l.seller_id = :seller_id)
SQL;
        $query = $pdo->prepare($sql);
        $query->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $query->bindValue(':buyer_id', $viewerId, PDO::PARAM_INT);
        $query->bindValue(':seller_id', $viewerId, PDO::PARAM_INT);
        $query->execute();
        $order = $query->fetch(PDO::FETCH_ASSOC);

        if ($order === false) {
            http_response_code(404);
            $error = 'Order not found.';
        }
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('UniTrade order details: ' . $exception->getMessage());
        http_response_code(500);
        $error = $isPost ? 'Could not update this order. Please try again.'
                         : 'Could not load this order. Please try again later.';
    }
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ringgit($amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

$isSeller = $order && (int) $order['buyer_id'] !== $viewerId;
$isBuyer = $order && (int) $order['buyer_id'] === $viewerId;
$isShipping = $order && $order['delivery_method'] === 'SHIPPING';
$canConfirmCash = $isSeller && $order['delivery_method'] === 'MEETUP'
    && $order['order_status'] === 'PENDING' && $order['payment_status'] === 'PENDING'
    && $order['payment_method'] === 'CASH';
$canPayShipping = $isBuyer && $isShipping && $order['order_status'] === 'PENDING'
    && $order['payment_status'] === 'PENDING' && $order['payment_method'] === null;
$isPaidShipping = $isShipping && $order['payment_status'] === 'PAID'
    && in_array($order['payment_method'], ['MOCK_CARD', 'MOCK_BANK'], true);
$canMarkShipped = $isSeller && $isPaidShipping && $order['order_status'] === 'PENDING';
$canConfirmReceipt = $isBuyer && $isPaidShipping && $order['order_status'] === 'SHIPPED'
    && $order['shipped_at'] !== null;
$canCancelOrder = $isBuyer && $order['order_status'] === 'PENDING'
    && $order['payment_status'] === 'PENDING'
    && in_array($order['payment_method'], [null, 'CASH'], true);

$orderAction = match (true) {
    $canConfirmCash => ['confirm_cash', 'Confirm Cash Received'],
    $canMarkShipped => ['mark_shipped', 'Mark as Shipped'],
    $canConfirmReceipt => ['confirm_receipt', 'Confirm Receipt'],
    $canCancelOrder => ['cancel_order', 'Cancel Order'],
    default => null,
};
if ($orderAction !== null) {
    $_SESSION['order_action_token'] ??= bin2hex(random_bytes(32));
    $actionToken = $_SESSION['order_action_token'];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order Details | UniTrade</title>
    <link rel="stylesheet" href="css/navigation.css">
    <style>
        body { margin: 0; background: #f6f5ef; color: #172a28; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 44rem; margin: auto; padding: 2rem 1rem; }
        a { color: #13564b; }
        h1 { margin: .5rem 0 1rem; }
        h2 { margin: 0 0 1rem; font-size: 1.25rem; overflow-wrap: anywhere; }
        .order-card { padding: 1.25rem; background: white; border: 1px solid #c7d8d4; border-radius: .75rem; }
        dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(9rem, 100%), 1fr)); gap: .75rem; margin: 0; }
        dt { font-weight: 600; }
        dd { margin: 0; overflow-wrap: anywhere; }
        .delivery-details { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #c7d8d4; }
        .shipping-address { grid-column: 1 / -1; white-space: pre-wrap; }
        .order-action { margin-top: 1.25rem; }
        .order-action button, .order-action a { display: inline-block; padding: .6rem 1rem; border: 0; border-radius: .5rem; background: #13564b; color: #fff; font: inherit; cursor: pointer; }
        .order-action a { text-decoration: none; }
        .order-action .cancel-order { background: #fff; color: #9b2424; border: 1px solid #9b2424; }
        .error { color: #9b2424; }
    </style>
</head>
<body>
<?php require __DIR__ . '/includes/nav.php'; ?>
<main>
    <?php if ($isSeller): ?>
        <a href="order-history.php?view=sales">Back to My Sales</a>
    <?php else: ?>
        <a href="order-history.php">Back to My Purchases</a>
    <?php endif; ?>
    <h1>Order Details</h1>
    <?php if ($checkoutNotice && $checkoutNotice['type'] === 'success'): ?>
        <p role="status"><?= escape($checkoutNotice['msg']) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= escape($error) ?></p>
    <?php elseif ($order): ?>
        <article class="order-card">
            <h2>Order #<?= (int) $order['order_id'] ?> · <?= escape($order['title']) ?></h2>
            <dl>
                <div><dt>Buyer</dt><dd><?= escape($order['buyer_name']) ?></dd></div>
                <div><dt>Seller</dt><dd><?= escape($order['seller_name']) ?></dd></div>
                <div><dt>Delivery</dt><dd><?= escape($order['delivery_method']) ?></dd></div>
                <div><dt>Item price</dt><dd><?= ringgit($order['agreed_price']) ?></dd></div>
                <div><dt>Shipping fee</dt><dd><?= ringgit($order['shipping_fee']) ?></dd></div>
                <div><dt>Total</dt><dd><?= ringgit($order['total']) ?></dd></div>
                <div><dt>Order status</dt><dd><?= escape($order['order_status']) ?></dd></div>
                <div><dt>Payment status</dt><dd><?= escape($order['payment_status']) ?></dd></div>
                <div><dt>Payment method</dt><dd><?= escape($order['payment_method'] ?? ($order['payment_status'] === 'PENDING' ? 'Pending selection' : 'Not selected')) ?></dd></div>
            </dl>
            <?php if (
                $isBuyer
                && $order['delivery_method'] === 'MEETUP'
                && $order['order_status'] === 'PENDING'
                && !empty($order['seller_phone'])
            ): ?>
                <section class="delivery-details">
                    <h2>Meetup Contact</h2>
                    <p>Seller phone: <?= escape($order['seller_phone']) ?></p>
                    <p>Contact the seller to arrange a meetup time and location.</p>
                </section>
            <?php endif; ?>
            <?php if ($isShipping): ?>
                <section class="delivery-details">
                    <h2>Shipping Details</h2>
                    <dl>
                        <div><dt>Recipient</dt><dd><?= escape($order['recipient_name'] ?? '') ?></dd></div>
                        <div><dt>Phone</dt><dd><?= escape($order['recipient_phone'] ?? '') ?></dd></div>
                        <div class="shipping-address"><dt>Address</dt><dd><?= escape($order['shipping_address'] ?? '') ?></dd></div>
                    </dl>
                </section>
            <?php endif; ?>
            <?php if ($canPayShipping): ?>
                <p class="order-action">
                    <a href="dummy_payment.php?order_id=<?= (int) $order['order_id'] ?>">Make Dummy Payment</a>
                </p>
            <?php endif; ?>
            <?php if ($orderAction !== null): ?>
                <form class="order-action" method="post" action="order_details.php?order_id=<?= (int) $order['order_id'] ?>"<?= $canCancelOrder ? ' onsubmit="return confirm(\'Cancel this unpaid order?\')"' : '' ?>>
                    <input type="hidden" name="csrf_token" value="<?= escape($actionToken) ?>">
                    <input type="hidden" name="action" value="<?= escape($orderAction[0]) ?>">
                    <button type="submit"<?= $canCancelOrder ? ' class="cancel-order"' : '' ?>><?= escape($orderAction[1]) ?></button>
                </form>
            <?php endif; ?>
        </article>
    <?php endif; ?>
</main>
</body>
</html>
