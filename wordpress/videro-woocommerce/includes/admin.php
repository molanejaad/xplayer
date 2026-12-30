<?php
defined('ABSPATH') || exit;

const VIDERO_MARKS = [
    'mobile' => ['شمارهٔ موبایل حساب خریدار', 'مثل 09123456789'],
    'name' => ['نام و شمارهٔ موبایل', 'مثل علی رضایی 09123456789'],
    'code' => ['کد خریدار', 'حرف دلخواه شما و شمارهٔ عضویت خریدار در سایت، مثل c0154'],
];

add_action('admin_menu', static function (): void {
    $page = add_submenu_page('woocommerce', 'ویدرو', 'ویدرو', 'manage_woocommerce', 'videro', 'videro_settings_page');
    add_action("load-$page", static function (): void { // the state shown here is the one of now
        if (videro_settings()['key'] !== '' && empty($_GET['done'])) videro_account(true); // phpcs:ignore WordPress.Security.NonceVerification
    });
}, 60);
add_filter('plugin_action_links_' . plugin_basename(VIDERO_FILE), static function ($links) {
    return array_merge(['<a href="' . esc_url(admin_url('admin.php?page=videro')) . '">تنظیمات</a>'], $links);
});

add_action('admin_post_videro_save', static function (): void {
    if (!current_user_can('manage_woocommerce')) wp_die('اجازهٔ این کار را ندارید.', '', 403);
    check_admin_referer('videro_save');
    $settings = videro_settings();
    $key = trim((string) wp_unslash($_POST['key'] ?? ''));
    if ($key !== '' && !preg_match('/^xpa_[a-f0-9]{64}$/', $key)) videro_back('bad_key');
    if ($key !== '' && $key !== $settings['key']) {
        $settings['key'] = $key;
        delete_option('videro_courses');
        delete_option('videro_account');
    }
    $settings['mark'] = isset(VIDERO_MARKS[$_POST['mark'] ?? '']) ? sanitize_key($_POST['mark']) : 'mobile';
    $settings['prefix'] = mb_substr(sanitize_text_field(wp_unslash($_POST['prefix'] ?? '')), 0, 20);
    $settings['cancel'] = !empty($_POST['cancel']);
    update_option('videro_settings', $settings, false);
    if ($settings['key'] === '') videro_back('no_key');
    if (empty(videro_account(true)['ok'])) videro_back('failed');
    videro_courses(true);
    foreach (videro_waiting() as $order) { // what stopped them may just have been put right
        as_unschedule_all_actions('videro_retry', [$order], 'videro');
        videro_later('videro_retry', $order, 0);
    }
    videro_back('saved');
});

function videro_back(string $result): void
{
    wp_safe_redirect(admin_url('admin.php?page=videro&done=' . $result));
    exit;
}

