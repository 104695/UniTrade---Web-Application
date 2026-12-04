<?php
require_once __DIR__ . "/../includes/auth.php";
requireAdmin();
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . '/../includes/listing_rules.php';

$stmt = $pdo->query("
    SELECT l.listing_id, l.title, l.description, l.price, l.photo_path,
           l.category, l.item_condition, l.delivery_options, l.shipping_fee,
           u.full_name AS seller_name
    FROM listings l
    JOIN users u ON u.user_id = l.seller_id
    WHERE l.approval_status = 'PENDING'
      AND l.withdrawn_at IS NULL
    ORDER BY l.created_at ASC, l.listing_id ASC
");
$listings = $stmt->fetchAll();

require_once __DIR__ . "/../includes/header.php";
?>
<section class="card">
<h1>Listing Approval</h1>
<p>Review each listing and approve or reject it.</p>
<?php if (isset($_GET["done"])): ?><div class="message">Listing decision saved.</div><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'reason'): ?><div class="error" role="alert">Enter a rejection reason between 1 and 255 characters.</div><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'reviewed'): ?><div class="error" role="alert">This listing is no longer awaiting review.</div><?php endif; ?>
<?php if (!$listings): ?>
  <div class="message">There are no pending listings right now.</div>
<?php else: ?>
  <?php foreach ($listings as $listing): ?>
  <article class="card">
    <h2><?= htmlspecialchars($listing["title"]) ?></h2>
    <p><?= nl2br(htmlspecialchars($listing["description"] ?? "")) ?></p>
    <p><strong>Price:</strong> RM <?= number_format((float)$listing["price"],2) ?></p>
    <p><strong>Seller:</strong> <?= htmlspecialchars($listing["seller_name"]) ?></p>
    <p><strong>Category:</strong> <?= app_escape($listing['category']) ?></p>
    <p><strong>Condition:</strong>
      <?= app_escape(CONDITION_LABELS[$listing['item_condition']] ?? $listing['item_condition']) ?></p>
      
    <p><strong>Delivery:</strong>
      <?= app_escape(LISTING_DELIVERY_OPTIONS[$listing['delivery_options']]) ?>
    </p>
    
    <?php if (listing_supports_delivery($listing['delivery_options'], 'SHIPPING')): ?>
      <p><strong>Shipping fee:</strong>
        RM <?= number_format((float) $listing['shipping_fee'], 2) ?>
        <small>(Kota Samarahan only)</small>
      </p>
      
    <?php endif; ?>
    <img style="max-width: 12rem; max-height: 12rem; object-fit: contain"
         src="<?= app_escape(app_photo_url($listing["photo_path"])) ?>" alt="<?= app_escape($listing["title"]) ?>">
    <form method="post" action="process_approval.php">
      <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
      <input type="hidden" name="listing_id" value="<?= (int)$listing["listing_id"] ?>">
      <div class="field"><label>Rejection reason (required only when rejecting)</label>
        <textarea name="rejection_reason" maxlength="255" placeholder="Explain why this listing is rejected"></textarea>
      </div>
      <div class="actions">
        <button name="action" value="approve" type="submit">Approve</button>
        <button class="reject" name="action" value="reject" type="submit">Reject</button>
      </div>
    </form>
  </article>
  <?php endforeach; ?>
<?php endif; ?>
</section>
<?php require_once __DIR__ . "/../includes/footer.php"; ?>
