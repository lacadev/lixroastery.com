<?php
/**
 * Output a single payment method
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/payment-method.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see         https://woocommerce.com/document/template-structure/
 * @package     WooCommerce\Templates
 * @version     3.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$gateway_id   = (string) $gateway->id;
$is_chosen    = (bool) $gateway->chosen;
$icon_html    = (string) $gateway->get_icon();
?>
<li class="wc_payment_method payment_method_<?php echo esc_attr( $gateway_id ); ?> lix-payment__item<?php echo $is_chosen ? ' is-selected' : ''; ?>">
	<div class="lix-payment__head">
		<input
			id="payment_method_<?php echo esc_attr( $gateway_id ); ?>"
			type="radio"
			class="input-radio lix-payment__radio"
			name="payment_method"
			value="<?php echo esc_attr( $gateway_id ); ?>"
			<?php checked( $is_chosen, true ); ?>
			data-order_button_text="<?php echo esc_attr( $gateway->order_button_text ); ?>"
		/>
		<label class="lix-payment__label" for="payment_method_<?php echo esc_attr( $gateway_id ); ?>">
			<span class="lix-payment__radio-ui" aria-hidden="true"></span>
			<span class="lix-payment__title"><?php echo wp_kses_post( $gateway->get_title() ); ?></span>
			<?php if ( $icon_html !== '' ) : ?>
				<span class="lix-payment__icon"><?php echo wp_kses_post( $icon_html ); ?></span>
			<?php endif; ?>
		</label>
	</div>
	<?php if ( $gateway->has_fields() || $gateway->get_description() ) : ?>
		<div class="payment_box payment_method_<?php echo esc_attr( $gateway_id ); ?> lix-payment__box<?php echo ! $is_chosen ? ' is-hidden' : ''; ?>">
			<?php $gateway->payment_fields(); ?>
		</div>
	<?php endif; ?>
</li>
