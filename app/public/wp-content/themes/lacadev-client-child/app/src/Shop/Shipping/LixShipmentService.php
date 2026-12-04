<?php

/**
 * Dịch vụ quản lý vận đơn trên đơn hàng WooCommerce (HPOS-safe).
 *
 * - Tạo vận đơn qua API carrier (`createViaApi`), nhập mã vận đơn tay (`addManual`),
 *   huỷ vận đơn (`cancel`), gộp hành trình & cập nhật trạng thái (`applyEvents`).
 * - Đồng bộ meta phụ `_lix_tracking_numbers` (`|code1|code2|`) để webhook tra cứu
 *   đơn nhanh qua `wc_get_orders()`.
 * - Tự động xếp Action Scheduler `lix_ship_auto_create` khi đơn chuyển `lix-packing`
 *   (nếu admin bật tuỳ chọn) và hỗ trợ bulk action "Tạo vận đơn GHN" (HPOS + legacy).
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

class LixShipmentService
{
    public const META_SHIPMENTS = '_lix_shipments';
    public const META_TRACKING_NUMBERS = '_lix_tracking_numbers';
    public const META_POLL_CARRIERS = '_lix_poll_carriers';
    public const META_TRACKING_EVENTS = '_lix_tracking_events';
    public const META_TRACKING_STATUS = '_lix_tracking_status';
    public const META_TRACKING_CHECKED_AT = '_lix_tracking_checked_at';
    public const META_SHIPPED_EMAILED = '_lix_shipped_emailed';

    public const ERR_ALREADY_NOTED = 1001;

    public const ACTION_AUTO_CREATE = 'lix_ship_auto_create';
    public const BULK_ACTION_CREATE_GHN = 'lix_ship_create_ghn';
    public const GROUP = 'lix-shop';
    public const LOCK_PREFIX = 'lix_ship_lock_';

    private const MAX_EVENTS = 50;

    public function __construct()
    {
        add_action('woocommerce_order_status_' . LixOrderStatuses::SLUG_PACKING, [$this, 'maybeQueueAutoCreate'], 20, 2);
        add_action(self::ACTION_AUTO_CREATE, [$this, 'handleAutoCreate'], 10, 1);

        // Bulk action trên cả HPOS và legacy order list.
        add_filter('bulk_actions-woocommerce_page_wc-orders', [$this, 'addBulkActions']);
        add_filter('handle_bulk_actions-woocommerce_page_wc-orders', [$this, 'handleBulkActions'], 10, 3);
        add_filter('bulk_actions-edit-shop_order', [$this, 'addBulkActions']);
        add_filter('handle_bulk_actions-edit-shop_order', [$this, 'handleBulkActions'], 10, 3);
        add_action('admin_notices', [$this, 'renderBulkActionNotice']);
    }

    /**
     * Đọc danh sách vận đơn của đơn hàng.
     *
     * @return LixShipment[]
     */
    public static function getShipments(WC_Order $order): array
    {
        $raw = $order->get_meta(self::META_SHIPMENTS);
        if (!is_array($raw)) {
            return [];
        }

        $list = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $list[] = LixShipment::fromArray($item);
            }
        }

        return $list;
    }

    /**
     * Đọc danh sách vận đơn đang hiệu lực (chưa huỷ).
     *
     * @return LixShipment[]
     */
    public static function getActiveShipments(WC_Order $order): array
    {
        return array_values(array_filter(
            self::getShipments($order),
            static fn (LixShipment $s): bool => !$s->isCancelled()
        ));
    }

    /**
     * Đọc danh sách mốc hành trình đã lưu trên đơn hàng.
     *
     * @return LixTrackingEvent[]
     */
    public static function getTrackingEvents(WC_Order $order): array
    {
        $raw = $order->get_meta(self::META_TRACKING_EVENTS);
        if (!is_array($raw)) {
            return [];
        }

        $events = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $events[] = LixTrackingEvent::fromArray($item);
            }
        }

        return $events;
    }

    /**
     * Tạo vận đơn mới qua API của hãng vận chuyển.
     *
     * @param WC_Order                  $order
     * @param string                    $carrier_id
     * @param string                    $service_code
     * @param array<string, mixed>|null $override_dims_weight
     * @throws RuntimeException Khi đơn chưa thanh toán, trùng vận đơn, hãng chưa cấu hình hoặc API lỗi.
     */
    public static function createViaApi(
        WC_Order $order,
        string $carrier_id,
        string $service_code,
        ?array $override_dims_weight = null
    ): LixShipment {
        if (!$order->is_paid()) {
            throw new RuntimeException(__('Chỉ có thể tạo vận đơn cho đơn hàng đã thanh toán.', 'laca'));
        }

        $carrier = LixCarrierRegistry::getApiCarrier($carrier_id);
        if (!$carrier instanceof LixCarrier || !$carrier->isReady()) {
            throw new RuntimeException(__('Hãng vận chuyển chưa được bật hoặc chưa cấu hình đầy đủ.', 'laca'));
        }

        $order_id = $order->get_id();
        if (!LixOrderLock::acquire($order_id, self::LOCK_PREFIX)) {
            throw new RuntimeException(__('Đơn hàng đang được xử lý bởi yêu cầu khác, vui lòng thử lại.', 'laca'));
        }

        try {
            LixOrderLock::clearOrderCache($order_id);
            $fresh = wc_get_order($order_id);
            if (!$fresh instanceof WC_Order) {
                throw new RuntimeException(__('Không tìm thấy đơn hàng.', 'laca'));
            }

            if (!$fresh->is_paid()) {
                throw new RuntimeException(__('Chỉ có thể tạo vận đơn cho đơn hàng đã thanh toán.', 'laca'));
            }

            foreach (self::getActiveShipments($fresh) as $existing) {
                if (!$existing->manual && $existing->carrier === $carrier->id()) {
                    throw new RuntimeException(__('Đơn hàng đã có vận đơn hiệu lực từ hãng này.', 'laca'));
                }
            }

            $package = LixPackageBuilder::fromOrder($fresh, $override_dims_weight);

            try {
                $shipment = $carrier->createShipment($fresh, $package, $service_code);
            } catch (Throwable $e) {
                $fresh->add_order_note(sprintf(
                    /* translators: 1: tên hãng vận chuyển, 2: nội dung lỗi */
                    __('Tạo vận đơn %1$s thất bại: %2$s', 'laca'),
                    $carrier->label(),
                    $e->getMessage()
                ));
                throw new RuntimeException($e->getMessage(), self::ERR_ALREADY_NOTED, $e);
            }

            $shipments = self::getShipments($fresh);
            $shipments[] = $shipment;
            self::saveShipments($fresh, $shipments);

            $fresh->add_order_note(sprintf(
                /* translators: 1: tên hãng vận chuyển, 2: mã vận đơn, 3: cước vận chuyển */
                __('Đã tạo vận đơn %1$s %2$s (phí %3$s).', 'laca'),
                $carrier->label(),
                $shipment->tracking_no,
                self::formatAmount($shipment->cost, (string) $fresh->get_currency())
            ));

            self::transitionOrderToShipped($fresh);

            return $shipment;
        } finally {
            LixOrderLock::release($order_id, self::LOCK_PREFIX);
        }
    }

    /**
     * Nhập mã vận đơn thủ công cho mọi hãng trong danh bạ.
     *
     * @throws RuntimeException Khi hãng hoặc mã vận đơn không hợp lệ.
     */
    public static function addManual(WC_Order $order, string $carrier_id, string $tracking_no): LixShipment
    {
        if (!$order->is_paid()) {
            throw new RuntimeException(__('Chỉ có thể tạo vận đơn cho đơn hàng đã thanh toán.', 'laca'));
        }

        $carrier_id = sanitize_key($carrier_id);
        $allowed = LixCarrierRegistry::manualCarriers();
        if (!isset($allowed[$carrier_id])) {
            throw new RuntimeException(__('Hãng vận chuyển không hợp lệ.', 'laca'));
        }

        $tracking_no = trim(sanitize_text_field($tracking_no));
        if (!preg_match('/^[A-Za-z0-9-]{4,40}$/', $tracking_no)) {
            throw new RuntimeException(__('Mã vận đơn chỉ gồm chữ, số và dấu gạch ngang (4–40 ký tự).', 'laca'));
        }

        $order_id = $order->get_id();
        if (!LixOrderLock::acquire($order_id, self::LOCK_PREFIX)) {
            throw new RuntimeException(__('Đơn hàng đang được xử lý bởi yêu cầu khác, vui lòng thử lại.', 'laca'));
        }

        try {
            LixOrderLock::clearOrderCache($order_id);
            $fresh = wc_get_order($order_id);
            if (!$fresh instanceof WC_Order) {
                throw new RuntimeException(__('Không tìm thấy đơn hàng.', 'laca'));
            }

            if (!$fresh->is_paid()) {
                throw new RuntimeException(__('Chỉ có thể tạo vận đơn cho đơn hàng đã thanh toán.', 'laca'));
            }

            $normalized_no = strtolower($tracking_no);
            foreach (self::getActiveShipments($fresh) as $existing) {
                if (strtolower($existing->tracking_no) === $normalized_no) {
                    throw new RuntimeException(__('Mã vận đơn này đã có trên đơn hàng.', 'laca'));
                }
            }

            $shipment = new LixShipment(
                $carrier_id,
                $tracking_no,
                '',
                0,
                null,
                time(),
                true,
                [],
                null
            );

            $shipments = self::getShipments($fresh);
            $shipments[] = $shipment;
            self::saveShipments($fresh, $shipments);

            $fresh->add_order_note(sprintf(
                /* translators: 1: tên hãng vận chuyển, 2: mã vận đơn */
                __('Đã nhập mã vận đơn %1$s: %2$s.', 'laca'),
                LixCarrierRegistry::label($carrier_id),
                $tracking_no
            ));

            self::transitionOrderToShipped($fresh);

            return $shipment;
        } finally {
            LixOrderLock::release($order_id, self::LOCK_PREFIX);
        }
    }

    /**
     * Huỷ vận đơn tại vị trí `$index` trong `_lix_shipments`.
     *
     * Nếu vận đơn là API thì gọi `cancel()` phía hãng trước; nếu không còn vận đơn
     * hiệu lực nào và đơn đang `lix-shipped` thì chuyển đơn về `lix-packing`.
     *
     * @throws RuntimeException Khi không tìm thấy vận đơn hoặc API hãng từ chối huỷ.
     */
    public static function cancel(WC_Order $order, int $index): bool
    {
        $order_id = $order->get_id();
        if (!LixOrderLock::acquire($order_id, self::LOCK_PREFIX)) {
            throw new RuntimeException(__('Đơn hàng đang được xử lý bởi yêu cầu khác, vui lòng thử lại.', 'laca'));
        }

        try {
            LixOrderLock::clearOrderCache($order_id);
            $fresh = wc_get_order($order_id);
            if (!$fresh instanceof WC_Order) {
                throw new RuntimeException(__('Không tìm thấy đơn hàng.', 'laca'));
            }

            $shipments = self::getShipments($fresh);
            if (!isset($shipments[$index])) {
                throw new RuntimeException(__('Không tìm thấy vận đơn cần huỷ.', 'laca'));
            }

            $target = $shipments[$index];
            if ($target->isCancelled()) {
                throw new RuntimeException(__('Vận đơn này đã được huỷ trước đó.', 'laca'));
            }

            if (!$target->manual) {
                $carrier = LixCarrierRegistry::getApiCarrier($target->carrier);
                if ($carrier instanceof LixCarrier) {
                    $carrier->cancel($target);
                }
            }

            $target->cancelled_at = time();
            $shipments[$index] = $target;
            self::saveShipments($fresh, $shipments);

            $fresh->add_order_note(sprintf(
                /* translators: 1: tên hãng vận chuyển, 2: mã vận đơn */
                __('Đã huỷ vận đơn %1$s %2$s.', 'laca'),
                LixCarrierRegistry::label($target->carrier),
                $target->tracking_no
            ));

            if (empty(self::getActiveShipments($fresh)) && $fresh->has_status(LixOrderStatuses::SLUG_SHIPPED)) {
                $fresh->update_status(
                    LixOrderStatuses::SLUG_PACKING,
                    __('Không còn vận đơn hiệu lực, chuyển đơn về Đang đóng gói.', 'laca')
                );
            }

            return true;
        } finally {
            LixOrderLock::release($order_id, self::LOCK_PREFIX);
        }
    }

    /**
     * Gộp mốc hành trình mới (bỏ trùng theo tracking_no + raw_status + occurred_at),
     * lưu tối đa 50 mốc gần nhất và tự động cập nhật trạng thái đơn.
     *
     * @param WC_Order           $order
     * @param LixTrackingEvent[] $events
     */
    public static function applyEvents(WC_Order $order, array $events): void
    {
        $existing = self::getTrackingEvents($order);
        $prev_status = sanitize_key((string) $order->get_meta(self::META_TRACKING_STATUS));

        $indexed = [];
        $seq = 0;

        foreach (array_merge($existing, $events) as $event) {
            if (!$event instanceof LixTrackingEvent) {
                continue;
            }
            $key = $event->tracking_no . '|' . $event->raw_status . '|' . $event->occurred_at;
            if (!isset($indexed[$key])) {
                $indexed[$key] = [
                    'seq'   => $seq++,
                    'event' => $event,
                ];
            }
        }

        usort(
            $indexed,
            static function (array $a, array $b): int {
                $cmp = $a['event']->occurred_at <=> $b['event']->occurred_at;
                return $cmp !== 0 ? $cmp : ($a['seq'] <=> $b['seq']);
            }
        );

        $merged = array_map(static fn (array $row): LixTrackingEvent => $row['event'], $indexed);
        if (count($merged) > self::MAX_EVENTS) {
            $merged = array_slice($merged, -self::MAX_EVENTS);
        }

        $latest = !empty($merged) ? end($merged) : null;
        $new_status = $latest instanceof LixTrackingEvent ? $latest->status : $prev_status;

        $order->update_meta_data(
            self::META_TRACKING_EVENTS,
            array_map(static fn (LixTrackingEvent $e): array => $e->toArray(), $merged)
        );
        if ($new_status !== '') {
            $order->update_meta_data(self::META_TRACKING_STATUS, $new_status);
        }
        $order->update_meta_data(self::META_TRACKING_CHECKED_AT, time());
        $order->save();

        // Không hạ cấp hoặc đổi trạng thái đơn đã kết thúc.
        if ($order->has_status(['completed', 'cancelled', 'refunded'])) {
            return;
        }

        if ($new_status === LixTrackingEvent::STATUS_DELIVERED && $prev_status !== LixTrackingEvent::STATUS_DELIVERED) {
            $order->update_status(
                'completed',
                __('Đơn hàng đã giao thành công (cập nhật tự động từ hãng vận chuyển).', 'laca')
            );
            return;
        }

        $is_problem = in_array(
            $new_status,
            [LixTrackingEvent::STATUS_FAILED, LixTrackingEvent::STATUS_RETURNED],
            true
        );

        if ($is_problem && $prev_status !== $new_status && $latest instanceof LixTrackingEvent) {
            $tracking_no = $latest->tracking_no;
            $desc = $latest->description !== '' ? $latest->description : $latest->raw_status;

            $order->add_order_note(sprintf(
                /* translators: 1: mã vận đơn, 2: trạng thái giao hàng */
                __('Cảnh báo vận chuyển (%1$s): %2$s.', 'laca'),
                $tracking_no,
                $desc
            ));

            $order_number = $order->get_order_number();
            self::notifyAdminInSiteLocale(
                static function () use ($order_number, $new_status): string {
                    if ($new_status === LixTrackingEvent::STATUS_RETURNED) {
                        return sprintf(
                            /* translators: %s: số đơn hàng */
                            __('Đơn #%s: kiện hàng đã hoàn về', 'laca'),
                            $order_number
                        );
                    }

                    return sprintf(
                        /* translators: %s: số đơn hàng */
                        __('Đơn #%s: giao hàng thất bại / đang hoàn', 'laca'),
                        $order_number
                    );
                },
                static function () use ($order_number, $tracking_no, $desc): string {
                    return sprintf(
                        /* translators: 1: số đơn hàng, 2: mã vận đơn, 3: chi tiết trạng thái */
                        __('Đơn #%1$s (mã vận đơn %2$s) ghi nhận sự cố giao hàng: %3$s. Vui lòng kiểm tra và liên hệ khách hàng.', 'laca'),
                        $order_number,
                        $tracking_no,
                        $desc
                    );
                },
                $order
            );
        }
    }

    /**
     * Khi đơn chuyển sang `lix-packing`, xếp Action Scheduler tạo vận đơn GHN nếu admin bật tự động.
     *
     * @param int           $order_id
     * @param WC_Order|null $order
     */
    public function maybeQueueAutoCreate($order_id, $order = null): void
    {
        if (LixShopSettings::get('lix_ship_auto_create_on_packing', 'no') !== 'yes') {
            return;
        }

        if (!LixShopSettings::isGhnReady()) {
            return;
        }

        if (!$order instanceof WC_Order) {
            $order = wc_get_order((int) $order_id);
        }
        if (!$order instanceof WC_Order || !$order->is_paid()) {
            return;
        }

        if (!self::orderUsesGhnMethod($order)) {
            return;
        }

        self::queueAutoCreate($order->get_id());
    }

    /**
     * Xếp 1 tác vụ Action Scheduler `lix_ship_auto_create` cho đơn hàng (chống xếp trùng).
     */
    public static function queueAutoCreate(int $order_id): bool
    {
        if ($order_id <= 0 || !function_exists('as_schedule_single_action')) {
            return false;
        }

        $args = ['order_id' => $order_id];
        if (function_exists('as_next_scheduled_action') && as_next_scheduled_action(self::ACTION_AUTO_CREATE, $args, self::GROUP)) {
            return true;
        }

        return (bool) as_schedule_single_action(time(), self::ACTION_AUTO_CREATE, $args, self::GROUP);
    }

    /**
     * Handler Action Scheduler tạo vận đơn GHN nền cho 1 đơn hàng.
     *
     * @param int $order_id
     */
    public function handleAutoCreate($order_id): void
    {
        $order = wc_get_order((int) $order_id);
        if (!$order instanceof WC_Order) {
            return;
        }

        $service_code = self::extractGhnServiceCode($order);

        try {
            if ($service_code === '') {
                $carrier = LixCarrierRegistry::getApiCarrier('ghn');
                if ($carrier instanceof LixCarrier && $carrier->isReady()) {
                    $rates = $carrier->quote(LixPackageBuilder::fromOrder($order));
                    if (!empty($rates)) {
                        $service_code = $rates[0]->service_code;
                    }
                }
            }

            if ($service_code === '') {
                throw new RuntimeException(__('Không xác định được gói dịch vụ GHN cho đơn hàng.', 'laca'));
            }

            self::createViaApi($order, 'ghn', $service_code);
        } catch (Throwable $e) {
            if ($e->getCode() !== self::ERR_ALREADY_NOTED) {
                $order->add_order_note(sprintf(
                    /* translators: %s: nội dung lỗi tạo vận đơn tự động */
                    __('Tạo vận đơn GHN tự động thất bại: %s', 'laca'),
                    $e->getMessage()
                ));
            }

            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error(
                    sprintf('Auto-create GHN shipment failed for order #%d: %s', $order->get_id(), $e->getMessage()),
                    ['source' => self::GROUP]
                );
            }
        }
    }

    /**
     * Thêm bulk action "Tạo vận đơn GHN" trên trang danh sách đơn hàng (HPOS + legacy).
     *
     * @param array<string, string> $actions
     * @return array<string, string>
     */
    public function addBulkActions(array $actions): array
    {
        $actions[self::BULK_ACTION_CREATE_GHN] = __('Tạo vận đơn GHN', 'laca');

        return $actions;
    }

    /**
     * Xử lý bulk action "Tạo vận đơn GHN": mỗi đơn xếp 1 job Action Scheduler.
     *
     * @param string   $redirect_to
     * @param string   $action
     * @param int[]    $order_ids
     */
    public function handleBulkActions(string $redirect_to, string $action, array $order_ids): string
    {
        if ($action !== self::BULK_ACTION_CREATE_GHN) {
            return $redirect_to;
        }

        $queued = 0;
        foreach ($order_ids as $raw_id) {
            $oid = absint($raw_id);
            if ($oid > 0 && self::queueAutoCreate($oid)) {
                $queued++;
            }
        }

        return add_query_arg('lix_ship_queued', $queued, $redirect_to);
    }

    /**
     * Thông báo admin số đơn vừa xếp vào hàng đợi tạo vận đơn GHN.
     */
    public function renderBulkActionNotice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chỉ đọc tham số hiển thị thông báo sau redirect bulk action của WP/WC.
        if (!isset($_GET['lix_ship_queued'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $queued = absint(wp_unslash($_GET['lix_ship_queued']));
        if ($queued <= 0) {
            return;
        }

        $message = sprintf(
            /* translators: %d: số đơn hàng đã xếp hàng đợi */
            _n(
                'Đã xếp %d đơn vào hàng đợi tạo vận đơn GHN.',
                'Đã xếp %d đơn vào hàng đợi tạo vận đơn GHN.',
                $queued,
                'laca'
            ),
            $queued
        );

        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }

    /**
     * Lưu mảng vận đơn và đồng bộ meta phụ `_lix_tracking_numbers` (`|code1|code2|`).
     *
     * @param WC_Order      $order
     * @param LixShipment[] $shipments
     */
    private static function saveShipments(WC_Order $order, array $shipments): void
    {
        $order->update_meta_data(
            self::META_SHIPMENTS,
            array_map(static fn (LixShipment $s): array => $s->toArray(), $shipments)
        );

        $active_codes = [];
        $poll_carriers = [];
        foreach ($shipments as $s) {
            if (!$s->isCancelled() && $s->tracking_no !== '') {
                $active_codes[] = $s->tracking_no;
                if (!$s->manual && $s->carrier !== '') {
                    $poll_carriers[] = sanitize_key($s->carrier);
                }
            }
        }
        $active_codes = array_values(array_unique($active_codes));
        $poll_carriers = array_values(array_unique(array_filter($poll_carriers)));

        $order->update_meta_data(
            self::META_TRACKING_NUMBERS,
            !empty($active_codes) ? '|' . implode('|', $active_codes) . '|' : ''
        );
        $order->update_meta_data(
            self::META_POLL_CARRIERS,
            !empty($poll_carriers) ? '|' . implode('|', $poll_carriers) . '|' : ''
        );

        $order->save();
    }

    /**
     * Chuyển đơn sang `lix-shipped` (hoặc gửi email trực tiếp nếu đơn đã ở `lix-shipped`).
     */
    private static function transitionOrderToShipped(WC_Order $order): void
    {
        // Đảm bảo WC_Emails đã khởi tạo và lắng nghe action `woocommerce_order_status_lix-shipped_notification`.
        if (function_exists('WC')) {
            WC()->mailer();
        }

        if ($order->has_status(LixOrderStatuses::SLUG_SHIPPED)) {
            self::triggerShippedEmail($order);
            return;
        }

        $order->update_status(LixOrderStatuses::SLUG_SHIPPED, '');
    }

    /**
     * Kích hoạt email "Đơn hàng đã được gửi đi" trực tiếp (khi thêm vận đơn mới cho đơn đã `lix-shipped`).
     */
    public static function triggerShippedEmail(WC_Order $order): void
    {
        if (!function_exists('WC')) {
            return;
        }

        $mailer = WC()->mailer();
        if (!$mailer || empty($mailer->emails['LixEmailShipped'])) {
            return;
        }

        $email = $mailer->emails['LixEmailShipped'];
        if (method_exists($email, 'trigger')) {
            LixOrderLocale::prime($order);
            $email->trigger($order->get_id(), $order);
        }
    }

    /**
     * Kiểm tra đơn hàng có chọn phương thức vận chuyển GHN (`lix_ghn`) không.
     */
    private static function orderUsesGhnMethod(WC_Order $order): bool
    {
        foreach ($order->get_shipping_methods() as $shipping_item) {
            if ($shipping_item->get_method_id() === 'lix_ghn') {
                return true;
            }
        }

        return false;
    }

    /**
     * Lấy mã dịch vụ GHN (`lix_service`) đã lưu trên shipping item của đơn hàng.
     */
    public static function extractGhnServiceCode(WC_Order $order): string
    {
        foreach ($order->get_shipping_methods() as $shipping_item) {
            if ($shipping_item->get_method_id() === 'lix_ghn') {
                $code = sanitize_text_field((string) $shipping_item->get_meta('lix_service'));
                if ($code !== '') {
                    return $code;
                }
            }
        }

        return '';
    }

    /**
     * Chuyển sang locale site để gửi email cảnh báo cho admin (WC New Order recipient fallback admin_email).
     *
     * @param callable(): string $subject_fn
     * @param callable(): string $body_fn
     */
    private static function notifyAdminInSiteLocale(callable $subject_fn, callable $body_fn, WC_Order $order): void
    {
        $site_locale = get_locale();
        $switched = $site_locale !== '' && $site_locale !== determine_locale() && switch_to_locale($site_locale);

        try {
            $subject = $subject_fn();
            $body = $body_fn();

            $recipient = '';
            $mailer = function_exists('WC') ? WC()->mailer() : null;
            if ($mailer && isset($mailer->emails['WC_Email_New_Order']) && method_exists($mailer->emails['WC_Email_New_Order'], 'get_recipient')) {
                $recipient = trim((string) $mailer->emails['WC_Email_New_Order']->get_recipient());
            }
            if ($recipient === '') {
                $recipient = (string) get_option('admin_email');
            }
            if ($recipient === '') {
                return;
            }

            $body .= "\n\n" . sprintf(
                /* translators: %s: liên kết quản trị đơn hàng */
                __('Xem đơn hàng: %s', 'laca'),
                esc_url_raw($order->get_edit_order_url())
            );

            wp_mail($recipient, $subject, $body);
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }

    private static function formatAmount(int $amount, string $currency): string
    {
        return html_entity_decode(
            wp_strip_all_tags(wc_price($amount, ['currency' => $currency])),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}
