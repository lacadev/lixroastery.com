<?php

/**
 * Tách khối Thanh toán (#payment) ra khỏi #order_review trên trang Checkout classic
 * để bố cục 2 cột desktop (billing + payment bên trái, tóm tắt đơn sticky bên phải)
 * và không bị nhân bản tiêu đề "Thanh toán" mỗi lần wc-ajax update_order_review chạy.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('lix_checkout_payment_section')) {
    /**
     * In tiêu đề Thanh toán (nằm ngoài #payment nên không bị fragment AJAX ghi đè)
     * kèm khối phương thức thanh toán chuẩn của WooCommerce.
     */
    function lix_checkout_payment_section(): void
    {
        if (!function_exists('woocommerce_checkout_payment')) {
            return;
        }

        echo '<section class="checkout-payment">';
        echo '<h3 class="checkout-section-heading">' . esc_html__('Thanh toán', 'laca') . '</h3>';
        woocommerce_checkout_payment();
        echo '</section>';
    }
}
