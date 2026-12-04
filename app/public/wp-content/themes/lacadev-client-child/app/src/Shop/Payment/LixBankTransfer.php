<?php

/**
 * Mã nội dung chuyển khoản & mã QR VietQR cho đơn hàng thanh toán BACS.
 *
 * - Tạo mã tham chiếu không dấu, chỉ `[A-Z0-9]` (vd `LIX10235`) để Phase 2
 *   đối soát tự động bằng regex `/LIX\s?(\d+)/i`.
 * - Hiển thị ở 3 vị trí: trang cảm ơn (`woocommerce_thankyou_bacs` priority 5),
 *   email khách (`woocommerce_email_before_order_table` khi đơn `on-hold`),
 *   và My Account › Xem đơn (`woocommerce_view_order` khi đơn `on-hold`).
 * - KHÔNG sửa filter `woocommerce_bacs_accounts`; chỉ bổ sung khối riêng phía trên.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

class LixBankTransfer
{
    private const ALLOWED_TEMPLATES = ['compact2', 'compact', 'qr_only', 'print'];

    /**
     * Bảng ánh xạ các mã BIN ngân hàng Việt Nam phổ biến.
     *
     * @var array<string, string>
     */
    private const BANK_NAMES = [
        '970436' => 'Vietcombank',
        '970407' => 'Techcombank',
        '970418' => 'BIDV',
        '970415' => 'VietinBank',
        '970422' => 'MB Bank',
        '970416' => 'ACB',
        '970405' => 'Agribank',
        '970432' => 'VPBank',
        '970423' => 'TPBank',
        '970403' => 'Sacombank',
        '970441' => 'VIB',
        '970437' => 'HDBank',
        '970426' => 'MSB',
        '970448' => 'OCB',
        '970443' => 'SHB',
        '970428' => 'Nam A Bank',
        '970429' => 'SCB',
        '970431' => 'Eximbank',
        '970449' => 'LPBank',
        '970406' => 'DongA Bank',
        '970414' => 'OceanBank',
        '970454' => 'BVBank',
        '970452' => 'KienlongBank',
        '970438' => 'BaoViet Bank',
        '970419' => 'NCB',
        '970400' => 'Saigonbank',
        '970433' => 'VietBank',
        '970425' => 'ABBank',
        '970427' => 'VietABank',
        '970430' => 'PGBank',
        '970409' => 'BacA Bank',
        '970412' => 'PVcomBank',
        '970440' => 'SeABank',
        '970424' => 'Shinhan Bank',
        '970458' => 'UOB',
        '970457' => 'Woori Bank',
    ];

    public function __construct()
    {
        add_action('woocommerce_thankyou_bacs', [$this, 'renderThankyou'], 5, 1);
        add_action('woocommerce_email_before_order_table', [$this, 'renderEmail'], 10, 4);
        add_action('woocommerce_view_order', [$this, 'renderViewOrder'], 5, 1);
        add_action('rest_api_init', [$this, 'registerOrderStatusRoute']);
        add_filter('laca_rest_public_routes', [$this, 'allowPublicOrderStatusRoute']);
    }

    /**
     * Cho phép khách vãng lai (guest checkout) kiểm tra trạng thái đơn bằng order_key
     * khi parent theme bật chặn REST API với người chưa đăng nhập.
     *
     * @param string[] $routes
     * @return string[]
     */
    public function allowPublicOrderStatusRoute(array $routes): array
    {
        $routes[] = '/lix/v1/order-status';

        return $routes;
    }

    /**
     * REST endpoint nhẹ cho trang cảm ơn kiểm tra trạng thái thanh toán đơn hàng.
     * `GET /wp-json/lix/v1/order-status?order=<id>&key=<order_key>`
     */
    public function registerOrderStatusRoute(): void
    {
        register_rest_route(
            'lix/v1',
            '/order-status',
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'handleOrderStatusRequest'],
                'permission_callback' => '__return_true',
            ]
        );
    }

    /**
     * Xác thực `order_key` bằng `hash_equals` và chỉ trả `{paid, status}` (không lộ dữ liệu cá nhân).
     */
    public function handleOrderStatusRequest(WP_REST_Request $request): WP_REST_Response
    {
        nocache_headers();

        $order_id = absint($request->get_param('order'));
        $key = sanitize_text_field((string) $request->get_param('key'));
        $order = $order_id > 0 ? wc_get_order($order_id) : false;

        if (!$order instanceof WC_Order || $key === '' || !hash_equals((string) $order->get_order_key(), $key)) {
            $not_found = new WP_REST_Response(
                ['message' => __('Không tìm thấy đơn hàng.', 'laca')],
                404
            );
            $not_found->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            return $not_found;
        }

        $response = new WP_REST_Response(
            [
                'paid'   => $order->is_paid(),
                'status' => $order->get_status(),
            ],
            200
        );
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        return $response;
    }

    /**
     * Mã nội dung chuyển khoản chuẩn hoá: tiền tố + số đơn, chỉ `[A-Z0-9]`.
     */
    public static function reference(WC_Order $order): string
    {
        $raw_prefix = (string) LixShopSettings::get('lix_shop_order_code_prefix', 'LIX');
        $prefix = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($raw_prefix));
        if ($prefix === '') {
            $prefix = 'LIX';
        }

        $number = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $order->get_order_number()));

        return $prefix . $number;
    }

    /**
     * Lấy cấu hình tài khoản VietQR đã làm sạch.
     *
     * @return array{bin: string, account_no: string, account_name: string, template: string, bank_name: string}
     */
    public static function bankConfig(): array
    {
        $bin = (string) preg_replace('/[^0-9]/', '', (string) LixShopSettings::get('lix_shop_bank_bin', ''));
        $account_no = (string) preg_replace('/[^A-Za-z0-9]/', '', (string) LixShopSettings::get('lix_shop_bank_account_no', ''));
        $account_name = trim((string) LixShopSettings::get('lix_shop_bank_account_name', ''));
        $template = (string) LixShopSettings::get('lix_shop_bank_qr_template', 'compact2');
        if (!in_array($template, self::ALLOWED_TEMPLATES, true)) {
            $template = 'compact2';
        }

        return [
            'bin'          => $bin,
            'account_no'   => $account_no,
            'account_name' => $account_name,
            'template'     => $template,
            'bank_name'    => self::resolveBankName($bin),
        ];
    }

    /**
     * Tạo URL ảnh VietQR cho đơn BACS bằng tiền VND khi đủ 3 thông tin ngân hàng.
     * Trả về chuỗi rỗng nếu không đủ điều kiện.
     */
    public static function qrUrl(WC_Order $order): string
    {
        if ($order->get_payment_method() !== 'bacs') {
            return '';
        }

        if (strtoupper((string) $order->get_currency()) !== 'VND') {
            return '';
        }

        $cfg = self::bankConfig();
        if ($cfg['bin'] === '' || $cfg['account_no'] === '' || $cfg['account_name'] === '') {
            return '';
        }

        $base_url = sprintf(
            'https://img.vietqr.io/image/%s-%s-%s.png',
            rawurlencode($cfg['bin']),
            rawurlencode($cfg['account_no']),
            rawurlencode($cfg['template'])
        );

        return add_query_arg(
            [
                'amount'      => (int) round((float) $order->get_total()),
                'addInfo'     => self::reference($order),
                'accountName' => rawurlencode($cfg['account_name']),
            ],
            $base_url
        );
    }

    /**
     * In khối VietQR / mã chuyển khoản trên trang cảm ơn (TRƯỚC khối BACS mặc định của WC).
     *
     * @param int $order_id
     */
    public function renderThankyou($order_id): void
    {
        $order = wc_get_order((int) $order_id);
        if (!$order instanceof WC_Order || $order->get_payment_method() !== 'bacs') {
            return;
        }

        if ($order->is_paid() || $order->has_status(['failed', 'cancelled'])) {
            return;
        }

        $this->renderWebBlock($order);
    }

    /**
     * In khối VietQR / mã chuyển khoản trong My Account › Xem đơn khi đơn còn Tạm giữ.
     *
     * @param int $order_id
     */
    public function renderViewOrder($order_id): void
    {
        $order = wc_get_order((int) $order_id);
        if (!$order instanceof WC_Order || $order->get_payment_method() !== 'bacs' || !$order->has_status('on-hold')) {
            return;
        }

        $this->renderWebBlock($order);
    }

    /**
     * In khối VietQR / mã chuyển khoản trong email gửi khách khi đơn ở trạng thái Tạm giữ.
     *
     * @param WC_Order      $order
     * @param bool          $sent_to_admin
     * @param bool          $plain_text
     * @param WC_Email|null $email
     */
    public function renderEmail($order, $sent_to_admin, $plain_text, $email = null): void
    {
        if (!$order instanceof WC_Order || $sent_to_admin) {
            return;
        }

        if ($order->get_payment_method() !== 'bacs' || !$order->has_status('on-hold')) {
            return;
        }

        if ($plain_text) {
            $this->renderPlainEmailBlock($order);
            return;
        }

        $this->renderHtmlEmailBlock($order);
    }

    /**
     * Khối giao diện web (thank-you & My Account).
     */
    private function renderWebBlock(WC_Order $order): void
    {
        $reference = self::reference($order);
        $qr_url = self::qrUrl($order);
        $cfg = self::bankConfig();
        $copy_label = __('Sao chép', 'laca');
        $copied_label = __('Đã sao chép', 'laca');
        $status_url = add_query_arg(
            [
                'order' => $order->get_id(),
                'key'   => $order->get_order_key(),
            ],
            rest_url('lix/v1/order-status')
        );
        $paid_text = __('Đã nhận thanh toán. Cảm ơn bạn! Đơn hàng đang được xử lý.', 'laca');
        ?>
        <section
            class="lix-bank-transfer"
            aria-label="<?php esc_attr_e('Thông tin chuyển khoản ngân hàng', 'laca'); ?>"
            data-status-url="<?php echo esc_url($status_url); ?>"
            data-paid-text="<?php echo esc_attr($paid_text); ?>"
        >
            <div class="lix-bank-transfer__header">
                <h2 class="lix-bank-transfer__title"><?php esc_html_e('Thông tin chuyển khoản ngân hàng', 'laca'); ?></h2>
                <p class="lix-bank-transfer__desc">
                    <?php esc_html_e('Vui lòng ghi chính xác nội dung chuyển khoản bên dưới để hệ thống tự động xác nhận đơn hàng.', 'laca'); ?>
                </p>
            </div>

            <p class="lix-bank-transfer__status" role="status" aria-live="polite" hidden></p>

            <?php if ($qr_url !== '') : ?>
                <div class="lix-bank-transfer__body">
                    <div class="lix-bank-transfer__qr">
                        <img
                            class="lix-bank-transfer__qr-img"
                            src="<?php echo esc_url($qr_url); ?>"
                            loading="lazy"
                            width="300"
                            height="auto"
                            alt="<?php esc_attr_e('Mã QR chuyển khoản', 'laca'); ?>"
                        />
                    </div>
                    <table class="lix-bank-transfer__table">
                        <tbody>
                            <tr class="lix-bank-transfer__row">
                                <th scope="row" class="lix-bank-transfer__label"><?php esc_html_e('Ngân hàng', 'laca'); ?></th>
                                <td class="lix-bank-transfer__value"><?php echo esc_html($cfg['bank_name']); ?></td>
                            </tr>
                            <tr class="lix-bank-transfer__row">
                                <th scope="row" class="lix-bank-transfer__label"><?php esc_html_e('Số tài khoản', 'laca'); ?></th>
                                <td class="lix-bank-transfer__value">
                                    <span class="lix-bank-transfer__code"><?php echo esc_html($cfg['account_no']); ?></span>
                                    <button
                                        type="button"
                                        class="lix-bank-transfer__copy"
                                        data-copy-value="<?php echo esc_attr($cfg['account_no']); ?>"
                                        data-label-default="<?php echo esc_attr($copy_label); ?>"
                                        data-label-copied="<?php echo esc_attr($copied_label); ?>"
                                        aria-label="<?php esc_attr_e('Sao chép số tài khoản', 'laca'); ?>"
                                    >
                                        <?php echo esc_html($copy_label); ?>
                                    </button>
                                </td>
                            </tr>
                            <tr class="lix-bank-transfer__row">
                                <th scope="row" class="lix-bank-transfer__label"><?php esc_html_e('Chủ tài khoản', 'laca'); ?></th>
                                <td class="lix-bank-transfer__value"><?php echo esc_html($cfg['account_name']); ?></td>
                            </tr>
                            <tr class="lix-bank-transfer__row">
                                <th scope="row" class="lix-bank-transfer__label"><?php esc_html_e('Số tiền', 'laca'); ?></th>
                                <td class="lix-bank-transfer__value"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                            </tr>
                            <tr class="lix-bank-transfer__row lix-bank-transfer__row--highlight">
                                <th scope="row" class="lix-bank-transfer__label"><?php esc_html_e('Nội dung chuyển khoản', 'laca'); ?></th>
                                <td class="lix-bank-transfer__value">
                                    <strong class="lix-bank-transfer__code"><?php echo esc_html($reference); ?></strong>
                                    <button
                                        type="button"
                                        class="lix-bank-transfer__copy"
                                        data-copy-value="<?php echo esc_attr($reference); ?>"
                                        data-label-default="<?php echo esc_attr($copy_label); ?>"
                                        data-label-copied="<?php echo esc_attr($copied_label); ?>"
                                        aria-label="<?php esc_attr_e('Sao chép nội dung chuyển khoản', 'laca'); ?>"
                                    >
                                        <?php echo esc_html($copy_label); ?>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <div class="lix-bank-transfer__note">
                    <span class="lix-bank-transfer__label"><?php esc_html_e('Nội dung chuyển khoản', 'laca'); ?>:</span>
                    <strong class="lix-bank-transfer__code"><?php echo esc_html($reference); ?></strong>
                    <button
                        type="button"
                        class="lix-bank-transfer__copy"
                        data-copy-value="<?php echo esc_attr($reference); ?>"
                        data-label-default="<?php echo esc_attr($copy_label); ?>"
                        data-label-copied="<?php echo esc_attr($copied_label); ?>"
                        aria-label="<?php esc_attr_e('Sao chép nội dung chuyển khoản', 'laca'); ?>"
                    >
                        <?php echo esc_html($copy_label); ?>
                    </button>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * Khối HTML cho email gửi khách (dùng bảng + style inline vì email client bỏ CSS ngoài).
     */
    private function renderHtmlEmailBlock(WC_Order $order): void
    {
        $reference = self::reference($order);
        $qr_url = self::qrUrl($order);
        $cfg = self::bankConfig();
        ?>
        <div style="margin:0 0 24px;padding:20px;background:#f9f9f9;border:1px solid #e5e5e5;border-top:3px solid #3d5a45;">
            <h2 style="margin:0 0 8px;font-size:16px;color:#121212;text-transform:uppercase;">
                <?php esc_html_e('Thông tin chuyển khoản ngân hàng', 'laca'); ?>
            </h2>
            <p style="margin:0 0 16px;font-size:14px;color:#444444;">
                <?php esc_html_e('Vui lòng ghi chính xác nội dung chuyển khoản bên dưới để hệ thống tự động xác nhận đơn hàng.', 'laca'); ?>
            </p>
            <?php if ($qr_url !== '') : ?>
                <p style="margin:0 0 16px;text-align:center;">
                    <img
                        src="<?php echo esc_url($qr_url); ?>"
                        width="300"
                        alt="<?php esc_attr_e('Mã QR chuyển khoản', 'laca'); ?>"
                        style="display:inline-block;max-width:100%;height:auto;border:1px solid #e5e5e5;background:#ffffff;"
                    />
                </p>
                <table role="presentation" cellspacing="0" cellpadding="8" style="width:100%;border-collapse:collapse;font-size:14px;color:#121212;background:#ffffff;">
                    <tr>
                        <th align="left" style="border-bottom:1px solid #eeeeee;color:#555555;width:42%;"><?php esc_html_e('Ngân hàng', 'laca'); ?></th>
                        <td style="border-bottom:1px solid #eeeeee;"><?php echo esc_html($cfg['bank_name']); ?></td>
                    </tr>
                    <tr>
                        <th align="left" style="border-bottom:1px solid #eeeeee;color:#555555;"><?php esc_html_e('Số tài khoản', 'laca'); ?></th>
                        <td style="border-bottom:1px solid #eeeeee;font-weight:600;"><?php echo esc_html($cfg['account_no']); ?></td>
                    </tr>
                    <tr>
                        <th align="left" style="border-bottom:1px solid #eeeeee;color:#555555;"><?php esc_html_e('Chủ tài khoản', 'laca'); ?></th>
                        <td style="border-bottom:1px solid #eeeeee;"><?php echo esc_html($cfg['account_name']); ?></td>
                    </tr>
                    <tr>
                        <th align="left" style="border-bottom:1px solid #eeeeee;color:#555555;"><?php esc_html_e('Số tiền', 'laca'); ?></th>
                        <td style="border-bottom:1px solid #eeeeee;font-weight:600;"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                    </tr>
                    <tr>
                        <th align="left" style="color:#121212;"><?php esc_html_e('Nội dung chuyển khoản', 'laca'); ?></th>
                        <td style="font-weight:700;color:#3d5a45;letter-spacing:0.04em;"><?php echo esc_html($reference); ?></td>
                    </tr>
                </table>
            <?php else : ?>
                <p style="margin:0;font-size:14px;color:#121212;">
                    <?php esc_html_e('Nội dung chuyển khoản', 'laca'); ?>:
                    <strong style="color:#3d5a45;letter-spacing:0.04em;"><?php echo esc_html($reference); ?></strong>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Khối văn bản thuần cho plain-text email.
     */
    private function renderPlainEmailBlock(WC_Order $order): void
    {
        $reference = self::reference($order);
        $cfg = self::bankConfig();
        $has_qr_bank = strtoupper((string) $order->get_currency()) === 'VND'
            && $cfg['bin'] !== ''
            && $cfg['account_no'] !== ''
            && $cfg['account_name'] !== '';

        echo "\n==========\n";
        echo esc_html__('Thông tin chuyển khoản ngân hàng', 'laca') . "\n";
        echo esc_html__('Vui lòng ghi chính xác nội dung chuyển khoản bên dưới để hệ thống tự động xác nhận đơn hàng.', 'laca') . "\n";

        if ($has_qr_bank) {
            echo esc_html__('Ngân hàng', 'laca') . ': ' . $cfg['bank_name'] . "\n";
            echo esc_html__('Số tài khoản', 'laca') . ': ' . $cfg['account_no'] . "\n";
            echo esc_html__('Chủ tài khoản', 'laca') . ': ' . $cfg['account_name'] . "\n";
            echo esc_html__('Số tiền', 'laca') . ': ' . wp_strip_all_tags($order->get_formatted_order_total()) . "\n";
        }

        echo esc_html__('Nội dung chuyển khoản', 'laca') . ': ' . $reference . "\n";
        echo "==========\n\n";
    }

    /**
     * Tìm tên ngân hàng hiển thị từ mã BIN hoặc từ tài khoản BACS mặc định.
     */
    private static function resolveBankName(string $bin): string
    {
        if ($bin !== '' && isset(self::BANK_NAMES[$bin])) {
            return self::BANK_NAMES[$bin];
        }

        $bacs_accounts = get_option('woocommerce_bacs_accounts', []);
        if (is_array($bacs_accounts) && !empty($bacs_accounts[0]['bank_name'])) {
            return (string) $bacs_accounts[0]['bank_name'];
        }

        return $bin;
    }
}
