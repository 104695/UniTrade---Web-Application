<?php
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    app_redirect('index.php');
}

$error = '';
$name = $email = $matricNo = $phone = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $name = trim(app_post_string('name'));
    $email = strtolower(trim(app_post_string('email')));
    $matricNo = strtoupper(trim(app_post_string('matric_no')));
    $phone = trim(app_post_string('phone_number'));
    $password = app_post_string('password');
    $confirm = app_post_string('confirm_password');
    $nameLength = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);

    if ($nameLength < 1 || $nameLength > 100 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid name and email.';
    } elseif ($matricNo === '' || strlen($matricNo) > 20) {
        $error = 'Enter a valid matric number.';
    } elseif (!preg_match('/\A\+?[0-9][0-9 -]{6,18}\z/', $phone)) {
        $error = 'Enter a valid phone number.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        $error = 'Enter a password between 8 and 72 bytes.';
    } else {
        require_once __DIR__ . '/../config/db.php';
        $hash = password_hash($password, PASSWORD_BCRYPT);
        try {
            // POST creates a Student in users and sends the student to Login.
            $stmt = $pdo->prepare("INSERT INTO users (full_name, email, matric_no, phone_number, password_hash, role)
                                   VALUES (?, ?, ?, ?, ?, 'STUDENT')");
            $stmt->execute([$name, $email, $matricNo, $phone, $hash]);
            app_redirect('auth/login.php?registered=1', 303);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'This email or matric number is already registered.';
            } else {
                error_log('UniTrade registration: ' . $exception->getMessage());
                http_response_code(500);
                $error = 'Registration is unavailable. Please try again later.';
            }
        }
    }
}
require_once __DIR__ . '/../includes/header.php';
?>
<section class="card form">
<h1>Create Student Account</h1>
<?php if ($error): ?><div class="error" role="alert"><?= app_escape($error) ?></div><?php endif; ?>
<form method="post">
  <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
  <div class="field"><label for="name">Full name</label><input id="name" name="name" required maxlength="100" value="<?= app_escape($name) ?>"></div>
  <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required maxlength="254" value="<?= app_escape($email) ?>"></div>
  <div class="field"><label for="matric_no">Matric number</label><input id="matric_no" name="matric_no" required maxlength="20" value="<?= app_escape($matricNo) ?>"></div>
  <div class="field"><label for="phone_number">Phone number</label><input id="phone_number" name="phone_number" type="tel" required maxlength="20" value="<?= app_escape($phone) ?>"></div>
  <div class="field"><label for="password">Password (minimum 8 characters)</label><input id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
  <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password"></div>
  <button type="submit">Register</button>
</form>
<p>Already registered? <a href="login.php">Login here</a>.</p>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
