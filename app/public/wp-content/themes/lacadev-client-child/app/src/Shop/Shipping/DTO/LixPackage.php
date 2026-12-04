<?php

/**
 * DTO gói hàng chuẩn hoá dùng cho báo giá và tạo vận đơn.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

final class LixPackage
{
    public int $weight_g;
    public int $length_cm;
    public int $width_cm;
    public int $height_cm;
    public int $declared_value;
    public string $to_name;
    public string $to_phone;
    public string $to_address;
    public int $to_province_id;
    public ?int $to_district_id;
    public string $to_ward_code;
    /**
     * @var array<int, array{name: string, qty: int, weight_g: int}>
     */
    public array $items;

    /**
     * @param array<int, array{name: string, qty: int, weight_g: int}> $items
     */
    public function __construct(
        int $weight_g,
        int $length_cm,
        int $width_cm,
        int $height_cm,
        int $declared_value,
        string $to_name,
        string $to_phone,
        string $to_address,
        int $to_province_id,
        ?int $to_district_id,
        string $to_ward_code,
        array $items = []
    ) {
        $this->weight_g = max(1, $weight_g);
        $this->length_cm = max(1, $length_cm);
        $this->width_cm = max(1, $width_cm);
        $this->height_cm = max(1, $height_cm);
        $this->declared_value = max(0, $declared_value);
        $this->to_name = $to_name;
        $this->to_phone = $to_phone;
        $this->to_address = $to_address;
        $this->to_province_id = max(0, $to_province_id);
        $this->to_district_id = $to_district_id !== null && $to_district_id > 0 ? $to_district_id : null;
        $this->to_ward_code = $to_ward_code;
        $this->items = $items;
    }
}
