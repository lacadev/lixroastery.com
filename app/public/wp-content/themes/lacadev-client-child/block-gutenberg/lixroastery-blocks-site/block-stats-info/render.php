<?php
if (!defined('ABSPATH')) {
    exit;
}

$max_width = max(10, min(100, (int) ($attributes['maxWidth'] ?? 50)));
$max_width_tablet = max(10, min(100, (int) ($attributes['maxWidthTablet'] ?? 100)));
$max_width_mobile = max(10, min(100, (int) ($attributes['maxWidthMobile'] ?? 100)));
$content_align = in_array($attributes['contentAlign'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlign'] : 'center';
$content_align_tablet = in_array($attributes['contentAlignTablet'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignTablet']
    : 'center';
$content_align_mobile = in_array($attributes['contentAlignMobile'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignMobile']
    : 'center';
$margin_map = ['left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto'];
$items = is_array($attributes['items'] ?? null) ? $attributes['items'] : [];

$columns = max(1, min(6, (int) ($attributes['columns'] ?? 4)));

// Căn lề riêng PC/Tablet/Mobile — Tablet áp dụng từ $md trở xuống, Mobile từ
// $sm trở xuống (khớp đúng breakpoint mà lưới cột __grid đang tự ép lại bên
// dưới). $title_align_pc/... giữ tên biến cũ để không phải sửa chỗ khác.
$allowed_aligns = ['left', 'center', 'right', 'justify'];
$title_align_pc = in_array($attributes['titleAlign'] ?? '', $allowed_aligns, true) ? $attributes['titleAlign'] : 'left';
$title_align_tablet = in_array($attributes['titleAlignTablet'] ?? '', $allowed_aligns, true) ? $attributes['titleAlignTablet'] : 'left';
$title_align_mobile = in_array($attributes['titleAlignMobile'] ?? '', $allowed_aligns, true) ? $attributes['titleAlignMobile'] : 'left';
$description_align_pc = in_array($attributes['descriptionAlign'] ?? '', $allowed_aligns, true) ? $attributes['descriptionAlign'] : 'left';
$description_align_tablet = in_array($attributes['descriptionAlignTablet'] ?? '', $allowed_aligns, true) ? $attributes['descriptionAlignTablet'] : 'left';
$description_align_mobile = in_array($attributes['descriptionAlignMobile'] ?? '', $allowed_aligns, true) ? $attributes['descriptionAlignMobile'] : 'left';

$number_color = preg_match('/^#[0-9a-fA-F]{6}$/', $attributes['numberColor'] ?? '')
    ? $attributes['numberColor']
    : '#1c2b1f';
$label_color = preg_match('/^#[0-9a-fA-F]{6}$/', $attributes['labelColor'] ?? '')
    ? $attributes['labelColor']
    : '#1c2b1f';
$description_color = preg_match('/^#[0-9a-fA-F]{6}$/', $attributes['descriptionColor'] ?? '')
    ? $attributes['descriptionColor']
    : '#6b7568';

$bg_color = preg_match('/^#[0-9a-fA-F]{6}$/', $attributes['bgColor'] ?? '')
    ? $attributes['bgColor']
    : '#ffffff';
$bg_opacity = max(0, min(100, intval($attributes['bgOpacity'] ?? 100)));
$r = hexdec(substr($bg_color, 1, 2));
$g = hexdec(substr($bg_color, 3, 2));
$b = hexdec(substr($bg_color, 5, 2));
$bg_rgba = 'rgba(' . $r . ',' . $g . ',' . $b . ',' . ($bg_opacity / 100) . ')';

if (empty($items)) {
    return;
}

$font_size_vars = laca_block_font_size_vars($attributes, [
    'stats-number' => 'numberFontSize',
    'stats-label'  => 'labelFontSize',
    'stats-desc'   => 'descriptionFontSize',
]);
$number_tag = laca_block_heading_tag($attributes['numberTag'] ?? '', 'div');
$label_tag = laca_block_heading_tag($attributes['labelTag'] ?? '', 'div');

$layout_class = function_exists('laca_block_layout_class') ? laca_block_layout_class($attributes) : '';
$wrapper_attrs = get_block_wrapper_attributes(['class' => trim("block-stats-info {$layout_class}")]);
?>
<section <?php echo $wrapper_attrs; ?> style="background:<?php echo esc_attr($bg_rgba); ?>;<?php echo esc_attr($font_size_vars); ?>">
    <div class="container-fluid">
        <div class="block-stats-info__maxwidth" style="--mw-pc:<?php echo esc_attr($max_width); ?>%;--mw-tablet:<?php echo esc_attr($max_width_tablet); ?>%;--mw-mobile:<?php echo esc_attr($max_width_mobile); ?>%;--align-margin-pc:<?php echo esc_attr($margin_map[$content_align]); ?>;--align-margin-tablet:<?php echo esc_attr($margin_map[$content_align_tablet]); ?>;--align-margin-mobile:<?php echo esc_attr($margin_map[$content_align_mobile]); ?>;">
            <div class="block-stats-info__grid" style="
                --stats-columns: <?php echo esc_attr($columns); ?>;
                --stats-title-align-pc: <?php echo esc_attr($title_align_pc); ?>;
                --stats-title-align-tablet: <?php echo esc_attr($title_align_tablet); ?>;
                --stats-title-align-mobile: <?php echo esc_attr($title_align_mobile); ?>;
                --stats-desc-align-pc: <?php echo esc_attr($description_align_pc); ?>;
                --stats-desc-align-tablet: <?php echo esc_attr($description_align_tablet); ?>;
                --stats-desc-align-mobile: <?php echo esc_attr($description_align_mobile); ?>;
            ">
                <?php foreach ($items as $item):
                    $number = esc_html($item['number'] ?? '');
                    $label = esc_html($item['label'] ?? '');
                    // description cho phép format cơ bản (in đậm/nghiêng…) qua RichText.
                    $description = wp_kses_post($item['description'] ?? '');
                    if (!$number && !$label) {
                        continue;
                    }
                    ?>
                    <div class="block-stats-info__item">
                        <<?php echo $number_tag; ?> class="block-stats-info__number">
                            <?php echo $number; ?>
                        </<?php echo $number_tag; ?>>
                        <?php if ($label): ?>
                            <<?php echo $label_tag; ?> class="block-stats-info__label">
                                <?php echo $label; ?>
                            </<?php echo $label_tag; ?>>
                        <?php endif; ?>
                        <?php if ($description): ?>
                            <p class="block-stats-info__desc">
                                <?php echo $description; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>