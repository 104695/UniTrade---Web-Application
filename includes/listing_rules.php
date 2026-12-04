<?php
// Listing must be approved, not withdrawn, and have no active/completed order
const PURCHASABLE_SQL = "
    l.approval_status = 'APPROVED'
    AND l.withdrawn_at IS NULL
    AND NOT EXISTS (
        SELECT 1 FROM orders o
        WHERE o.listing_id = l.listing_id
          AND o.order_status IN ('PENDING', 'SHIPPED', 'COMPLETED')
    )";

const CATEGORIES = ['Book', 'Electronics', 'Clothing', 'Furniture', 'Others'];

const LISTING_DELIVERY_OPTIONS = [
    'MEETUP' => 'Meetup only',
    'SHIPPING' => 'Shipping only',
    'BOTH' => 'Meetup + Shipping',
];

function listing_supports_delivery(string $options, string $method): bool
{
    return $options === 'BOTH' || $options === $method;
}

// Fixed sort options (ORDER BY can't use ? placeholders)
const SORT_OPTIONS = [
    'newest'     => 'l.created_at DESC, l.listing_id DESC',
    'oldest'     => 'l.created_at ASC, l.listing_id ASC',
    'price_low'  => 'l.price ASC, l.listing_id ASC',
    'price_high' => 'l.price DESC, l.listing_id DESC',
];

const CONDITION_LABELS = [
    'NEW'      => 'New',
    'LIKE_NEW' => 'Used - like new',
    'GOOD'     => 'Used - good',
    'FAIR'     => 'Used - fair',
];

// Escape output to prevent XSS
function e($text) {
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// Get listings for the catalogue
function search_listings(PDO $pdo, string $keyword, string $category, string $sort): array {
    $sql = "SELECT l.listing_id, l.title, l.price, l.category, l.item_condition,
                   l.photo_path, u.full_name AS seller_name
            FROM listings l
            JOIN users u ON u.user_id = l.seller_id
            WHERE " . PURCHASABLE_SQL;
    $params = [];

    // keyword search
    if ($keyword !== '') {
        $sql .= " AND (l.title LIKE ? OR l.description LIKE ? OR l.category LIKE ?)";
        $like = '%' . $keyword . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    // category filter
    if (in_array($category, CATEGORIES, true)) {
        $sql .= " AND l.category = ?";
        $params[] = $category;
    }

    // sorting, default newest
    $sql .= " ORDER BY " . (SORT_OPTIONS[$sort] ?? SORT_OPTIONS['newest']);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Get one listing with seller info
function get_listing(PDO $pdo, int $listingId) {
    $sql = "SELECT l.listing_id, l.seller_id, l.title, l.description, l.price,
                   l.shipping_fee, l.delivery_options, l.category, l.item_condition, l.photo_path,
                   l.created_at, u.full_name AS seller_name
            FROM listings l
            JOIN users u ON u.user_id = l.seller_id
            WHERE l.listing_id = ? AND " . PURCHASABLE_SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$listingId]);
    return $stmt->fetch();
}

