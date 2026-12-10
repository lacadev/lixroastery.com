<?php
/**
 * Review order table
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/review-order.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 11.0.0
 */

defined( 'ABSPATH' ) || exit;

$cart_nonce = wp_create_nonce( 'theme_nonce' );
$ajax_url   = admin_url( 'admin-ajax.php' );
?>
<div
	class="shop_table woocommerce-checkout-review-order-table lix-cart"
	data-lix-cart="1"
	data-ajax-url="<?php echo esc_url( $ajax_url ); ?>"
	data-cart-nonce="<?php echo esc_attr( $cart_nonce ); ?>"
	data-cart-error="<?php esc_attr_e( 'Không thể cập nhật giỏ hàng. Vui lòng tải lại trang và thử lại.', 'laca' ); ?>"
	data-coupon-empty="<?php esc_attr_e( 'Vui lòng nhập mã giảm giá.', 'laca' ); ?>"
	data-coupon-error="<?php esc_attr_e( 'Không thể áp dụng mã giảm giá. Vui lòng thử lại.', 'laca' ); ?>"
>
	<ul class="lix-cart__items">
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
			$visible  = apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key );

			if ( ! ( $_product instanceof WC_Product ) || ! $_product->exists() || $cart_item['quantity'] <= 0 || ! $visible ) {
				continue;
			}

			$product_name = wp_strip_all_tags( (string) apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key ) );
			$subtitle     = function_exists( 'lix_checkout_product_subtitle' ) ? lix_checkout_product_subtitle( $_product ) : '';
			$thumb_id     = (int) $_product->get_image_id();
			if ( $thumb_id <= 0 && $_product->get_parent_id() > 0 ) {
				$parent_product = wc_get_product( $_product->get_parent_id() );
				$thumb_id       = $parent_product instanceof WC_Product ? (int) $parent_product->get_image_id() : 0;
			}

			$qty      = (int) $cart_item['quantity'];
			$sold_ind = $_product->is_sold_individually();
			$max_qty  = $sold_ind ? 1 : (int) $_product->get_max_purchase_quantity();
			$can_dec  = ! $sold_ind && $qty > 1;
			$can_inc  = ! $sold_ind && ( $max_qty < 0 || $qty < $max_qty );
			$item_cls = apply_filters( 'woocommerce_cart_item_class', 'cart_item lix-cart__item', $cart_item, $cart_item_key );
			$meta_html = wc_get_formatted_cart_item_data( $cart_item );
			?>
			<li
				class="<?php echo esc_attr( $item_cls ); ?>"
				data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
				data-qty="<?php echo esc_attr( (string) $qty ); ?>"
				data-max-qty="<?php echo esc_attr( (string) $max_qty ); ?>"
			>
				<div class="lix-cart__thumb">
					<?php
					if ( $thumb_id > 0 && function_exists( 'theResponsiveImage' ) ) {
						theResponsiveImage(
							$thumb_id,
							'thumbnail',
							[
								'class' => 'lix-cart__thumb-img',
								'alt'   => $product_name,
							]
						);
					} else {
						echo wp_kses_post( $_product->get_image( 'thumbnail', [ 'class' => 'lix-cart__thumb-img' ] ) );
					}
					?>
					<button
						type="button"
						class="lix-cart__remove"
						data-lix-cart-remove="1"
						data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
						aria-label="<?php echo esc_attr( sprintf(
							/* translators: %s: tên sản phẩm */
							__( 'Xoá %s khỏi giỏ', 'laca' ),
							$product_name
						) ); ?>"
					>
						<span aria-hidden="true">&times;</span>
					</button>
				</div>

				<div class="lix-cart__info">
					<div class="lix-cart__name">
						<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key ) ); ?>
					</div>
					<?php if ( $subtitle !== '' ) : ?>
						<p class="lix-cart__subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
					<?php if ( $meta_html !== '' ) : ?>
						<div class="lix-cart__variation"><?php echo wp_kses_post( $meta_html ); ?></div>
					<?php endif; ?>
					<div class="lix-cart__price">
						<?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $qty ), $cart_item, $cart_item_key ) ); ?>
					</div>
				</div>

				<div class="lix-cart__qty" role="group" aria-label="<?php echo esc_attr( sprintf(
					/* translators: %s: tên sản phẩm */
					__( 'Số lượng %s', 'laca' ),
					$product_name
				) ); ?>">
					<button
						type="button"
						class="lix-cart__qty-btn"
						data-lix-cart-qty="decrease"
						data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
						<?php disabled( ! $can_dec ); ?>
						aria-label="<?php echo esc_attr( sprintf(
							/* translators: %s: tên sản phẩm */
							__( 'Giảm số lượng %s', 'laca' ),
							$product_name
						) ); ?>"
					>
						<span aria-hidden="true">&minus;</span>
					</button>
					<output class="lix-cart__qty-val" aria-live="polite"><?php echo esc_html( (string) $qty ); ?></output>
					<button
						type="button"
						class="lix-cart__qty-btn"
						data-lix-cart-qty="increase"
						data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
						<?php disabled( ! $can_inc ); ?>
						aria-label="<?php echo esc_attr( sprintf(
							/* translators: %s: tên sản phẩm */
							__( 'Tăng số lượng %s', 'laca' ),
							$product_name
						) ); ?>"
					>
						<span aria-hidden="true">+</span>
					</button>
				</div>
			</li>
			<?php
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>
	</ul>

	<?php if ( wc_coupons_enabled() ) : ?>
		<div class="lix-coupon" data-lix-coupon="1">
			<label for="lix_coupon_code" class="screen-reader-text"><?php esc_html_e( 'Mã giảm giá', 'laca' ); ?></label>
			<input
				type="text"
				id="lix_coupon_code"
				name="lix_coupon_code"
				class="lix-coupon__input"
				placeholder="<?php esc_attr_e( 'Mã giảm giá', 'laca' ); ?>"
				autocomplete="off"
				value=""
			/>
			<button type="button" class="lix-coupon__btn" data-lix-apply-coupon="1">
				<?php esc_html_e( 'Áp dụng', 'laca' ); ?>
			</button>
		</div>
	<?php endif; ?>

	<dl class="lix-cart__totals">
		<div class="lix-cart__row cart-subtotal">
			<dt><?php esc_html_e( 'Tạm tính', 'laca' ); ?></dt>
			<dd><?php wc_cart_totals_subtotal_html(); ?></dd>
		</div>

		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<div class="lix-cart__row cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<dt><?php wc_cart_totals_coupon_label( $coupon ); ?></dt>
				<dd><?php wc_cart_totals_coupon_html( $coupon ); ?></dd>
			</div>
		<?php endforeach; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<div class="lix-cart__row fee">
				<dt><?php echo esc_html( $fee->name ); ?></dt>
				<dd><?php wc_cart_totals_fee_html( $fee ); ?></dd>
			</div>
		<?php endforeach; ?>

		<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>
			<div class="lix-cart__row shipping">
				<dt><?php esc_html_e( 'Vận chuyển', 'laca' ); ?></dt>
				<dd>
					<?php
					if ( function_exists( 'lix_checkout_shipping_summary_html' ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Đã escape trong lix_checkout_shipping_summary_html().
						echo lix_checkout_shipping_summary_html();
					}
					?>
				</dd>
			</div>
			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>
		<?php endif; ?>

		<?php if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) : ?>
			<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
				<?php foreach ( WC()->cart->get_tax_totals() as $code => $tax ) : // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited ?>
					<div class="lix-cart__row tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
						<dt><?php echo esc_html( $tax->label ); ?></dt>
						<dd><?php echo wp_kses_post( $tax->formatted_amount ); ?></dd>
					</div>
				<?php endforeach; ?>
			<?php else : ?>
				<div class="lix-cart__row tax-total">
					<dt><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></dt>
					<dd><?php wc_cart_totals_taxes_total_html(); ?></dd>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<div class="lix-cart__row lix-cart__row--total order-total">
			<dt><?php esc_html_e( 'Tổng', 'laca' ); ?></dt>
			<dd><?php wc_cart_totals_order_total_html(); ?></dd>
		</div>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</dl>
</div>
