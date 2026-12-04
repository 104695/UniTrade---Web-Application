<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../config/db.php';

$reviews = $pdo->query("
    SELECT title, seller_name, reviewer_name, approval_status, reviewed_at, rejection_reason
    FROM listing_review_history
    ORDER BY reviewed_at DESC, listing_id DESC, archived_review_id IS NULL DESC, archived_review_id DESC
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h1>Review History</h1>
  <p><a href="dashboard.php">Back to Dashboard</a></p>

  <?php if (!$reviews): ?>
    <p>No listings have been reviewed yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table aria-label="Listing review history">
        <thead>
          <tr>
            <th scope="col">Listing</th>
            <th scope="col">Seller</th>
            <th scope="col">Status</th>
            <th scope="col">Reviewed by</th>
            <th scope="col">Reviewed at</th>
            <th scope="col">Rejection reason</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reviews as $review): ?>
            <tr>
              <td><?= app_escape($review['title']) ?></td>
              <td><?= app_escape($review['seller_name']) ?></td>
              <td><span class="badge"><?= app_escape($review['approval_status']) ?></span></td>
              <td><?= app_escape($review['reviewer_name'] ?? '—') ?></td>
              <td><?= app_escape($review['reviewed_at']) ?></td>
              <td><?= app_escape($review['rejection_reason'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
