<?php
/**
 * Order tracking result (override child theme Lix Roastery).
 *
 * Giữ nguyên filter `woocommerce_order_tracking_status` và hook `woocommerce_view_order`
 * (render `order/order-details.php` cùng khối "Theo dõi đơn hàng" Phase 5).
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 10.6.0
 */

defined('ABSPATH') || exit;

global $post;

$notes = $order->get_customer_order_notes();

// URL sạch để quay lại form tra cứu đơn khác (tuyệt đối không gắn email hay query nhạy cảm).
$back_url = '';
if ($post instanceof WP_Post) {
    $permalink = get_permalink($post->ID);
    if (is_string($permalink)) {
        $back_url = $permalink;
    }
}
if ($back_url === '' && class_exists('LixShopSettings')) {
    $back_url = LixShopSettings::trackingPageUrl();
}
?>

<section class="lix-track-result container-fluid" aria-labelledby="lix-track-result-heading">
    <div class="lix-track-result__inner">
        <div class="lix-track-result__top">
            <h2 id="lix-track-result-heading" class="lix-track-result__title">
                <?php
                echo esc_html(sprintf(
                    /* translators: %s: số đơn hàng */
                    __('Đơn hàng #%s', 'laca'),
                    $order->get_order_number()
                ));
                ?>
            </h2>
            <?php if ($back_url !== '') : ?>
                <a class="lix-track-result__back" href="<?php echo esc_url($back_url); ?>">
                    <?php esc_html_e('Tra cứu đơn khác', 'laca'); ?>
                </a>
            <?php endif; ?>
        </div>

        <p class="order-info lix-track-result__status">
            <?php
            echo wp_kses_post(
                /**
                 * Filter to modify order tracking status text.
                 *
                 * @param string $order_status The order status text.
                 *
                 * @since 10.1.0
                 */
                apply_filters(
                    'woocommerce_order_tracking_status',
                    sprintf(
                        /* translators: 1: số đơn hàng, 2: ngày đặt hàng, 3: trạng thái đơn hàng */
                        __('Đơn hàng #%1$s được đặt ngày %2$s, hiện đang ở trạng thái %3$s.', 'laca'),
                        '<mark class="order-number">' . esc_html($order->get_order_number()) . '</mark>',
                        '<mark class="order-date">' . esc_html(wc_format_datetime($order->get_date_created())) . '</mark>',
                        '<mark class="order-status">' . esc_html(wc_get_order_status_name($order->get_status())) . '</mark>'
                    ),
                    $order
                )
            );
            ?>
        </p>

        <?php if ($notes) : ?>
            <div class="lix-track-result__notes">
                <h3 class="lix-track-result__notes-title">
                    <?php esc_html_e('Cập nhật đơn hàng', 'laca'); ?>
                </h3>
                <ol class="commentlist notes lix-track-result__notes-list">
                    <?php foreach ($notes as $note) : ?>
                        <li class="comment note lix-track-result__note">
                            <div class="comment_container">
                                <div class="comment-text">
                                    <p class="meta lix-track-result__note-meta">
                                        <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime((string) $note->comment_date))); ?>
                                    </p>
                                    <div class="description lix-track-result__note-body">
                                        <?php echo wp_kses_post(wpautop(wptexturize((string) $note->comment_content))); ?>
                                    </div>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endif; ?>

        <div class="lix-track-result__details">
            <?php do_action('woocommerce_view_order', $order->get_id()); ?>
        </div>

        <?php if ($back_url !== '') : ?>
            <div class="lix-track-result__bottom">
                <a class="lix-track-result__back" href="<?php echo esc_url($back_url); ?>">
                    <?php esc_html_e('Tra cứu đơn khác', 'laca'); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>
