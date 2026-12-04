<?php
// Returns listing cards for fetch() requests
require 'includes/student_check.php';
require 'config/db.php';
require 'includes/listing_rules.php';
require 'includes/listing_cards.php';

$keyword  = substr(trim($_GET['q'] ?? ''), 0, 100);
$category = $_GET['category'] ?? '';
$sort     = $_GET['sort'] ?? 'newest';

$listings = search_listings($pdo, $keyword, $category, $sort);
render_listing_cards($listings);
