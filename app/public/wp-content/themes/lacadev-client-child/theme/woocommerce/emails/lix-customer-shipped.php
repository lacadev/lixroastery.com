<?php

/**
 * Email HTML gửi khách hàng: Đơn hàng đã được gửi đi.
 *
 * @var WC_Order      $order
 * @var LixShipment[] $shipments
 * @var string        $email_heading
 * @var string        $additional_content
 * @var bool          $sent_to_admin
 * @var bool          $plain_text
 * @var WC_Email      $email
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

do_action('woocommerce_email_header', $email_heading, $email);
?>

<p>
    <?php
    echo esc_html(sprintf(
        /* translators: %s: tên khách hàng */
        __('Xin chào %s,', 'laca'),
        $order->get_billing_first_name() ?: $order->get_formatted_billing_full_name()
    ));
    ?>
</p>

<p>
    <?php
    echo esc_html(sprintf(
        /* translators: %s: số đơn hàng */
        __('Đơn hàng #%s của bạn đã được bàn giao cho đơn vị vận chuyển và đang trên đường giao đến bạn.', 'laca'),
        $order->get_order_number()
    ));
    ?>
</p>

<?php
$order_tracking_link = ($order instanceof WC_Order && class_exists('LixEmailShipped'))
    ? LixEmailShipped::orderTrackingLink($order)
    : '';
?>
<?php if ($order_tracking_link !== '') : ?>
    <p style="margin: 16px 0;">
        <a
            href="<?php echo esc_url($order_tracking_link); ?>"
            style="display: inline-block; padding: 10px 18px; background: #18181b; color: #ffffff; text-decoration: none; font-weight: 600;"
        >
            <?php esc_html_e('Xem đơn hàng và hành trình', 'laca'); ?>
        </a>
    </p>
<?php endif; ?>

<?php if (!empty($shipments)) : ?>
    <div style="margin: 16px 0; padding: 14px 16px; border: 1px solid #e4e4e7; background: #fafafa;">
        <h2 style="margin: 0 0 10px; font-size: 15px;">
            <?php esc_html_e('Thông tin vận đơn', 'laca'); ?>
        </h2>
        <?php foreach ($shipments as $shipment) : ?>
            <?php
            $carrier_label = LixCarrierRegistry::label($shipment->carrier);
            $track_url = LixCarrierRegistry::trackingUrl($shipment->carrier, $shipment->tracking_no);
            ?>
            <p style="margin: 0 0 8px;">
                <strong><?php esc_html_e('Đơn vị vận chuyển:', 'laca'); ?></strong>
                <?php echo esc_html($carrier_label); ?><br>
                <strong><?php esc_html_e('Mã vận đơn:', 'laca'); ?></strong>
                <code><?php echo esc_html($shipment->tracking_no); ?></code>
            </p>
            <?php if ($track_url !== '') : ?>
                <p style="margin: 0 0 12px;">
                    <a
                        href="<?php echo esc_url($track_url); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        style="display: inline-block; padding: 8px 14px; background: #ffffff; color: #18181b; border: 1px solid #18181b; text-decoration: none; font-weight: 600;"
                    >
                        <?php esc_html_e('Tra cứu trên trang hãng', 'laca'); ?>
                    </a>
                </p>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email);
?>

<p>
    <?php esc_html_e('Nếu có thắc mắc về đơn hàng hoặc cần hỗ trợ giao nhận, bạn có thể trả lời trực tiếp email này.', 'laca'); ?>
</p>

<?php
if (!empty($additional_content)) {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
}

do_action('woocommerce_email_footer', $email);
