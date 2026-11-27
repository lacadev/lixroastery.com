<?php
if (!defined('ABSPATH')) {
    exit;
}

// wp_unique_id() để mỗi block instance có id JS riêng — tránh lỗi trùng id
// giữa nhiều instance của cùng 1 block trên 1 trang (đã gặp ở block-projects-slider).
$unique_id = wp_unique_id('lix-tabs-');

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
$show_nav_buttons = (bool) ($attributes['showPrevNext'] ?? $attributes['showNavButtons'] ?? false);
$margin_map = ['left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto'];

$font_size_vars = laca_block_font_size_vars($attributes, [
    'tabs-nav' => 'navFontSize',
]);

$layout_class = function_exists('laca_block_layout_class') ? laca_block_layout_class($attributes) : '';
$wrapper_attrs = get_block_wrapper_attributes(['class' => trim("tabs-block {$layout_class}")]);

// Ẩn/hiện theo tab CHỈ áp dụng ở đây (render.php chỉ chạy ở frontend, không
// bao giờ được editor gọi tới) — không đặt rule này trong style.scss vì
// handle "style" load cả trong iframe editor, sẽ ẩn mất Tab Panel khi soạn.
$scoped_selector = '#' . $unique_id;
?>
<style>
    <?php echo esc_html($scoped_selector); ?> .tabs-block__panels > .tab-panel { display: none; }
    <?php echo esc_html($scoped_selector); ?> .tabs-block__panels > .tab-panel.is-active { display: block; }
</style>
<section <?php echo $wrapper_attrs; ?> style="<?php echo esc_attr($font_size_vars); ?>">
    <div class="container-fluid tabs-block__inner" id="<?php echo esc_attr($unique_id); ?>">
        <div class="tabs-block__maxwidth" style="--mw-pc:<?php echo esc_attr($max_width); ?>%;--mw-tablet:<?php echo esc_attr($max_width_tablet); ?>%;--mw-mobile:<?php echo esc_attr($max_width_mobile); ?>%;--align-margin-pc:<?php echo esc_attr($margin_map[$content_align]); ?>;--align-margin-tablet:<?php echo esc_attr($margin_map[$content_align_tablet]); ?>;--align-margin-mobile:<?php echo esc_attr($margin_map[$content_align_mobile]); ?>;">
            <div class="tabs-block__panels">
                <?php echo $content; ?>
            </div>
            <?php if ($show_nav_buttons): ?>
            <div class="tabs-block__footer">
                <a href="#" class="tabs-block__prev"><?php esc_html_e('Trước', 'laca'); ?></a>
                <a href="#" class="tabs-block__next"><?php esc_html_e('Sau', 'laca'); ?></a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php
$js = <<<JS
(function () {
    var root = document.getElementById('{$unique_id}');
    if (!root) return;
    var panelsWrap = root.querySelector('.tabs-block__panels');
    if (!panelsWrap) return;
    var panels = Array.prototype.slice.call(panelsWrap.children).filter(function (el) {
        return el.classList.contains('tab-panel');
    });
    if (!panels.length) return;

    var nav = document.createElement('nav');
    nav.className = 'tabs-block__nav';
    panels.forEach(function (panel, i) {
        var link = document.createElement('a');
        link.href = '#';
        link.className = 'tabs-block__nav-link';
        link.textContent = panel.getAttribute('data-tab-title') || ('Tab ' + (i + 1));
        link.addEventListener('click', function (e) {
            e.preventDefault();
            setActive(i);
        });
        nav.appendChild(link);
        if (i < panels.length - 1) {
            var sep = document.createElement('span');
            sep.className = 'tabs-block__nav-sep';
            sep.textContent = '|';
            nav.appendChild(sep);
        }
    });
    // dùng panelsWrap.parentNode thay vì root trực tiếp — panelsWrap không
    // còn chắc là CON TRỰC TIẾP của root nữa (có thể còn 1 lớp
    // .tabs-block__maxwidth lồng giữa chừng tuỳ cấu hình maxWidth), insertBefore
    // bắt buộc referenceNode phải là con trực tiếp của node gọi insertBefore.
    panelsWrap.parentNode.insertBefore(nav, panelsWrap);

    var navLinks = Array.prototype.slice.call(nav.querySelectorAll('.tabs-block__nav-link'));
    var activeIndex = 0;

    function setActive(index) {
        activeIndex = (index + panels.length) % panels.length;
        panels.forEach(function (panel, i) {
            panel.classList.toggle('is-active', i === activeIndex);
        });
        navLinks.forEach(function (link, i) {
            link.classList.toggle('is-active', i === activeIndex);
        });
    }

    var prevBtn = root.querySelector('.tabs-block__prev');
    var nextBtn = root.querySelector('.tabs-block__next');
    if (prevBtn) {
        prevBtn.addEventListener('click', function (e) {
            e.preventDefault();
            setActive(activeIndex - 1);
        });
    }
    if (nextBtn) {
        nextBtn.addEventListener('click', function (e) {
            e.preventDefault();
            setActive(activeIndex + 1);
        });
    }

    setActive(0);
})();
JS;
// Đăng ký vào 'theme-js-bundle' — handle luôn tồn tại (đã xác nhận qua bug
// tương tự ở block-projects-slider), KHÔNG dùng
// handle riêng của block vì wp_add_inline_script() sẽ âm thầm không làm gì
// nếu handle đó chưa được register tại thời điểm gọi.
wp_add_inline_script('theme-js-bundle', $js);
