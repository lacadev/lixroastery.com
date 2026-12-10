<?php
/**
 * Order Item Details
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/order/order-details-item.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 5.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
	return;
}

$is_visible        = $product && $product->is_visible();
$product_permalink = apply_filters( 'woocommerce_order_item_permalink', $is_visible ? $product->get_permalink( $item ) : '', $item, $order );
$item_name_plain   = wp_strip_all_tags( (string) $item->get_name() );
$subtitle          = ( $product instanceof WC_Product && function_exists( 'lix_checkout_product_subtitle' ) )
	? lix_checkout_product_subtitle( $product )
	: '';

$thumb_id = 0;
if ( $product instanceof WC_Product ) {
	$thumb_id = (int) $product->get_image_id();
	if ( $thumb_id <= 0 && $product->get_parent_id() > 0 ) {
		$parent_product = wc_get_product( $product->get_parent_id() );
		$thumb_id       = $parent_product instanceof WC_Product ? (int) $parent_product->get_image_id() : 0;
	}
}

$qty          = $item->get_quantity();
$refunded_qty = $order->get_qty_refunded_for_item( $item_id );

if ( $refunded_qty ) {
	$qty_display = '<del>' . esc_html( (string) $qty ) . '</del> <ins>' . esc_html( (string) ( $qty - ( $refunded_qty * -1 ) ) ) . '</ins>';
} else {
	$qty_display = esc_html( (string) $qty );
}

$item_classes = apply_filters(
	'woocommerce_order_item_class',
	'woocommerce-table__line-item order_item lix-order-summary__item',
	$item,
	$order
);
?>
<li class="<?php echo esc_attr( $item_classes ); ?>">
	<div class="lix-order-summary__thumb">
		<?php
		if ( $thumb_id > 0 && function_exists( 'theResponsiveImage' ) ) {
			theResponsiveImage(
				$thumb_id,
				'thumbnail',
				array(
					'class' => 'lix-order-summary__thumb-img',
					'alt'   => $item_name_plain,
				)
			);
		} elseif ( $product instanceof WC_Product ) {
			echo wp_kses_post( $product->get_image( 'thumbnail', array( 'class' => 'lix-order-summary__thumb-img' ) ) );
		} else {
			echo wp_kses_post( wc_placeholder_img( 'thumbnail', array( 'class' => 'lix-order-summary__thumb-img' ) ) );
		}
		?>
	</div>

	<div class="lix-order-summary__info">
		<div class="lix-order-summary__name">
			<?php
			echo wp_kses_post(
				apply_filters(
					'woocommerce_order_item_name',
					$product_permalink
						? sprintf( '<a class="lix-order-summary__name-link" href="%s">%s</a>', esc_url( $product_permalink ), esc_html( $item->get_name() ) )
						: esc_html( $item->get_name() ),
					$item,
					$is_visible
				)
			);
			?>
		</div>

		<?php if ( $subtitle !== '' ) : ?>
			<p class="lix-order-summary__subtitle"><?php echo esc_html( $subtitle ); ?></p>
		<?php endif; ?>

		<div class="lix-order-summary__qty-row">
			<?php
			echo wp_kses_post(
				apply_filters(
					'woocommerce_order_item_quantity_html',
					'<span class="product-quantity lix-order-summary__qty">' . sprintf( '&times;&nbsp;%s', $qty_display ) . '</span>',
					$item
				)
			);
			?>
		</div>

		<?php
		do_action( 'woocommerce_order_item_meta_start', $item_id, $item, $order, false );

		wc_display_item_meta( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		do_action( 'woocommerce_order_item_meta_end', $item_id, $item, $order, false );
		?>

		<?php if ( $show_purchase_note && $purchase_note ) : ?>
			<div class="product-purchase-note lix-order-summary__purchase-note">
				<?php echo wp_kses_post( wpautop( do_shortcode( wp_kses_post( $purchase_note ) ) ) ); ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="lix-order-summary__price product-total">
		<?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
	</div>
</li>
