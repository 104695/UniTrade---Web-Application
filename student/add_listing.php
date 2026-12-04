<?php
/**
 * ADD LISTING PAGE (GET)
 * Input: no listing fields are submitted here; it reads temporary old form values from the session.
 * Database: no listing row is changed; the shared bootstrap checks Student access and opens PDO.
 * Next step: the form in this page POSTs to add_listing_action.php.
 */
require_once __DIR__ . '/../includes/listing_bootstrap.php';

$old = listing_take_old_input();
$values = array_merge([
    'title' => '',
    'description' => '',
    'category' => '',
    'price' => '',
    'shipping_fee' => '0.00',
    'item_condition' => '',
], $old);

listing_page_start('Add Listing');
?>
<section class="content-card">
    <p class="section-intro">Enter accurate details so other UNIMAS students know what you are selling.</p>
    <?php listing_render_form($values, false); ?>
</section>
<?php listing_page_end(); ?>
