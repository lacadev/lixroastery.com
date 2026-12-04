<?php

/**
 * Cài đặt tự động hoá đơn hàng WooCommerce (WooCommerce › Settings › Advanced).
 *
 * Tất cả option dùng prefix `lix_shop_`. Secret API của các phase sau sẽ ưu tiên
 * hằng số trong wp-config trước khi rơi về option ở đây.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

class LixShopSettings
{
    public const SECTION_ID = 'lix_shop';

    public const DEFAULT_PAYPAL_GATEWAY_IDS = 'ppcp-gateway,ppcp-credit-card-gateway,ppcp-card-button-gateway,ppcp-googlepay,ppcp-applepay';

    public function __construct()
    {
        add_filter('woocommerce_get_sections_advanced', [$this, 'addSection']);
        add_filter('woocommerce_get_settings_advanced', [$this, 'addSettings'], 10, 2);
    }

    /**
     * Đọc option có prefix `lix_shop_`.
     *
     * @param string $key     Tên option (có hoặc không có tiền tố `lix_shop_`).
     * @param mixed  $default Giá trị mặc định khi chưa lưu trong DB.
     * @return mixed
     */
    public static function get(string $key, $default = '')
    {
        $option_name = strpos($key, 'lix_shop_') === 0 ? $key : 'lix_shop_' . $key;
        $value = get_option($option_name, false);

        return $value === false ? $default : $value;
    }

    /**
     * Đăng ký mục con trong WooCommerce › Settings › Advanced.
     *
     * @param array<string, string> $sections
     * @return array<string, string>
     */
    public function addSection(array $sections): array
    {
        $sections[self::SECTION_ID] = __('Lix – Tự động hoá đơn hàng', 'laca');

        return $sections;
    }

    /**
     * Khai báo các trường cài đặt Phase 1.
     *
     * @param array<int, array<string, mixed>> $settings
     * @param string                           $current_section
     * @return array<int, array<string, mixed>>
     */
    public function addSettings(array $settings, string $current_section): array
    {
        if ($current_section !== self::SECTION_ID) {
            return $settings;
        }

        return [
            [
                'title' => __('Lix – Tự động hoá đơn hàng', 'laca'),
                'type'  => 'title',
                'desc'  => __('Cấu hình phí PayPal, mã chuyển khoản VietQR và thời hạn tự huỷ đơn chuyển khoản chưa thanh toán.', 'laca'),
                'id'    => 'lix_shop_section_title',
            ],
            [
                'title'             => __('Phí giao dịch PayPal (%)', 'laca'),
                'desc'              => __('Phần trăm phụ phí cộng thêm khi khách chọn thanh toán qua PayPal (nhập 0 để tắt).', 'laca'),
                'id'                => 'lix_shop_paypal_fee_percent',
                'type'              => 'number',
                'default'           => '5',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '0',
                    'max'  => '100',
                    'step' => '0.01',
                ],
            ],
            [
                'title'   => __('Danh sách ID cổng PayPal', 'laca'),
                'desc'    => __('Các payment gateway ID chịu phí PayPal, phân tách bằng dấu phẩy.', 'laca'),
                'id'      => 'lix_shop_paypal_gateway_ids',
                'type'    => 'text',
                'default' => self::DEFAULT_PAYPAL_GATEWAY_IDS,
                'css'     => 'min-width: 420px;',
            ],
            [
                'title'   => __('Thu PayPal bằng USD', 'laca'),
                'desc'    => __('Quy đổi tổng đơn VND sang USD khi khách thanh toán qua PayPal (PayPal không nhận VND). Chỉ bật sau khi đã thử trên PayPal Sandbox. Hoàn tiền PayPal phải làm tay.', 'laca'),
                'id'      => 'lix_shop_paypal_usd_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'             => __('Tỷ giá VND/USD', 'laca'),
                'desc'              => __('Số VND cho 1 USD dùng để quy đổi khi thu PayPal (nên cộng thêm biên an toàn so với tỷ giá ngân hàng).', 'laca'),
                'id'                => 'lix_shop_usd_vnd_rate',
                'type'              => 'number',
                'default'           => '',
                'css'               => 'width: 140px;',
                'custom_attributes' => [
                    'min'  => '1',
                    'step' => '1',
                ],
            ],
            [
                'title'             => __('Thời hạn tự huỷ đơn chuyển khoản (giờ)', 'laca'),
                'desc'              => __('Tự huỷ đơn chuyển khoản ngân hàng ở trạng thái Tạm giữ sau số giờ này (nhập 0 để tắt). Hệ thống gửi 1 email nhắc ở mốc nửa thời hạn.', 'laca'),
                'id'                => 'lix_shop_unpaid_timeout_hours',
                'type'              => 'number',
                'default'           => '48',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '0',
                    'step' => '1',
                ],
            ],
            [
                'title'   => __('Tiền tố mã nội dung chuyển khoản', 'laca'),
                'desc'    => __('Chỉ dùng chữ in hoa và số (A–Z, 0–9), không dấu. Ví dụ: LIX → LIX10235.', 'laca'),
                'id'      => 'lix_shop_order_code_prefix',
                'type'    => 'text',
                'default' => 'LIX',
                'css'     => 'width: 120px;',
            ],
            [
                'title'   => __('Mã BIN ngân hàng (VietQR)', 'laca'),
                'desc'    => __('Mã BIN 6 chữ số theo chuẩn Napas/VietQR (ví dụ Vietcombank: 970436, Techcombank: 970407, MB: 970422).', 'laca'),
                'id'      => 'lix_shop_bank_bin',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 180px;',
            ],
            [
                'title'   => __('Số tài khoản ngân hàng (VietQR)', 'laca'),
                'desc'    => __('Số tài khoản nhận chuyển khoản VND.', 'laca'),
                'id'      => 'lix_shop_bank_account_no',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 260px;',
            ],
            [
                'title'   => __('Tên chủ tài khoản (VietQR)', 'laca'),
                'desc'    => __('Viết IN HOA không dấu, đúng theo tên tài khoản ngân hàng.', 'laca'),
                'id'      => 'lix_shop_bank_account_name',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 320px;',
            ],
            [
                'title'   => __('Mẫu hình ảnh VietQR', 'laca'),
                'desc'    => __('Chọn bố cục ảnh mã QR hiển thị trên trang cảm ơn, tài khoản khách và email.', 'laca'),
                'id'      => 'lix_shop_bank_qr_template',
                'type'    => 'select',
                'default' => 'compact2',
                'options' => [
                    'compact2' => __('Compact 2 (mặc định)', 'laca'),
                    'compact'  => __('Compact', 'laca'),
                    'qr_only'  => __('Chỉ mã QR', 'laca'),
                    'print'    => __('Bản in', 'laca'),
                ],
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_shop_section_end',
            ],
        ];
    }
}
