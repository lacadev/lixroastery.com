<?php

/**
 * Phương thức vận chuyển GHN cho WooCommerce Shipping Zones (`lix_ghn`).
 *
 * - Hỗ trợ `shipping-zones`, `instance-settings`, `instance-settings-modal`.
 * - Chỉ thêm rate khi điểm đến là VN và có đủ mã Phường/Xã (và Quận/Huyện ở chế độ 3 cấp).
 * - Cache transient báo giá 30 phút theo hash(ward, district, weight, dims, declared, sandbox).
 * - Khi API GHN lỗi / không có rate: trả 1 rate dự phòng (không chặn checkout) + log error.
 * - Hỗ trợ ngưỡng miễn phí vận chuyển `free_over` (VND, 0 = tắt).
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WC_Shipping_Method')) {
    return;
}

class LixGhnShippingMethod extends WC_Shipping_Method
{
    public const METHOD_ID = 'lix_ghn';
    private const CACHE_TTL = 30 * MINUTE_IN_SECONDS;

    /**
     * @param int $instance_id
     */
    public function __construct($instance_id = 0)
    {
        $this->id = self::METHOD_ID;
        $this->instance_id = absint($instance_id);
        $this->method_title = __('Giao hàng nhanh (GHN)', 'laca');
        $this->method_description = __('Tính phí vận chuyển tự động qua API Giao Hàng Nhanh (GHN), có phí dự phòng khi API gián đoạn.', 'laca');
        $this->supports = [
            'shipping-zones',
            'instance-settings',
            'instance-settings-modal',
        ];

        $this->initFormFields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title', __('Giao hàng nhanh (GHN)', 'laca'));

        add_action('woocommerce_update_options_shipping_' . $this->id, [$this, 'process_admin_options']);
    }

    private function initFormFields(): void
    {
        $this->instance_form_fields = [
            'title'         => [
                'title'   => __('Tiêu đề hiển thị', 'laca'),
                'type'    => 'text',
                'default' => __('Giao hàng nhanh (GHN)', 'laca'),
            ],
            'fallback_cost' => [
                'title'       => __('Phí vận chuyển dự phòng (VND)', 'laca'),
                'type'        => 'number',
                'description' => __('Áp dụng khi API GHN lỗi hoặc quá thời gian chờ để không chặn khách đặt hàng.', 'laca'),
                'default'     => '35000',
            ],
            'free_over'     => [
                'title'       => __('Miễn phí vận chuyển từ (VND)', 'laca'),
                'type'        => 'number',
                'description' => __('Đơn có tiền hàng từ mức này trở lên được miễn phí ship (nhập 0 để tắt).', 'laca'),
                'default'     => '0',
            ],
        ];
    }

    /**
     * Tính phí vận chuyển cho giỏ hàng.
     *
     * @param array<string, mixed> $package
     */
    public function calculate_shipping($package = []): void
    {
        if (!LixShopSettings::isGhnReady()) {
            return;
        }

        $dest = isset($package['destination']) && is_array($package['destination']) ? $package['destination'] : [];
        $country = strtoupper((string) ($dest['country'] ?? ''));
        $ward_code = trim((string) ($dest['lix_ward_code'] ?? ''));
        $district_id = absint($dest['lix_district_id'] ?? 0);

        // Đích không phải VN hoặc chưa chọn đủ địa chỉ VN → không thêm rate GHN.
        if ($country !== 'VN' || $ward_code === '' || (!LixGhnAddress::isNewMode() && $district_id <= 0)) {
            return;
        }

        $lix_package = LixPackageBuilder::fromCart($package);
        $free_over = max(0, absint($this->get_option('free_over', 0)));
        $contents_cost = max(0.0, (float) ($package['contents_cost'] ?? 0));
        $is_free = $free_over > 0 && $contents_cost >= $free_over;

        $cache_key = 'lix_ghn_quote_' . md5(wp_json_encode([
            'ward'     => $lix_package->to_ward_code,
            'district' => $lix_package->to_district_id,
            'weight'   => $lix_package->weight_g,
            'dims'     => [$lix_package->length_cm, $lix_package->width_cm, $lix_package->height_cm],
            'declared' => $lix_package->declared_value,
            'sandbox'  => LixShopSettings::isGhnSandbox(),
        ]));

        $cached = get_transient($cache_key);
        $rates = null;

        if (is_array($cached) && !empty($cached)) {
            $rates = [];
            foreach ($cached as $row) {
                if (is_array($row)) {
                    $rates[] = new LixRate(
                        (string) ($row['carrier'] ?? 'ghn'),
                        (string) ($row['service_code'] ?? ''),
                        (string) ($row['label'] ?? ''),
                        (int) ($row['cost'] ?? 0),
                        (string) ($row['eta_text'] ?? '')
                    );
                }
            }
        } else {
            $carrier = LixCarrierRegistry::getApiCarrier('ghn');
            $rates = $carrier ? $carrier->quote($lix_package) : [];

            if (!empty($rates)) {
                $to_cache = array_map(
                    static fn (LixRate $r): array => [
                        'carrier'      => $r->carrier,
                        'service_code' => $r->service_code,
                        'label'        => $r->label,
                        'cost'         => $r->cost,
                        'eta_text'     => $r->eta_text,
                    ],
                    $rates
                );
                set_transient($cache_key, $to_cache, self::CACHE_TTL);
            }
        }

        if (!empty($rates)) {
            foreach ($rates as $rate) {
                $this->add_rate([
                    'id'        => $this->id . ':' . $rate->service_code,
                    'label'     => $this->title . ' – ' . $rate->label,
                    'cost'      => $is_free ? 0 : $rate->cost,
                    'meta_data' => [
                        'lix_carrier' => 'ghn',
                        'lix_service' => $rate->service_code,
                    ],
                ]);
            }
            return;
        }

        // API lỗi hoặc không có dịch vụ → trả rate dự phòng để không chặn checkout.
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->error(
                sprintf('GHN quote returned no rates for district=%d ward=%s; using fallback rate.', (int) ($lix_package->to_district_id ?? 0), $lix_package->to_ward_code),
                ['source' => 'lix-shop']
            );
        }

        $fallback_cost = max(0, absint($this->get_option('fallback_cost', 35000)));
        $this->add_rate([
            'id'        => $this->id . ':fallback',
            'label'     => $this->title,
            'cost'      => $is_free ? 0 : $fallback_cost,
            'meta_data' => [
                'lix_carrier'  => 'ghn',
                'lix_fallback' => '1',
            ],
        ]);
    }
}
