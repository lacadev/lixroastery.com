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
        add_filter('woocommerce_admin_settings_sanitize_option_lix_ghn_token', [$this, 'sanitizeGhnToken'], 10, 3);
    }

    /**
     * Đọc option có prefix `lix_shop_`, `lix_ship_` hoặc `lix_ghn_`.
     *
     * @param string $key     Tên option (tự thêm `lix_shop_` nếu chưa có tiền tố).
     * @param mixed  $default Giá trị mặc định khi chưa lưu trong DB.
     * @return mixed
     */
    public static function get(string $key, $default = '')
    {
        $has_prefix = strpos($key, 'lix_shop_') === 0
            || strpos($key, 'lix_ship_') === 0
            || strpos($key, 'lix_ghn_') === 0;
        $option_name = $has_prefix ? $key : 'lix_shop_' . $key;
        $value = get_option($option_name, false);

        return $value === false ? $default : $value;
    }

    /**
     * Kiểm tra đã bật GHN chưa.
     */
    public static function isGhnEnabled(): bool
    {
        return self::get('lix_ghn_enabled', 'no') === 'yes';
    }

    /**
     * Kiểm tra GHN đang ở chế độ sandbox (mặc định có).
     */
    public static function isGhnSandbox(): bool
    {
        return self::get('lix_ghn_sandbox', 'yes') === 'yes';
    }

    /**
     * Kiểm tra hằng số `LIX_GHN_TOKEN` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasGhnTokenConstant(): bool
    {
        return defined('LIX_GHN_TOKEN')
            && is_string(constant('LIX_GHN_TOKEN'))
            && trim((string) constant('LIX_GHN_TOKEN')) !== '';
    }

    /**
     * Lấy GHN API Token (ưu tiên hằng số `LIX_GHN_TOKEN`).
     */
    public static function ghnToken(): string
    {
        if (self::hasGhnTokenConstant()) {
            return trim((string) constant('LIX_GHN_TOKEN'));
        }

        return trim((string) self::get('lix_ghn_token', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_GHN_SHOP_ID` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasGhnShopIdConstant(): bool
    {
        return defined('LIX_GHN_SHOP_ID')
            && (int) constant('LIX_GHN_SHOP_ID') > 0;
    }

    /**
     * Lấy GHN Shop ID (ưu tiên hằng số `LIX_GHN_SHOP_ID`).
     */
    public static function ghnShopId(): int
    {
        if (self::hasGhnShopIdConstant()) {
            return (int) constant('LIX_GHN_SHOP_ID');
        }

        return absint(self::get('lix_ghn_shop_id', 0));
    }

    /**
     * GHN chỉ sẵn sàng khi đã bật, có token, shop_id và địa chỉ kho gửi hợp lệ.
     */
    public static function isGhnReady(): bool
    {
        if (!self::isGhnEnabled() || self::ghnToken() === '' || self::ghnShopId() <= 0) {
            return false;
        }

        $ward_code = trim((string) self::get('lix_ship_sender_ward_code', ''));
        if ($ward_code === '') {
            return false;
        }

        $is_new_mode = class_exists('LixGhnAddress') && LixGhnAddress::isNewMode();
        if ($is_new_mode) {
            return absint(self::get('lix_ship_sender_province_id', 0)) > 0;
        }

        return absint(self::get('lix_ship_sender_district_id', 0)) > 0;
    }

    /**
     * URL API gốc của GHN theo chế độ sandbox/live.
     */
    public static function ghnBaseUrl(): string
    {
        return self::isGhnSandbox()
            ? 'https://dev-online-gateway.ghn.vn/shiip/public-api/'
            : 'https://online-gateway.ghn.vn/shiip/public-api/';
    }

    /**
     * URL in nhãn A5 của GHN theo chế độ sandbox/live.
     */
    public static function ghnPrintBaseUrl(): string
    {
        return self::isGhnSandbox()
            ? 'https://dev-online-gateway.ghn.vn/a5/public-api/printA5'
            : 'https://online-gateway.ghn.vn/a5/public-api/printA5';
    }

    /**
     * Secret webhook GHN (tự sinh 32 ký tự lần đầu nếu trống).
     */
    public static function ghnWebhookSecret(): string
    {
        $secret = trim((string) get_option('lix_ghn_webhook_secret', ''));
        if ($secret === '') {
            $secret = wp_generate_password(32, false);
            update_option('lix_ghn_webhook_secret', $secret, false);
        }

        return $secret;
    }

    /**
     * Giữ nguyên GHN token cũ khi admin lưu trang cài đặt mà để trống ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeGhnToken($value, $option, $raw_value): string
    {
        if (self::hasGhnTokenConstant()) {
            return (string) get_option('lix_ghn_token', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_ghn_token', '');
        }

        return sanitize_text_field($trimmed);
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
            ...$this->shippingWarehouseSettings(),
            ...$this->ghnSettings(),
        ];
    }

    /**
     * Nhóm cài đặt "Vận chuyển – kho & gói hàng".
     *
     * @return array<int, array<string, mixed>>
     */
    private function shippingWarehouseSettings(): array
    {
        $is_new_mode = class_exists('LixGhnAddress') && LixGhnAddress::isNewMode();

        $fields = [
            [
                'title' => __('Vận chuyển – kho & gói hàng', 'laca'),
                'type'  => 'title',
                'desc'  => __('Thông tin kho gửi hàng (lấy mã địa chỉ từ hệ thống GHN) và quy cách đóng gói mặc định.', 'laca'),
                'id'    => 'lix_ship_warehouse_section_title',
            ],
            [
                'title'   => __('Tên người gửi / kho', 'laca'),
                'id'      => 'lix_ship_sender_name',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 280px;',
            ],
            [
                'title'   => __('Số điện thoại kho gửi', 'laca'),
                'id'      => 'lix_ship_sender_phone',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 200px;',
            ],
            [
                'title'   => __('Địa chỉ kho gửi', 'laca'),
                'id'      => 'lix_ship_sender_address',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 380px;',
            ],
            [
                'title'   => __('Mã Tỉnh/Thành kho gửi (GHN)', 'laca'),
                'desc'    => __('Nhập ProvinceID lấy từ trang quản trị hoặc API master-data của GHN.', 'laca'),
                'id'      => 'lix_ship_sender_province_id',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 140px;',
            ],
        ];

        if (!$is_new_mode) {
            $fields[] = [
                'title'   => __('Mã Quận/Huyện kho gửi (GHN)', 'laca'),
                'desc'    => __('Nhập DistrictID lấy từ trang quản trị hoặc API master-data của GHN.', 'laca'),
                'id'      => 'lix_ship_sender_district_id',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 140px;',
            ];
        }

        return array_merge($fields, [
            [
                'title'   => __('Mã Phường/Xã kho gửi (GHN)', 'laca'),
                'desc'    => __('Nhập WardCode lấy từ trang quản trị hoặc API master-data của GHN.', 'laca'),
                'id'      => 'lix_ship_sender_ward_code',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 160px;',
            ],
            [
                'title'             => __('Khối lượng bao bì (gram)', 'laca'),
                'desc'              => __('Cộng thêm vào tổng cân nặng sản phẩm của mỗi đơn hàng.', 'laca'),
                'id'                => 'lix_ship_packaging_weight_g',
                'type'              => 'number',
                'default'           => '100',
                'css'               => 'width: 120px;',
                'custom_attributes' => [
                    'min'  => '0',
                    'step' => '1',
                ],
            ],
            [
                'title'             => __('Cân nặng mặc định mỗi sản phẩm (gram)', 'laca'),
                'desc'              => __('Dùng khi sản phẩm chưa nhập cân nặng trong WooCommerce.', 'laca'),
                'id'                => 'lix_ship_default_item_weight_g',
                'type'              => 'number',
                'default'           => '250',
                'css'               => 'width: 120px;',
                'custom_attributes' => [
                    'min'  => '1',
                    'step' => '1',
                ],
            ],
            [
                'title'             => __('Chiều dài hộp mặc định (cm)', 'laca'),
                'id'                => 'lix_ship_box_length_cm',
                'type'              => 'number',
                'default'           => '20',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '1',
                    'step' => '1',
                ],
            ],
            [
                'title'             => __('Chiều rộng hộp mặc định (cm)', 'laca'),
                'id'                => 'lix_ship_box_width_cm',
                'type'              => 'number',
                'default'           => '15',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '1',
                    'step' => '1',
                ],
            ],
            [
                'title'             => __('Chiều cao hộp mặc định (cm)', 'laca'),
                'id'                => 'lix_ship_box_height_cm',
                'type'              => 'number',
                'default'           => '10',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '1',
                    'step' => '1',
                ],
            ],
            [
                'title'   => __('Khai giá bảo hiểm hàng hoá', 'laca'),
                'desc'    => __('Bật để gửi giá trị khai báo bằng tổng tiền hàng sau giảm giá lên đơn vị vận chuyển.', 'laca'),
                'id'      => 'lix_ship_insurance',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => __('Lưu ý giao hàng GHN (required_note)', 'laca'),
                'id'      => 'lix_ship_required_note',
                'type'    => 'select',
                'default' => 'KHONGCHOXEMHANG',
                'options' => [
                    'CHOTHUHANG'          => __('Cho thử hàng', 'laca'),
                    'CHOXEMHANGKHONGTHU'  => __('Cho xem hàng không cho thử', 'laca'),
                    'KHONGCHOXEMHANG'     => __('Không cho xem hàng', 'laca'),
                ],
            ],
            [
                'title'   => __('Tự tạo vận đơn khi chuyển sang Đang đóng gói', 'laca'),
                'desc'    => __('Chỉ áp dụng cho đơn đã chọn phương thức vận chuyển GHN; chạy nền qua Action Scheduler.', 'laca'),
                'id'      => 'lix_ship_auto_create_on_packing',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_ship_warehouse_section_end',
            ],
        ]);
    }

    /**
     * Nhóm cài đặt "GHN".
     *
     * @return array<int, array<string, mixed>>
     */
    private function ghnSettings(): array
    {
        $secret = self::ghnWebhookSecret();
        $webhook_url = esc_html(add_query_arg('token', $secret, rest_url('lix/v1/webhook/ghn')));
        $ghn_desc = sprintf(
            /* translators: %s: URL webhook GHN đầy đủ có kèm token */
            __('Kết nối API Giao Hàng Nhanh (GHN). URL webhook để dán vào GHN: %s', 'laca'),
            '<code>' . $webhook_url . '</code>'
        );

        return [
            [
                'title' => __('GHN (Giao Hàng Nhanh)', 'laca'),
                'type'  => 'title',
                'desc'  => $ghn_desc,
                'id'    => 'lix_ghn_section_title',
            ],
            [
                'title'   => __('Bật tích hợp GHN', 'laca'),
                'desc'    => __('Kích hoạt báo giá GHN, chọn địa chỉ hành chính VN ở checkout và tạo vận đơn GHN.', 'laca'),
                'id'      => 'lix_ghn_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => __('Chế độ Sandbox (thử nghiệm)', 'laca'),
                'desc'    => __('Gọi môi trường thử nghiệm dev-online-gateway.ghn.vn thay vì môi trường thật.', 'laca'),
                'id'      => 'lix_ghn_sandbox',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            $this->ghnTokenField(),
            $this->ghnShopIdField(),
            [
                'title'   => __('Khoá bí mật webhook GHN', 'laca'),
                'desc'    => __('Tự sinh lần đầu; dùng làm tham số ?token= khi cấu hình webhook trên cổng GHN.', 'laca'),
                'id'      => 'lix_ghn_webhook_secret',
                'type'    => 'text',
                'default' => $secret,
                'css'     => 'min-width: 320px;',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_ghn_section_end',
            ],
        ];
    }

    /**
     * Trường nhập GHN Token (không in secret ra HTML; ưu tiên hằng LIX_GHN_TOKEN).
     *
     * @return array<string, mixed>
     */
    private function ghnTokenField(): array
    {
        if (self::hasGhnTokenConstant()) {
            return [
                'title'             => __('GHN API Token', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_GHN_TOKEN trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_ghn_token',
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

        $saved = trim((string) get_option('lix_ghn_token', ''));
        $masked = $saved !== '' ? '••••' . substr($saved, -4) : '';
        $desc = $masked !== ''
            ? sprintf(
                /* translators: %s: 4 ký tự cuối đã che của GHN token */
                __('Đã lưu token (%s). Để trống nếu không muốn thay đổi; có thể khai báo hằng số LIX_GHN_TOKEN trong wp-config.php.', 'laca'),
                $masked
            )
            : __('Nhập API Token lấy từ tài khoản GHN (hoặc khai báo hằng số LIX_GHN_TOKEN trong wp-config.php).', 'laca');

        return [
            'title'             => __('GHN API Token', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_ghn_token',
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

    /**
     * Trường nhập GHN Shop ID (ưu tiên hằng LIX_GHN_SHOP_ID).
     *
     * @return array<string, mixed>
     */
    private function ghnShopIdField(): array
    {
        if (self::hasGhnShopIdConstant()) {
            return [
                'title'             => __('GHN Shop ID', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_GHN_SHOP_ID trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_ghn_shop_id',
                'type'              => 'text',
                'value'             => '',
                'default'           => '',
                'css'               => 'width: 160px;',
                'custom_attributes' => [
                    'disabled' => 'disabled',
                ],
            ];
        }

        return [
            'title'   => __('GHN Shop ID', 'laca'),
            'desc'    => __('Mã cửa hàng (số nguyên) trên hệ thống GHN (hoặc khai báo hằng số LIX_GHN_SHOP_ID trong wp-config.php).', 'laca'),
            'id'      => 'lix_ghn_shop_id',
            'type'    => 'text',
            'default' => '',
            'css'     => 'width: 160px;',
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
