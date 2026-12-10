<?php
/**
 * Order Customer Details
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/order/order-details-customer.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 8.7.0
 */

defined( 'ABSPATH' ) || exit;

$billing_formatted  = (string) $order->get_formatted_billing_address( '' );
$shipping_formatted = (string) $order->get_formatted_shipping_address( '' );
$shipping_phone     = trim( (string) $order->get_shipping_phone() );
$billing_phone      = trim( (string) $order->get_billing_phone() );

$has_distinct_shipping = ! wc_ship_to_billing_address_only()
	&& $order->needs_shipping_address()
	&& $order->has_shipping_address()
	&& $shipping_formatted !== ''
	&& (
		$shipping_formatted !== $billing_formatted
		|| ( $shipping_phone !== '' && $shipping_phone !== $billing_phone )
	);

$grid_class = 'lix-addresses__grid' . ( $has_distinct_shipping ? ' lix-addresses__grid--two' : ' lix-addresses__grid--one' );
?>
<section class="woocommerce-customer-details lix-addresses" aria-label="<?php esc_attr_e( 'Thông tin địa chỉ', 'laca' ); ?>">
	<div class="<?php echo esc_attr( $grid_class ); ?>">
		<div class="lix-address-card lix-address-card--billing">
			<h2 class="woocommerce-column__title lix-shop-heading lix-address-card__title">
				<?php esc_html_e( 'Địa chỉ thanh toán', 'laca' ); ?>
			</h2>

			<address class="lix-address-card__body">
				<div class="lix-address-card__lines">
					<?php echo wp_kses_post( $billing_formatted !== '' ? $billing_formatted : esc_html__( 'Chưa có thông tin', 'laca' ) ); ?>
				</div>

				<?php if ( $billing_phone !== '' ) : ?>
					<p class="woocommerce-customer-details--phone lix-address-card__meta">
						<span class="lix-address-card__meta-label"><?php esc_html_e( 'Điện thoại', 'laca' ); ?>:</span>
						<span><?php echo esc_html( $billing_phone ); ?></span>
					</p>
				<?php endif; ?>

				<?php if ( $order->get_billing_email() ) : ?>
					<p class="woocommerce-customer-details--email lix-address-card__meta">
						<span class="lix-address-card__meta-label"><?php esc_html_e( 'Email', 'laca' ); ?>:</span>
						<span><?php echo esc_html( $order->get_billing_email() ); ?></span>
					</p>
				<?php endif; ?>

				<?php
				/**
				 * Action hook fired after an address in the order customer details.
				 *
				 * @since 8.7.0
				 * @param string   $address_type Type of address (billing or shipping).
				 * @param WC_Order $order        Order object.
				 */
				do_action( 'woocommerce_order_details_after_customer_address', 'billing', $order );
				?>
			</address>
		</div>

		<?php if ( $has_distinct_shipping ) : ?>
			<div class="lix-address-card lix-address-card--shipping">
				<h2 class="woocommerce-column__title lix-shop-heading lix-address-card__title">
					<?php esc_html_e( 'Địa chỉ giao hàng', 'laca' ); ?>
				</h2>

				<address class="lix-address-card__body">
					<div class="lix-address-card__lines">
						<?php echo wp_kses_post( $shipping_formatted ); ?>
					</div>

					<?php if ( $shipping_phone !== '' ) : ?>
						<p class="woocommerce-customer-details--phone lix-address-card__meta">
							<span class="lix-address-card__meta-label"><?php esc_html_e( 'Điện thoại', 'laca' ); ?>:</span>
							<span><?php echo esc_html( $shipping_phone ); ?></span>
						</p>
					<?php endif; ?>

					<?php
					/**
					 * Action hook fired after an address in the order customer details.
					 *
					 * @since 8.7.0
					 * @param string   $address_type Type of address (billing or shipping).
					 * @param WC_Order $order        Order object.
					 */
					do_action( 'woocommerce_order_details_after_customer_address', 'shipping', $order );
					?>
				</address>
			</div>
		<?php endif; ?>
	</div>

	<?php do_action( 'woocommerce_order_details_after_customer_details', $order ); ?>
</section>
