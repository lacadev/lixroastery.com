<?php
if (!defined('ABSPATH')) {
    exit;
}

$max_width       = max(10, min(100, (int) ($attributes['maxWidth'] ?? 50)));
$max_width_tablet = max(10, min(100, (int) ($attributes['maxWidthTablet'] ?? 100)));
$max_width_mobile = max(10, min(100, (int) ($attributes['maxWidthMobile'] ?? 100)));
$content_align   = in_array($attributes['contentAlign'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlign']
    : 'center';
$content_align_tablet = in_array($attributes['contentAlignTablet'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignTablet']
    : 'center';
$content_align_mobile = in_array($attributes['contentAlignMobile'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignMobile']
    : 'center';
$margin_map      = ['left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto'];
$post_type       = sanitize_key($attributes['postType'] ?? 'post');
$taxonomy        = sanitize_key($attributes['taxonomy'] ?? '');
$columns         = max(1, min(4, (int) ($attributes['columns'] ?? 3)));
$pagination_mode = ($attributes['paginationMode'] ?? 'numbered') === 'load-more' ? 'load-more' : 'numbered';
$per_page_pc     = max(1, (int) ($attributes['perPagePC'] ?? 9));
$per_page_mobile = max(0, (int) ($attributes['perPageMobile'] ?? 0));
$min_count       = max(1, (int) ($attributes['minCount'] ?? 6));

if (!post_type_exists($post_type)) {
    if (current_user_can('edit_posts')) {
        echo '<div class="block-cpt-grid__admin-notice">'
            . esc_html__('CPT Grid: post type chưa tồn tại hoặc chưa được chọn.', 'laca')
            . '</div>';
    }
    return;
}

if ($taxonomy && (!taxonomy_exists($taxonomy) || !is_object_in_taxonomy($post_type, $taxonomy))) {
    $taxonomy = '';
}

// SSR ban đầu luôn dùng số lượng của PC (an toàn cho SEO/khi JS chưa chạy) —
// nếu đang ở mobile và có cấu hình riêng, JS sẽ tự gọi lại AJAX để sửa ngay
// sau khi trang tải xong (xem resources/scripts/theme/components/cpt-grid.js).
$initial_per_page = $pagination_mode === 'load-more' ? $min_count : $per_page_pc;

$unique_id = wp_unique_id('lix-cpt-grid-');

$query_args = [
    'post_type'      => $post_type,
    'post_status'    => 'publish',
    'posts_per_page' => $initial_per_page,
    'paged'          => 1,
    'no_found_rows'  => false,
];

$query = new WP_Query($query_args);
$max_pages = (int) $query->max_num_pages;

$config = [
    'action'         => 'laca_cpt_grid_load',
    'nonce'          => wp_create_nonce('theme_nonce'),
    'ajaxurl'        => admin_url('admin-ajax.php'),
    'postType'       => $post_type,
    'taxonomy'       => $taxonomy,
    'paginationMode' => $pagination_mode,
    'perPagePC'      => $per_page_pc,
    'perPageMobile'  => $per_page_mobile,
    'minCount'       => $min_count,
    'currentPage'    => 1,
    'maxPages'       => $max_pages,
];

// Section ngoài LUÔN container-fluid — độ rộng NỘI DUNG điều chỉnh riêng qua
// maxWidth (%) + contentAlign, giống hệt block Container.
$font_size_vars = laca_block_font_size_vars($attributes, [
    'cpt-grid-tab'          => 'tabFontSize',
    'cpt-grid-card-title'   => 'cardTitleFontSize',
    'cpt-grid-card-excerpt' => 'cardExcerptFontSize',
]);

$layout_class = laca_block_layout_class($attributes);
$wrapper_attrs = get_block_wrapper_attributes(['class' => trim('block-cpt-grid container-fluid ' . $layout_class)]);
?>
<section <?php echo $wrapper_attrs; ?> style="<?php echo esc_attr($font_size_vars); ?>">
    <div class="block-cpt-grid__maxwidth" style="--mw-pc:<?php echo esc_attr($max_width); ?>%;--mw-tablet:<?php echo esc_attr($max_width_tablet); ?>%;--mw-mobile:<?php echo esc_attr($max_width_mobile); ?>%;--align-margin-pc:<?php echo esc_attr($margin_map[$content_align]); ?>;--align-margin-tablet:<?php echo esc_attr($margin_map[$content_align_tablet]); ?>;--align-margin-mobile:<?php echo esc_attr($margin_map[$content_align_mobile]); ?>;">
    <div
        class="block-cpt-grid__inner"
        id="<?php echo esc_attr($unique_id); ?>"
        data-cpt-grid-config='<?php echo esc_attr(wp_json_encode($config)); ?>'
    >
        <?php if ($taxonomy) :
            // Chỉ hiện danh mục CẤP 1 làm tab (ẩn danh mục con khỏi tab) —
            // bấm 1 tab cha sẽ tự động gộp cả bài viết của các danh mục
            // con bên trong (WP_Query tax_query mặc định include_children).
            $terms = laca_get_top_level_terms_with_content($taxonomy);
            $tax_obj = get_taxonomy($taxonomy);
        ?>
            <?php if (!empty($terms) && !is_wp_error($terms)) : ?>
                <div class="block-cpt-grid__tabs-wrap">
                    <div class="block-cpt-grid__tabs">
                        <button type="button" class="block-cpt-grid__tab is-active" data-term-slug="">
                            <?php echo esc_html($tax_obj->labels->all_items ?? __('Tất cả', 'laca')); ?>
                        </button>
                        <?php foreach ($terms as $term) : ?>
                            <button type="button" class="block-cpt-grid__tab" data-term-slug="<?php echo esc_attr($term->slug); ?>">
                                <?php echo esc_html($term->name); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="block-cpt-grid__list block-cpt-grid__list--cols-<?php echo esc_attr((string) $columns); ?>">
            <?php laca_cpt_grid_render_cards($query, $taxonomy); ?>
        </div>

        <?php if ('numbered' === $pagination_mode) : ?>
            <div class="block-cpt-grid__pagination">
                <?php
                echo lacadev_child_pagination_markup([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    'base'    => '#cgpage-%#%',
                    'format'  => '',
                    'current' => 1,
                    'total'   => $max_pages,
                ]);
                ?>
            </div>
        <?php else : ?>
            <div class="block-cpt-grid__load-more">
                <div class="block-cpt-grid__sentinel" aria-hidden="true"></div>
                <p class="block-cpt-grid__loading-text"><?php esc_html_e('Đang tải thêm…', 'laca'); ?></p>
            </div>
        <?php endif; ?>
    </div>
    </div>
</section>
