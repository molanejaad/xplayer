<?php
defined('ABSPATH') || exit;

// Every paid order with a course gets one new license, and only one: Videro knows the order by its number, so a request that is
// sent again gets the same key back. The order keeps the key in its own data:
//   _videro_license, _videro_key, _videro_mark   the license
//   _videro_courses_bought                       names of its courses, for the buyer
//   _videro_request                              what was sent, repeated word for word until an answer comes
//   _videro_error, _videro_tries                 why there is no key yet

/** The Videro courses of what was bought: id => name. */
function videro_order_courses(WC_Order $order): array
{
    $titles = videro_courses();
    $courses = [];
    foreach ($order->get_items() as $item) {
        if (!$item instanceof WC_Order_Item_Product) continue;
        foreach (videro_product_courses((int) $item->get_product_id(), (int) $item->get_variation_id()) as $course) $courses[$course] = $titles[$course] ?? $item->get_name();
    }
    return $courses;
}

function videro_mobile(string $text): string
{
    $text = strtr($text, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    $text = (string) preg_replace('/[\s\-().]+/', '', $text);
    return preg_match('/^(?:(?:\+|00)?98|0)?(9\d{9})$/', $text, $match) ? '0' . $match[1] : '';
}

/** The number of the buyer's account in this shop: what they log in with comes first, then the number of their account, then of the order. */
function videro_buyer_mobile(WC_Order $order): string
{
    $user = $order->get_user();
    $numbers = $user ? [$user->user_login, get_user_meta($user->ID, 'digits_phone', true), get_user_meta($user->ID, 'billing_phone', true)] : [];
    foreach (array_merge($numbers, [$order->get_billing_phone()]) as $number) {
        if (is_string($number) && ($mobile = videro_mobile($number)) !== '') return $mobile;
    }
    return '';
}

function videro_buyer_name(WC_Order $order): string
{
    $user = $order->get_user();
    $name = trim($order->get_formatted_billing_full_name());
    if ($name === '' && $user) $name = trim($user->display_name);
    return mb_substr($name !== '' ? $name : 'خریدار سفارش ' . $order->get_order_number(), 0, 180);
}

/** The text shown over the videos. It only has to point to the buyer; Videro adds a sign to one that is already in use. */
function videro_watermark(WC_Order $order): string
{
    $settings = videro_settings();
    $mobile = videro_buyer_mobile($order);
    if ($settings['mark'] === 'code') {
        $buyer = $order->get_customer_id();
        $mark = $settings['prefix'] . ($buyer ? str_pad((string) $buyer, 4, '0', STR_PAD_LEFT) : 's' . $order->get_id()); // s: bought without an account
    } elseif ($settings['mark'] === 'name' || $mobile === '') {
        $mark = videro_buyer_name($order) . ' ' . ($mobile !== '' ? $mobile : $order->get_order_number());
    } else {
        $mark = $mobile;
    }
    return mb_substr((string) apply_filters('videro_watermark', $mark, $order), 0, 180);
}

/** Paid, or handed over: an order paid at the door counts only once it is completed. */
function videro_order_ready(WC_Order $order): bool
{
    return $order->has_status('completed') || ($order->has_status('processing') && $order->get_payment_method() !== 'cod');
}

/** Makes the license of an order that has none. Returns '' or what went wrong. */
function videro_issue(int $id): string
{
    $order = wc_get_order($id);
    if (!$order instanceof WC_Order || $order->get_meta('_videro_license') !== '') return '';
    $courses = videro_order_courses($order);
    if (!$courses) return 'هیچ محصولی از این سفارش به دورهٔ ویدرو وصل نیست.';
    $request = $order->get_meta('_videro_request');
    if (!is_array($request) || !$request) {
        $request = [
            'order_id' => 'wc-' . substr(md5((string) wp_parse_url(home_url(), PHP_URL_HOST)), 0, 8) . '-' . $id,
            'label' => videro_buyer_name($order),
            'watermark' => videro_watermark($order),
            'courses' => array_map(static function (int $course): array { return ['id' => $course]; }, array_keys($courses)),
        ];
        $order->update_meta_data('_videro_request', $request);
        $order->save_meta_data();
    }
    $result = videro_request('POST', 'resource=licenses', $request);
    $late = $order->get_meta('_videro_error') !== '';
    if ($result['message'] === '' && !empty($result['body']['key'])) {
        $order->update_meta_data('_videro_license', $result['body']['id']);
        $order->update_meta_data('_videro_key', $result['body']['key']);
        $order->update_meta_data('_videro_mark', (string) ($result['body']['watermark'] ?? $request['watermark']));
        $order->update_meta_data('_videro_courses_bought', array_values($courses));
        foreach (['_videro_request', '_videro_error', '_videro_tries'] as $name) $order->delete_meta_data($name);
        $order->save_meta_data();
        videro_waiting($id, false);
        if (!empty(videro_account()['problem'])) videro_later('videro_check', 0, 0); // it is over: the warning has to go
        $order->add_order_note('لایسنس ویدرو ساخته شد.');
        if ($late) { // the emails of the order went out without the key
            $order->add_order_note("کلید دورهٔ شما آماده شد:\n" . $result['body']['key'] . "\n\nآن را در پلیر ویدرو وارد کنید: " . (videro_account()['links']['web'] ?? 'https://app.videro.ir/'), 1);
        }
        return '';
    }
    $message = $result['message'] !== '' ? $result['message'] : 'ویدرو کلید این لایسنس را برنگرداند.';
    $tries = (int) $order->get_meta('_videro_tries') + 1;
    // Refused: nothing was made, so the next try may be put together anew. Without an answer the same request has to go again.
    if ($result['status'] >= 400 && $result['status'] < 500) $order->delete_meta_data('_videro_request');
    $order->update_meta_data('_videro_error', $message);
    $order->update_meta_data('_videro_tries', $tries);
    $order->save_meta_data();
    if (!$late) $order->add_order_note('لایسنس ویدرو هنوز ساخته نشده است: ' . $message);
    videro_waiting($id, true);
    if (!in_array($result['status'], [409, 422], true) && $tries < 400) { // about two weeks
        videro_later('videro_retry', $id, [60, 300, 900][$tries - 1] ?? 3600);
    }
    return $message;
}

function videro_later(string $hook, int $order, int $seconds): void
{
    // Only one that still waits counts: a try that plans the next one is itself running at this moment.
    $planned = as_get_scheduled_actions(['hook' => $hook, 'args' => [$order], 'group' => 'videro', 'status' => ActionScheduler_Store::STATUS_PENDING], 'ids');
    if (!$planned) as_schedule_single_action(time() + $seconds, $hook, [$order], 'videro');
}

/** Orders that wait for a key. The shop's manager gets one email when the first one starts to wait. */
function videro_waiting(?int $order = null, bool $waits = true): array
{
    $list = array_map('intval', (array) get_option('videro_waiting', []));
    if ($order === null) return $list;
    $new = array_values(array_diff($list, [$order]));
    if ($waits) $new[] = $order;
    if ($new !== $list) update_option('videro_waiting', $new, false);
    if ($waits && !$list) {
        wp_mail(get_option('admin_email'), 'یک خریدار منتظر کلید دوره است', "سفارش شمارهٔ $order پرداخت شده، ولی لایسنس ویدرو هنوز ساخته نشده است.\n\n" .
            wc_get_order($order)->get_meta('_videro_error') . "\n\nبعد از رفع مشکل، کلید خودکار ساخته و برای خریدار ایمیل می‌شود.\n" . admin_url('admin.php?page=videro'));
    }
    return $new;
}

/** Turns the license off when its order is cancelled or refunded, and on again when the order comes back. */
function videro_switch(int $id): void
{
    $order = wc_get_order($id);
    if (!$order instanceof WC_Order || $order->get_meta('_videro_license') === '') return;
    $off = $order->has_status(['cancelled', 'refunded']);
    if ($off === ($order->get_meta('_videro_off') === '1') || ($off && !videro_settings()['cancel'])) return;
    if (!$off && !videro_order_ready($order)) return;
    $result = videro_request('POST', 'resource=licenses&id=' . rawurlencode($order->get_meta('_videro_license')), ['enabled' => !$off]);
    if ($result['message'] !== '' && $result['status'] !== 404) {
        videro_later('videro_switch', $id, 900);
        return;
    }
    $order->update_meta_data('_videro_off', $off ? '1' : '');
    $order->save_meta_data();
    $order->add_order_note($off ? 'لایسنس ویدرو غیرفعال شد.' : 'لایسنس ویدرو دوباره فعال شد.');
}

// These run before the emails of the same step, so the key is already in them.
foreach (['processing', 'completed'] as $status) {
    add_action("woocommerce_order_status_$status", static function ($id): void {
        $order = wc_get_order($id);
        if (!$order instanceof WC_Order || !videro_order_ready($order)) return;
        if ($order->get_meta('_videro_license') !== '') videro_switch((int) $id);
        elseif (videro_order_courses($order)) videro_issue((int) $id);
    }, 5);
}
foreach (['cancelled', 'refunded'] as $status) {
    add_action("woocommerce_order_status_$status", static function ($id): void {
        videro_waiting((int) $id, false);
        videro_switch((int) $id);
    });
}
add_action('videro_switch', 'videro_switch');
add_action('videro_retry', static function ($id): void {
    $order = wc_get_order($id);
    if ($order instanceof WC_Order && videro_order_ready($order)) videro_issue((int) $id);
    else videro_waiting((int) $id, false);
});
add_action('videro_check', static function (): void { videro_account(true); });
add_action('init', static function (): void {
    if (is_admin() && videro_settings()['key'] !== '' && !as_has_scheduled_action('videro_check', [], 'videro')) {
        as_schedule_recurring_action(time() + 60, HOUR_IN_SECONDS, 'videro_check', [], 'videro');
    }
}, 20);
