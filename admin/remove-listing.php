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
$reason = trim(app_post_string('reason'));

if (!$listingId || preg_match('/\A.{1,255}\z/su', $reason) !== 1) {
    $_SESSION['admin_listing_removal_flash'] = [
        'class' => 'error',
        'message' => 'Select a listing and enter a removal reason of 1 to 255 characters.',
    ];
    app_redirect('admin/manage-listings.php', 303);
}

require_once __DIR__ . '/../config/db.php';

try {
    $pdo->beginTransaction();
    // Checkout locks this same listing row before it rechecks availability.
    $withdraw = $pdo->prepare("
        UPDATE listings SET withdrawn_at = CURRENT_TIMESTAMP
        WHERE listing_id = ? AND approval_status = 'APPROVED' AND withdrawn_at IS NULL
    ");
    $withdraw->execute([$listingId]);

    if ($withdraw->rowCount() === 1) {
        $record = $pdo->prepare("
            INSERT INTO admin_listing_removals (listing_id, removed_by, removed_at, removal_reason)
            SELECT listing_id, ?, withdrawn_at, ? FROM listings WHERE listing_id = ?
        ");
        $record->execute([(int) $_SESSION['user_id'], $reason, $listingId]);
        $pdo->commit();
        $flash = ['class' => 'message', 'message' => 'Listing removed. Existing orders are still available.'];
    } else {
        $pdo->rollBack();
        $flash = ['class' => 'error', 'message' => 'This listing is no longer available for removal.'];
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('UniTrade remove listing: ' . $exception->getMessage());
    $flash = ['class' => 'error', 'message' => 'Could not remove the listing. Please try again.'];
}

$_SESSION['admin_listing_removal_flash'] = $flash;
app_redirect('admin/manage-listings.php', 303);
