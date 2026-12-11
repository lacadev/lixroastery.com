<?php

/**
 * Hỗ trợ bố cục dùng chung cho trang Tra cứu đơn hàng, Đặt hàng thành công
 * và Chi tiết đơn (ORDER-TRACKING-DESIGN):
 * - Dải trạng thái đơn hàng (badge màu theo nhóm + ngày đặt + phương thức thanh toán).
 * - Bộ thu thập bố cục 2 cột (`.lix-track__main` bên trái, `.lix-track__aside` bên phải)
 *   giúp giữ nguyên 100% các hook của WooCommerce và Lix theo đúng thứ tự gốc.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lix_order_layout_state')) {
    /**
     * Kho trạng thái nội bộ cho bộ thu thập bố cục 2 cột (tránh biến global rời rạc).
     *
     * @param array<string, mixed>|null $replace
     * @return array{active: bool, main: array<string, string[]>, aside: string[]}
     */
    function lix_order_layout_state(?array $replace = null): array
    {
        static $state = [
            'active' => false,
            'main'   => [
                'payment'   => [],
                'shipping'  => [],
                'notes'     => [],
                'addresses' => [],
                'extra'     => [],
            ],
            'aside'  => [],
        ];

        if ($replace !== null) {
            $state = $replace;
        }

        return $state;
    }
}

if (!function_exists('lix_order_layout_begin')) {
    /**
     * Bật chế độ thu thập bố cục 2 cột trước khi chạy các hook chi tiết đơn.
     */
    function lix_order_layout_begin(): void
    {
        lix_order_layout_state([
            'active' => true,
            'main'   => [
                'payment'   => [],
                'shipping'  => [],
                'notes'     => [],
                'addresses' => [],
                'extra'     => [],
            ],
            'aside'  => [],
        ]);
    }
}

if (!function_exists('lix_order_layout_is_split')) {
    /**
     * Kiểm tra trang hiện tại đang thu thập bố cục 2 cột hay không.
     */
    function lix_order_layout_is_split(): bool
    {
        $state = lix_order_layout_state();
        return !empty($state['active']);
    }
}

if (!function_exists('lix_order_layout_push_main')) {
    /**
     * Đưa một khối HTML vào khe chỉ định của cột trái (`.lix-track__main`).
     */
    function lix_order_layout_push_main(string $slot, string $html): void
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return;
        }

        $state = lix_order_layout_state();
        if (!isset($state['main'][$slot])) {
            $slot = 'extra';
        }
        $state['main'][$slot][] = $trimmed;
        lix_order_layout_state($state);
    }
}

if (!function_exists('lix_order_layout_push_aside')) {
    /**
     * Đưa khối tóm tắt đơn hàng vào cột phải sticky (`.lix-track__aside`).
     */
    function lix_order_layout_push_aside(string $html): void
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return;
        }

        $state = lix_order_layout_state();
        $state['aside'][] = $trimmed;
        lix_order_layout_state($state);
    }
}

if (!function_exists('lix_order_layout_end')) {
    /**
     * Tắt chế độ thu thập và trả về toàn bộ HTML đã phân khe.
     *
     * @return array{main: array<string, string[]>, aside: string[]}
     */
    function lix_order_layout_end(): array
    {
        $state = lix_order_layout_state();
        $result = [
            'main'  => $state['main'],
            'aside' => $state['aside'],
        ];

        lix_order_layout_state([
            'active' => false,
            'main'   => [
                'payment'   => [],
                'shipping'  => [],
                'notes'     => [],
                'addresses' => [],
                'extra'     => [],
            ],
            'aside'  => [],
        ]);

        return $result;
    }
}

if (!function_exists('lix_order_status_badge_variant')) {
    /**
     * Nhóm màu badge trạng thái theo hệ màu của theme:
     * - completed: nền $primaryColor chữ trắng
     * - active (processing / lix-packing / lix-shipped): chữ + viền $primaryColor
     * - danger (cancelled / failed / refunded): chữ + viền $errorColor
     * - muted (pending / on-hold / khác): chữ + viền $grayColor
     */
    function lix_order_status_badge_variant(string $status): string
    {
        $slug = strtolower(trim($status));
        if (strpos($slug, 'wc-') === 0) {
            $slug = substr($slug, 3);
        }

        if ($slug === 'completed') {
            return 'completed';
        }

        $active_statuses = ['processing', 'lix-packing', 'lix-shipped', 'laca-packing', 'laca-shipped'];
        if (class_exists('\App\Features\Shop\Support\Names')) {
            $active_statuses[] = \App\Features\Shop\Support\Names::status('packing');
            $active_statuses[] = \App\Features\Shop\Support\Names::status('shipped');
        }

        if (in_array($slug, $active_statuses, true)) {
            return 'active';
        }

        if (in_array($slug, ['cancelled', 'failed', 'refunded'], true)) {
            return 'danger';
        }

        return 'muted';
    }
}

