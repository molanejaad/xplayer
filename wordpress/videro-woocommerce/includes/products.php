<?php
defined('ABSPATH') || exit;

/** Videro course ids a product sells. A variation without its own takes those of its product. */
function videro_product_courses(int $product, int $variation = 0): array
{
    $courses = $variation ? get_post_meta($variation, '_videro_courses', true) : [];
    if (!$courses) $courses = get_post_meta($product, '_videro_courses', true);
    return array_values(array_unique(array_filter(array_map('intval', (array) $courses))));
}

function videro_course_boxes(string $name, array $chosen): void
{
    $courses = videro_courses();
    if (videro_settings()['key'] === '') {
        echo '<span class="description">اول <a href="' . esc_url(admin_url('admin.php?page=videro')) . '">کلید اتصال ویدرو</a> را وارد کنید.</span>';
        return;
    }
    foreach (array_diff($chosen, array_keys($courses)) as $gone) $courses[$gone] = "دورهٔ شمارهٔ $gone (در ویدرو پیدا نشد)";
    if (!$courses) {
        echo '<span class="description">هنوز دوره‌ای در ویدرو ندارید.</span>';
        return;
    }
    echo '<input type="hidden" name="' . esc_attr($name) . '_shown" value="1"><span class="videro-courses">';
    foreach ($courses as $id => $title) {
        echo '<label><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . (int) $id . '"' . checked(in_array($id, $chosen, true), true, false) . '> ' . esc_html($title) . '</label>';
    }
    echo '</span>';
}

function videro_save_courses(int $post, $chosen): void
{
    $chosen = array_values(array_unique(array_filter(array_map('absint', (array) $chosen))));
    if ($chosen) update_post_meta($post, '_videro_courses', $chosen);
    else delete_post_meta($post, '_videro_courses');
}

add_action('woocommerce_product_options_general_product_data', static function (): void {
    global $post;
    echo '<div class="options_group show_if_simple show_if_variable videro-field"><p class="form-field"><label>دورهٔ ویدرو</label>';
    videro_course_boxes('videro_courses', videro_product_courses((int) $post->ID));
    echo '<span class="description videro-hint">بعد از خرید این محصول، کلید همین دوره‌ها برای خریدار ساخته می‌شود. تیک «مجازی» را هم بزنید تا آدرس پستی نخواهد.</span></p></div>';
});
add_action('woocommerce_process_product_meta', static function ($id): void { // WooCommerce has checked the nonce and the permission
    if (isset($_POST['videro_courses_shown'])) videro_save_courses((int) $id, wp_unslash($_POST['videro_courses'] ?? [])); // phpcs:ignore WordPress.Security.NonceVerification
});
add_action('woocommerce_product_after_variable_attributes', static function ($loop, $data, $variation): void {
    echo '<div class="form-row form-row-full videro-field"><label>دورهٔ ویدرو <small>(اگر خالی بماند، دوره‌های خود محصول)</small></label>';
    videro_course_boxes('videro_variation_' . (int) $variation->ID, array_map('intval', (array) (get_post_meta($variation->ID, '_videro_courses', true) ?: [])));
    echo '</div>';
}, 10, 3);
add_action('woocommerce_save_product_variation', static function ($id): void {
    $name = 'videro_variation_' . (int) $id;
    if (isset($_POST[$name . '_shown'])) videro_save_courses((int) $id, wp_unslash($_POST[$name] ?? [])); // phpcs:ignore WordPress.Security.NonceVerification
});

// One order makes one license, so a course can't be put in the cart twice.
add_filter('woocommerce_is_sold_individually', static function ($alone, $product) {
    return $alone || ($product instanceof WC_Product && videro_product_courses($product->get_parent_id() ?: $product->get_id(), $product->get_parent_id() ? $product->get_id() : 0));
}, 10, 2);
