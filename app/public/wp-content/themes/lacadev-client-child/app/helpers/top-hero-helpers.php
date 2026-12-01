<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dùng chung giữa theme/header.php (gắn class overlay trong suốt lên
 * <header>) và theme/page.php (bỏ breadcrumb) — cả 2 đều cần biết CHÍNH XÁC
 * cùng 1 điều kiện "trang bắt đầu bằng block Top Hero" nên tách hàm riêng,
 * tránh 2 nơi tự parse_blocks() rồi lệch nhau dần theo thời gian.
 */
if (!function_exists('laca_page_starts_with_top_hero')) {
    function laca_page_starts_with_top_hero(): bool
    {
        // Trang xác nhận/huỷ Newsletter chạy trên URL trang chủ nhưng KHÔNG in
        // nội dung trang chủ (không có hero) — header overlay chữ trắng sẽ
        // biến mất trên nền trắng.
        if (class_exists('NewsletterEndpoints') && NewsletterEndpoints::$rendering) {
            return false;
        }

        static $result = null;
        if ($result !== null) {
            return $result;
        }

        $first_block_name = null;
        foreach (parse_blocks(get_the_content()) as $block) {
            if (!empty($block['blockName'])) {
                $first_block_name = $block['blockName'];
                break;
            }
        }

        $result = $first_block_name === 'lacadev/top-hero-block';
        return $result;
    }
}

/**
 * Chiều cao khung Top Hero ở chế độ "custom" theo từng màn hình (px).
 * Tablet/Mobile để 0 = dùng chiều cao của màn lớn hơn.
 *
 * @return array{pc:int,tablet:int,mobile:int}
 */
if (!function_exists('laca_top_hero_heights')) {
    function laca_top_hero_heights(array $attributes): array
    {
        $pc = max(320, min(1200, (int) ($attributes['minHeight'] ?? 560)));
        $tablet = (int) ($attributes['minHeightTablet'] ?? 0);
        $tablet = $tablet > 0 ? max(200, min(1200, $tablet)) : $pc;
        $mobile = (int) ($attributes['minHeightMobile'] ?? 0);
        $mobile = $mobile > 0 ? max(200, min(1200, $mobile)) : $tablet;
        return ['pc' => $pc, 'tablet' => $tablet, 'mobile' => $mobile];
    }
}

/**
 * Giá trị `sizes` cho ảnh nền Top Hero — khớp bề rộng ảnh THẬT SỰ hiển thị.
 * Ảnh phủ kín bằng object-fit:cover nên khi khung cao hơn tỉ lệ ảnh (mobile,
 * hoặc desktop với chiều cao lớn) ảnh nở ngang rộng hơn 100vw. Khai "100vw"
 * làm điện thoại tải bản 768–1536px rồi phóng ~3 lần → ảnh mờ.
 *
 * Dùng chung cho render.php và preload trong app/hooks.php: 2 nơi phải ra
 * đúng 1 chuỗi, lệch là trình duyệt tải ảnh 2 lần.
 *
 * @param bool $mobile_only Ảnh riêng cho mobile (<source> ≤768px) — chỉ tính tier mobile.
 */
if (!function_exists('laca_top_hero_image_sizes')) {
    function laca_top_hero_image_sizes(int $image_id, array $attributes, bool $mobile_only = false): string
    {
        $meta = wp_get_attachment_metadata($image_id);
        $width = (int) ($meta['width'] ?? 0);
        $height = (int) ($meta['height'] ?? 0);
        if ($width <= 0 || $height <= 0) {
            return '100vw';
        }
        $ratio = $width / $height;

        // [cận dưới, cận trên (0 = không giới hạn), chiều cao khung] — khớp
        // breakpoint $sm (768) / $md (992) trong style.scss của block.
        if (($attributes['heightMode'] ?? 'custom') === 'full') {
            // "full": ảnh theo tỉ lệ gốc, chỉ từ 992px trở xuống bị ép cao tối thiểu 500px.
            $tiers = [[0, 992, 500], [992, 0, 0]];
        } else {
            $h = laca_top_hero_heights($attributes);
            $tiers = [[0, 768, $h['mobile']], [768, 992, $h['tablet']], [992, 0, $h['pc']]];
        }
        if ($mobile_only) {
            $tiers = [[0, 0, $tiers[0][2]]];
        }

        $entries = [];
        foreach ($tiers as [$lower, $upper, $frame_height]) {
            $cover = $frame_height > 0 ? (int) ceil($frame_height * $ratio) : 0;
            if ($upper && $cover >= $upper) {
                // Cả tier màn hình hẹp hơn bề rộng ảnh phủ → luôn rộng $cover px.
                $entries[] = "(max-width: {$upper}px) {$cover}px";
                continue;
            }
            if ($cover > $lower) {
                $entries[] = "(max-width: {$cover}px) {$cover}px";
            }
            if ($upper) {
                $entries[] = "(max-width: {$upper}px) 100vw";
            }
        }
        $entries[] = '100vw';

        return implode(', ', $entries);
    }
}
