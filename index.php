<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    app_redirect(($_SESSION['role'] ?? '') === 'ADMIN' ? 'admin/dashboard.php' : 'catalogue.php');
}
require_once __DIR__ . '/includes/header.php';
?>
<section class="card">
  <h1>Welcome to UniTrade</h1>
  <p>A student marketplace for buying and selling items.</p>
  <a class="btn" href="<?= app_escape(app_url('auth/register.php')) ?>">Create account</a>
  <a class="btn secondary" href="<?= app_escape(app_url('auth/login.php')) ?>">Login</a>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
