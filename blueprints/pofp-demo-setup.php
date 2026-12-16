<?php
/**
 * Personalized Offer Pages for WooCommerce — Playground demo setup.
 *
 * Run by blueprint-pofp.json after the product import (WXR-imports/pofp-playground.xml):
 * 1. finishes the imported products (variable prices and stock, lookup tables, gallery images);
 * 2. creates 20 fictional customers and 50 orders from WXR-imports/pofp-customers-orders.json,
 *    dated relative to today, so the store's history is always recent;
 * 3. builds the customer profiles, captures the brand, installs the built-in offer designs
 *    and creates demo offers with some of them.
 *
 * Every person, email and address in the data is fictional (example.com/.org/.net).
 */

if (!defined('ABSPATH')) {
    require_once '/wordpress/wp-load.php';
}

$data_file = WP_CONTENT_DIR . '/pofp-customers-orders.json';
$data = json_decode((string) file_get_contents($data_file), true);

if (!is_array($data) || !function_exists('wc_create_order')) {
    echo "Demo data or WooCommerce missing.\n";
    return;
}

wp_set_current_user(1);
// No emails from a demo: order confirmations, new accounts, offers.
add_filter('pre_wp_mail', '__return_false');

global $wpdb;

/* 1. Products: variable prices and stock from their variations, lookup tables, SKU map. */
$skus = [];
foreach ($wpdb->get_results("SELECT p.ID, p.post_type, m.meta_value AS sku FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku' WHERE p.post_type IN ('product', 'product_variation') AND p.post_status = 'publish'") as $row) {
    $skus[(string) $row->sku] = (int) $row->ID;
}

$store = WC_Data_Store::load('product');
foreach (wc_get_products(['limit' => -1, 'status' => 'publish', 'type' => 'variable', 'return' => 'ids']) as $product_id) {
    WC_Product_Variable::sync($product_id);
}
foreach ($skus as $post_id) {
    if (method_exists($store, 'update_lookup_table')) {
        $store->update_lookup_table($post_id, 'wc_product_meta_lookup');
    }
    wc_delete_product_transients($post_id);
}

// Gallery images: the WXR keeps the development store's attachment IDs in _product_image_gallery,
// and each gallery attachment its old ID in _pofp_demo_id (the importer remaps only featured images).
$new_ids = [];
foreach ($wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_pofp_demo_id'") as $row) {
    $new_ids[(int) $row->meta_value] = (int) $row->post_id;
}
$galleries = 0;
foreach ($wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND meta_value <> ''") as $row) {
    $ids = array_values(array_filter(array_map(static fn ($id) => $new_ids[(int) $id] ?? 0, explode(',', (string) $row->meta_value))));
    update_post_meta((int) $row->post_id, '_product_image_gallery', implode(',', $ids));
    $galleries += $ids ? 1 : 0;
}
delete_post_meta_by_key('_pofp_demo_id');
echo "{$galleries} product galleries.\n";

/* 2. Customers and orders. */
$now = time();
$users = [];

foreach ($data['customers'] as $c) {
    $login = sanitize_user(strtok($c['email'], '@'), true);
    $user_id = username_exists($login) ?: wp_insert_user([
        'user_login' => $login,
        'user_email' => $c['email'],
        'user_pass' => wp_generate_password(24),
        'first_name' => $c['first_name'],
        'last_name' => $c['last_name'],
        'display_name' => $c['first_name'] . ' ' . $c['last_name'],
        'role' => 'customer',
        'user_registered' => gmdate('Y-m-d H:i:s', $now - (int) $c['registered_days_ago'] * DAY_IN_SECONDS),
    ]);

    if (is_wp_error($user_id)) {
        continue;
    }

    $customer = new WC_Customer($user_id);
    foreach (['billing', 'shipping'] as $type) {
        $customer->{"set_{$type}_first_name"}($c['first_name']);
        $customer->{"set_{$type}_last_name"}($c['last_name']);
        $customer->{"set_{$type}_address_1"}($c['address_1']);
        $customer->{"set_{$type}_city"}($c['city']);
        $customer->{"set_{$type}_postcode"}($c['postcode']);
        $customer->{"set_{$type}_country"}($c['country']);
    }
    $customer->set_billing_email($c['email']);
    $customer->set_billing_phone($c['phone']);
    $customer->save();
    $users[$c['key']] = ['id' => $user_id] + $c;
}

