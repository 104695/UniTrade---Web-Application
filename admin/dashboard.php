<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../config/db.php';

$counts = ['PENDING' => 0, 'APPROVED' => 0, 'REJECTED' => 0];
$stmt = $pdo->query("
    SELECT approval_status, COUNT(*) AS total
    FROM listings
    WHERE withdrawn_at IS NULL
    GROUP BY approval_status
");
foreach ($stmt as $row) {
    $counts[$row['approval_status']] = (int) $row['total'];
}

$recentReviews = $pdo->query("
    SELECT title, seller_name, approval_status, reviewed_at
    FROM listing_review_history
    ORDER BY reviewed_at DESC, listing_id DESC,
             (archived_review_id IS NULL) DESC, archived_review_id DESC
    LIMIT 5
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="card">
  <h1>Admin Dashboard</h1>
  <p>Manage student marketplace listings.</p>

  <div class="grid">
    <div class="card">
      <div>Pending</div>
      <div class="stat"><?= $counts['PENDING'] ?></div>
      <?php if ($counts['PENDING'] === 0): ?>
        <p>No listings waiting for review.</p>
      <?php endif; ?>
    </div>
    <div class="card">
      <div>Approved</div>
      <div class="stat"><?= $counts['APPROVED'] ?></div>
    </div>
    <div class="card">
      <div>Rejected</div>
      <div class="stat"><?= $counts['REJECTED'] ?></div>
    </div>
  </div>

  <a class="btn" href="approval.php">Review Pending Listings</a>
  <a class="btn secondary" href="manage-listings.php">Manage Listings</a>
</section>

<section class="card">
  <h2>Recent Reviews</h2>
  <p><a href="review-history.php">View all reviews</a></p>
  <?php if (!$recentReviews): ?>
    <p>No listings have been reviewed yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th scope="col">Listing</th>
            <th scope="col">Seller</th>
            <th scope="col">Status</th>
            <th scope="col">Reviewed at</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentReviews as $review): ?>
            <tr>
              <td><?= app_escape($review['title']) ?></td>
              <td><?= app_escape($review['seller_name']) ?></td>
              <td><span class="badge"><?= app_escape($review['approval_status']) ?></span></td>
              <td><?= app_escape($review['reviewed_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>