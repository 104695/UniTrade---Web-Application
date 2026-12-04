<?php
/**
 * includes/cart_helpers.php  (Member 4)
 * Small shared helpers for the cart and checkout pages.
 * Needs the session to be started first (student_check.php does that).
 */

// Flash message shown once on the next page load
function cart_flash_set(string $type, string $msg): void
{
    $_SESSION['cart_flash'] = ['type' => $type, 'msg' => $msg];
}

function cart_flash_get(): ?array
{
    $f = $_SESSION['cart_flash'] ?? null;
    unset($_SESSION['cart_flash']);
    return $f;
}

function cart_redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

// CSRF token for POST forms that change data
function cart_csrf_token(): string
{
    if (empty($_SESSION['cart_csrf'])) {
        $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cart_csrf'];
}

function cart_verify_csrf(): void
{
    $sent  = (string)($_POST['csrf_token'] ?? '');
    $known = (string)($_SESSION['cart_csrf'] ?? '');
    if ($sent === '' || $known === '' || !hash_equals($known, $sent)) {
        cart_flash_set('error', 'Your session expired. Please try again.');
        cart_redirect('cart.php');
    }
}

// Read cart_ids[] from POST as a clean list of unique positive integers
function cart_ids_from_post(): array
{
    $raw = $_POST['cart_ids'] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $ids = [];
    foreach ($raw as $v) {
        if (is_scalar($v) && ctype_digit((string)$v) && (int)$v > 0) {
            $ids[(int)$v] = (int)$v;
        }
    }
    return array_values($ids);
}

function cart_money($value): string
{
    return 'RM ' . number_format((float)$value, 2);
}
