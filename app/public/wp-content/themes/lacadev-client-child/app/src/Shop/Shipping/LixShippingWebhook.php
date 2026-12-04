<?php

/**
 * Webhook vận chuyển GHN + tác vụ poll hành trình dự phòng (Action Scheduler).
 *
 * - Endpoint: `POST /wp-json/lix/v1/webhook/{carrier}?token=<secret>`
 *   (whitelist `/lix/v1/webhook/ghn` qua filter `laca_rest_public_routes`).
 * - Xác thực `?token=` bằng `hash_equals(LixShopSettings::ghnWebhookSecret(), $token)`;
 *   sai/thiếu trả HTTP 401.
 * - Payload GHN không có chữ ký HMAC → chỉ đọc mã vận đơn (`OrderCode`), tìm 1 đơn
 *   qua meta phụ `_lix_tracking_numbers` (`LIKE '%|code|%'`), rồi gọi ngược API
 *   `track()` lấy hành trình thật từ GHN → `LixShipmentService::applyEvents()`.
 * - Poll dự phòng `lix_ship_poll` mỗi 6 giờ (group `lix-shop`, tối đa 50 đơn/lần).
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

class LixShippingWebhook
{
    public const REST_NAMESPACE = 'lix/v1';
    public const REST_ROUTE = '/webhook/(?P<carrier>[a-z]+)';
    public const ACTION_POLL = 'lix_ship_poll';
    public const GROUP = 'lix-shop';

    private const POLL_INTERVAL_SEC = 6 * HOUR_IN_SECONDS;
    private const POLL_STALE_SEC = 12 * HOUR_IN_SECONDS;
    private const POLL_MAX_AGE_DAYS = 30;
    private const POLL_BATCH_LIMIT = 50;

    public function __construct()
    {
        add_action('rest_api_init', [$this, 'registerRoute']);
        add_filter('laca_rest_public_routes', [$this, 'allowPublicRoutes']);
        add_action('admin_init', [$this, 'schedulePoll'], 20);
        add_action(self::ACTION_POLL, [$this, 'handlePoll']);
    }

    /**
     * Whitelist route webhook GHN qua cổng chặn REST khách của parent theme.
     *
     * @param string[] $routes
     * @return string[]
     */
    public function allowPublicRoutes(array $routes): array
    {
        $routes[] = '/' . self::REST_NAMESPACE . '/webhook/ghn';

        return $routes;
    }

    /**
     * Đăng ký REST endpoint `POST /lix/v1/webhook/(?P<carrier>...)` chỉ khớp
     * các hãng vận chuyển API đã đăng ký (tránh trùng route `/webhook/sepay`).
     */
    public function registerRoute(): void
    {
        $carrier_ids = array_keys(LixCarrierRegistry::apiCarriers());
        $pattern = !empty($carrier_ids)
            ? implode('|', array_map(static fn (string $id): string => preg_quote($id, '/'), $carrier_ids))
            : 'ghn';

        register_rest_route(
            self::REST_NAMESPACE,
            '/webhook/(?P<carrier>' . $pattern . ')',
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'handleWebhook'],
                'permission_callback' => [$this, 'authorize'],
            ]
        );
    }

    /**
     * Xác thực query `?token=` theo từng hãng bằng `hash_equals`.
     *
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function authorize(WP_REST_Request $request)
    {
        $carrier_id = sanitize_key((string) $request->get_param('carrier'));
        if ($carrier_id !== 'ghn') {
            return new WP_Error(
                'lix_ship_webhook_unsupported',
                __('Hãng vận chuyển không được hỗ trợ webhook.', 'laca'),
                ['status' => 401]
            );
        }

        $expected = LixShopSettings::ghnWebhookSecret();
        $given = (string) $request->get_param('token');

        if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
            $this->logWarning('GHN webhook rejected: invalid or missing token.');
            return new WP_Error(
                'lix_ship_webhook_unauthorized',
                __('Xác thực webhook vận chuyển không hợp lệ.', 'laca'),
                ['status' => 401]
            );
        }

        return true;
    }

    /**
     * Xử lý callback webhook vận chuyển: tìm đơn theo mã vận đơn, gọi lại `track()`, cập nhật hành trình.
     */
    public function handleWebhook(WP_REST_Request $request): WP_REST_Response
    {
        $carrier_id = sanitize_key((string) $request->get_param('carrier'));
        $raw = $request->get_json_params();
        if (!is_array($raw)) {
            $raw = $request->get_body_params();
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $code = sanitize_text_field((string) ($raw['OrderCode'] ?? ($raw['order_code'] ?? '')));
        if ($code === '') {
            $this->logWarning(sprintf('Shipping webhook (%s) ignored: missing OrderCode.', $carrier_id));
            return new WP_REST_Response(['success' => true], 200);
        }

        $order = $this->findOrderByTrackingCode($code);
        if (!$order instanceof WC_Order) {
            $this->logWarning(sprintf('Shipping webhook (%s): no order matched tracking code %s.', $carrier_id, $code));
            return new WP_REST_Response(['success' => true], 200);
        }

        $carrier = LixCarrierRegistry::getApiCarrier($carrier_id);
        if (!$carrier instanceof LixCarrier) {
            return new WP_REST_Response(['success' => false], 500);
        }

        $order_id = $order->get_id();
        if (!LixOrderLock::acquire($order_id, LixShipmentService::LOCK_PREFIX)) {
            $this->logWarning(sprintf('Shipping webhook (%s): lock busy for order #%d.', $carrier_id, $order_id));
            return new WP_REST_Response(['success' => false], 503);
        }

        try {
            LixOrderLock::clearOrderCache($order_id);
            $fresh = wc_get_order($order_id);
            if (!$fresh instanceof WC_Order) {
                return new WP_REST_Response(['success' => true], 200);
            }

            $events = $carrier->track($code);
            LixShipmentService::applyEvents($fresh, $events);
        } catch (Throwable $e) {
            $this->logError(sprintf(
                'Shipping webhook (%s) track failed for order #%d (%s): %s',
                $carrier_id,
                $order_id,
                $code,
                $e->getMessage()
            ));
            return new WP_REST_Response(['success' => false], 500);
        } finally {
            LixOrderLock::release($order_id, LixShipmentService::LOCK_PREFIX);
        }

        return new WP_REST_Response(['success' => true], 200);
    }

    /**
     * Lên lịch Action Scheduler poll hành trình mỗi 6 giờ khi GHN sẵn sàng; gỡ khi tắt.
     */
    public function schedulePoll(): void
    {
        if (!function_exists('as_next_scheduled_action') || !function_exists('as_schedule_recurring_action')) {
            return;
        }

        if (!LixShopSettings::isGhnReady()) {
            if (function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions(self::ACTION_POLL, [], self::GROUP);
            }
            return;
        }

        if (!as_next_scheduled_action(self::ACTION_POLL, [], self::GROUP)) {
            as_schedule_recurring_action(
                time() + HOUR_IN_SECONDS,
                self::POLL_INTERVAL_SEC,
                self::ACTION_POLL,
                [],
                self::GROUP
            );
        }
    }

    /**
     * Poll dự phòng cho tối đa 50 đơn `lix-shipped` có vận đơn API GHN chưa kiểm tra > 12h (tạo < 30 ngày).
     */
    public function handlePoll(): void
    {
        if (!LixShopSettings::isGhnReady()) {
            return;
        }

        $carrier = LixCarrierRegistry::getApiCarrier('ghn');
        if (!$carrier instanceof LixCarrier) {
            return;
        }

        $now = time();
        $stale_before = $now - self::POLL_STALE_SEC;
        $created_after = $now - (self::POLL_MAX_AGE_DAYS * DAY_IN_SECONDS);
        $batch_limit = max(1, absint(apply_filters('lix_ship_poll_batch_limit', self::POLL_BATCH_LIMIT)));

        $orders = wc_get_orders([
            'status'       => [LixOrderStatuses::STATUS_SHIPPED, LixOrderStatuses::SLUG_SHIPPED],
            'limit'        => $batch_limit,
            'date_created' => '>' . $created_after,
            'meta_query'   => [
                'relation' => 'AND',
                [
                    'key'     => LixShipmentService::META_POLL_CARRIERS,
                    'value'   => '|ghn|',
                    'compare' => 'LIKE',
                ],
                [
                    'relation' => 'OR',
                    [
                        'key'     => LixShipmentService::META_TRACKING_CHECKED_AT,
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'     => LixShipmentService::META_TRACKING_CHECKED_AT,
                        'value'   => $stale_before,
                        'compare' => '<',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ],
        ]);

        if (!is_array($orders) || empty($orders)) {
            return;
        }

        foreach ($orders as $order) {
            if (!$order instanceof WC_Order) {
                continue;
            }

            $ghn_shipments = array_filter(
                LixShipmentService::getActiveShipments($order),
                static fn (LixShipment $s): bool => !$s->manual && $s->carrier === 'ghn' && $s->tracking_no !== ''
            );

            if (empty($ghn_shipments)) {
                $order->update_meta_data(LixShipmentService::META_TRACKING_CHECKED_AT, time());
                $order->save();
                continue;
            }

            $order_id = $order->get_id();
            if (!LixOrderLock::acquire($order_id, LixShipmentService::LOCK_PREFIX, 30, 1, 100000)) {
                continue;
            }

            try {
                LixOrderLock::clearOrderCache($order_id);
                $fresh = wc_get_order($order_id);
                if (!$fresh instanceof WC_Order) {
                    continue;
                }

                $all_events = [];
                foreach ($ghn_shipments as $shipment) {
                    try {
                        $all_events = array_merge($all_events, $carrier->track($shipment->tracking_no));
                    } catch (Throwable $e) {
                        $this->logError(sprintf(
                            'GHN poll failed for order #%d (%s): %s',
                            $order_id,
                            $shipment->tracking_no,
                            $e->getMessage()
                        ));
                    }
                }

                if (!empty($all_events)) {
                    LixShipmentService::applyEvents($fresh, $all_events);
                }
            } finally {
                LixOrderLock::release($order_id, LixShipmentService::LOCK_PREFIX);
            }
        }
    }

    /**
     * Tìm 1 đơn hàng khớp mã vận đơn qua meta phụ `_lix_tracking_numbers` (`|code1|code2|`).
     */
    private function findOrderByTrackingCode(string $code): ?WC_Order
    {
        $orders = wc_get_orders([
            'limit'      => 1,
            'meta_query' => [
                [
                    'key'     => LixShipmentService::META_TRACKING_NUMBERS,
                    'value'   => '|' . $code . '|',
                    'compare' => 'LIKE',
                ],
            ],
        ]);

        if (is_array($orders) && !empty($orders) && $orders[0] instanceof WC_Order) {
            return $orders[0];
        }

        return null;
    }

    private function logWarning(string $message): void
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->warning($message, ['source' => self::GROUP]);
        }
    }

    private function logError(string $message): void
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->error($message, ['source' => self::GROUP]);
        }
    }
}
