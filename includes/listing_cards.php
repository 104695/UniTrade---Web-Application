<?php
// Display listing cards (used by catalogue.php and search.php)
function render_listing_cards(array $listings) {
    if (count($listings) === 0) {
        echo '<p class="message">No items match your search.</p>';
        return;
    }

    echo '<p class="count">' . count($listings) . ' item(s) found</p>';
    echo '<div class="grid">';
    foreach ($listings as $item) {
        $condition = CONDITION_LABELS[$item['item_condition']] ?? $item['item_condition'];
        ?>
        <a class="card" href="item.php?id=<?= (int) $item['listing_id'] ?>">
            <img src="<?= e(app_photo_url($item['photo_path'])) ?>" alt="<?= e($item['title']) ?>">
            <div class="card-body">
                <h3><?= e($item['title']) ?></h3>
                <p class="price">RM <?= number_format($item['price'], 2) ?></p>
                <p class="meta"><?= e($item['category']) ?> &middot; <?= e($condition) ?></p>
                <p class="meta">Seller: <?= e($item['seller_name']) ?></p>
            </div>
        </a>
        <?php
    }
    echo '</div>';
}
