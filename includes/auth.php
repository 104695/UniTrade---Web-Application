<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'use_strict_mode' => 1,
        'cookie_httponly' => 1,
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Lax',
    ]);
}
header('Cache-Control: no-store');

function app_url(string $path): string
{
    $scriptDirectory = dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $fileDirectory = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? __DIR__ . '/../index.php'));
    if (in_array($fileDirectory, [
        realpath(__DIR__ . '/../auth'),
        realpath(__DIR__ . '/../admin'),
        realpath(__DIR__ . '/../student'),
    ], true)) {
        $scriptDirectory = dirname($scriptDirectory);
    }
    return rtrim(str_replace('\\', '/', $scriptDirectory), '/') . '/' . ltrim($path, '/');
}

function app_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_redirect(string $path, int $status = 302): never
{
    header('Location: ' . app_url($path), true, $status);
    exit;
}

function requireLogin(): void
{
    if ((int) ($_SESSION['user_id'] ?? 0) < 1) {
        app_redirect('auth/login.php');
    }
}

function requireRole(string $role): void
{
    requireLogin();
    if (($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function requireAdmin(): void
{
    requireRole('ADMIN');
}

function app_post_string(string $field): string
{
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}

function app_csrf_token(): string
{
    return $_SESSION['app_csrf_token'] ??= bin2hex(random_bytes(32));
}

function app_verify_csrf(): void
{
    $token = $_SESSION['app_csrf_token'] ?? '';
    if ($token === '' || !hash_equals($token, app_post_string('csrf_token'))) {
        http_response_code(403);
        exit('The form session has expired. Reload the page and try again.');
    }
}

function app_logout_form(): void
{
    ?>
    <form method="post" action="<?= app_escape(app_url('auth/logout.php')) ?>" class="logout-form">
        <input type="hidden" name="csrf_token" value="<?= app_escape(app_csrf_token()) ?>">
        <button type="submit">Logout</button>
    </form>
    <?php
}

function app_photo_url(?string $photoPath): string
{
    if ($photoPath !== null
        && preg_match('~\Auploads/(?:listings/)?[a-zA-Z0-9_.-]+\.(?:jpg|jpeg|png|webp)\z~i', $photoPath)
        && is_file(__DIR__ . '/../' . $photoPath)) {
        return app_url($photoPath);
    }
    return app_url('assets/placeholder-item.svg');
}
