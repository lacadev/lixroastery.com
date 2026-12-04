<?php

/**
 * Dựng DTO `LixPackage` từ giỏ hàng (`WC_Shipping_Method`) hoặc từ `WC_Order`.
 *
 * - Cân nặng: tổng (cân nặng sản phẩm đổi sang gram bằng `wc_get_weight`, hoặc
 *   `lix_ship_default_item_weight_g` nếu chưa nhập) × số lượng + `lix_ship_packaging_weight_g`.
 * - Cảnh báo sản phẩm thiếu cân nặng tối đa 1 lần/sản phẩm/ngày qua transient.
 * - Giá trị khai báo: tổng tiền hàng sau giảm giá nếu bật bảo hiểm, ngược lại 0.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

class LixPackageBuilder
{
    public const META_PROVINCE_ID = '_lix_ship_province_id';
    public const META_DISTRICT_ID = '_lix_ship_district_id';
    public const META_WARD_CODE = '_lix_ship_ward_code';
    public const META_ADDRESS_MODE = '_lix_ship_address_mode';

    /**
     * Dựng `LixPackage` từ `$wc_package` trong `WC_Shipping_Method::calculate_shipping()`.
     *
     * @param array<string, mixed> $wc_package
     */
    public static function fromCart(array $wc_package): LixPackage
    {
        $items = [];
        $items_weight = 0;

        $contents = isset($wc_package['contents']) && is_array($wc_package['contents']) ? $wc_package['contents'] : [];
        foreach ($contents as $cart_item) {
            $product = $cart_item['data'] ?? null;
            $qty = max(1, (int) ($cart_item['quantity'] ?? 1));
            $unit_weight = self::resolveProductWeightGrams($product instanceof WC_Product ? $product : null);
            $items_weight += $unit_weight * $qty;

            $items[] = [
                'name'     => $product instanceof WC_Product ? $product->get_name() : __('Sản phẩm', 'laca'),
                'qty'      => $qty,
                'weight_g' => $unit_weight,
            ];
        }

        $total_weight = $items_weight + self::packagingWeightGrams();
        $declared = self::isInsuranceEnabled()
            ? max(0, (int) round((float) ($wc_package['contents_cost'] ?? 0)))
            : 0;

        $dest = isset($wc_package['destination']) && is_array($wc_package['destination']) ? $wc_package['destination'] : [];
        $province_id = absint($dest['lix_province_id'] ?? 0);
        $district_id = absint($dest['lix_district_id'] ?? 0);
        $ward_code = sanitize_text_field((string) ($dest['lix_ward_code'] ?? ''));

        return new LixPackage(
            $total_weight,
            self::boxLengthCm(),
            self::boxWidthCm(),
            self::boxHeightCm(),
            $declared,
            '',
            '',
            sanitize_text_field((string) ($dest['address'] ?? ($dest['address_1'] ?? ''))),
            $province_id,
            $district_id > 0 ? $district_id : null,
            $ward_code,
            $items
        );
    }

    /**
     * Dựng `LixPackage` từ đơn hàng WooCommerce (cho phép admin ghi đè cân nặng/kích thước).
     *
     * @param WC_Order                  $order
     * @param array<string, mixed>|null $override Optional keys: weight_g, length_cm, width_cm, height_cm.
     */
    public static function fromOrder(WC_Order $order, ?array $override = null): LixPackage
    {
        $items = [];
        $items_weight = 0;

        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $product = $item->get_product();
            $qty = max(1, (int) $item->get_quantity());
            $unit_weight = self::resolveProductWeightGrams($product instanceof WC_Product ? $product : null);
            $items_weight += $unit_weight * $qty;

            $items[] = [
                'name'     => (string) $item->get_name(),
                'qty'      => $qty,
                'weight_g' => $unit_weight,
            ];
        }

        $total_weight = $items_weight + self::packagingWeightGrams();
        $length = self::boxLengthCm();
        $width = self::boxWidthCm();
        $height = self::boxHeightCm();

        if (is_array($override)) {
            if (!empty($override['weight_g'])) {
                $total_weight = max(1, absint($override['weight_g']));
            }
            if (!empty($override['length_cm'])) {
                $length = max(1, absint($override['length_cm']));
            }
            if (!empty($override['width_cm'])) {
                $width = max(1, absint($override['width_cm']));
            }
            if (!empty($override['height_cm'])) {
                $height = max(1, absint($override['height_cm']));
            }
        }

        $goods_total = max(0.0, (float) $order->get_subtotal() - (float) $order->get_discount_total());
        $declared = self::isInsuranceEnabled() ? (int) round($goods_total) : 0;

        $to_name = trim($order->get_formatted_shipping_full_name());
        if ($to_name === '') {
            $to_name = trim($order->get_formatted_billing_full_name());
        }

        $to_phone = trim((string) $order->get_shipping_phone());
        if ($to_phone === '') {
            $to_phone = trim((string) $order->get_billing_phone());
        }

        $addr1 = trim((string) $order->get_shipping_address_1());
        $addr2 = trim((string) $order->get_shipping_address_2());
        if ($addr1 === '') {
            $addr1 = trim((string) $order->get_billing_address_1());
            $addr2 = trim((string) $order->get_billing_address_2());
        }
        $to_address = trim($addr1 . ($addr2 !== '' ? ', ' . $addr2 : ''));

        $province_id = absint($order->get_meta(self::META_PROVINCE_ID));
        $district_id = absint($order->get_meta(self::META_DISTRICT_ID));
        $ward_code = sanitize_text_field((string) $order->get_meta(self::META_WARD_CODE));

        return new LixPackage(
            $total_weight,
            $length,
            $width,
            $height,
            $declared,
            $to_name,
            $to_phone,
            $to_address,
            $province_id,
            $district_id > 0 ? $district_id : null,
            $ward_code,
            $items
        );
    }

    /**
     * Cân nặng sản phẩm theo gram; rơi về mặc định + log warning tối đa 1 lần/ngày/sản phẩm.
     */
    private static function resolveProductWeightGrams(?WC_Product $product): int
    {
        if ($product instanceof WC_Product) {
            $raw_weight = $product->get_weight();
            if ($raw_weight !== '' && is_numeric($raw_weight) && (float) $raw_weight > 0) {
                $unit = (string) get_option('woocommerce_weight_unit', 'kg');
                $grams = (int) round((float) wc_get_weight((float) $raw_weight, 'g', $unit));
                if ($grams > 0) {
                    return $grams;
                }
            }

            $pid = $product->get_id();
            $transient_key = 'lix_ship_no_weight_' . $pid;
            if ($pid > 0 && !get_transient($transient_key)) {
                set_transient($transient_key, 1, DAY_IN_SECONDS);
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->warning(
                        sprintf('Product #%d has no weight configured; falling back to default weight.', $pid),
                        ['source' => 'lix-shop']
                    );
                }
            }
        }

        return max(1, absint(LixShopSettings::get('lix_ship_default_item_weight_g', 250)));
    }

    private static function packagingWeightGrams(): int
    {
        return max(0, absint(LixShopSettings::get('lix_ship_packaging_weight_g', 100)));
    }

    private static function boxLengthCm(): int
    {
        return max(1, absint(LixShopSettings::get('lix_ship_box_length_cm', 20)));
    }

    private static function boxWidthCm(): int
    {
        return max(1, absint(LixShopSettings::get('lix_ship_box_width_cm', 15)));
    }

    private static function boxHeightCm(): int
    {
        return max(1, absint(LixShopSettings::get('lix_ship_box_height_cm', 10)));
    }

    private static function isInsuranceEnabled(): bool
    {
        return LixShopSettings::get('lix_ship_insurance', 'no') === 'yes';
    }
}
