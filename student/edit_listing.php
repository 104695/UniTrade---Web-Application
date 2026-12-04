<?php
/**
 * EDIT FORM PAGE (GET)
 * Input: listing ID from the ?id= query string and seller ID from the authenticated session.
 * Database: SELECTs the owned row from listings and checks related orders for edit eligibility.
 * Result: pre-fills the form; invalid or ineligible requests return to my_listings.php.
 * Next step: the form POSTs to update_listing_action.php.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

$idRaw = (string)($_GET['id'] ?? '');
if (!ctype_digit($idRaw) || (int)$idRaw < 1) {
    listing_set_flash('error', 'Invalid listing ID.');
    listing_redirect('my_listings.php');
}
$listingId = (int)$idRaw;
$listing = listing_get_owned($pdo, $listingId, listing_current_user_id());
if (!$listing) {
    http_response_code(404);
    exit('Listing not found or you do not own this listing.');
}

if (!empty($listing['withdrawn_at'])) {
    listing_set_flash('error', 'A withdrawn listing cannot be edited.');
    listing_redirect('my_listings.php');
}

$stats = listing_order_stats($pdo, $listingId);
if ($stats['non_cancelled_orders'] > 0) {
    listing_set_flash('error', 'This listing cannot be edited because it has a non-cancelled order.');
    listing_redirect('my_listings.php');
}

$old = listing_take_old_input();
$values = array_merge([
    'title' => $listing['title'],
    'description' => $listing['description'],
    'category' => $listing['category'],
    'price' => $listing['price'],
    'shipping_fee' => $listing['shipping_fee'],
    'delivery_options' => $listing['delivery_options'],
    'item_condition' => $listing['item_condition'],
], $old);

listing_page_start('Edit Listing');
?>
<section class="content-card">
    <p class="section-intro">Update your item information. Your changes will be submitted for administrator approval again.</p>
    <?php listing_render_form($values, true, $listing['photo_path'], $listingId); ?>
</section>
<?php listing_page_end(); ?>