$made = 0;
foreach ($data['orders'] as $i => $o) {
    $person = isset($o['customer']) ? ($users[$o['customer']] ?? null) : $o['guest'];

    if (null === $person) {
        continue;
    }

    $order = wc_create_order(['customer_id' => (int) ($person['id'] ?? 0)]);

    if (is_wp_error($order)) {
        continue;
    }

    foreach ($o['items'] as $item) {
        $product = isset($skus[$item['sku']]) ? wc_get_product($skus[$item['sku']]) : null;
        if ($product) {
            $order->add_product($product, (int) $item['qty']);
        }
    }

    $address = [
        'first_name' => $person['first_name'],
        'last_name' => $person['last_name'],
        'address_1' => $person['address_1'],
        'city' => $person['city'],
        'postcode' => $person['postcode'],
        'country' => $person['country'],
        'email' => $person['email'],
        'phone' => $person['phone'],
    ];
    $order->set_address($address, 'billing');
    $order->set_address(array_diff_key($address, ['email' => 1, 'phone' => 1]), 'shipping');
    $order->set_payment_method('bacs');
    $order->set_payment_method_title('Direct bank transfer');

    // A time of day that varies from order to order.
    $created = $now - (int) $o['days_ago'] * DAY_IN_SECONDS - (($i * 7919) % 36000);
    $order->set_date_created($created);
    $order->calculate_totals();

    if (in_array($o['status'], ['completed', 'processing', 'refunded'], true)) {
        $order->set_date_paid($created + HOUR_IN_SECONDS);
    }
    if ('completed' === $o['status']) {
        $order->set_date_completed($created + 2 * DAY_IN_SECONDS);
    }

    $order->set_status($o['status']);
    $order->save();
    $made++;
}

echo count($users) . " customers, {$made} orders.\n";

/* 3. The plugin: customer profiles, brand and demo offers. */
do_action('pofp_backfill_profiles', 1);
do_action('pofp_backfill_profiles', 2);

$run = static function (string $name, array $input) {
    $ability = function_exists('wp_get_ability') ? wp_get_ability('personalized-offer-pages-for-woocommerce/' . $name) : null;
    return $ability ? $ability->execute($input) : new WP_Error('pofp_demo', 'Ability missing: ' . $name);
};

$run('lock-brand', []);

// The built-in offer designs (otherwise made on the first admin page load); single offers use the default, Minimal brand.
$designs = new \Micemade\PersonalizedOffers\Repository\DesignRepository();
$designs->ensureBuiltins();

// The welcome modal opens for the demo admin, as after a fresh install.
update_option('pofp_welcome_pending', 1, false);

// A single offer for the best customer, composed from their profile (default design, Minimal brand).
$best = array_values(array_filter(array_map(static fn ($key) => $users[$key]['id'] ?? 0, ['c01'])));
$single = $run('create-offers', ['user_ids' => $best]);
foreach (is_array($single) ? (array) ($single['offer_ids'] ?? []) : [] as $offer_id) {
    do_action('pofp_build_offer', (int) $offer_id);
}

// Group offers for segments and a public offer, with hand-picked products; every offer has its own built-in design.
// $skus_wanted: SKUs, or SKU => ['title' => …, 'story' => …] for a product with its own title and story.
$pick = static function (array $skus_wanted) use ($skus): array {
    $out = [];
    foreach ($skus_wanted as $key => $value) {
        [$sku, $copy] = is_array($value) ? [$key, $value] : [$value, []];
        if (isset($skus[$sku])) {
            $out[] = ['product_id' => $skus[$sku]] + $copy;
        }
    }
    return $out;
};

$run('create-shared-offer', [
    'audience' => 'group',
    'segment' => 'loyal',
    'products' => $pick(['24-MB02', '24-WG088', '24-MG04', '24-UG05']),
    'design_id' => $designs->builtinId('clean-brand'),
    'overheadline' => 'For our best customers',
    'greeting' => 'Hi {first_name},',
    'headline' => 'A thank-you weekend, just for you',
    'body' => 'You have been with us all year, so this weekend is on us: free shipping and a little extra on the gear our regulars love most.',
]);

$run('create-shared-offer', [
    'audience' => 'public',
    'products' => $pick(['24-MB04', '24-UG02', '24-MG01', '24-WG085']),
    'design_id' => $designs->builtinId('freezer'),
    'overheadline' => 'Winter training',
    'headline' => 'Gear up for the cold months',
    'body' => 'Bags, straps and watches for early runs and indoor sessions, with free shipping until the end of the month.',
]);

