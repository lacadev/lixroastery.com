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
        add_filter('woocommerce_admin_settings_sanitize_option_lix_shop_sepay_api_key', [$this, 'sanitizeSepayApiKey'], 10, 3);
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
     * Kiểm tra đã bật tự xác nhận chuyển khoản qua SePay chưa.
     */
    public static function isSepayEnabled(): bool
    {
        return self::get('lix_shop_sepay_enabled', 'no') === 'yes';
    }

    /**
     * Lấy SePay API Key (ưu tiên hằng số `LIX_SEPAY_API_KEY` trong wp-config.php).
     */
    public static function sepayApiKey(): string
    {
        if (self::hasSepayKeyConstant()) {
            return trim((string) constant('LIX_SEPAY_API_KEY'));
        }

        return trim((string) self::get('lix_shop_sepay_api_key', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_SEPAY_API_KEY` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasSepayKeyConstant(): bool
    {
        return defined('LIX_SEPAY_API_KEY')
            && is_string(constant('LIX_SEPAY_API_KEY'))
            && trim((string) constant('LIX_SEPAY_API_KEY')) !== '';
    }

    /**
     * Giữ nguyên API key cũ khi admin lưu trang cài đặt mà không nhập lại ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     * @return string
     */
    public function sanitizeSepayApiKey($value, $option, $raw_value): string
    {
        if (self::hasSepayKeyConstant()) {
            return (string) get_option('lix_shop_sepay_api_key', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_shop_sepay_api_key', '');
        }

        return sanitize_text_field($trimmed);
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
            $this->sepaySectionTitle(),
            [
                'title'   => __('Tự xác nhận chuyển khoản qua SePay', 'laca'),
                'desc'    => __('Bật nhận webhook từ SePay để tự động chuyển đơn chuyển khoản sang Đang xử lý khi nhận đủ tiền.', 'laca'),
                'id'      => 'lix_shop_sepay_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            $this->sepayApiKeyField(),
            [
                'type' => 'sectionend',
                'id'   => 'lix_shop_sepay_section_end',
            ],
        ];
    }

    /**
     * Tiêu đề nhóm SePay kèm URL webhook để dán vào cấu hình SePay.
     *
     * @return array<string, mixed>
     */
    private function sepaySectionTitle(): array
    {
        $webhook_url = esc_html(rest_url('lix/v1/webhook/sepay'));
        $desc = sprintf(
            /* translators: %s: URL webhook SePay */
            __('URL webhook để dán vào SePay: %s — chọn kiểu chứng thực "API Key" và nhập cùng khoá ở bên dưới.', 'laca'),
            '<code>' . $webhook_url . '</code>'
        );

        return [
            'title' => __('SePay – Tự xác nhận chuyển khoản', 'laca'),
            'type'  => 'title',
            'desc'  => $desc,
            'id'    => 'lix_shop_sepay_section_title',
        ];
    }

    /**
     * Trường nhập SePay API Key (không in secret ra HTML; chỉ hiện •••• + 4 ký tự cuối).
     *
     * @return array<string, mixed>
     */
    private function sepayApiKeyField(): array
    {
        if (self::hasSepayKeyConstant()) {
            return [
                'title'             => __('SePay API Key', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_SEPAY_API_KEY trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_shop_sepay_api_key',
                'type'              => 'password',
                'value'             => '',
                'default'           => '',
                'css'               => 'min-width: 320px;',
                'custom_attributes' => [
                    'disabled'     => 'disabled',
                    'autocomplete' => 'off',
                ],
            ];
        }

        $saved = trim((string) get_option('lix_shop_sepay_api_key', ''));
        $masked = $saved !== '' ? '••••' . substr($saved, -4) : '';
        $desc = $masked !== ''
            ? sprintf(
                /* translators: %s: 4 ký tự cuối đã che của API key */
                __('Đã lưu khoá (%s). Để trống nếu không muốn thay đổi; có thể khai báo hằng số LIX_SEPAY_API_KEY trong wp-config.php để ghi đè.', 'laca'),
                $masked
            )
            : __('Nhập API Key đã thiết lập trong cấu hình webhook SePay (hoặc khai báo hằng số LIX_SEPAY_API_KEY trong wp-config.php).', 'laca');

        return [
            'title'             => __('SePay API Key', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_shop_sepay_api_key',
            'type'              => 'password',
            'value'             => '',
            'default'           => '',
            'placeholder'       => $masked,
            'css'               => 'min-width: 320px;',
            'custom_attributes' => [
                'autocomplete' => 'new-password',
            ],
        ];
    }
}