if (!function_exists('lix_order_render_status_strip')) {
    /**
     * In dải trạng thái đơn hàng ngay dưới tiêu đề trang:
     * badge trạng thái + ngày đặt + phương thức thanh toán.
     * Tuỳ chọn giữ câu filter `woocommerce_order_tracking_status` cho trình đọc màn hình/plugin.
     *
     * @param WC_Order             $order
     * @param array<string, mixed> $args
     */
    function lix_order_render_status_strip(WC_Order $order, array $args = []): void
    {
        $status = (string) $order->get_status();
        $status_name = wc_get_order_status_name($status);
        $variant = lix_order_status_badge_variant($status);
        $date_created = $order->get_date_created();
        $date_formatted = $date_created ? wc_format_datetime($date_created) : '';
        $payment_title = trim((string) $order->get_payment_method_title());
        $include_tracking_filter = !empty($args['include_tracking_filter']);
        ?>
        <div class="lix-track__strip">
            <span class="lix-badge lix-badge--<?php echo esc_attr($variant); ?>">
                <?php echo esc_html($status_name); ?>
            </span>

            <?php if ($date_formatted !== '') : ?>
                <span class="lix-track__meta-item">
                    <span class="lix-track__meta-label"><?php esc_html_e('Ngày đặt', 'laca'); ?>:</span>
                    <time datetime="<?php echo esc_attr($date_created ? $date_created->date('c') : ''); ?>">
                        <?php echo esc_html($date_formatted); ?>
                    </time>
                </span>
            <?php endif; ?>

            <?php if ($payment_title !== '') : ?>
                <span class="lix-track__meta-item">
                    <span class="lix-track__meta-label"><?php echo esc_html(_x('Thanh toán', 'checkout payment section', 'laca')); ?>:</span>
                    <span><?php echo wp_kses_post($payment_title); ?></span>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($include_tracking_filter) : ?>
            <p class="order-info screen-reader-text">
                <?php
                echo wp_kses_post(
                    /**
                     * Filter to modify order tracking status text.
                     *
                     * @param string   $order_status The order status text.
                     * @param WC_Order $order        Order object.
                     *
                     * @since 10.1.0
                     */
                    apply_filters(
                        'woocommerce_order_tracking_status',
                        sprintf(
                            /* translators: 1: số đơn hàng, 2: ngày đặt hàng, 3: trạng thái đơn hàng */
                            __('Đơn hàng #%1$s được đặt ngày %2$s, hiện đang ở trạng thái %3$s.', 'laca'),
                            '<mark class="order-number">' . esc_html($order->get_order_number()) . '</mark>',
                            '<mark class="order-date">' . esc_html($date_formatted) . '</mark>',
                            '<mark class="order-status">' . esc_html($status_name) . '</mark>'
                        ),
                        $order
                    )
                );
                ?>
            </p>
        <?php endif;
    }
}

if (!function_exists('lix_order_render_two_column_grid')) {
    /**
     * In lưới 2 cột chuẩn (`.lix-track__grid` gồm `.lix-track__main` + `.lix-track__aside`)
     * theo thứ tự chuẩn: Thanh toán → Vận chuyển → Cập nhật → Địa chỉ (trái); Đơn hàng (phải).
     *
     * @param array{main: array<string, string[]>, aside: string[]} $collected
     */
    function lix_order_render_two_column_grid(array $collected): void
    {
        $slot_order = ['payment', 'shipping', 'notes', 'addresses', 'extra'];
        $main_chunks = [];
        foreach ($slot_order as $slot) {
            if (!empty($collected['main'][$slot])) {
                foreach ($collected['main'][$slot] as $chunk) {
                    $main_chunks[] = $chunk;
                }
            }
        }
        $aside_chunks = $collected['aside'] ?? [];
        ?>
        <div class="lix-track__grid">
            <div class="lix-track__main">
                <?php
                foreach ($main_chunks as $html) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML từ template/hook WC đã escape nội bộ.
                    echo $html;
                }
                ?>
            </div>
            <aside class="lix-track__aside" aria-label="<?php esc_attr_e('Tóm tắt đơn hàng', 'laca'); ?>">
                <?php
                foreach ($aside_chunks as $html) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML từ order-details.php đã escape nội bộ.
                    echo $html;
                }
                ?>
            </aside>
        </div>
        <?php
    }
}
