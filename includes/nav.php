<?php require_once __DIR__ . '/auth.php'; ?>
<header class="nav">
    <a class="brand" href="<?= app_escape(app_url('catalogue.php')) ?>">UniTrade</a>
    <nav class="nav-links" aria-label="Main">
        <a href="<?= app_escape(app_url('catalogue.php')) ?>">Catalogue</a>
        <a href="<?= app_escape(app_url('student/my_listings.php')) ?>">My Listings</a>
        <a href="<?= app_escape(app_url('cart.php')) ?>">Cart</a>
        <a href="<?= app_escape(app_url('order-history.php')) ?>">My Purchases</a>
        <a href="<?= app_escape(app_url('order-history.php?view=sales')) ?>">My Sales</a>
        <?php app_logout_form(); ?>
    </nav>
</header>
