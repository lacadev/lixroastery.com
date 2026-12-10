<?php

/**
 * Hỗ trợ bố cục trang Thanh toán classic (CHECKOUT-DESIGN):
 * - Tách khối Thanh toán (`#payment`) ra khỏi `#order_review` để giữ bố cục 2 cột desktop.
 * - Đưa lựa chọn Phương thức vận chuyển sang cột trái (`.lix-checkout-shipping`) và đồng bộ
 *   qua fragment `woocommerce_update_order_review_fragments` (cùng tổng trên thanh gập mobile).
 * - Gỡ notice "Bạn có mã ưu đãi?" phía trên vì mã giảm giá đã nằm gọn trong cột CART.
 * - Chuẩn hoá placeholder để chạy floating label + đổi nhãn nút đặt hàng sang "Thanh toán ngay".
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lix_checkout_payment_section')) {
    /**
     * In tiêu đề Thanh toán (nằm ngoài `#payment` nên không bị fragment AJAX ghi đè),
     * dòng bảo mật và khối phương thức thanh toán chuẩn của WooCommerce.
     */
    function lix_checkout_payment_section(): void
    {
        if (!function_exists('woocommerce_checkout_payment')) {
            return;
        }

        echo '<section class="checkout-payment lix-checkout__section lix-checkout__section--payment">';
        echo '<h3 class="checkout-section-heading lix-checkout__heading">' . esc_html(_x('Thanh toán', 'checkout payment section', 'laca')) . '</h3>';
        echo '<p class="lix-checkout__secure-note">' . esc_html__('Mọi giao dịch đều được bảo mật và mã hoá.', 'laca') . '</p>';
        woocommerce_checkout_payment();
        echo '</section>';
    }
}

if (!function_exists('lix_checkout_shipping_rate_price_html')) {
    /**
     * Trả HTML hiển thị giá của một phương thức vận chuyển (`WC_Shipping_Rate`) đã escape.
     *
     * @param WC_Shipping_Rate $method
     */
    function lix_checkout_shipping_rate_price_html(WC_Shipping_Rate $method): string
    {
        $cost = (float) $method->get_cost();
        if ($cost <= 0.0) {
            return esc_html__('Miễn phí', 'laca');
        }

        $display_incl_tax = function_exists('WC') && WC()->cart && WC()->cart->display_prices_including_tax();
        $amount = $display_incl_tax ? ($cost + (float) $method->get_shipping_tax()) : $cost;

        return wp_kses_post(wc_price($amount));
    }
}

if (!function_exists('lix_checkout_shipping_needs_address')) {
    /**
     * Kiểm tra giống `cart/cart-shipping.php`: chỉ coi là "chưa đủ địa chỉ" khi WC chưa tính
     * vận chuyển (`!has_calculated_shipping()`) hoặc địa chỉ đích định dạng đang rỗng.
     *
     * @param array<int, array<string, mixed>> $packages
     */
    function lix_checkout_shipping_needs_address(array $packages): bool
    {
        if (!function_exists('WC') || !WC()->customer || !WC()->customer->has_calculated_shipping()) {
            return true;
        }

        foreach ($packages as $pkg) {
            if (!empty($pkg['destination']) && is_array($pkg['destination'])) {
                $formatted = (string) WC()->countries->get_formatted_address($pkg['destination'], ', ');
                if ($formatted !== '') {
                    return false;
                }
            }
        }

        return true;
    }
}

