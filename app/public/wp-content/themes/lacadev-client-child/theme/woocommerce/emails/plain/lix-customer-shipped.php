<?php

/**
 * Email văn bản thuần gửi khách hàng: Đơn hàng đã được gửi đi.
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

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html(wp_strip_all_tags($email_heading));
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo esc_html(sprintf(
    /* translators: %s: tên khách hàng */
    __('Xin chào %s,', 'laca'),
    $order->get_billing_first_name() ?: $order->get_formatted_billing_full_name()
)) . "\n\n";

echo esc_html(sprintf(
    /* translators: %s: số đơn hàng */
    __('Đơn hàng #%s của bạn đã được bàn giao cho đơn vị vận chuyển và đang trên đường giao đến bạn.', 'laca'),
    $order->get_order_number()
)) . "\n\n";

$order_tracking_link = ($order instanceof WC_Order && class_exists('LixEmailShipped'))
    ? LixEmailShipped::orderTrackingLink($order)
    : '';
if ($order_tracking_link !== '') {
    echo esc_html__('Xem đơn hàng và hành trình:', 'laca') . ' ' . esc_url_raw($order_tracking_link) . "\n\n";
}

if (!empty($shipments)) {
    echo esc_html__('Thông tin vận đơn', 'laca') . "\n";
    echo "-----------------------------------------\n";
    foreach ($shipments as $shipment) {
        $carrier_label = LixCarrierRegistry::label($shipment->carrier);
        $track_url = LixCarrierRegistry::trackingUrl($shipment->carrier, $shipment->tracking_no);
        echo esc_html__('Đơn vị vận chuyển:', 'laca') . ' ' . esc_html($carrier_label) . "\n";
        echo esc_html__('Mã vận đơn:', 'laca') . ' ' . esc_html($shipment->tracking_no) . "\n";
        if ($track_url !== '') {
            echo esc_html__('Tra cứu trên trang hãng:', 'laca') . ' ' . esc_url_raw($track_url) . "\n";
        }
        echo "\n";
    }
}

do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email);

echo "\n" . esc_html__('Nếu có thắc mắc về đơn hàng hoặc cần hỗ trợ giao nhận, bạn có thể trả lời trực tiếp email này.', 'laca') . "\n\n";

if (!empty($additional_content)) {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}

echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')));
