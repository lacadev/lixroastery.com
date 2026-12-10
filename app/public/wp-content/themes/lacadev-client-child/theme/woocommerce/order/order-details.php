<?php
/**
 * Order details
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/order/order-details.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 10.9.0
 *
 * @var bool $show_downloads Controls whether the downloads table should be rendered.
 */

// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment

defined( 'ABSPATH' ) || exit;

$order = wc_get_order( $order_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

if ( ! $order ) {
	return;
}

$order_items        = $order->get_items( apply_filters( 'woocommerce_purchase_order_item_types', 'line_item' ) );
$show_purchase_note = $order->has_status( apply_filters( 'woocommerce_purchase_note_order_statuses', array( 'completed', 'processing' ) ) );
$downloads          = $order->get_downloadable_items();
$actions            = array_filter(
	wc_get_account_orders_actions( $order ),
	function ( $key ) {
		return 'view' !== $key;
	},
	ARRAY_FILTER_USE_KEY
);

// We make sure the order belongs to the user. This will also be true if the user is a guest, and the order belongs to a guest (userID === 0).
$show_customer_details = $order->get_user_id() === get_current_user_id();
$is_split              = function_exists( 'lix_order_layout_is_split' ) && lix_order_layout_is_split();

if ( $show_downloads ) {
	ob_start();
	wc_get_template(
		'order/order-downloads.php',
		array(
			'downloads'  => $downloads,
			'show_title' => true,
		)
	);
	$downloads_html = (string) ob_get_clean();
	if ( $is_split ) {
		lix_order_layout_push_main( 'extra', $downloads_html );
	} else {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template gốc WC đã escape.
		echo $downloads_html;
	}
}

ob_start();
?>
<section class="woocommerce-order-details lix-order-summary">
	<?php do_action( 'woocommerce_order_details_before_order_table', $order ); ?>

	<h2 class="woocommerce-order-details__title lix-shop-heading lix-order-summary__title">
		<?php esc_html_e( 'Đơn hàng', 'laca' ); ?>
	</h2>

	<div class="lix-order-summary__card">
		<ul class="lix-order-summary__items">
			<?php
			do_action( 'woocommerce_order_details_before_order_table_items', $order );

			foreach ( $order_items as $item_id => $item ) {
				$product = $item->get_product();

				wc_get_template(
					'order/order-details-item.php',
					array(
						'order'              => $order,
						'item_id'            => $item_id,
						'item'               => $item,
						'show_purchase_note' => $show_purchase_note,
						'purchase_note'      => $product ? $product->get_purchase_note() : '',
						'product'            => $product,
					)
				);
			}

			do_action( 'woocommerce_order_details_after_order_table_items', $order );
			?>
		</ul>

		<dl class="lix-totals lix-order-summary__totals">
			<?php
			$item_totals = $order->get_order_item_totals();
			if ( isset( $item_totals['order_total'] ) ) {
				$order_total_row = $item_totals['order_total'];
				unset( $item_totals['order_total'] );
				$item_totals['order_total'] = $order_total_row;
			}
			foreach ( $item_totals as $key => $total ) :
				$is_total_row = ( 'order_total' === $key );
				?>
				<div class="lix-totals__row<?php echo $is_total_row ? ' lix-totals__row--total' : ''; ?> lix-order-summary__total-<?php echo esc_attr( sanitize_html_class( (string) $key ) ); ?>">
					<dt><?php echo esc_html( rtrim( (string) $total['label'], ':' ) ); ?></dt>
					<dd><?php echo wp_kses_post( $total['value'] ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>

		<?php if ( $order->get_customer_note() ) : ?>
			<div class="lix-order-summary__note">
				<span class="lix-order-summary__note-label"><?php esc_html_e( 'Ghi chú đơn hàng', 'laca' ); ?></span>
				<p class="lix-order-summary__note-text">
					<?php
					$customer_note = wc_wptexturize_order_note( $order->get_customer_note() );
					echo wp_kses( nl2br( $customer_note ), array( 'br' => array() ) );
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $actions ) ) : ?>
			<div class="lix-order-summary__actions">
				<?php
				$wp_button_class = wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '';
				foreach ( $actions as $key => $action ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					if ( empty( $action['aria-label'] ) ) {
						/* translators: %1$s Action name, %2$s Order number. */
						$action_aria_label = sprintf( __( '%1$s order number %2$s', 'woocommerce' ), $action['name'], $order->get_order_number() );
					} else {
						$action_aria_label = $action['aria-label'];
					}
					echo '<a href="' . esc_url( $action['url'] ) . '" class="woocommerce-button' . esc_attr( $wp_button_class ) . ' button lix-btn lix-btn--outline ' . esc_attr( sanitize_html_class( $key ) ) . ' order-actions-button" aria-label="' . esc_attr( $action_aria_label ) . '">' . esc_html( $action['name'] ) . '</a>';
					unset( $action_aria_label );
				}
				?>
			</div>
		<?php endif; ?>
	</div>

	<?php do_action( 'woocommerce_order_details_after_order_table', $order ); ?>
</section>
<?php
$summary_html = (string) ob_get_clean();

if ( $is_split ) {
	lix_order_layout_push_aside( $summary_html );
} else {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Nội dung đã escape trong template.
	echo $summary_html;
}

/**
 * Action hook fired after the order details.
 *
 * @since 4.4.0
 * @param WC_Order $order Order data.
 */
do_action( 'woocommerce_after_order_details', $order );

if ( $show_customer_details ) {
	ob_start();
	wc_get_template( 'order/order-details-customer.php', array( 'order' => $order ) );
	$customer_html = (string) ob_get_clean();

	if ( $is_split ) {
		lix_order_layout_push_main( 'addresses', $customer_html );
	} else {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Nội dung đã escape trong order-details-customer.php.
		echo $customer_html;
	}
}
