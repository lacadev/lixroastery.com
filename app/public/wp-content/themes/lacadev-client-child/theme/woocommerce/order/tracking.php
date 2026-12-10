<?php
/**
 * Order tracking result (override child theme Lix Roastery).
 *
 * Giữ nguyên filter `woocommerce_order_tracking_status` và hook `woocommerce_view_order`
 * (render `LixBankTransfer`, `order/order-details.php`, `LixOrderTracking` và `order-details-customer.php`).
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

$dt_format = trim((string) get_option('date_format') . ' ' . (string) get_option('time_format'));
if ($dt_format === '') {
    $dt_format = 'd/m/Y H:i';
}

$collected = [
    'main'  => [],
    'aside' => [],
];

if (function_exists('lix_order_layout_begin')) {
    lix_order_layout_begin();
    try {
        ob_start();
        do_action('woocommerce_view_order', $order->get_id());
        lix_order_layout_push_main('payment', (string) ob_get_clean());

        if (!empty($notes)) {
            ob_start();
            ?>
            <section class="lix-track__notes" aria-labelledby="lix-track-notes-heading">
                <h2 id="lix-track-notes-heading" class="lix-shop-heading lix-track__notes-title">
                    <?php esc_html_e('Cập nhật đơn hàng', 'laca'); ?>
                </h2>
                <ol class="commentlist notes lix-timeline lix-track__notes-list">
                    <?php foreach ($notes as $note_idx => $note) : ?>
                        <?php
                        $note_ts = strtotime((string) $note->comment_date);
                        $note_cls = 'comment note lix-timeline__item lix-track__note' . ($note_idx === 0 ? ' lix-timeline__item--latest' : '');
                        ?>
                        <li class="<?php echo esc_attr($note_cls); ?>">
                            <time class="meta lix-timeline__time lix-track__note-meta" datetime="<?php echo esc_attr($note_ts ? wp_date('c', $note_ts) : ''); ?>">
                                <?php echo esc_html($note_ts ? wp_date($dt_format, $note_ts) : (string) $note->comment_date); ?>
                            </time>
                            <div class="description lix-timeline__desc lix-track__note-body">
                                <?php echo wp_kses_post(wpautop(wptexturize((string) $note->comment_content))); ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>
            <?php
            lix_order_layout_push_main('notes', (string) ob_get_clean());
        }
    } finally {
        $collected = lix_order_layout_end();
    }
}
?>

<section id="lix-track-result" class="lix-track lix-track-result" aria-labelledby="lix-track-result-heading">
    <div class="lix-track__inner">
        <header class="lix-track__header">
            <div class="lix-track__top">
                <h1 id="lix-track-result-heading" class="lix-track__title lix-track-result__title">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: %s: số đơn hàng */
                        __('Đơn hàng #%s', 'laca'),
                        $order->get_order_number()
                    ));
                    ?>
                </h1>

                <?php if ($back_url !== '') : ?>
                    <a class="lix-btn lix-btn--outline lix-track-result__back" href="<?php echo esc_url($back_url); ?>">
                        <?php esc_html_e('Tra cứu đơn khác', 'laca'); ?>
                    </a>
                <?php endif; ?>
            </div>

            <?php
            if (function_exists('lix_order_render_status_strip')) {
                lix_order_render_status_strip($order, ['include_tracking_filter' => true]);
            }
            ?>
        </header>

        <?php
        if (function_exists('lix_order_render_two_column_grid')) {
            lix_order_render_two_column_grid($collected);
        } else {
            do_action('woocommerce_view_order', $order->get_id());
        }
        ?>
    </div>
</section>