function videro_settings_page(): void
{
    $settings = videro_settings();
    $account = videro_account();
    $done = sanitize_key($_GET['done'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification
    $courses = videro_courses();
    $connected = $settings['key'] !== '' && isset($account['name']);
    $messages = [
        'saved' => ['success', 'ذخیره شد و اتصال به ویدرو برقرار است.'],
        'no_key' => ['warning', 'ذخیره شد. برای وصل شدن، کلید اتصال را هم وارد کنید.'],
        'bad_key' => ['error', 'این کلید درست نیست. کلید اتصال با xpa_ شروع می‌شود؛ آن را کامل از پنل ویدرو کپی کنید.'],
        'failed' => ['error', 'ذخیره شد، ولی اتصال به ویدرو برقرار نشد. ' . ($account['problem'] ?? 'چند دقیقه بعد دوباره امتحان کنید.')],
    ];
    ?>
    <div class="wrap videro-page"><h1>ویدرو</h1>
        <?php if (isset($messages[$done])): ?><div class="notice notice-<?php echo esc_attr($messages[$done][0]); ?>"><p><?php echo esc_html($messages[$done][1]); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="videro_save"><?php wp_nonce_field('videro_save'); ?>
            <table class="form-table" role="presentation">
                <tr><th>وضعیت اتصال</th><td><?php if ($connected): ?><b class="videro-ok">وصل است</b> به حساب «<?php echo esc_html($account['name']); ?>» با <?php echo esc_html(number_format_i18n(count($courses))); ?> دوره<?php else: ?>هنوز وصل نیست<?php endif; ?></td></tr>
                <tr><th><label for="videro-key">کلید اتصال</label></th><td>
                    <input id="videro-key" name="key" type="password" class="regular-text" dir="ltr" autocomplete="off" spellcheck="false" placeholder="<?php echo $settings['key'] !== '' ? esc_attr(substr($settings['key'], 0, 10) . '…') : 'xpa_…'; ?>">
                    <p class="description"><?php echo $settings['key'] !== '' ? 'کلید ذخیره شده است. فقط اگر عوضش کرده‌اید، کلید تازه را بنویسید.' : 'در پنل ویدرو، «اتصال به فروشگاه» را باز کنید، کلید بسازید و اینجا بگذارید.'; ?></p></td></tr>
                <tr><th>واترمارک خریدار</th><td><fieldset>
                    <?php foreach (VIDERO_MARKS as $mark => $text): ?><p><label><input type="radio" name="mark" value="<?php echo esc_attr($mark); ?>"<?php checked($settings['mark'], $mark); ?>> <?php echo esc_html($text[0]); ?></label> <span class="description"><?php echo esc_html($text[1]); ?></span></p><?php endforeach; ?>
                    <p><label>حرف اول کد <input name="prefix" class="small-text" dir="ltr" maxlength="20" value="<?php echo esc_attr($settings['prefix']); ?>"></label></p>
                    <p class="description">واترمارک هر لایسنس مخصوص خودش است. اگر کسی دوباره بخرد، ویدرو کنار آن علامت می‌گذارد؛ مثل <bdi dir="ltr">09123456789#2</bdi>.</p></fieldset></td></tr>
                <tr><th>لغو سفارش</th><td><label><input type="checkbox" name="cancel" value="1"<?php checked($settings['cancel']); ?>> با لغو سفارش یا پس دادن پول، لایسنس آن سفارش غیرفعال شود</label></td></tr>
            </table>
            <?php submit_button('ذخیره و تست اتصال'); ?>
        </form>
        <h2>قدم بعدی</h2>
        <p>محصول را باز کنید و در «اطلاعات محصول ← همگانی»، دورهٔ ویدرو را تیک بزنید. از آن به بعد، هر خرید خودکار کلید می‌گیرد. <a href="<?php echo esc_url(admin_url('edit.php?post_type=product')); ?>">رفتن به محصولات</a></p>
    </div>
    <?php
}

// What needs the manager's attention, on the pages where they will see it.
add_action('admin_notices', static function (): void {
    $screen = get_current_screen();
    if (!current_user_can('manage_woocommerce') || !$screen || !preg_match('/dashboard|shop_order|wc-orders|videro|product/', $screen->id)) return;
    $account = videro_account();
    $waiting = videro_waiting();
    $panel = isset($account['panel_url']) ? ' <a href="' . esc_url($account['panel_url']) . '" target="_blank" rel="noopener">باز کردن پنل ویدرو</a>' : '';
    if ($waiting) {
        $links = array_map(static function (int $id): string {
            $order = wc_get_order($id);
            return $order ? '<a href="' . esc_url($order->get_edit_order_url()) . '">' . esc_html($order->get_order_number()) . '</a>' : '';
        }, array_slice($waiting, 0, 10));
        $order = wc_get_order(end($waiting));
        echo '<div class="notice notice-error"><p><b>ویدرو:</b> ' . esc_html(number_format_i18n(count($waiting))) . ' سفارش پرداخت شده و منتظر کلید است: ' . wp_kses_post(implode('، ', array_filter($links))) . '. ' .
            esc_html($order ? $order->get_meta('_videro_error') : '') . $panel . '</p></div>';
    } elseif (!empty($account['problem']) && videro_settings()['key'] !== '') {
        echo '<div class="notice notice-error"><p><b>ویدرو:</b> ' . esc_html($account['problem']) . ' تا آن موقع خریدارها کلید نمی‌گیرند.' . $panel . '</p></div>';
    } elseif (!empty($account['warning'])) {
        echo '<div class="notice notice-warning"><p><b>ویدرو:</b> ' . esc_html($account['warning']) . $panel . '</p></div>';
    }
});

// The license on the order's own page.
add_action('add_meta_boxes', static function (): void {
    foreach (['shop_order', function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order'] as $screen) {
        add_meta_box('videro', 'ویدرو', 'videro_order_box', $screen, 'side', 'high');
    }
});

function videro_order_box($post): void
{
    $order = $post instanceof WC_Order ? $post : wc_get_order($post->ID);
    if (!$order instanceof WC_Order) return;
    $key = (string) $order->get_meta('_videro_key');
    if ($key !== '') {
        echo '<p>' . ($order->get_meta('_videro_off') === '1' ? '<b class="videro-off">لایسنس غیرفعال است</b>' : '<b class="videro-ok">لایسنس ساخته شده</b>') . '</p><p><code dir="ltr" class="videro-code">' . esc_html($key) .
            '</code></p><p>واترمارک: <bdi>' . esc_html($order->get_meta('_videro_mark')) . '</bdi></p>';
        return;
    }
    if (!videro_order_courses($order)) {
        echo '<p>محصول این سفارش به دورهٔ ویدرو وصل نیست.</p>';
        return;
    }
    $error = (string) $order->get_meta('_videro_error');
    echo '<p>' . ($error !== '' ? '<b class="videro-off">هنوز ساخته نشده:</b> ' . esc_html($error) : 'برای این سفارش هنوز لایسنس ساخته نشده است.') . '</p>';
    if (!videro_order_ready($order)) {
        echo '<p class="description">وقتی وضعیت سفارش «در حال انجام» یا «تکمیل‌شده» شود، خودکار ساخته می‌شود.</p>';
        return;
    }
    echo '<p><a class="button button-primary" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=videro_issue&order=' . $order->get_id()), 'videro_issue_' . $order->get_id())) . '">ساخت لایسنس</a></p>';
}

add_action('admin_post_videro_issue', static function (): void {
    $id = absint($_GET['order'] ?? 0);
    check_admin_referer('videro_issue_' . $id);
    if (!current_user_can('edit_shop_orders')) wp_die('اجازهٔ این کار را ندارید.', '', 403);
    $order = wc_get_order($id);
    if (!$order instanceof WC_Order || !videro_order_ready($order)) wp_die('این سفارش هنوز پرداخت نشده است.');
    videro_issue($id);
    wp_safe_redirect($order->get_edit_order_url());
    exit;
});

add_action('admin_enqueue_scripts', static function (): void {
    wp_register_style('videro-admin', false, [], VIDERO_VERSION);
    wp_add_inline_style('videro-admin', '.videro-ok{color:#137333}.videro-off{color:#b3261e}.videro-code{display:block;overflow-wrap:anywhere;user-select:all}.videro-courses{display:grid;gap:6px;max-height:220px;overflow:auto}' .
        '.woocommerce_options_panel .videro-courses label,.videro-courses label{float:none;width:auto;margin:0;padding:0}.videro-courses input[type=checkbox]{float:none;margin:0 0 0 6px;width:auto}.videro-hint{display:block!important;clear:both;margin:8px 0 0!important}');
    wp_enqueue_style('videro-admin');
});
