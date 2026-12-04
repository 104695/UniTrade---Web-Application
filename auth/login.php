<?php
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    app_redirect(($_SESSION['role'] ?? '') === 'ADMIN' ? 'admin/dashboard.php' : 'catalogue.php');
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $email = strtolower(trim(app_post_string('email')));
    $password = app_post_string('password');

    // POST reads the account from users and creates a session before redirecting by role.
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 254
        && $password !== '' && strlen($password) <= 72) {
        require_once __DIR__ . '/../config/db.php';
        $stmt = $pdo->prepare('SELECT user_id, full_name, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION = [
                'user_id' => (int) $user['user_id'],
                'name' => $user['full_name'],
                'role' => $user['role'],
            ];
            app_redirect($user['role'] === 'ADMIN' ? 'admin/dashboard.php' : 'catalogue.php', 303);
        }
    }
    $error = 'Invalid email or password.';
}
require_once __DIR__ . '/../includes/header.php';
?>
<section class="card form">
<h1>Login</h1>
<?php if (isset($_GET['registered'])): ?><div class="message">Registration successful. Please login.</div><?php endif; ?>
<?php if ($error): ?><div class="error" role="alert"><?= app_escape($error) ?></div><?php endif; ?>
<form method="post">
  <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
  <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" maxlength="254" value="<?= app_escape($email) ?>" autocomplete="username" required></div>
  <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
  <button type="submit">Login</button>
</form>
<p>New to UniTrade? <a href="register.php">Register</a>.</p>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
