<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
app_verify_csrf();
$listingId = filter_input(INPUT_POST, 'listing_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = app_post_string('action');
$reason = trim(app_post_string('rejection_reason'));
$reasonLength = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);

if (!$listingId || !in_array($action, ['approve', 'reject'], true)) {
    http_response_code(400);
    exit('Invalid listing or approval action.');
}
if ($action === 'reject' && ($reasonLength < 1 || $reasonLength > 255)) {
    app_redirect('admin/approval.php?error=reason', 303);
}

require_once __DIR__ . '/../config/db.php';
// POST receives the listing and decision. Update only pending listings, then return to the approval queue.
$stmt = $pdo->prepare("UPDATE listings
    SET approval_status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, rejection_reason = ?
    WHERE listing_id = ? AND approval_status = 'PENDING' AND withdrawn_at IS NULL");
$stmt->execute([
    $action === 'approve' ? 'APPROVED' : 'REJECTED',
    (int) $_SESSION['user_id'],
    $action === 'approve' ? null : $reason,
    $listingId,
]);
app_redirect($stmt->rowCount() === 1 ? 'admin/approval.php?done=1' : 'admin/approval.php?error=reviewed', 303);
