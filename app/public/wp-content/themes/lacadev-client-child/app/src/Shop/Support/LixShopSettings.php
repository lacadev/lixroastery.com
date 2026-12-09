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
        add_filter('woocommerce_admin_settings_sanitize_option_lix_vtp_token', [$this, 'sanitizeVtpToken'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_vtp_password', [$this, 'sanitizeVtpPassword'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_vtp_services', [$this, 'sanitizeVtpServices'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_dhl_api_secret', [$this, 'sanitizeDhlApiSecret'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_dhl_products', [$this, 'sanitizeDhlProducts'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_ups_client_secret', [$this, 'sanitizeUpsClientSecret'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_ups_shipper_number', [$this, 'sanitizeUpsShipperNumber'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_lix_ups_services', [$this, 'sanitizeUpsServices'], 10, 3);
        add_action('woocommerce_update_options_advanced_' . self::SECTION_ID, [$this, 'afterSaveSettings'], 20);
    }

    /**
     * Dọn cache OAuth token UPS mỗi khi admin lưu trang cài đặt Lix (tránh dùng token của app/tài khoản cũ).
     */
    public function afterSaveSettings(): void
    {
        if (class_exists('LixUpsClient')) {
            LixUpsClient::clearAllTokenCaches();
        }
    }

    /**
     * Đọc option có prefix `lix_shop_`, `lix_ship_`, `lix_ghn_`, `lix_vtp_`, `lix_dhl_` hoặc `lix_ups_`.
     *
     * @param string $key     Tên option (tự thêm `lix_shop_` nếu chưa có tiền tố).
     * @param mixed  $default Giá trị mặc định khi chưa lưu trong DB.
     * @return mixed
     */
    public static function get(string $key, $default = '')
    {
        $has_prefix = strpos($key, 'lix_shop_') === 0
            || strpos($key, 'lix_ship_') === 0
            || strpos($key, 'lix_ghn_') === 0
            || strpos($key, 'lix_vtp_') === 0
            || strpos($key, 'lix_viettelpost_') === 0
            || strpos($key, 'lix_dhl_') === 0
            || strpos($key, 'lix_ups_') === 0;
        $option_name = $has_prefix ? $key : 'lix_shop_' . $key;
        $value = get_option($option_name, false);

        return $value === false ? $default : $value;
    }

    /**
     * ID trang tra cứu đơn hàng (chứa shortcode `[woocommerce_order_tracking]`).
     */
    public static function trackingPageId(): int
    {
        return absint(self::get('lix_shop_tracking_page_id', 0));
    }

    /**
     * Lấy URL trang tra cứu đơn hàng theo ngôn ngữ (hỗ trợ Polylang).
     *
     * - Trang chưa chọn, không tồn tại hoặc không ở trạng thái `publish` → trả rỗng.
     * - Khi có Polylang: dùng `pll_get_post($id, $slug)` theo `$lang` (chấp nhận cả slug `en`/`vi`
     *   lẫn locale `en_US`/`vi_VN`), nếu chưa có bản dịch publish thì rơi về trang gốc.
     * - Trang thiếu shortcode `[woocommerce_order_tracking]` vẫn trả URL (health check sẽ cảnh báo riêng).
     */
    public static function trackingPageUrl(?string $lang = null): string
    {
        $id = self::trackingPageId();
        if ($id <= 0) {
            return '';
        }

        if (function_exists('pll_get_post')) {
            $slug = '';
            if ($lang !== null && trim($lang) !== '') {
                $clean = strtolower(trim($lang));
                $slug = strpos($clean, '_') !== false ? explode('_', $clean)[0] : $clean;
                $slug = sanitize_key($slug);
            } elseif (function_exists('pll_current_language')) {
                $cur = pll_current_language('slug');
                if (is_string($cur) && $cur !== '') {
                    $slug = sanitize_key($cur);
                }
            }

            if ($slug !== '') {
                $translated_id = absint(pll_get_post($id, $slug));
                if ($translated_id > 0 && get_post_status($translated_id) === 'publish') {
                    $id = $translated_id;
                }
            }
        }

        $post = get_post($id);
        if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
            return '';
        }

        $url = get_permalink($post);

        return is_string($url) ? $url : '';
    }

    /**
     * Thông tin người gửi quốc tế (tiếng Anh không dấu, quốc gia cố định VN).
     *
     * @return array{
     *     company: string,
     *     contact: string,
     *     phone: string,
     *     email: string,
     *     address_1: string,
     *     address_2: string,
     *     city: string,
     *     postcode: string,
     *     state: string,
     *     country: string,
     *     tax_id: string
     * }
     */
    public static function intlShipper(): array
    {
        return [
            'company'   => trim(sanitize_text_field((string) self::get('lix_ship_intl_company', ''))),
            'contact'   => trim(sanitize_text_field((string) self::get('lix_ship_intl_contact', ''))),
            'phone'     => trim(sanitize_text_field((string) self::get('lix_ship_intl_phone', ''))),
            'email'     => sanitize_email((string) self::get('lix_ship_intl_email', '')),
            'address_1' => trim(sanitize_text_field((string) self::get('lix_ship_intl_address_1', ''))),
            'address_2' => trim(sanitize_text_field((string) self::get('lix_ship_intl_address_2', ''))),
            'city'      => trim(sanitize_text_field((string) self::get('lix_ship_intl_city', ''))),
            'postcode'  => trim(sanitize_text_field((string) self::get('lix_ship_intl_postcode', ''))),
            'state'     => trim(sanitize_text_field((string) self::get('lix_ship_intl_state', ''))),
            'country'   => 'VN',
            'tax_id'    => trim(sanitize_text_field((string) self::get('lix_ship_intl_tax_id', ''))),
        ];
    }

    /**
     * Điều kiện giao hàng Incoterm quốc tế (`DAP` mặc định hoặc `DDP`).
     */
    public static function intlIncoterm(): string
    {
        $val = strtoupper(trim((string) self::get('lix_ship_intl_incoterm', 'DAP')));

        return $val === 'DDP' ? 'DDP' : 'DAP';
    }

    /**
     * Phần trăm phụ phí cước quốc tế (mặc định 10%, giới hạn 0–100%).
     */
    public static function intlSurchargePct(): float
    {
        $raw = self::get('lix_ship_intl_surcharge_pct', 10);
        if ($raw === '' || $raw === null) {
            return 0.0;
        }

        return max(0.0, min(100.0, (float) $raw));
    }

    /**
     * Danh sách mã quốc gia ISO2 bị chặn giao hàng quốc tế (in hoa).
     *
     * @return string[]
     */
    public static function intlBlockedCountries(): array
    {
        $raw = self::get('lix_ship_intl_blocked_countries', []);
        if (is_string($raw)) {
            $raw = $raw !== '' ? explode(',', $raw) : [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $codes = [];
        foreach ($raw as $code) {
            $clean = strtoupper(trim((string) $code));
            if (preg_match('/^[A-Z]{2}$/', $clean) === 1) {
                $codes[] = $clean;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Kiểm tra đã bật tích hợp DHL Express chưa.
     */
    public static function isDhlEnabled(): bool
    {
        return self::get('lix_dhl_enabled', 'no') === 'yes';
    }

    /**
     * Kiểm tra DHL Express đang ở chế độ sandbox (mặc định có).
     */
    public static function isDhlSandbox(): bool
    {
        return self::get('lix_dhl_sandbox', 'yes') === 'yes';
    }

    /**
     * Kiểm tra hằng số `LIX_DHL_API_KEY` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasDhlApiKeyConstant(): bool
    {
        return defined('LIX_DHL_API_KEY')
            && is_string(constant('LIX_DHL_API_KEY'))
            && trim((string) constant('LIX_DHL_API_KEY')) !== '';
    }

    /**
     * Lấy DHL Express API Key (ưu tiên hằng số `LIX_DHL_API_KEY`).
     */
    public static function dhlApiKey(): string
    {
        if (self::hasDhlApiKeyConstant()) {
            return trim((string) constant('LIX_DHL_API_KEY'));
        }

        return trim((string) self::get('lix_dhl_api_key', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_DHL_API_SECRET` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasDhlApiSecretConstant(): bool
    {
        return defined('LIX_DHL_API_SECRET')
            && is_string(constant('LIX_DHL_API_SECRET'))
            && trim((string) constant('LIX_DHL_API_SECRET')) !== '';
    }

    /**
     * Lấy DHL Express API Secret (ưu tiên hằng số `LIX_DHL_API_SECRET`).
     */
    public static function dhlApiSecret(): string
    {
        if (self::hasDhlApiSecretConstant()) {
            return trim((string) constant('LIX_DHL_API_SECRET'));
        }

        return trim((string) self::get('lix_dhl_api_secret', ''));
    }

    /**
     * Lấy số tài khoản shipper DHL Express (9 chữ số).
     */
    public static function dhlAccountNumber(): string
    {
        return trim(sanitize_text_field((string) self::get('lix_dhl_account_number', '')));
    }

    /**
     * URL API gốc MyDHL API theo chế độ sandbox/live.
     */
    public static function dhlBaseUrl(): string
    {
        return self::isDhlSandbox()
            ? 'https://express.api.dhl.com/mydhlapi/test/'
            : 'https://express.api.dhl.com/mydhlapi/';
    }

    /**
     * Danh sách mã sản phẩm DHL Express cho phép (VD: `['P']`; rỗng = hiển thị tất cả).
     *
     * @return string[]
     */
    public static function dhlAllowedProducts(): array
    {
        $raw = (string) self::get('lix_dhl_products', '');
        if (trim($raw) === '') {
            return [];
        }

        $codes = [];
        foreach (explode(',', $raw) as $part) {
            $clean = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($part)));
            if ($clean !== '') {
                $codes[] = $clean;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Có yêu cầu DHL tự sinh hoá đơn thương mại (commercial invoice PDF) khi tạo vận đơn không.
     */
    public static function isDhlInvoiceEnabled(): bool
    {
        return self::get('lix_dhl_invoice', 'yes') === 'yes';
    }

    /**
     * DHL Express sẵn sàng khi đã bật, có API key + secret + số tài khoản, đủ thông tin người gửi quốc tế
     * và có tỷ giá VND/USD > 0 (khi cửa hàng dùng VND).
     */
    public static function isDhlReady(): bool
    {
        if (
            !self::isDhlEnabled()
            || self::dhlApiKey() === ''
            || self::dhlApiSecret() === ''
            || self::dhlAccountNumber() === ''
        ) {
            return false;
        }

        $shipper = self::intlShipper();
        foreach (['company', 'phone', 'address_1', 'city', 'postcode'] as $req_key) {
            if ($shipper[$req_key] === '') {
                return false;
            }
        }

        if (class_exists('LixMoney') && LixMoney::storeCurrency() === 'VND' && LixMoney::usdVndRate() <= 0) {
            return false;
        }

        return true;
    }

    /**
     * Giữ nguyên DHL API Secret cũ khi admin lưu trang cài đặt mà để trống ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeDhlApiSecret($value, $option, $raw_value): string
    {
        if (self::hasDhlApiSecretConstant()) {
            return (string) get_option('lix_dhl_api_secret', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_dhl_api_secret', '');
        }

        return $trimmed;
    }

    /**
     * Chuẩn hoá danh sách mã sản phẩm DHL: in hoa, chỉ `[A-Z0-9]`, bỏ trùng.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeDhlProducts($value, $option, $raw_value): string
    {
        $parts = explode(',', (string) $raw_value);
        $clean = [];
        foreach ($parts as $part) {
            $code = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($part)));
            if ($code !== '') {
                $clean[] = $code;
            }
        }

        return implode(',', array_values(array_unique($clean)));
    }

    /**
     * Kiểm tra đã bật tích hợp UPS chưa.
     */
    public static function isUpsEnabled(): bool
    {
        return self::get('lix_ups_enabled', 'no') === 'yes';
    }

    /**
     * Kiểm tra UPS đang ở chế độ sandbox CIE (mặc định có).
     */
    public static function isUpsSandbox(): bool
    {
        return self::get('lix_ups_sandbox', 'yes') === 'yes';
    }

    /**
     * Kiểm tra hằng số `LIX_UPS_CLIENT_ID` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasUpsClientIdConstant(): bool
    {
        return defined('LIX_UPS_CLIENT_ID')
            && is_string(constant('LIX_UPS_CLIENT_ID'))
            && trim((string) constant('LIX_UPS_CLIENT_ID')) !== '';
    }

    /**
     * Lấy UPS OAuth Client ID (ưu tiên hằng số `LIX_UPS_CLIENT_ID`).
     */
    public static function upsClientId(): string
    {
        if (self::hasUpsClientIdConstant()) {
            return trim((string) constant('LIX_UPS_CLIENT_ID'));
        }

        return trim((string) self::get('lix_ups_client_id', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_UPS_CLIENT_SECRET` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasUpsClientSecretConstant(): bool
    {
        return defined('LIX_UPS_CLIENT_SECRET')
            && is_string(constant('LIX_UPS_CLIENT_SECRET'))
            && trim((string) constant('LIX_UPS_CLIENT_SECRET')) !== '';
    }

    /**
     * Lấy UPS OAuth Client Secret (ưu tiên hằng số `LIX_UPS_CLIENT_SECRET`).
     */
    public static function upsClientSecret(): string
    {
        if (self::hasUpsClientSecretConstant()) {
            return trim((string) constant('LIX_UPS_CLIENT_SECRET'));
        }

        return trim((string) self::get('lix_ups_client_secret', ''));
    }

    /**
     * Lấy mã tài khoản shipper UPS (6 ký tự chữ và số in hoa).
     */
    public static function upsShipperNumber(): string
    {
        $raw = strtoupper(trim((string) self::get('lix_ups_shipper_number', '')));

        return substr((string) preg_replace('/[^A-Z0-9]/', '', $raw), 0, 6);
    }

    /**
     * Host gốc UPS API theo chế độ CIE (sandbox) hoặc production.
     */
    public static function upsBaseUrl(): string
    {
        return self::isUpsSandbox()
            ? 'https://wwwcie.ups.com'
            : 'https://onlinetools.ups.com';
    }

    /**
     * Danh sách mã dịch vụ UPS cho phép (VD: `['65', '07']`; rỗng = hiển thị tất cả).
     *
     * @return string[]
     */
    public static function upsAllowedServices(): array
    {
        $raw = (string) self::get('lix_ups_services', '');
        if (trim($raw) === '') {
            return [];
        }

        $codes = [];
        foreach (explode(',', $raw) as $part) {
            $clean = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($part)));
            if ($clean !== '') {
                $codes[] = $clean;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Có yêu cầu và sử dụng giá thoả thuận (Negotiated Rates) của tài khoản UPS không.
     */
    public static function isUpsNegotiated(): bool
    {
        return self::get('lix_ups_negotiated', 'no') === 'yes';
    }

    /**
     * UPS sẵn sàng khi đã bật, có Client ID + Client Secret + Shipper Number, đủ thông tin người gửi quốc tế
     * (`company`, `phone`, `address_1`, `city`, `country`) và có tỷ giá VND/USD > 0 (khi cửa hàng dùng VND).
     */
    public static function isUpsReady(): bool
    {
        if (
            !self::isUpsEnabled()
            || self::upsClientId() === ''
            || self::upsClientSecret() === ''
            || self::upsShipperNumber() === ''
        ) {
            return false;
        }

        $shipper = self::intlShipper();
        foreach (['company', 'phone', 'address_1', 'city', 'country'] as $req_key) {
            if ($shipper[$req_key] === '') {
                return false;
            }
        }

        if (class_exists('LixMoney') && LixMoney::storeCurrency() === 'VND' && LixMoney::usdVndRate() <= 0) {
            return false;
        }

        return true;
    }

    /**
     * Giữ nguyên UPS Client Secret cũ khi admin lưu trang cài đặt mà để trống ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeUpsClientSecret($value, $option, $raw_value): string
    {
        if (class_exists('LixUpsClient')) {
            LixUpsClient::clearTokenCache();
        }

        if (self::hasUpsClientSecretConstant()) {
            return (string) get_option('lix_ups_client_secret', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_ups_client_secret', '');
        }

        return $trimmed;
    }

    /**
     * Chuẩn hoá Shipper Number UPS: in hoa, chỉ giữ `[A-Z0-9]`, tối đa 6 ký tự.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeUpsShipperNumber($value, $option, $raw_value): string
    {
        if (class_exists('LixUpsClient')) {
            LixUpsClient::clearTokenCache();
        }

        $clean = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $raw_value)));

        return substr($clean, 0, 6);
    }

    /**
     * Chuẩn hoá danh sách mã dịch vụ UPS: in hoa, chỉ `[A-Z0-9]`, bỏ trùng.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeUpsServices($value, $option, $raw_value): string
    {
        $parts = explode(',', (string) $raw_value);
        $clean = [];
        foreach ($parts as $part) {
            $code = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($part)));
            if ($code !== '') {
                $clean[] = $code;
            }
        }

        return implode(',', array_values(array_unique($clean)));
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
     * Dữ liệu địa chỉ hành chính VN ở checkout dùng master-data GHN nên sẵn sàng
     * khi đã có GHN Token + Shop ID (KHÔNG phụ thuộc cờ bật giao GHN).
     */
    public static function isVnAddressReady(): bool
    {
        return self::ghnToken() !== '' && self::ghnShopId() > 0;
    }

    /**
     * GHN chỉ sẵn sàng khi đã bật, có token, shop_id và địa chỉ kho gửi hợp lệ.
     */
    public static function isGhnReady(): bool
    {
        if (!self::isGhnEnabled() || !self::isVnAddressReady()) {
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
     * Secret webhook dùng chung theo mã hãng (`lix_{carrier}_webhook_secret`, tự sinh 32 ký tự lần đầu).
     */
    public static function webhookSecret(string $carrier_id): string
    {
        $slug = sanitize_key($carrier_id);
        if ($slug === '') {
            return '';
        }

        $option_key = 'lix_' . $slug . '_webhook_secret';
        $secret = trim((string) get_option($option_key, ''));
        if ($secret === '') {
            $secret = wp_generate_password(32, false);
            update_option($option_key, $secret, false);
        }

        return $secret;
    }

    /**
     * Secret webhook GHN (giữ tương thích, gọi lại `webhookSecret('ghn')`).
     */
    public static function ghnWebhookSecret(): string
    {
        return self::webhookSecret('ghn');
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
     * Kiểm tra đã bật tích hợp Viettel Post chưa.
     */
    public static function isVtpEnabled(): bool
    {
        return self::get('lix_vtp_enabled', 'no') === 'yes';
    }

    /**
     * Kiểm tra Viettel Post đang ở chế độ sandbox (mặc định có).
     */
    public static function isVtpSandbox(): bool
    {
        return self::get('lix_vtp_sandbox', 'yes') === 'yes';
    }

    /**
     * URL API gốc của Viettel Post theo chế độ sandbox/live.
     */
    public static function vtpBaseUrl(): string
    {
        return self::isVtpSandbox()
            ? 'https://partnerdev.viettelpost.vn/v2/'
            : 'https://partner.viettelpost.vn/v2/';
    }

    /**
     * Kiểm tra hằng số `LIX_VTP_TOKEN` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasVtpTokenConstant(): bool
    {
        return defined('LIX_VTP_TOKEN')
            && is_string(constant('LIX_VTP_TOKEN'))
            && trim((string) constant('LIX_VTP_TOKEN')) !== '';
    }

    /**
     * Lấy Viettel Post Token dài hạn (ưu tiên hằng số `LIX_VTP_TOKEN`).
     */
    public static function vtpToken(): string
    {
        if (self::hasVtpTokenConstant()) {
            return trim((string) constant('LIX_VTP_TOKEN'));
        }

        return trim((string) self::get('lix_vtp_token', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_VTP_USERNAME` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasVtpUsernameConstant(): bool
    {
        return defined('LIX_VTP_USERNAME')
            && is_string(constant('LIX_VTP_USERNAME'))
            && trim((string) constant('LIX_VTP_USERNAME')) !== '';
    }

    /**
     * Lấy tài khoản đăng nhập Viettel Post (ưu tiên hằng số `LIX_VTP_USERNAME`).
     */
    public static function vtpUsername(): string
    {
        if (self::hasVtpUsernameConstant()) {
            return trim((string) constant('LIX_VTP_USERNAME'));
        }

        return trim((string) self::get('lix_vtp_username', ''));
    }

    /**
     * Kiểm tra hằng số `LIX_VTP_PASSWORD` có được khai báo hợp lệ trong wp-config.php không.
     */
    public static function hasVtpPasswordConstant(): bool
    {
        return defined('LIX_VTP_PASSWORD')
            && is_string(constant('LIX_VTP_PASSWORD'))
            && trim((string) constant('LIX_VTP_PASSWORD')) !== '';
    }

    /**
     * Lấy mật khẩu đăng nhập Viettel Post (ưu tiên hằng số `LIX_VTP_PASSWORD`).
     */
    public static function vtpPassword(): string
    {
        if (self::hasVtpPasswordConstant()) {
            return trim((string) constant('LIX_VTP_PASSWORD'));
        }

        return trim((string) self::get('lix_vtp_password', ''));
    }

    /**
     * Kiểm tra đã cấu hình ít nhất 1 cách xác thực Viettel Post (token dài hạn hoặc user + pass).
     */
    public static function hasVtpAuth(): bool
    {
        return self::vtpToken() !== ''
            || (self::vtpUsername() !== '' && self::vtpPassword() !== '');
    }

    /**
     * Lấy mã kho gửi Viettel Post (`GROUPADDRESS_ID`).
     */
    public static function vtpInventoryId(): int
    {
        return absint(self::get('lix_vtp_inventory_id', 0));
    }

    /**
     * Danh sách mã dịch vụ Viettel Post cho phép (mảng rỗng = hiển thị tất cả).
     *
     * @return string[]
     */
    public static function vtpAllowedServices(): array
    {
        $raw = (string) self::get('lix_vtp_services', '');
        if (trim($raw) === '') {
            return [];
        }

        $codes = [];
        foreach (explode(',', $raw) as $part) {
            $clean = (string) preg_replace('/[^A-Z0-9_]/', '', strtoupper(trim($part)));
            if ($clean !== '') {
                $codes[] = $clean;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Ghi chú giao hàng gửi kèm vận đơn Viettel Post.
     */
    public static function vtpOrderNote(): string
    {
        return sanitize_text_field((string) self::get('lix_vtp_order_note', ''));
    }

    /**
     * Secret webhook Viettel Post (dùng chung `webhookSecret('viettelpost')`).
     */
    public static function vtpWebhookSecret(): string
    {
        return self::webhookSecret('viettelpost');
    }

    /**
     * Viettel Post sẵn sàng khi đã bật, có xác thực, có mã kho và nguồn địa chỉ VN sẵn sàng.
     */
    public static function isVtpReady(): bool
    {
        return self::isVtpEnabled()
            && self::hasVtpAuth()
            && self::vtpInventoryId() > 0
            && self::isVnAddressReady();
    }

    /**
     * Giữ nguyên Viettel Post token cũ khi admin lưu trang cài đặt mà để trống ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeVtpToken($value, $option, $raw_value): string
    {
        if (self::hasVtpTokenConstant()) {
            return (string) get_option('lix_vtp_token', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_vtp_token', '');
        }

        return sanitize_text_field($trimmed);
    }

    /**
     * Giữ nguyên mật khẩu Viettel Post cũ khi admin lưu trang cài đặt mà để trống ô password.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeVtpPassword($value, $option, $raw_value): string
    {
        if (self::hasVtpPasswordConstant()) {
            return (string) get_option('lix_vtp_password', '');
        }

        $trimmed = trim((string) $raw_value);
        if ($trimmed === '') {
            return (string) get_option('lix_vtp_password', '');
        }

        return $trimmed;
    }

    /**
     * Chuẩn hoá danh sách mã dịch vụ Viettel Post: in hoa, chỉ `[A-Z0-9_]`, bỏ trùng.
     *
     * @param mixed                $value
     * @param array<string, mixed> $option
     * @param mixed                $raw_value
     */
    public function sanitizeVtpServices($value, $option, $raw_value): string
    {
        $parts = explode(',', (string) $raw_value);
        $clean = [];
        foreach ($parts as $part) {
            $code = (string) preg_replace('/[^A-Z0-9_]/', '', strtoupper(trim($part)));
            if ($code !== '') {
                $clean[] = $code;
            }
        }

        return implode(',', array_values(array_unique($clean)));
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
                'title'    => __('Trang tra cứu đơn hàng', 'laca'),
                'desc'     => __('Trang có shortcode [woocommerce_order_tracking]. Để trống nếu chưa có.', 'laca'),
                'id'       => 'lix_shop_tracking_page_id',
                'type'     => 'single_select_page',
                'default'  => '',
                'class'    => 'wc-enhanced-select-nostd',
                'css'      => 'min-width: 300px;',
                'desc_tip' => false,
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
            ...$this->vtpSettings(),
            ...$this->intlShippingSettings(),
            ...$this->dhlSettings(),
            ...$this->upsSettings(),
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
                'desc'    => __('Chỉ áp dụng cho đơn đã chọn phương thức vận chuyển API hợp lệ; chạy nền qua Action Scheduler.', 'laca'),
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
     * Nhóm cài đặt "Viettel Post".
     *
     * @return array<int, array<string, mixed>>
     */
    private function vtpSettings(): array
    {
        $secret = self::vtpWebhookSecret();
        $webhook_url = esc_html(rest_url('lix/v1/webhook/viettelpost'));
        $vtp_desc = sprintf(
            /* translators: %s: URL webhook Viettel Post */
            __('Kết nối API Viettel Post. Cần nhập token + ShopID GHN để có danh sách Tỉnh/Quận/Phường (dù không bật giao GHN). URL webhook: %s — Khai báo URL này ở trang đối tác Viettel Post và nhập chuỗi bí mật bên dưới vào ô Token webhook.', 'laca'),
            '<code>' . $webhook_url . '</code>'
        );

        return [
            [
                'title' => __('Viettel Post', 'laca'),
                'type'  => 'title',
                'desc'  => $vtp_desc,
                'id'    => 'lix_vtp_section_title',
            ],
            [
                'title'   => __('Bật tích hợp Viettel Post', 'laca'),
                'desc'    => __('Kích hoạt báo giá Viettel Post ở checkout và tạo vận đơn Viettel Post.', 'laca'),
                'id'      => 'lix_vtp_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => __('Chế độ Sandbox (thử nghiệm)', 'laca'),
                'desc'    => __('Gọi môi trường thử nghiệm partnerdev.viettelpost.vn thay vì partner.viettelpost.vn.', 'laca'),
                'id'      => 'lix_vtp_sandbox',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            $this->vtpTokenField(),
            $this->vtpUsernameField(),
            $this->vtpPasswordField(),
            $this->vtpInventoryField(),
            [
                'title'       => __('Mã dịch vụ Viettel Post cho phép', 'laca'),
                'desc'        => __('Tuỳ chọn, phân cách bằng dấu phẩy (VD: VCN,VTK). Để trống để hiển thị tất cả dịch vụ Viettel Post trả về.', 'laca'),
                'id'          => 'lix_vtp_services',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'VCN,VTK',
                'css'         => 'min-width: 240px;',
            ],
            [
                'title'   => __('Ghi chú giao hàng Viettel Post', 'laca'),
                'desc'    => __('Tuỳ chọn — gửi kèm trường ORDER_NOTE khi tạo vận đơn Viettel Post.', 'laca'),
                'id'      => 'lix_vtp_order_note',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 320px;',
            ],
            [
                'title'             => __('Khoá bí mật webhook Viettel Post', 'laca'),
                'desc'              => __('Khai báo URL ở trên tại trang đối tác Viettel Post và nhập chuỗi bí mật này vào ô Token webhook.', 'laca'),
                'id'                => 'lix_viettelpost_webhook_secret',
                'type'              => 'text',
                'value'             => $secret,
                'default'           => $secret,
                'css'               => 'min-width: 320px;',
                'custom_attributes' => [
                    'readonly' => 'readonly',
                ],
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_vtp_section_end',
            ],
        ];
    }

    /**
     * Nhóm cài đặt "Vận chuyển quốc tế – người gửi & hải quan".
     *
     * @return array<int, array<string, mixed>>
     */
    private function intlShippingSettings(): array
    {
        return [
            [
                'title' => __('Vận chuyển quốc tế – người gửi & hải quan', 'laca'),
                'type'  => 'title',
                'desc'  => __('Nhập thông tin người gửi bằng tiếng Anh không dấu để in lên nhãn và hoá đơn thương mại (quốc gia xuất khẩu cố định là VN). Tỷ giá quy đổi dùng chung ô "Tỷ giá VND/USD" ở nhóm trên — nếu để trống tỷ giá sẽ không thể báo giá quốc tế.', 'laca'),
                'id'    => 'lix_ship_intl_section_title',
            ],
            [
                'title'       => __('Tên công ty gửi hàng (EN)', 'laca'),
                'id'          => 'lix_ship_intl_company',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'Lix Coffee Roastery',
                'css'         => 'min-width: 300px;',
            ],
            [
                'title'       => __('Người liên hệ (EN)', 'laca'),
                'id'          => 'lix_ship_intl_contact',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'Nguyen Van A',
                'css'         => 'min-width: 260px;',
            ],
            [
                'title'       => __('Số điện thoại quốc tế', 'laca'),
                'desc'        => __('Gồm mã vùng quốc tế, ví dụ: +84901234567.', 'laca'),
                'id'          => 'lix_ship_intl_phone',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => '+84901234567',
                'css'         => 'width: 220px;',
            ],
            [
                'title'   => __('Email người gửi', 'laca'),
                'id'      => 'lix_ship_intl_email',
                'type'    => 'email',
                'default' => '',
                'css'     => 'min-width: 280px;',
            ],
            [
                'title'       => __('Địa chỉ dòng 1 (EN)', 'laca'),
                'id'          => 'lix_ship_intl_address_1',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => '123 Le Loi Street, District 1',
                'css'         => 'min-width: 380px;',
            ],
            [
                'title'   => __('Địa chỉ dòng 2 (EN, tuỳ chọn)', 'laca'),
                'id'      => 'lix_ship_intl_address_2',
                'type'    => 'text',
                'default' => '',
                'css'     => 'min-width: 380px;',
            ],
            [
                'title'       => __('Thành phố (EN)', 'laca'),
                'id'          => 'lix_ship_intl_city',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'Ho Chi Minh City',
                'css'         => 'width: 240px;',
            ],
            [
                'title'       => __('Mã bưu chính (Postcode)', 'laca'),
                'id'          => 'lix_ship_intl_postcode',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => '700000',
                'css'         => 'width: 140px;',
            ],
            [
                'title'   => __('Tỉnh/Bang (EN, tuỳ chọn)', 'laca'),
                'desc'    => __('Quốc gia xuất khẩu cố định là Việt Nam (VN).', 'laca'),
                'id'      => 'lix_ship_intl_state',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 200px;',
            ],
            [
                'title'   => __('Mã số thuế người xuất khẩu (Tax ID / VAT)', 'laca'),
                'desc'    => __('Tuỳ chọn — in lên hoá đơn thương mại khi khai báo hải quan.', 'laca'),
                'id'      => 'lix_ship_intl_tax_id',
                'type'    => 'text',
                'default' => '',
                'css'     => 'width: 220px;',
            ],
            [
                'title'   => __('Điều kiện giao hàng (Incoterm)', 'laca'),
                'desc'    => __('DAP: người nhận trả thuế nhập khẩu tại nước đến. DDP: người gửi trả thuế nhập khẩu (DHL tính thêm dịch vụ DD).', 'laca'),
                'id'      => 'lix_ship_intl_incoterm',
                'type'    => 'select',
                'default' => 'DAP',
                'options' => [
                    'DAP' => __('DAP – Người nhận chịu thuế nhập khẩu (mặc định)', 'laca'),
                    'DDP' => __('DDP – Người gửi chịu thuế nhập khẩu', 'laca'),
                ],
            ],
            [
                'title'             => __('Phụ phí dự phòng cước quốc tế (%)', 'laca'),
                'desc'              => __('Cộng thêm vào cước hãng quy đổi sang VND để dự phòng biến động tỷ giá/phụ phí nhiên liệu (0–100%).', 'laca'),
                'id'                => 'lix_ship_intl_surcharge_pct',
                'type'              => 'number',
                'default'           => '10',
                'css'               => 'width: 100px;',
                'custom_attributes' => [
                    'min'  => '0',
                    'max'  => '100',
                    'step' => '0.1',
                ],
            ],
            [
                'title'   => __('Quốc gia chặn giao hàng quốc tế', 'laca'),
                'desc'    => __('Không hiển thị phương thức vận chuyển quốc tế cho các quốc gia được chọn.', 'laca'),
                'id'      => 'lix_ship_intl_blocked_countries',
                'type'    => 'multi_select_countries',
                'default' => [],
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_ship_intl_section_end',
            ],
        ];
    }

    /**
     * Nhóm cài đặt "DHL Express".
     *
     * @return array<int, array<string, mixed>>
     */
    private function dhlSettings(): array
    {
        return [
            [
                'title' => __('DHL Express (MyDHL API)', 'laca'),
                'type'  => 'title',
                'desc'  => __('Kết nối MyDHL API để báo giá quốc tế, tạo vận đơn kèm nhãn PDF / hoá đơn thương mại và tự động theo dõi hành trình định kỳ mỗi 6 giờ (MyDHL không có webhook đẩy).', 'laca'),
                'id'    => 'lix_dhl_section_title',
            ],
            [
                'title'   => __('Bật tích hợp DHL Express', 'laca'),
                'desc'    => __('Kích hoạt báo giá DHL Express ở checkout quốc tế và tạo vận đơn DHL trong quản trị đơn hàng.', 'laca'),
                'id'      => 'lix_dhl_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => __('Chế độ Sandbox (thử nghiệm)', 'laca'),
                'desc'    => __('Gọi môi trường thử nghiệm express.api.dhl.com/mydhlapi/test thay vì môi trường thật.', 'laca'),
                'id'      => 'lix_dhl_sandbox',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            $this->dhlApiKeyField(),
            $this->dhlApiSecretField(),
            [
                'title'       => __('Số tài khoản DHL Express (Account Number)', 'laca'),
                'desc'        => __('Mã tài khoản shipper 9 chữ số do DHL Express cấp.', 'laca'),
                'id'          => 'lix_dhl_account_number',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => '123456789',
                'css'         => 'width: 180px;',
            ],
            [
                'title'       => __('Mã sản phẩm DHL cho phép', 'laca'),
                'desc'        => __('Tuỳ chọn, phân cách bằng dấu phẩy (VD: P = Express Worldwide). Để trống để hiển thị tất cả gói dịch vụ DHL trả về.', 'laca'),
                'id'          => 'lix_dhl_products',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'P',
                'css'         => 'min-width: 240px;',
            ],
            [
                'title'   => __('Sinh hoá đơn thương mại (Commercial Invoice)', 'laca'),
                'desc'    => __('Yêu cầu DHL Express tự tạo file PDF hoá đơn thương mại kèm theo nhãn vận đơn.', 'laca'),
                'id'      => 'lix_dhl_invoice',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_dhl_section_end',
            ],
        ];
    }

    /**
     * Nhóm cài đặt "UPS".
     *
     * @return array<int, array<string, mixed>>
     */
    private function upsSettings(): array
    {
        return [
            [
                'title' => __('UPS (OAuth2 REST API)', 'laca'),
                'type'  => 'title',
                'desc'  => __('Kết nối UPS REST API (OAuth2 Client Credentials) để báo giá quốc tế, tạo vận đơn kèm nhãn GIF 4×6 / hoá đơn thương mại PDF, huỷ vận đơn trước khi quét và tự động cập nhật hành trình định kỳ mỗi 6 giờ. Tạo ứng dụng lấy Client ID và Client Secret tại developer.ups.com › Apps.', 'laca'),
                'id'    => 'lix_ups_section_title',
            ],
            [
                'title'   => __('Bật tích hợp UPS', 'laca'),
                'desc'    => __('Kích hoạt báo giá UPS ở checkout quốc tế và tạo vận đơn UPS trong quản trị đơn hàng.', 'laca'),
                'id'      => 'lix_ups_enabled',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'title'   => __('Chế độ Sandbox (CIE)', 'laca'),
                'desc'    => __('Gọi môi trường thử nghiệm wwwcie.ups.com thay vì onlinetools.ups.com.', 'laca'),
                'id'      => 'lix_ups_sandbox',
                'type'    => 'checkbox',
                'default' => 'yes',
            ],
            $this->upsClientIdField(),
            $this->upsClientSecretField(),
            [
                'title'       => __('Mã tài khoản gửi hàng UPS (Shipper Number)', 'laca'),
                'desc'        => __('Mã tài khoản UPS gồm 6 ký tự chữ và số (tự động chuyển in hoa).', 'laca'),
                'id'          => 'lix_ups_shipper_number',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => 'A12345',
                'css'         => 'width: 140px;',
                'custom_attributes' => [
                    'maxlength' => '6',
                ],
            ],
            [
                'title'       => __('Mã dịch vụ UPS cho phép', 'laca'),
                'desc'        => __('Tuỳ chọn, phân cách bằng dấu phẩy (VD: 65,07). Để trống để hiển thị tất cả gói dịch vụ UPS trả về.', 'laca'),
                'id'          => 'lix_ups_services',
                'type'        => 'text',
                'default'     => '',
                'placeholder' => '65,07',
                'css'         => 'min-width: 240px;',
            ],
            [
                'title'   => __('Dùng giá thoả thuận (Negotiated Rates)', 'laca'),
                'desc'    => __('Yêu cầu và áp dụng mức cước thoả thuận theo hợp đồng nếu tài khoản UPS có hỗ trợ.', 'laca'),
                'id'      => 'lix_ups_negotiated',
                'type'    => 'checkbox',
                'default' => 'no',
            ],
            [
                'type' => 'sectionend',
                'id'   => 'lix_ups_section_end',
            ],
        ];
    }

    /**
     * Trường nhập UPS Client ID (ưu tiên hằng LIX_UPS_CLIENT_ID).
     *
     * @return array<string, mixed>
     */
    private function upsClientIdField(): array
    {
        if (self::hasUpsClientIdConstant()) {
            return [
                'title'             => __('UPS Client ID', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_UPS_CLIENT_ID trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_ups_client_id',
                'type'              => 'text',
                'value'             => '',
                'default'           => '',
                'css'               => 'min-width: 320px;',
                'custom_attributes' => [
                    'disabled' => 'disabled',
                ],
            ];
        }

        return [
            'title'   => __('UPS Client ID', 'laca'),
            'desc'    => __('Lấy tại developer.ups.com › Apps (hoặc khai báo hằng số LIX_UPS_CLIENT_ID trong wp-config.php).', 'laca'),
            'id'      => 'lix_ups_client_id',
            'type'    => 'text',
            'default' => '',
            'css'     => 'min-width: 320px;',
        ];
    }

    /**
     * Trường nhập UPS Client Secret (KHÔNG BAO GIỜ in giá trị ra HTML; ưu tiên LIX_UPS_CLIENT_SECRET).
     *
     * @return array<string, mixed>
     */
    private function upsClientSecretField(): array
    {
        if (self::hasUpsClientSecretConstant()) {
            return [
                'title'             => __('UPS Client Secret', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_UPS_CLIENT_SECRET trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_ups_client_secret',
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

        $has_saved = trim((string) get_option('lix_ups_client_secret', '')) !== '';
        $desc = $has_saved
            ? __('Đã lưu Client Secret. Để trống nếu không muốn thay đổi; có thể khai báo hằng số LIX_UPS_CLIENT_SECRET trong wp-config.php.', 'laca')
            : __('Lấy tại developer.ups.com › Apps (hoặc khai báo hằng số LIX_UPS_CLIENT_SECRET trong wp-config.php).', 'laca');

        return [
            'title'             => __('UPS Client Secret', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_ups_client_secret',
            'type'              => 'password',
            'value'             => '',
            'default'           => '',
            'placeholder'       => $has_saved ? '••••••••' : '',
            'css'               => 'min-width: 320px;',
            'custom_attributes' => [
                'autocomplete' => 'new-password',
            ],
        ];
    }

    /**
     * Trường nhập DHL API Key (ưu tiên hằng LIX_DHL_API_KEY).
     *
     * @return array<string, mixed>
     */
    private function dhlApiKeyField(): array
    {
        if (self::hasDhlApiKeyConstant()) {
            return [
                'title'             => __('DHL API Key', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_DHL_API_KEY trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_dhl_api_key',
                'type'              => 'text',
                'value'             => '',
                'default'           => '',
                'css'               => 'min-width: 320px;',
                'custom_attributes' => [
                    'disabled' => 'disabled',
                ],
            ];
        }

        return [
            'title'   => __('DHL API Key', 'laca'),
            'desc'    => __('API Key cấp trên DHL Developer Portal cho ứng dụng MyDHL API (hoặc khai báo hằng số LIX_DHL_API_KEY trong wp-config.php).', 'laca'),
            'id'      => 'lix_dhl_api_key',
            'type'    => 'text',
            'default' => '',
            'css'     => 'min-width: 320px;',
        ];
    }

    /**
     * Trường nhập DHL API Secret (KHÔNG BAO GIỜ in giá trị ra HTML; ưu tiên LIX_DHL_API_SECRET).
     *
     * @return array<string, mixed>
     */
    private function dhlApiSecretField(): array
    {
        if (self::hasDhlApiSecretConstant()) {
            return [
                'title'             => __('DHL API Secret', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_DHL_API_SECRET trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_dhl_api_secret',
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

        $has_saved = trim((string) get_option('lix_dhl_api_secret', '')) !== '';
        $desc = $has_saved
            ? __('Đã lưu API Secret. Để trống nếu không muốn thay đổi; có thể khai báo hằng số LIX_DHL_API_SECRET trong wp-config.php.', 'laca')
            : __('API Secret đi kèm API Key trên DHL Developer Portal (hoặc khai báo hằng số LIX_DHL_API_SECRET trong wp-config.php).', 'laca');

        return [
            'title'             => __('DHL API Secret', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_dhl_api_secret',
            'type'              => 'password',
            'value'             => '',
            'default'           => '',
            'placeholder'       => $has_saved ? '••••••••' : '',
            'css'               => 'min-width: 320px;',
            'custom_attributes' => [
                'autocomplete' => 'new-password',
            ],
        ];
    }

    /**
     * Trường nhập Viettel Post Token dài hạn (không in giá trị thật ra HTML; ưu tiên LIX_VTP_TOKEN).
     *
     * @return array<string, mixed>
     */
    private function vtpTokenField(): array
    {
        if (self::hasVtpTokenConstant()) {
            return [
                'title'             => __('Viettel Post Token dài hạn', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_VTP_TOKEN trong wp-config.php (ưu tiên hơn ô này và tài khoản/mật khẩu).', 'laca'),
                'id'                => 'lix_vtp_token',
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

        $saved = trim((string) get_option('lix_vtp_token', ''));
        $masked = $saved !== '' ? '••••' . substr($saved, -4) : '';
        $desc = $masked !== ''
            ? sprintf(
                /* translators: %s: 4 ký tự cuối đã che của Viettel Post token */
                __('Đã lưu token (%s). Để trống nếu không muốn thay đổi; ưu tiên hằng số LIX_VTP_TOKEN trong wp-config.php.', 'laca'),
                $masked
            )
            : __('Tuỳ chọn — nếu đã có token dài hạn từ đối tác Viettel Post (ưu tiên hơn tài khoản/mật khẩu).', 'laca');

        return [
            'title'             => __('Viettel Post Token dài hạn', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_vtp_token',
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
     * Trường nhập tài khoản đăng nhập Viettel Post (ưu tiên LIX_VTP_USERNAME).
     *
     * @return array<string, mixed>
     */
    private function vtpUsernameField(): array
    {
        if (self::hasVtpUsernameConstant()) {
            return [
                'title'             => __('Tài khoản Viettel Post', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_VTP_USERNAME trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_vtp_username',
                'type'              => 'text',
                'value'             => '',
                'default'           => '',
                'css'               => 'min-width: 260px;',
                'custom_attributes' => [
                    'disabled' => 'disabled',
                ],
            ];
        }

        return [
            'title'   => __('Tài khoản Viettel Post', 'laca'),
            'desc'    => __('Email / số điện thoại đăng nhập cổng đối tác Viettel Post (chỉ dùng khi không cấu hình token dài hạn).', 'laca'),
            'id'      => 'lix_vtp_username',
            'type'    => 'text',
            'default' => '',
            'css'     => 'min-width: 260px;',
        ];
    }

    /**
     * Trường nhập mật khẩu Viettel Post (KHÔNG BAO GIỜ in giá trị ra HTML; ưu tiên LIX_VTP_PASSWORD).
     *
     * @return array<string, mixed>
     */
    private function vtpPasswordField(): array
    {
        if (self::hasVtpPasswordConstant()) {
            return [
                'title'             => __('Mật khẩu Viettel Post', 'laca'),
                'desc'              => __('Đang dùng hằng số LIX_VTP_PASSWORD trong wp-config.php (ưu tiên hơn ô này).', 'laca'),
                'id'                => 'lix_vtp_password',
                'type'              => 'password',
                'value'             => '',
                'default'           => '',
                'css'               => 'min-width: 260px;',
                'custom_attributes' => [
                    'disabled'     => 'disabled',
                    'autocomplete' => 'off',
                ],
            ];
        }

        $has_saved = trim((string) get_option('lix_vtp_password', '')) !== '';
        $desc = $has_saved
            ? __('Đã lưu mật khẩu. Để trống nếu không muốn thay đổi; có thể khai báo hằng số LIX_VTP_PASSWORD trong wp-config.php.', 'laca')
            : __('Mật khẩu tài khoản đối tác Viettel Post (hoặc khai báo hằng số LIX_VTP_PASSWORD trong wp-config.php).', 'laca');

        return [
            'title'             => __('Mật khẩu Viettel Post', 'laca'),
            'desc'              => $desc,
            'id'                => 'lix_vtp_password',
            'type'              => 'password',
            'value'             => '',
            'default'           => '',
            'placeholder'       => $has_saved ? '••••••••' : '',
            'css'               => 'min-width: 260px;',
            'custom_attributes' => [
                'autocomplete' => 'new-password',
            ],
        ];
    }

    /**
     * Select kho gửi hàng Viettel Post (`GROUPADDRESS_ID`), chỉ gọi API khi đang ở trang cài đặt và đã có xác thực.
     *
     * @return array<string, mixed>
     */
    private function vtpInventoryField(): array
    {
        $saved_id = self::vtpInventoryId();
        $options = ['' => __('— Chọn kho gửi Viettel Post —', 'laca')];
        $desc = __('Danh sách kho lấy từ API Viettel Post (cache 1 ngày). Lưu thông tin xác thực trước rồi tải lại trang để chọn kho.', 'laca');

        if ($this->isOnSettingsPage() && self::hasVtpAuth() && class_exists('LixVtpClient')) {
            try {
                $inventories = LixVtpClient::listInventories();
                foreach ($inventories as $inv) {
                    $gid = absint($inv['GROUPADDRESS_ID'] ?? 0);
                    if ($gid <= 0) {
                        continue;
                    }
                    $name = sanitize_text_field((string) ($inv['NAME'] ?? ''));
                    $addr = sanitize_text_field((string) ($inv['ADDRESS'] ?? ''));
                    $label = trim($name . ($addr !== '' ? ' – ' . $addr : ''));
                    $options[(string) $gid] = ($label !== '' ? $label : __('Kho Viettel Post', 'laca')) . ' (#' . $gid . ')';
                }
            } catch (Throwable $e) {
                $options = ['' => __('— Không tải được danh sách kho —', 'laca')];
                $desc = sprintf(
                    /* translators: %s: nội dung lỗi khi tải danh sách kho Viettel Post */
                    __('Không tải được danh sách kho Viettel Post: %s', 'laca'),
                    $e->getMessage()
                );
            }
        }

        if ($saved_id > 0 && !isset($options[(string) $saved_id])) {
            $options[(string) $saved_id] = sprintf(
                /* translators: %d: mã kho Viettel Post đã lưu */
                __('Kho đã lưu (#%d)', 'laca'),
                $saved_id
            );
        }

        return [
            'title'   => __('Kho gửi hàng Viettel Post', 'laca'),
            'desc'    => $desc,
            'id'      => 'lix_vtp_inventory_id',
            'type'    => 'select',
            'default' => '',
            'options' => $options,
            'css'     => 'min-width: 320px;',
        ];
    }

    /**
     * Kiểm tra request hiện tại có đang mở đúng tab cài đặt Lix trong WooCommerce admin không.
     */
    private function isOnSettingsPage(): bool
    {
        if (!is_admin()) {
            return false;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Chỉ kiểm tra tên màn hình admin để quyết định nạp danh sách kho.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash((string) $_GET['section'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $page === 'wc-settings' && $section === self::SECTION_ID;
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