$run('create-shared-offer', [
    'audience' => 'group',
    'segment' => 'new',
    'products' => $pick(['WS01', 'WJ05', 'WH02', 'WJ04', 'WJ02', 'WJ01']),
    'design_id' => $designs->builtinId('midnight-mint'),
    'overheadline' => 'You know what?',
    'greeting' => 'Hi, everyone',
    'headline' => 'We have something for freezing days',
    'body' => 'This is the coldest part of the year, so buckle up for some cool stuff we are going to present to you.',
    'coupon' => ['discount_type' => 'percent', 'amount' => 30, 'free_shipping' => true],
]);

$thanks = $run('create-shared-offer', [
    'audience' => 'group',
    'segment' => 'at_risk',
    'products' => $pick([
        'MH01' => ['title' => 'Wonderful warm hoodie for cold winter days', 'story' => 'When the weather outside is snowing and frightful, and your room is so delightful.'],
        '24-MG04' => ['title' => 'It looks like analog watch, but, is it?'],
        '24-WB07',
        'WS01',
        'MJ02',
        'WJ05',
        'WS04',
        'WS02',
    ]),
    'design_id' => $designs->builtinId('bento-boxing'),
    'overheadline' => 'Happy Holidays!',
    'greeting' => 'Hello {first_name}',
    'headline' => 'Thanksgiving Deals — Our Gratitude to You',
    'subheadline' => '{discount} discount - valid until {expiry_date}',
    'body' => "This holiday, we're grateful for your support and trust. As a token of our appreciation, we've put together some special deals just for you — enjoy these picks with our warmest wishes for a wonderful holiday season.",
    'coupon' => ['discount_type' => 'percent', 'amount' => 10, 'free_shipping' => true],
]);

// The button text has no ability input: set on the offer's copy.
$offers = new \Micemade\PersonalizedOffers\Repository\OfferRepository();
$thanks_offer = is_array($thanks) ? $offers->find((int) ($thanks['offer_id'] ?? 0)) : null;
if ($thanks_offer) {
    $thanks_offer['offer_data']['offer_json']['button_text'] = 'Buy now';
    $offers->update((int) $thanks_offer['id'], ['offer_data' => $thanks_offer['offer_data']]);
}

$run('create-shared-offer', [
    'audience' => 'group',
    'segment' => 'active',
    'products' => $pick([
        'WJ04' => ['title' => 'Ingrid Running Jacket', 'story' => 'A sleek, lightweight running jacket built for the elements — perfect for layering this winter.'],
        'WJ05' => ['title' => 'Riona Full Zip Jacket', 'story' => 'A versatile full-zip jacket that moves from morning runs to weekend errands with ease.'],
        'WJ01' => ['title' => 'Stellar Solar Jacket', 'story' => 'Crafted for performance and style, this jacket is your go-to for cold-weather adventures.'],
        'WJ03' => ['title' => 'Augusta Pullover Jacket', 'story' => 'A cosy pullover jacket with a clean finish — ideal as a gift or a treat for yourself.'],
        'WS01' => ['title' => 'Gwyn Endurance Tee', 'story' => 'A lightweight, breathable tee that keeps you comfortable from the gym to the street.'],
        'WS04' => ['title' => 'Layla Tee', 'story' => 'A soft, easy tee in an eco-friendly fabric that feels as good as it looks.'],
        'WS02' => ['title' => 'Gabrielle Micro Sleeve Top', 'story' => 'A micro-sleeve top with a modern silhouette — great for layering under your favourite jacket.'],
        'WH01' => ['title' => 'Mona Pullover Hoodie', 'story' => 'A cosy pullover hoodie that blends comfort and character — a Christmas essential.'],
    ]),
    'design_id' => $designs->builtinId('blush-portfolio'),
    'overheadline' => '❤️ Because we care ❤️',
    'headline' => 'Personal Gifts Just for You, {first_name}',
    'subheadline' => 'Enjoy {discount} off + {free_shipping} on your order — just for you, this Christmas.',
    'body' => "Dear {first_name}, The season of giving is here. We've wrapped up our favorite pieces just for you — cosy layers, sleek jackets and everyday essentials to keep you looking great all winter long. Treat yourself or gift someone special. Happy Christmas from all of us! 🎄\nThis offer expires at {expiry_date}",
    'coupon' => ['discount_type' => 'percent', 'amount' => 15, 'free_shipping' => true],
]);

echo "Offers: " . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}pofp_offers") . "\n";

@unlink($data_file);
