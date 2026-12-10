<?php
/**
 * Checkout billing information form
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/checkout/form-billing.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.6.0
 * @global WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;

$fields       = $checkout->get_checkout_fields( 'billing' );
$contact_keys = [
	'billing_first_name',
	'billing_last_name',
	'billing_email',
	'billing_phone',
];

$contact_fields = [];
foreach ( $contact_keys as $ckey ) {
	if ( isset( $fields[ $ckey ] ) ) {
		$contact_fields[ $ckey ] = $fields[ $ckey ];
	}
}

$address_fields = [];
foreach ( $fields as $key => $field ) {
	if ( ! isset( $contact_fields[ $key ] ) ) {
		$address_fields[ $key ] = $field;
	}
}
?>
<div class="woocommerce-billing-fields">
	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<div class="lix-checkout__billing-groups">
		<fieldset class="lix-checkout__fieldset lix-checkout__fieldset--contact">
			<legend class="lix-checkout__heading"><?php esc_html_e( 'Thông tin liên hệ', 'laca' ); ?></legend>
			<div class="lix-checkout__fields">
				<?php
				foreach ( $contact_fields as $key => $field ) {
					woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
				}
				?>
			</div>
		</fieldset>

		<fieldset class="lix-checkout__fieldset lix-checkout__fieldset--address">
			<legend class="lix-checkout__heading"><?php esc_html_e( 'Địa chỉ giao hàng', 'laca' ); ?></legend>
			<div class="woocommerce-billing-fields__field-wrapper lix-checkout__fields">
				<?php
				foreach ( $address_fields as $key => $field ) {
					woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
				}
				?>
			</div>
		</fieldset>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
</div>

<?php if ( ! is_user_logged_in() && $checkout->is_registration_enabled() ) : ?>
	<div class="woocommerce-account-fields lix-checkout__section">
		<?php if ( ! $checkout->is_registration_required() ) : ?>

			<p class="form-row form-row-wide create-account lix-checkout__check-row">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox lix-checkout__checkbox-label">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox lix-checkout__checkbox" id="createaccount" <?php checked( ( true === $checkout->get_value( 'createaccount' ) || ( true === apply_filters( 'woocommerce_create_account_default_checked', false ) ) ), true ); ?> type="checkbox" name="createaccount" value="1" />
					<span><?php esc_html_e( 'Create an account?', 'woocommerce' ); ?></span>
				</label>
			</p>

		<?php endif; ?>

		<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); ?>

		<?php if ( $checkout->get_checkout_fields( 'account' ) ) : ?>

			<div class="create-account">
				<?php foreach ( $checkout->get_checkout_fields( 'account' ) as $key => $field ) : ?>
					<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
				<?php endforeach; ?>
				<div class="clear"></div>
			</div>

		<?php endif; ?>

		<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); ?>
	</div>
<?php endif; ?>
