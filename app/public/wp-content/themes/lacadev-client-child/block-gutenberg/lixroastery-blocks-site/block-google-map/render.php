<?php
if (!defined('ABSPATH')) {
    exit;
}

$location = trim((string) ($attributes['location'] ?? ''));
if ($location === '') {
    return;
}

$max_width = max(10, min(100, (int) ($attributes['maxWidth'] ?? 100)));
$max_width_tablet = max(10, min(100, (int) ($attributes['maxWidthTablet'] ?? 100)));
$max_width_mobile = max(10, min(100, (int) ($attributes['maxWidthMobile'] ?? 100)));
$height = max(200, min(1000, (int) ($attributes['height'] ?? 480)));
$height_tablet = max(200, min(1000, (int) ($attributes['heightTablet'] ?? 400)));
$height_mobile = max(200, min(1000, (int) ($attributes['heightMobile'] ?? 320)));

$aligns = ['left', 'center', 'right'];
$content_align = in_array($attributes['contentAlign'] ?? '', $aligns, true) ? $attributes['contentAlign'] : 'center';
$content_align_tablet = in_array($attributes['contentAlignTablet'] ?? '', $aligns, true) ? $attributes['contentAlignTablet'] : 'center';
$content_align_mobile = in_array($attributes['contentAlignMobile'] ?? '', $aligns, true) ? $attributes['contentAlignMobile'] : 'center';
$margin_map = ['left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto'];

$zoom = max(1, min(21, (int) ($attributes['zoom'] ?? 14)));
$title = trim((string) ($attributes['title'] ?? ''));
$link_text = trim((string) ($attributes['linkText'] ?? ''));

// Chỉ nhận link nhúng của chính Google Maps (dán từ "Chia sẻ → Nhúng bản đồ");
// mọi giá trị khác coi là địa chỉ/toạ độ để tự dựng link nhúng — tránh nhúng
// iframe tới domain lạ nếu attribute bị sửa qua REST API.
$is_embed_url = strpos($location, 'https://www.google.com/maps/embed') === 0;
if ($is_embed_url) {
    $embed_url = $location;
    $search_url = '';
} else {
    $lang = substr(determine_locale(), 0, 2);
    $embed_url = 'https://www.google.com/maps?q=' . rawurlencode($location) . '&z=' . $zoom . '&hl=' . rawurlencode($lang) . '&output=embed';
    $search_url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($location);
}

$map_link = esc_url_raw((string) ($attributes['mapLink'] ?? ''), ['http', 'https']);
if ($map_link === '') {
    $map_link = $search_url;
}

$layout_class = function_exists('laca_block_layout_class') ? laca_block_layout_class($attributes) : '';
$wrapper_attrs = get_block_wrapper_attributes(['class' => trim("container-fluid block-google-map {$layout_class}")]);

$font_size_vars = laca_block_font_size_vars($attributes, [
    'gmap-title' => 'titleFontSize',
    'gmap-link'  => 'linkFontSize',
]);
$title_tag = laca_block_heading_tag($attributes['titleTag'] ?? '', 'p');

$frame_style = '--map-h-pc:' . $height . 'px;--map-h-tablet:' . $height_tablet . 'px;--map-h-mobile:' . $height_mobile . 'px;';
$iframe_title = $title !== '' ? wp_strip_all_tags($title) : __('Bản đồ Google Maps', 'laca');
?>
<section <?php echo $wrapper_attrs; ?> style="<?php echo esc_attr($font_size_vars); ?>">
    <div class="block-google-map__maxwidth" style="--mw-pc:<?php echo esc_attr($max_width); ?>%;--mw-tablet:<?php echo esc_attr($max_width_tablet); ?>%;--mw-mobile:<?php echo esc_attr($max_width_mobile); ?>%;--align-margin-pc:<?php echo esc_attr($margin_map[$content_align]); ?>;--align-margin-tablet:<?php echo esc_attr($margin_map[$content_align_tablet]); ?>;--align-margin-mobile:<?php echo esc_attr($margin_map[$content_align_mobile]); ?>;">
        <figure class="block-google-map__frame" style="<?php echo esc_attr($frame_style); ?>">
            <iframe
                class="block-google-map__iframe"
                src="<?php echo esc_url($embed_url); ?>"
                title="<?php echo esc_attr($iframe_title); ?>"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
            ></iframe>

            <?php if ($title !== '' || ($link_text !== '' && $map_link !== '')) : ?>
                <figcaption class="block-google-map__caption">
                    <?php if ($title !== '') : ?>
                        <<?php echo $title_tag; ?> class="block-google-map__title"><?php echo esc_html($title); ?></<?php echo $title_tag; ?>>
                    <?php endif; ?>
                    <?php if ($link_text !== '' && $map_link !== '') : ?>
                        <a class="block-google-map__link" href="<?php echo esc_url($map_link); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html($link_text); ?>
                            <span class="screen-reader-text"><?php esc_html_e('(mở trong tab mới)', 'laca'); ?></span>
                        </a>
                    <?php endif; ?>
                </figcaption>
            <?php endif; ?>
        </figure>
    </div>
</section>
