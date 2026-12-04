<?php
/**
 * READ PAGE (GET)
 * Input: authenticated Student session; no listing ID is accepted from the browser.
 * Database: SELECTs the current seller's listings and LEFT JOINs order counts/status summaries.
 * Next step: links open add_listing.php or edit_listing.php; delete/withdraw forms POST to their handler.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

$sql = "SELECT l.*,
            ar.listing_id AS admin_removed_listing_id,
            ar.removal_reason AS admin_removal_reason,
            COALESCE(o.total_orders, 0) AS total_orders,
            COALESCE(o.active_withdrawal_orders, 0) AS active_withdrawal_orders,
            COALESCE(o.non_cancelled_orders, 0) AS non_cancelled_orders
        FROM listings l
        LEFT JOIN admin_listing_removals ar ON ar.listing_id = l.listing_id
        LEFT JOIN (
            SELECT listing_id,
                   COUNT(*) AS total_orders,
                   SUM(CASE WHEN order_status IN ('PENDING', 'SHIPPED') THEN 1 ELSE 0 END) AS active_withdrawal_orders,
                   SUM(CASE WHEN order_status <> 'CANCELLED' THEN 1 ELSE 0 END) AS non_cancelled_orders
            FROM orders
            GROUP BY listing_id
        ) o ON o.listing_id = l.listing_id
        WHERE l.seller_id = ?
        ORDER BY l.created_at DESC, l.listing_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([listing_current_user_id()]);
$listings = $stmt->fetchAll();

listing_page_start('My Listings');
?>
<div class="toolbar-row">
    <p class="section-intro">Manage the items you have posted on UniTrade.</p>
    <a class="button button-primary" href="add_listing.php">+ Add Listing</a>
</div>

<?php if (!$listings): ?>
    <section class="empty-state content-card">
        <div class="empty-icon">▧</div>
        <h2>You have no listings yet</h2>
        <p>When you add an item, it will appear here so you can manage it.</p>
        <a class="button button-primary" href="add_listing.php">Create your first listing</a>
    </section>
<?php else: ?>
    <div class="listing-grid">
        <?php foreach ($listings as $listing):
            $totalOrders = (int)$listing['total_orders'];
            $activeOrders = (int)$listing['active_withdrawal_orders'];
            $nonCancelledOrders = (int)$listing['non_cancelled_orders'];
            $isWithdrawn = !empty($listing['withdrawn_at']);
            $isRemoved = $listing['admin_removed_listing_id'] !== null;

            $status = $isWithdrawn ? 'WITHDRAWN' : strtoupper((string) $listing['approval_status']);
            if ($isRemoved) {
                $status = 'REMOVED';
            }
            $statusClass = $isRemoved ? 'rejected' : strtolower($status);
            ?>
            <article class="listing-card">
                <img class="listing-photo" src="<?= listing_e(listing_photo_url($listing['photo_path'])) ?>" alt="Photo of <?= listing_e($listing['title']) ?>" loading="lazy">
                <div class="listing-card-body">
                    <div class="card-topline">
                        <span class="status-badge <?= listing_e($statusClass) ?>"><?= listing_e($status) ?></span>
                        <span class="listing-id">#<?= (int)$listing['listing_id'] ?></span>
                    </div>
                    <?php if ($status === 'REJECTED'): ?>
                        <p class="listing-reason"><strong>Rejection reason:</strong>
                            <?= listing_e($listing['rejection_reason'] ?? 'No reason was recorded.') ?>
                        </p>
                    <?php elseif ($status === 'REMOVED'): ?>
                        <p class="listing-reason"><strong>Removal reason:</strong>
                            <?= listing_e($listing['admin_removal_reason'] ?? 'No reason was recorded.') ?>
                        </p>
                    <?php endif; ?>
                    <h2><?= listing_e($listing['title']) ?></h2>
                    <p class="listing-category"><?= listing_e($listing['category']) ?> · <?= listing_e(CONDITION_LABELS[$listing['item_condition']] ?? $listing['item_condition']) ?></p>
                    <p class="listing-price">RM <?= listing_e(number_format((float)$listing['price'], 2)) ?></p>
                    <p class="listing-category">Delivery: <?= listing_e(LISTING_DELIVERY_OPTIONS[$listing['delivery_options']]) ?></p>
                    <p class="listing-description"><?= listing_e($listing['description']) ?></p>
                    <div class="listing-meta">
                        <span><?= $totalOrders ?> order(s)</span>
                        <span>Posted <?= listing_e(date('d M Y', strtotime($listing['created_at']))) ?></span>
                    </div>
                    <?php if (!$isWithdrawn && $nonCancelledOrders === 0): ?>
                        <a class="button button-light button-wide" href="edit_listing.php?id=<?= (int)$listing['listing_id'] ?>">Edit Listing</a>
                    <?php elseif (!$isWithdrawn && $nonCancelledOrders > 0): ?>
                        <p class="action-note">Editing is locked because this listing has a non-cancelled order.</p>
                    <?php endif; ?>

                    <div class="card-actions">
                        <?php if (!$isWithdrawn && $totalOrders === 0): ?>
                            <form action="delete_listing_action.php" method="post" onsubmit="return confirm('Permanently delete this listing? This cannot be undone.');">
                                <input type="hidden" name="csrf_token" value="<?= listing_e(listing_csrf_token()) ?>">
                                <input type="hidden" name="listing_id" value="<?= (int)$listing['listing_id'] ?>">
                                <input type="hidden" name="action" value="delete">
                                <button class="button button-danger" type="submit">Delete</button>
                            </form>
                        <?php elseif (!$isWithdrawn && $totalOrders > 0 && $activeOrders === 0): ?>
                            <form action="delete_listing_action.php" method="post" onsubmit="return confirm('Withdraw this listing? It will be hidden from the catalogue, but its order history will be kept.');">
                                <input type="hidden" name="csrf_token" value="<?= listing_e(listing_csrf_token()) ?>">
                                <input type="hidden" name="listing_id" value="<?= (int)$listing['listing_id'] ?>">
                                <input type="hidden" name="action" value="withdraw">
                                <button class="button button-danger" type="submit">Withdraw</button>
                            </form>
                        <?php elseif (!$isWithdrawn && $totalOrders > 0 && $activeOrders > 0): ?>
                            <p class="action-note">Cannot withdraw while an order is PENDING or SHIPPED.</p>
                        <?php elseif (!$isRemoved): ?>
                            <p class="action-note">This listing has been withdrawn. Its order history is retained.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php listing_page_end(); ?>
