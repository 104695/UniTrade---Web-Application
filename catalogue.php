<?php
// Marketplace catalogue page
require 'includes/student_check.php';
require 'config/db.php';
require 'includes/listing_rules.php';
require 'includes/listing_cards.php';

// get search values from URL
$keyword  = substr(trim($_GET['q'] ?? ''), 0, 100);
$category = $_GET['category'] ?? '';
$sort     = $_GET['sort'] ?? 'newest';

$listings = search_listings($pdo, $keyword, $category, $sort);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catalogue | UniTrade</title>
    <link rel="stylesheet" href="css/catalogue.css?v=4">
    <link rel="stylesheet" href="css/navigation.css">
</head>
<body>
<?php include 'includes/nav.php'; ?>

<main class="container">
    <section class="market-hero">
        <h1>Welcome to UniTrade!</h1>
        <p>A second-hand marketplace for UNIMAS students.</p>
    </section>

    <form id="searchForm" class="search-bar" method="get" action="catalogue.php">
        <input type="text" name="q" maxlength="100" placeholder="Search items..."
               value="<?= e($keyword) ?>">

        <select name="category">
            <option value="">All categories</option>
            <?php foreach (CATEGORIES as $cat): ?>
                <option value="<?= e($cat) ?>" <?= $cat === $category ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="sort">
            <option value="newest"     <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            <option value="oldest"     <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
            <option value="price_low"  <?= $sort === 'price_low' ? 'selected' : '' ?>>Price: low to high</option>
            <option value="price_high" <?= $sort === 'price_high' ? 'selected' : '' ?>>Price: high to low</option>
        </select>

        <button type="submit">Search</button>
    </form>

    <!-- results get replaced by fetch() -->
    <div id="results">
        <?php render_listing_cards($listings); ?>
    </div>
</main>

<script src="js/catalogue.js"></script>
</body>
</html>
