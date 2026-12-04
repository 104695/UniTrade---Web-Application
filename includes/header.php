<?php
require_once __DIR__ . '/auth.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>UniTrade</title>
<link rel="stylesheet" href="<?= app_escape(app_url('assets/style.css')) ?>">
<link rel="stylesheet" href="<?= app_escape(app_url('css/navigation.css')) ?>">
</head>
<body>
<header class="topbar nav">
  <a class="brand" href="<?= app_escape(app_url('index.php')) ?>">UniTrade</a>
  <nav class="nav-links" aria-label="Main">
    <?php if (!empty($_SESSION['user_id'])): ?>
      <?php if (($_SESSION['role'] ?? '') === 'ADMIN'): ?>
        <a href="<?= app_escape(app_url('admin/dashboard.php')) ?>">Dashboard</a>
        <a href="<?= app_escape(app_url('admin/approval.php')) ?>">Listing Approval</a>
      <?php else: ?>
        <a href="<?= app_escape(app_url('catalogue.php')) ?>">Catalogue</a>
      <?php endif; ?>
      <?php app_logout_form(); ?>
    <?php else: ?>
      <a href="<?= app_escape(app_url('auth/login.php')) ?>">Login</a>
      <a href="<?= app_escape(app_url('auth/register.php')) ?>">Register</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
