<?php

/**
 * Giữ tiền tố ngôn ngữ Polylang trên endpoint `wc-ajax` của WooCommerce.
 *
 * Mặc định `WC_AJAX::get_endpoint()` dùng `home_url('/', 'relative')` → `/?wc-ajax=...`
 * không có `/en/`, khiến Polylang nhận ngôn ngữ mặc định (`vi`) khi khách đang ở `/en/`.
 * Filter `woocommerce_ajax_get_endpoint` dựng lại URL với gốc `pll_home_url($lang)` để
 * mọi lời gọi `wc-ajax` (update_order_review, checkout, add_to_cart, apply_coupon…) giữ
 * đúng ngôn ngữ phiên hiện tại và lưu đúng `_lix_locale` khi tạo đơn.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lix_wc_ajax_endpoint_with_polylang')) {
    /**
     * @param string $url
     * @param string $request
     * @return string
     */
    function lix_wc_ajax_endpoint_with_polylang($url, $request = '')
    {
        if (!function_exists('pll_current_language') || !function_exists('pll_home_url')) {
            return $url;
        }

        $lang = pll_current_language('slug');
        if (!is_string($lang) || $lang === '') {
            return $url;
        }

        $home = pll_home_url($lang);
        if (!is_string($home) || $home === '') {
            return $url;
        }

        $base = wp_make_link_relative(trailingslashit($home));
        $base = remove_query_arg(
            ['remove_item', 'add-to-cart', 'added-to-cart', 'order_again', '_wpnonce'],
            $base
        );

        return add_query_arg('wc-ajax', $request, $base);
    }
}

add_filter('woocommerce_ajax_get_endpoint', 'lix_wc_ajax_endpoint_with_polylang', 20, 2);
