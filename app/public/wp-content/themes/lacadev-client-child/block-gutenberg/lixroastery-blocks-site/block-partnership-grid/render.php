<?php
if (!defined('ABSPATH')) {
    exit;
}

$max_width      = max(10, min(100, (int) ($attributes['maxWidth'] ?? 50)));
$max_width_tablet = max(10, min(100, (int) ($attributes['maxWidthTablet'] ?? 100)));
$max_width_mobile = max(10, min(100, (int) ($attributes['maxWidthMobile'] ?? 100)));
$content_align  = in_array($attributes['contentAlign'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlign'] : 'center';
$content_align_tablet = in_array($attributes['contentAlignTablet'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignTablet']
    : 'center';
$content_align_mobile = in_array($attributes['contentAlignMobile'] ?? '', ['left', 'center', 'right'], true)
    ? $attributes['contentAlignMobile']
    : 'center';
$margin_map     = ['left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto'];
$section_title  = esc_html($attributes['sectionTitle'] ?? '');
$view_all_text  = esc_html($attributes['viewAllText'] ?? '');
$view_all_link  = esc_url($attributes['viewAllLink'] ?? '');
$post_type      = sanitize_key($attributes['postType'] ?? 'partnership');
$taxonomy       = sanitize_key($attributes['taxonomy'] ?? '');
$selected_terms = array_map('absint', (array) ($attributes['selectedTerms'] ?? []));
$mode           = in_array($attributes['mode'] ?? 'auto', ['auto', 'manual'], true) ? $attributes['mode'] : 'auto';
$orderby        = sanitize_key($attributes['orderBy'] ?? 'date');
$order          = strtoupper($attributes['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
$posts_count    = max(1, min(20, intval($attributes['postsCount'] ?? 3)));
$selected_posts = array_map('absint', (array) ($attributes['selectedPosts'] ?? []));
$columns        = max(2, min(4, intval($attributes['columns'] ?? 3)));

$safe_orderby = in_array($orderby, ['date', 'title', 'menu_order'], true) ? $orderby : 'date';

if ($mode === 'manual' && !empty($selected_posts)) {
    $query_args = [
        'post_type'           => $post_type,
        'post__in'            => $selected_posts,
        'orderby'             => 'post__in',
        'posts_per_page'      => count($selected_posts),
        'post_status'         => 'publish',
        'no_found_rows'       => true,
        'ignore_sticky_posts' => true,
    ];
} else {
    $query_args = [
        'post_type'           => $post_type,
        'posts_per_page'      => $posts_count,
        'post_status'         => 'publish',
        'orderby'             => $safe_orderby,
        'order'               => $order,
        'no_found_rows'       => true,
        'ignore_sticky_posts' => true,
    ];

    if ($taxonomy && !empty($selected_terms)) {
        $query_args['tax_query'] = [
            [
                'taxonomy' => $taxonomy,
                'field'    => 'term_id',
                'terms'    => $selected_terms,
            ],
        ];
    }
}

$loop  = new WP_Query($query_args);
$posts = $loop->posts;
wp_reset_postdata();

if (empty($posts)) {
    return;
}

// Không chọn taxonomy filter (mặc định, hoặc chế độ thủ công không có ô
// chọn taxonomy) thì tự nhận diện taxonomy "danh mục" của chính post type
// đang hiển thị — get_the_category() chỉ đúng cho post type 'post', các CPT
// khác dùng taxonomy riêng (vd 'partnership' → 'partnership-cat').
$get_cat = static function (WP_Post $post, string $taxonomy): string {
    if (!$taxonomy) {
        foreach (get_object_taxonomies($post->post_type) as $tax) {
            if ($tax === 'category' || str_contains($tax, 'cat')) {
                $taxonomy = $tax;
                break;
            }
        }
    }
    if (!$taxonomy) {
        return '';
    }
    $terms = get_the_terms($post, $taxonomy);
    return ($terms && !is_wp_error($terms)) ? esc_html($terms[0]->name) : '';
};

$font_size_vars = laca_block_font_size_vars($attributes, [
    'partnership-title'        => 'titleFontSize',
    'partnership-card-title'   => 'cardTitleFontSize',
    'partnership-card-excerpt' => 'cardExcerptFontSize',
]);
$title_tag      = laca_block_heading_tag($attributes['titleTag'] ?? '', 'h2');
$card_title_tag = laca_block_heading_tag($attributes['cardTitleTag'] ?? '', 'h3');

$layout_class = function_exists('laca_block_layout_class') ? laca_block_layout_class($attributes) : '';
$wrapper_attrs = get_block_wrapper_attributes(['class' => trim("block-partnership-grid {$layout_class}")]);
?>
<section <?php echo $wrapper_attrs; ?> style="<?php echo esc_attr($font_size_vars); ?>">
    <div class="container-fluid">
        <div class="block-partnership-grid__maxwidth" style="--mw-pc:<?php echo esc_attr($max_width); ?>%;--mw-tablet:<?php echo esc_attr($max_width_tablet); ?>%;--mw-mobile:<?php echo esc_attr($max_width_mobile); ?>%;--align-margin-pc:<?php echo esc_attr($margin_map[$content_align]); ?>;--align-margin-tablet:<?php echo esc_attr($margin_map[$content_align_tablet]); ?>;--align-margin-mobile:<?php echo esc_attr($margin_map[$content_align_mobile]); ?>;">
            <div class="block-partnership-grid__header">
                <?php if ($section_title) : ?>
                    <<?php echo $title_tag; ?> class="block-partnership-grid__title"><?php echo $section_title; ?></<?php echo $title_tag; ?>>
                <?php endif; ?>
                <?php if ($view_all_text) : ?>
                    <a class="block-partnership-grid__view-all" href="<?php echo $view_all_link ?: '#'; ?>"><?php echo $view_all_text; ?></a>
                <?php endif; ?>
            </div>
            <hr class="block-partnership-grid__rule" />

            <div class="block-partnership-grid__grid" style="--bpg-columns: <?php echo esc_attr($columns); ?>;">
                <?php foreach ($posts as $post) :
                    $post_id  = $post->ID;
                    $post_url = esc_url(get_permalink($post));
                    $cat_name = $get_cat($post, $taxonomy);
                    $date     = esc_html(get_the_date('M d', $post));
                    $title    = esc_html(get_the_title($post));
                    $excerpt  = esc_html(wp_trim_words(get_the_excerpt($post), 20));
                ?>
                    <a href="<?php echo $post_url; ?>" class="block-partnership-grid__card">
                        <div class="block-partnership-grid__image">
                            <?php echo laca_block_image_html((int) get_post_thumbnail_id($post_id), getPostThumbnailUrl($post_id), get_the_title($post), '(max-width: 768px) 100vw, ' . round(100 / $columns) . 'vw'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                        <?php if ($cat_name || $date) : ?>
                            <div class="block-partnership-grid__tags">
                                <?php if ($cat_name) : ?><span><?php echo $cat_name; ?></span><?php endif; ?>
                                <?php if ($cat_name && $date) : ?><span class="block-partnership-grid__tags-sep">|</span><?php endif; ?>
                                <?php if ($date) : ?><span><?php echo $date; ?></span><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($title) : ?>
                            <<?php echo $card_title_tag; ?> class="block-partnership-grid__card-title"><?php echo $title; ?></<?php echo $card_title_tag; ?>>
                        <?php endif; ?>
                        <?php if ($excerpt) : ?>
                            <p class="block-partnership-grid__card-excerpt"><?php echo $excerpt; ?></p>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
