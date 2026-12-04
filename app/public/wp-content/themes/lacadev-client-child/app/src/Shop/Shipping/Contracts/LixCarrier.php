<?php

/**
 * Interface chuẩn cho mọi hãng vận chuyển tích hợp API (GHN, VTP, DHL, UPS…).
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

interface LixCarrier
{
    public function id(): string;

    public function label(): string;

    public function isReady(): bool;

    /**
     * Báo giá các dịch vụ vận chuyển cho gói hàng.
     *
     * @return LixRate[]
     */
    public function quote(LixPackage $package): array;

    /**
     * Tạo vận đơn thật phía hãng; ném `RuntimeException` với thông điệp đã dịch khi lỗi.
     *
     * @throws RuntimeException
     */
    public function createShipment(WC_Order $order, LixPackage $package, string $service_code): LixShipment;

    /**
     * Sinh URL in nhãn vận đơn (không lưu token hết hạn vào meta).
     *
     * @throws RuntimeException
     */
    public function printUrl(LixShipment $shipment): string;

    /**
     * Huỷ vận đơn phía hãng.
     *
     * @throws RuntimeException
     */
    public function cancel(LixShipment $shipment): bool;

    /**
     * Truy vấn danh sách mốc hành trình từ hãng.
     *
     * @return LixTrackingEvent[]
     * @throws RuntimeException
     */
    public function track(string $tracking_no): array;

    /**
     * Link trang tra cứu hành trình công khai của hãng.
     */
    public function trackingUrl(string $tracking_no): string;
}
