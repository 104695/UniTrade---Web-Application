<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../config/db.php';

$approvedListings = $pdo->query("
    SELECT l.listing_id, l.title, seller.full_name AS seller_name, l.reviewed_at
    FROM listings AS l
    JOIN users AS seller ON seller.user_id = l.seller_id
    WHERE l.approval_status = 'APPROVED' AND l.withdrawn_at IS NULL
    ORDER BY l.reviewed_at DESC, l.listing_id DESC
")->fetchAll();

$removals = $pdo->query("
    SELECT l.title, seller.full_name AS seller_name, moderator.full_name AS moderator_name,
           r.removed_at, r.removal_reason
    FROM admin_listing_removals AS r
    JOIN listings AS l ON l.listing_id = r.listing_id
    JOIN users AS seller ON seller.user_id = l.seller_id
    LEFT JOIN users AS moderator ON moderator.user_id = r.removed_by
    ORDER BY r.removed_at DESC, r.listing_id DESC
")->fetchAll();

$flash = $_SESSION['admin_listing_removal_flash'] ?? null;
unset($_SESSION['admin_listing_removal_flash']);

require_once __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h1>Manage Listings</h1>
  <p><a href="dashboard.php">Back to Dashboard</a></p>

  <?php if ($flash): ?>
    <p class="<?= app_escape($flash['class']) ?>" role="status"><?= app_escape($flash['message']) ?></p>
  <?php endif; ?>

  <h2>Approved Listings</h2>
  <p>Removing a listing hides it from the catalogue and blocks new orders. Existing orders remain available.</p>
  <?php if (!$approvedListings): ?>
    <p>There are no approved listings available for removal.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table aria-label="Approved listings">
        <thead>
          <tr>
            <th scope="col">Listing</th>
            <th scope="col">Seller</th>
            <th scope="col">Approved at</th>
            <th scope="col">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($approvedListings as $listing): ?>
            <?php $listingId = (int) $listing['listing_id']; ?>
            <tr>
              <td><?= app_escape($listing['title']) ?> <small>#<?= $listingId ?></small></td>
              <td><?= app_escape($listing['seller_name']) ?></td>
              <td><?= app_escape($listing['reviewed_at'] ?? '—') ?></td>
              <td>
                <details>
                  <summary>Remove listing</summary>
                  <form action="remove-listing.php" method="post">
                    <input type="hidden" name="listing_id" value="<?= $listingId ?>">
                    <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
                    <div class="field">
                      <label for="removal-reason-<?= $listingId ?>">Reason for removal</label>
                      <textarea id="removal-reason-<?= $listingId ?>" name="reason" maxlength="255" required></textarea>
                    </div>
                    <button type="submit" class="reject">Remove Listing</button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Removed by Admin</h2>
  <?php if (!$removals): ?>
    <p>No listings have been removed by an administrator.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table aria-label="Listings removed by an administrator">
        <thead>
          <tr>
            <th scope="col">Listing</th>
            <th scope="col">Seller</th>
            <th scope="col">Removed by</th>
            <th scope="col">Removed at</th>
            <th scope="col">Reason</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($removals as $removal): ?>
            <tr>
              <td><?= app_escape($removal['title']) ?></td>
              <td><?= app_escape($removal['seller_name']) ?></td>
              <td><?= app_escape($removal['moderator_name'] ?? '—') ?></td>
              <td><?= app_escape($removal['removed_at']) ?></td>
              <td><?= app_escape($removal['removal_reason']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
