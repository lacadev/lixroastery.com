<?php
/**
 * Order tracking form (override child theme Lix Roastery).
 *
 * Giữ nguyên tên field (`orderid`, `order_email`), submit `track`, nonce
 * (`woocommerce-order_tracking` / `woocommerce-order-tracking-nonce`) và các hook
 * của WooCommerce để `WC_Shortcode_Order_Tracking::output()` xử lý bình thường.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 7.0.1
 */

defined('ABSPATH') || exit;

global $post;

$form_action = ($post instanceof WP_Post) ? get_permalink($post->ID) : '';
if (!is_string($form_action)) {
    $form_action = '';
}

// Prefill mã đơn từ POST (khi tra lỗi) hoặc query ?lix_order= (chỉ số nguyên); KHÔNG đọc email từ URL.
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- Chỉ điền sẵn lại giá trị ô nhập cho người dùng.
$order_id_value = '';
if (isset($_POST['orderid'])) {
    $order_id_value = sanitize_text_field(wp_unslash((string) $_POST['orderid']));
} elseif (isset($_GET['lix_order'])) {
    $prefill_id = absint(wp_unslash((string) $_GET['lix_order']));
    if ($prefill_id > 0) {
        $order_id_value = (string) $prefill_id;
    }
}

$order_email_value = isset($_POST['order_email'])
    ? sanitize_email(wp_unslash((string) $_POST['order_email']))
    : '';
// phpcs:enable

$orders_url = (is_user_logged_in() && function_exists('wc_get_account_endpoint_url'))
    ? wc_get_account_endpoint_url('orders')
    : '';
?>

<section class="lix-track-form" aria-labelledby="lix-track-form-heading">
    <div class="lix-track-form__card">
        <header class="lix-track-form__header">
            <h1 id="lix-track-form-heading" class="lix-track-form__title lix-shop-heading">
                <?php esc_html_e('Tra cứu đơn hàng', 'laca'); ?>
            </h1>
            <p class="lix-track-form__intro">
                <?php esc_html_e('Nhập mã đơn hàng và email thanh toán để xem tình trạng và hành trình đơn.', 'laca'); ?>
            </p>
        </header>

        <?php if (function_exists('wc_notice_count') && wc_notice_count() > 0) : ?>
            <div class="lix-track-form__notices" role="alert" aria-live="polite">
                <?php wc_print_notices(); ?>
            </div>
        <?php endif; ?>

        <form action="<?php echo esc_url($form_action); ?>" method="post" class="woocommerce-form woocommerce-form-track-order track_order lix-track-form__form">
            <?php
            /**
             * Action hook fired at the beginning of the form-tracking form.
             *
             * @since 6.5.0
             */
            do_action('woocommerce_order_tracking_form_start');
            ?>

            <div class="lix-track-form__fields">
                <p class="form-row lix-field lix-field--float lix-track-form__field<?php echo $order_id_value !== '' ? ' has-value' : ''; ?>">
                    <label class="lix-track-form__label" for="orderid">
                        <?php esc_html_e('Mã đơn hàng', 'laca'); ?>
                    </label>
                    <input
                        class="input-text lix-track-form__input"
                        type="text"
                        name="orderid"
                        id="orderid"
                        inputmode="numeric"
                        value="<?php echo esc_attr($order_id_value); ?>"
                        placeholder=" "
                        required
                    />
                </p>

                <p class="form-row lix-field lix-field--float lix-track-form__field<?php echo $order_email_value !== '' ? ' has-value' : ''; ?>">
                    <label class="lix-track-form__label" for="order_email">
                        <?php esc_html_e('Email thanh toán', 'laca'); ?>
                    </label>
                    <input
                        class="input-text lix-track-form__input"
                        type="email"
                        name="order_email"
                        id="order_email"
                        autocomplete="email"
                        value="<?php echo esc_attr($order_email_value); ?>"
                        placeholder=" "
                        required
                    />
                </p>
            </div>

            <?php
            /**
             * Action hook fired in the middle of the form-tracking form (before the submit button).
             *
             * @since 6.5.0
             */
            do_action('woocommerce_order_tracking_form');
            ?>

            <p class="form-row lix-track-form__submit-row">
                <button
                    type="submit"
                    class="button lix-btn lix-btn--primary lix-track-form__submit<?php echo esc_attr(wc_wp_theme_get_element_class_name('button') ? ' ' . wc_wp_theme_get_element_class_name('button') : ''); ?>"
                    name="track"
                    value="<?php esc_attr_e('Tra cứu', 'laca'); ?>"
                >
                    <?php esc_html_e('Tra cứu', 'laca'); ?>
                </button>
            </p>

            <?php wp_nonce_field('woocommerce-order_tracking', 'woocommerce-order-tracking-nonce'); ?>

            <?php
            /**
             * Action hook fired at the end of the form-tracking form (after the submit button).
             *
             * @since 6.5.0
             */
            do_action('woocommerce_order_tracking_form_end');
            ?>
        </form>

        <footer class="lix-track-form__footer">
            <p class="lix-track-form__hint">
                <?php esc_html_e('Mã đơn có trong email xác nhận đơn hàng.', 'laca'); ?>
            </p>
            <?php if ($orders_url !== '') : ?>
                <p class="lix-track-form__account">
                    <a class="lix-track-form__account-link" href="<?php echo esc_url($orders_url); ?>">
                        <?php esc_html_e('Xem tất cả đơn của bạn', 'laca'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </footer>
    </div>
</section>
