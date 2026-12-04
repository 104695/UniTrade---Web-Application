<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/student_check.php';
header('Cache-Control: no-store');

$buyerId = (int) $_SESSION['user_id'];
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$orderUrl = $orderId ? 'order_details.php?order_id=' . $orderId : 'order-history.php';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$paymentMethod = $_POST['payment_method'] ?? '';
$result = $_POST['result'] ?? '';
$sessionToken = $_SESSION['dummy_payment_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';
$order = null;
$error = '';

if (!$orderId) {
    http_response_code(400);
    $error = 'Select an order from My Purchases.';
} elseif ($isPost && ($sessionToken === '' || !is_string($submittedToken)
    || !hash_equals($sessionToken, $submittedToken))) {
    http_response_code(403);
    $error = 'This form has expired. Reopen the order and try again.';
} elseif ($isPost && (!in_array($paymentMethod, ['MOCK_CARD', 'MOCK_BANK'], true)
    || !in_array($result, ['success', 'failure'], true))) {
    http_response_code(400);
    $error = 'Choose a dummy payment method and try again.';
} else {
    try {
        require_once __DIR__ . '/config/db.php';

        if ($isPost) {
            // POST supplies the mock method and result. Lock the buyer's pending
            // shipping order, record the payment, and return to Order Details.
            $pdo->beginTransaction();
            $lockOrder = $pdo->prepare(<<<'SQL'
SELECT order_id FROM orders
WHERE order_id = :order_id AND buyer_id = :buyer_id
  AND delivery_method = 'SHIPPING' AND order_status = 'PENDING'
FOR UPDATE
SQL);
            $lockOrder->execute(['order_id' => $orderId, 'buyer_id' => $buyerId]);
            if ($lockOrder->fetchColumn() !== false) {
                $paymentStatus = $result === 'success' ? 'PAID' : 'FAILED';
                $payment = $pdo->prepare(<<<'SQL'
UPDATE payments
SET payment_method = :payment_method, payment_status = :payment_status,
    processed_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id AND payment_status = 'PENDING' AND payment_method IS NULL
SQL);
                $payment->execute([
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentStatus,
                    'order_id' => $orderId,
                ]);

                if ($payment->rowCount() === 1) {
                    if ($result === 'failure') {
                        // A failed attempt cancels the order in the same transaction.
                        $cancelOrder = $pdo->prepare(<<<'SQL'
UPDATE orders
SET order_status = 'CANCELLED', cancelled_at = CURRENT_TIMESTAMP
WHERE order_id = :order_id
SQL);
                        $cancelOrder->execute(['order_id' => $orderId]);
                    }
                    $pdo->commit();
                }
            }
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: ' . $orderUrl, true, 303);
            exit;
        }

        // GET reads the selected order, item and payment to render the buyer's form.
        $query = $pdo->prepare(<<<'SQL'
SELECT l.title, (o.agreed_price + o.shipping_fee) AS total
FROM orders AS o
JOIN listings AS l ON l.listing_id = o.listing_id
JOIN payments AS p ON p.order_id = o.order_id
WHERE o.order_id = :order_id AND o.buyer_id = :buyer_id
  AND o.delivery_method = 'SHIPPING' AND o.order_status = 'PENDING'
  AND p.payment_status = 'PENDING' AND p.payment_method IS NULL
SQL);
        $query->execute(['order_id' => $orderId, 'buyer_id' => $buyerId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            http_response_code(404);
            $error = 'Dummy payment is unavailable for this order.';
        } else {
            $_SESSION['dummy_payment_token'] ??= bin2hex(random_bytes(32));
            $sessionToken = $_SESSION['dummy_payment_token'];
        }
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('UniTrade dummy payment: ' . $exception->getMessage());
        http_response_code(500);
        $error = 'Could not process the dummy payment. Please try again.';
    }
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dummy Payment | UniTrade</title>
    <link rel="stylesheet" href="css/navigation.css">
    <style>
        body { margin: 0; background: #f6f5ef; color: #172a28; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 44rem; margin: auto; padding: 2rem 1rem; }
        a { color: #13564b; }
        h1 { margin: .5rem 0 1rem; }
        .payment-card { padding: 1.25rem; background: white; border: 1px solid #c7d8d4; border-radius: .75rem; }
        h2 { margin: 0 0 .75rem; font-size: 1.25rem; overflow-wrap: anywhere; }
        fieldset { margin: 1rem 0; padding: .75rem; border: 1px solid #c7d8d4; border-radius: .5rem; }
        legend { font-weight: 600; }
        label { display: block; padding: .25rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; }
        button { padding: .6rem 1rem; border: 1px solid #13564b; border-radius: .5rem; background: #13564b; color: #fff; font: inherit; cursor: pointer; }
        .failure { color: #842d2d; background: #fff; border-color: #842d2d; }
        .error { color: #842d2d; }
    </style>
</head>
<body>
<?php require __DIR__ . '/includes/nav.php'; ?>
<main>
    <a href="<?= escape($orderUrl) ?>"><?= $orderId ? 'Back to Order Details' : 'Back to My Purchases' ?></a>
    <h1>Dummy Payment</h1>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= escape($error) ?></p>
    <?php elseif ($order): ?>
        <section class="payment-card">
            <h2>Order #<?= $orderId ?> · <?= escape($order['title']) ?></h2>
            <p>Total <strong>RM <?= number_format((float) $order['total'], 2) ?></strong></p>
            <form method="post" action="dummy_payment.php?order_id=<?= $orderId ?>">
                <input type="hidden" name="csrf_token" value="<?= escape($sessionToken) ?>">
                <fieldset>
                    <legend>Dummy payment method</legend>
                    <label><input type="radio" name="payment_method" value="MOCK_CARD" required> Mock Card</label>
                    <label><input type="radio" name="payment_method" value="MOCK_BANK" required> Mock Bank</label>
                </fieldset>
                <div class="actions">
                    <button type="submit" name="result" value="success">Simulate Successful Payment</button>
                    <button type="submit" name="result" value="failure" class="failure">Simulate Failure and Cancel Order</button>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
