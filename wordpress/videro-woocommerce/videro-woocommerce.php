<?php
/**
 * Plugin Name: ویدرو برای ووکامرس
 * Plugin URI: https://videro.ir
 * Description: بعد از خرید دوره در فروشگاه شما، کلید ویدرو خودکار ساخته و به خریدار نشان داده می‌شود.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * Author: ویدرو
 * Author URI: https://videro.ir
 * Update URI: https://videro.ir/wordpress
 * License: GPLv2 or later
 */

defined('ABSPATH') || exit;

const VIDERO_VERSION = '1.0.0';
const VIDERO_FILE = __FILE__;
defined('VIDERO_API') || define('VIDERO_API', 'https://videro.ir/api.php');
defined('VIDERO_UPDATE') || define('VIDERO_UPDATE', 'https://videro.ir/assets/videro-wordpress.json');

add_action('before_woocommerce_init', static function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-error"><p>افزونهٔ ویدرو به ووکامرس نیاز دارد. اول ووکامرس را نصب و فعال کنید.</p></div>';
        });
        return;
    }
    foreach (['api', 'orders', 'products', 'buyer', 'admin'] as $part) require_once __DIR__ . "/includes/$part.php";
});

register_activation_hook(__FILE__, static function () {
    update_option('videro_flush', 1, false); // «دوره‌های من» gets its address on the next page load
});

register_deactivation_hook(__FILE__, static function () {
    if (function_exists('as_unschedule_all_actions')) {
        foreach (['videro_check', 'videro_retry', 'videro_switch'] as $hook) as_unschedule_all_actions($hook);
    }
    flush_rewrite_rules();
});

// New versions come from videro.ir and show up on the usual updates page.
add_filter('update_plugins_videro.ir', static function ($update, $plugin) {
    $answer = wp_remote_get(VIDERO_UPDATE, ['timeout' => 8]);
    $release = is_wp_error($answer) ? null : json_decode(wp_remote_retrieve_body($answer), true);
    if (!is_array($release) || empty($release['version']) || empty($release['package']) || strpos($release['package'], 'https://videro.ir/') !== 0) return $update;
    return ['slug' => 'videro-woocommerce', 'version' => $release['version'], 'url' => 'https://videro.ir', 'package' => $release['package'],
        'requires_php' => $plugin['RequiresPHP']];
}, 10, 2);