if (!function_exists('lix_checkout_shipping_methods_html')) {
    /**
     * Render khối "Phương thức vận chuyển" đặt ở cột trái (cập nhật qua fragment AJAX).
     */
    function lix_checkout_shipping_methods_html(): string
    {
        if (!function_exists('WC') || !WC()->cart || !WC()->cart->needs_shipping()) {
            return '<div class="lix-checkout-shipping lix-checkout-shipping--empty" aria-hidden="true"></div>';
        }

        $packages = WC()->shipping()->get_packages();
        $chosen_methods = WC()->session ? (array) WC()->session->get('chosen_shipping_methods', []) : [];
        $has_any_rates = false;

        foreach ($packages as $pkg) {
            if (!empty($pkg['rates']) && is_array($pkg['rates'])) {
                $has_any_rates = true;
                break;
            }
        }

        $needs_address = !$has_any_rates && lix_checkout_shipping_needs_address($packages);

        ob_start();
        ?>
        <div class="lix-checkout-shipping lix-checkout__section">
            <div class="lix-checkout-shipping__head">
                <h3 class="lix-checkout__heading"><?php esc_html_e('Phương thức vận chuyển', 'laca'); ?></h3>
                <span
                    class="lix-checkout-shipping__help"
                    tabindex="0"
                    title="<?php esc_attr_e('Phí vận chuyển được tính tự động theo địa chỉ nhận hàng và cân nặng đơn hàng.', 'laca'); ?>"
                    aria-label="<?php esc_attr_e('Phí vận chuyển được tính tự động theo địa chỉ nhận hàng và cân nặng đơn hàng.', 'laca'); ?>"
                >?</span>
            </div>

            <?php if ($has_any_rates) : ?>
                <?php foreach ($packages as $index => $package) : ?>
                    <?php
                    $available_methods = isset($package['rates']) && is_array($package['rates']) ? $package['rates'] : [];
                    if (empty($available_methods)) {
                        continue;
                    }
                    $chosen_method = isset($chosen_methods[$index]) ? (string) $chosen_methods[$index] : '';
                    if ($chosen_method === '' || !isset($available_methods[$chosen_method])) {
                        $first_key = array_key_first($available_methods);
                        $chosen_method = $first_key !== null ? (string) $first_key : '';
                    }
                    ?>
                    <ul id="shipping_method" class="woocommerce-shipping-methods lix-shipping-list">
                        <?php foreach ($available_methods as $method) : ?>
                            <?php
                            $safe_id = sanitize_title($method->id);
                            $input_id = sprintf('shipping_method_%d_%s', (int) $index, $safe_id);
                            $is_checked = ($method->id === $chosen_method);
                            ?>
                            <li class="lix-shipping-list__item<?php echo $is_checked ? ' is-selected' : ''; ?>">
                                <input
                                    type="radio"
                                    name="shipping_method[<?php echo esc_attr((string) $index); ?>]"
                                    data-index="<?php echo esc_attr((string) $index); ?>"
                                    id="<?php echo esc_attr($input_id); ?>"
                                    value="<?php echo esc_attr($method->id); ?>"
                                    class="shipping_method lix-shipping-list__input"
                                    <?php checked($is_checked, true); ?>
                                />
                                <label class="lix-shipping-list__label" for="<?php echo esc_attr($input_id); ?>">
                                    <span class="lix-shipping-list__box" aria-hidden="true"></span>
                                    <span class="lix-shipping-list__name"><?php echo esc_html($method->get_label()); ?></span>
                                    <span class="lix-shipping-list__price"><?php echo lix_checkout_shipping_rate_price_html($method); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                </label>
                                <?php do_action('woocommerce_after_shipping_rate', $method, $index); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            <?php elseif ($needs_address) : ?>
                <p class="lix-checkout-shipping__empty">
                    <?php
                    echo wp_kses_post(
                        apply_filters(
                            'woocommerce_shipping_may_be_available_html',
                            __('Nhập đủ địa chỉ để xem phí vận chuyển', 'laca')
                        )
                    );
                    ?>
                </p>
            <?php else : ?>
                <p class="lix-checkout-shipping__empty lix-checkout-shipping__empty--unavailable">
                    <?php
                    echo wp_kses_post(
                        apply_filters(
                            'woocommerce_no_shipping_available_html',
                            __('There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'woocommerce')
                        )
                    );
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}

if (!function_exists('lix_checkout_shipping_summary_html')) {
    /**
     * Dòng tóm tắt phí vận chuyển (chỉ text, không radio) hiển thị trong cột Giỏ hàng.
     */
    function lix_checkout_shipping_summary_html(): string
    {
        if (!function_exists('WC') || !WC()->cart || !WC()->cart->needs_shipping()) {
            return '';
        }

        $packages = WC()->shipping()->get_packages();
        $chosen_methods = WC()->session ? (array) WC()->session->get('chosen_shipping_methods', []) : [];
        $has_rate = false;
        $total_cost = 0.0;
        $display_incl_tax = WC()->cart->display_prices_including_tax();

        foreach ($packages as $index => $package) {
            $rates = isset($package['rates']) && is_array($package['rates']) ? $package['rates'] : [];
            if (empty($rates)) {
                continue;
            }
            $chosen = isset($chosen_methods[$index]) && isset($rates[$chosen_methods[$index]])
                ? $rates[$chosen_methods[$index]]
                : reset($rates);

            if ($chosen instanceof WC_Shipping_Rate) {
                $has_rate = true;
                $total_cost += (float) $chosen->get_cost();
                if ($display_incl_tax) {
                    $total_cost += (float) $chosen->get_shipping_tax();
                }
            }
        }

        if (!$has_rate) {
            if (lix_checkout_shipping_needs_address($packages)) {
                return '<span class="lix-cart__shipping-pending">' . esc_html__('Nhập địa chỉ để tính', 'laca') . '</span>';
            }

            return '<span class="lix-cart__shipping-pending">' . esc_html__('Không khả dụng', 'laca') . '</span>';
        }

        if ($total_cost <= 0.0) {
            return esc_html__('Miễn phí', 'laca');
        }

        return wp_kses_post(wc_price($total_cost));
    }
}

if (!function_exists('lix_checkout_mobile_summary_bar_html')) {
    /**
     * Nội dung nhãn + tổng trên thanh gập Giỏ hàng ở mobile (cập nhật qua fragment AJAX).
     */
    function lix_checkout_mobile_summary_bar_html(): string
    {
        if (!function_exists('WC') || !WC()->cart) {
            return '<span class="lix-checkout-mobile-toggle__meta"></span>';
        }

        $count = (int) WC()->cart->get_cart_contents_count();
        $label = sprintf(
            /* translators: %d: tổng số sản phẩm trong giỏ */
            __('Xem đơn hàng (%d)', 'laca'),
            $count
        );

        ob_start();
        ?>
        <span class="lix-checkout-mobile-toggle__meta">
            <span class="lix-checkout-mobile-toggle__label"><?php echo esc_html($label); ?></span>
            <span class="lix-checkout-mobile-toggle__total"><?php wc_cart_totals_order_total_html(); ?></span>
        </span>
        <?php

        return (string) ob_get_clean();
    }
}

if (!function_exists('lix_checkout_product_subtitle')) {
    /**
     * Dòng phụ của sản phẩm trong cột Giỏ hàng: ghép meta `region` và `farm` (rỗng thì trả '').
     */
    function lix_checkout_product_subtitle(WC_Product $product): string
    {
        $product_id = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
        $region = trim((string) get_post_meta($product_id, '_region', true));
        $farm = trim((string) get_post_meta($product_id, '_farm', true));

        $parts = array_values(array_filter([$region, $farm], static fn (string $v): bool => $v !== ''));

        return implode(' · ', $parts);
    }
}

if (!function_exists('lix_checkout_update_fragments')) {
    /**
     * Đăng ký fragment cập nhật động khối Phương thức vận chuyển bên trái
     * và thanh tóm tắt mobile khi WooCommerce chạy `update_order_review`.
     *
     * @param array<string, string> $fragments
     * @return array<string, string>
     */
    function lix_checkout_update_fragments(array $fragments): array
    {
        $fragments['.lix-checkout-shipping'] = lix_checkout_shipping_methods_html();
        $fragments['.lix-checkout-mobile-toggle__meta'] = lix_checkout_mobile_summary_bar_html();

        return $fragments;
    }
}

if (!function_exists('lix_checkout_floating_field_args')) {
    /**
     * Chuẩn hoá field checkout cho floating label (giữ nguyên key, validate và logic WC).
     *
     * @param array<string, mixed> $args
     * @param string               $key
     * @param mixed                $value
     * @return array<string, mixed>
     */
    function lix_checkout_floating_field_args(array $args, string $key, $value): array
    {
        unset($value);

        if (!function_exists('is_checkout') || !is_checkout()) {
            return $args;
        }
        if (function_exists('is_wc_endpoint_url') && (is_wc_endpoint_url('order-received') || is_wc_endpoint_url('order-pay'))) {
            return $args;
        }

        $type = (string) ($args['type'] ?? 'text');

        if ($key === 'order_comments') {
            $args['class'] = array_values(array_unique(array_merge((array) ($args['class'] ?? []), ['lix-field', 'lix-field--static'])));
            $args['custom_attributes'] = array_merge((array) ($args['custom_attributes'] ?? []), ['rows' => '2']);
            return $args;
        }

        if (in_array($type, ['checkbox', 'radio', 'hidden'], true)) {
            return $args;
        }

        $classes = (array) ($args['class'] ?? []);
        $classes[] = 'lix-field';

        if (in_array($type, ['select', 'country', 'state'], true)) {
            $classes[] = 'lix-field--select';
        } else {
            $classes[] = 'lix-field--float';
            $args['placeholder'] = ' ';
        }

        // Bỏ `screen-reader-text` khỏi label của địa chỉ dòng 2 để floating label hiển thị rõ ràng.
        if (!empty($args['label_class']) && is_array($args['label_class'])) {
            $args['label_class'] = array_values(
                array_filter(
                    $args['label_class'],
                    static fn ($cls): bool => $cls !== 'screen-reader-text'
                )
            );
        }

        $args['class'] = array_values(array_unique($classes));

        return $args;
    }
}

if (!function_exists('lix_checkout_order_button_text')) {
    /**
     * Nhãn nút đặt hàng theo thiết kế ("Thanh toán ngay" / EN: "Pay now").
     */
    function lix_checkout_order_button_text(): string
    {
        return __('Thanh toán ngay', 'laca');
    }
}

add_filter('woocommerce_update_order_review_fragments', 'lix_checkout_update_fragments', 20);
add_filter('woocommerce_form_field_args', 'lix_checkout_floating_field_args', 20, 3);
add_filter('woocommerce_order_button_text', 'lix_checkout_order_button_text', 20);
