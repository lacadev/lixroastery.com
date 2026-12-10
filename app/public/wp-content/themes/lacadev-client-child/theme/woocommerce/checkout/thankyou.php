<?php
/**
 * Thankyou page
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/thankyou.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 8.1.0
 *
 * @var WC_Order $order
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="woocommerce-order lix-track lix-thankyou">

	<?php
	if ( $order ) :

		do_action( 'woocommerce_before_thankyou', $order->get_id() );
		?>

		<?php if ( $order->has_status( 'failed' ) ) : ?>

			<div class="lix-thankyou__failed">
				<h1 class="lix-track__title">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: số đơn hàng */
							__( 'Đơn hàng #%s', 'laca' ),
							$order->get_order_number()
						)
					);
					?>
				</h1>

				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed">
					<?php esc_html_e( 'Unfortunately your order cannot be processed as the originating bank/merchant has declined your transaction. Please attempt your purchase again.', 'woocommerce' ); ?>
				</p>

				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed-actions lix-thankyou__failed-actions">
					<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="button lix-btn lix-btn--primary pay"><?php esc_html_e( 'Pay', 'woocommerce' ); ?></a>
					<?php if ( is_user_logged_in() ) : ?>
						<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="button lix-btn lix-btn--outline pay"><?php esc_html_e( 'My account', 'woocommerce' ); ?></a>
					<?php endif; ?>
				</p>
			</div>

			<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); ?>
			<?php do_action( 'woocommerce_thankyou', $order->get_id() ); ?>

		<?php else : ?>

			<div class="lix-track__inner">
				<header class="lix-track__header">
					<?php wc_get_template( 'checkout/order-received.php', array( 'order' => $order ) ); ?>

					<div class="lix-track__top">
						<h1 class="lix-track__title">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: số đơn hàng */
									__( 'Đơn hàng #%s', 'laca' ),
									$order->get_order_number()
								)
							);
							?>
						</h1>
					</div>

					<?php
					if ( function_exists( 'lix_order_render_status_strip' ) ) {
						lix_order_render_status_strip( $order );
					}
					?>
				</header>

				<?php
				if ( function_exists( 'lix_order_layout_begin' ) ) {
					lix_order_layout_begin();
					try {
						ob_start();
						do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );
						lix_order_layout_push_main( 'payment', (string) ob_get_clean() );

						ob_start();
						do_action( 'woocommerce_thankyou', $order->get_id() );
						lix_order_layout_push_main( 'extra', (string) ob_get_clean() );
					} finally {
						$collected = lix_order_layout_end();
					}

					lix_order_render_two_column_grid( $collected );
				} else {
					do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );
					do_action( 'woocommerce_thankyou', $order->get_id() );
				}
				?>
			</div>

		<?php endif; ?>

	<?php else : ?>

		<div class="lix-track__inner">
			<?php wc_get_template( 'checkout/order-received.php', array( 'order' => false ) ); ?>
		</div>

	<?php endif; ?>

</div>
