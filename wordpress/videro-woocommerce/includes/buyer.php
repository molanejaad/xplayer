<?php
defined('ABSPATH') || exit;

const VIDERO_WAIT = 'پرداخت شما ثبت شد و کلید دوره در حال آماده شدن است. به‌محض آماده شدن، برایتان ایمیل می‌شود و در همین سفارش هم دیده می‌شود.';

/** What the buyer may see of an order's license: null when it has none to show, an empty key while it is on its way. */
function videro_view(int $id): ?array
{
    $order = wc_get_order($id); // read again: the license may have been made after the caller loaded the order
    if (!$order instanceof WC_Order || !videro_order_ready($order)) return null;
    $key = (string) $order->get_meta('_videro_key');
    if ($key === '' && $order->get_meta('_videro_error') === '') return null;
    $links = videro_account()['links'] ?? [];
    return ['key' => $key, 'courses' => (array) ($order->get_meta('_videro_courses_bought') ?: videro_order_courses($order)),
        'web' => $links['web'] ?? 'https://app.videro.ir/', 'apps' => $links['apps'] ?? 'https://videro.ir/?page=home#downloads'];
}

function videro_box(int $order): void
{
    $view = videro_view($order);
    if (!$view) return;
    echo '<section class="videro-box"><h2>دسترسی به دوره</h2><p class="videro-names">' . esc_html(implode('، ', $view['courses'])) . '</p>';
    if ($view['key'] === '') {
        echo '<p>' . esc_html(VIDERO_WAIT) . '</p></section>';
        return;
    }
    echo '<p>این کلید را یک بار در پلیر ویدرو وارد کنید:</p><div class="videro-key"><code dir="ltr">' . esc_html($view['key']) . '</code>' .
        '<button type="button" class="videro-act" data-videro-copy="' . esc_attr($view['key']) . '">کپی</button></div>' .
        '<p class="videro-links"><a class="videro-act" target="_blank" rel="noopener" href="' . esc_url($view['web']) . '">تماشا در مرورگر</a> ' .
        '<a class="videro-act" target="_blank" rel="noopener" href="' . esc_url($view['apps']) . '">دانلود اپ ویندوز و اندروید</a></p></section>';
    if (!wp_script_is('videro', 'done')) videro_assets();
}

function videro_assets(): void
{
    wp_register_style('videro', false, [], VIDERO_VERSION);
    wp_add_inline_style('videro', '.videro-box{margin:0 0 2em;padding:1.25em;border:1px solid rgba(128,128,128,.35);border-radius:12px}.videro-box h2{margin:0 0 .4em;font-size:1.25em}' .
        '.videro-box p{margin:0 0 .8em}.videro-names{font-weight:700}.videro-key{display:flex;flex-wrap:wrap;gap:.6em;align-items:center;margin:0 0 1em}' .
        '.videro-key code{flex:1 1 16em;min-width:0;padding:.7em .9em;border-radius:8px;background:rgba(128,128,128,.12);color:inherit;overflow-wrap:anywhere;text-align:left;user-select:all}.videro-links{display:flex;flex-wrap:wrap;gap:.6em}' .
        '.videro-box .videro-act{display:inline-block;padding:.55em 1.1em;border:1px solid currentColor;border-radius:8px;background:none;color:inherit;font:inherit;font-size:.95em;line-height:1.6;text-decoration:none;cursor:pointer}.videro-box p:last-child{margin-bottom:0}');
    wp_enqueue_style('videro');
    wp_register_script('videro', false, [], VIDERO_VERSION, true);
    wp_add_inline_script('videro', <<<'JS'
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-videro-copy]');
    if (!button) return;
    var key = button.getAttribute('data-videro-copy');
    var done = function () { button.textContent = 'کپی شد'; setTimeout(function () { button.textContent = 'کپی'; }, 2000); };
    var select = function () { // no clipboard on plain http
        var field = document.createElement('textarea');
        field.value = key; field.style.position = 'fixed'; field.style.opacity = '0';
        document.body.appendChild(field); field.select();
        if (document.execCommand('copy')) done();
        field.remove();
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(key).then(done, select); else select();
});
JS);
    wp_enqueue_script('videro');
}

// The page after the payment and the page of one order.
add_action('woocommerce_order_details_before_order_table', static function ($order): void {
    if ($order instanceof WC_Order) videro_box($order->get_id());
});

add_action('woocommerce_email_before_order_table', static function ($order, $to_admin = false, $plain = false): void {
    $view = $order instanceof WC_Order && !$to_admin ? videro_view($order->get_id()) : null;
    if (!$view) return;
    if ($plain) {
        echo "\n" . implode('، ', $view['courses']) . "\n" . ($view['key'] === '' ? VIDERO_WAIT : "کلید دوره:\n{$view['key']}\n\nتماشا در مرورگر: {$view['web']}\nدانلود اپ: {$view['apps']}") . "\n\n";
        return;
    }
    echo '<div style="margin:0 0 24px;padding:16px;border:1px solid #d9dce5;border-radius:8px"><p style="margin:0 0 8px"><strong>' . esc_html(implode('، ', $view['courses'])) . '</strong></p>';
    if ($view['key'] === '') echo '<p style="margin:0">' . esc_html(VIDERO_WAIT) . '</p>';
    else echo '<p style="margin:0 0 8px">این کلید را یک بار در پلیر ویدرو وارد کنید:</p><p dir="ltr" style="margin:0 0 12px;padding:10px;background:#f4f5f9;font-family:monospace;word-break:break-all;text-align:left">' .
        esc_html($view['key']) . '</p><p style="margin:0"><a href="' . esc_url($view['web']) . '">تماشا در مرورگر</a> · <a href="' . esc_url($view['apps']) . '">دانلود اپ ویندوز و اندروید</a></p>';
    echo '</div>';
}, 5, 3);

// «دوره‌های من» in the buyer's account.
add_filter('woocommerce_get_query_vars', static function ($vars) {
    return $vars + ['videro' => 'videro'];
});
add_action('init', static function (): void {
    if (get_option('videro_flush')) {
        delete_option('videro_flush');
        flush_rewrite_rules();
    }
}, 99);
add_filter('woocommerce_account_menu_items', static function ($items) {
    $place = array_search('orders', array_keys($items), true);
    $place = $place === false ? 1 : $place + 1;
    return array_slice($items, 0, $place, true) + ['videro' => 'دوره‌های من'] + array_slice($items, $place, null, true);
});
add_filter('woocommerce_endpoint_videro_title', static function () { return 'دوره‌های من'; });
add_action('woocommerce_account_videro_endpoint', static function (): void {
    $orders = wc_get_orders(['customer_id' => get_current_user_id(), 'status' => ['processing', 'completed'], 'limit' => 100, 'return' => 'ids']);
    ob_start();
    foreach ($orders as $order) videro_box((int) $order);
    $boxes = ob_get_clean();
    echo $boxes !== '' ? $boxes : '<p>هنوز دوره‌ای نخریده‌اید.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in videro_box()
});
