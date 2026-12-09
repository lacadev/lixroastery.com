<?php

/**
 * Bootstrap module tự động hoá đơn hàng WooCommerce (SHOP-AUTO).
 *
 * Nạp qua `C/app/hooks.php`, chỉ kích hoạt khi WooCommerce đang hoạt động.
 * Tất cả class sử dụng tên global với tiền tố `Lix` (cùng quy ước với
 * `CartAjaxHandler`, `NewsletterMailer` của child theme).
 *
 * Thứ tự nạp: Support → Order → Checkout → Payment → Shipping core →
 * Carrier → Method → Service → Admin → Webhook → Email.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WooCommerce')) {
    return;
}

$lix_shop_dir = __DIR__ . DIRECTORY_SEPARATOR;

// Support
require_once $lix_shop_dir . 'Support/LixShopSettings.php';
require_once $lix_shop_dir . 'Support/LixOrderLock.php';
require_once $lix_shop_dir . 'Support/LixMoney.php';
require_once $lix_shop_dir . 'Support/LixShopHealth.php';
require_once $lix_shop_dir . 'Support/LixShopHealthAjax.php';
require_once $lix_shop_dir . 'Support/LixShopHealthPage.php';
require_once $lix_shop_dir . 'Support/LixShopGuide.php';

// Order
require_once $lix_shop_dir . 'Order/LixOrderLocale.php';
require_once $lix_shop_dir . 'Order/LixOrderStatuses.php';
require_once $lix_shop_dir . 'Order/LixUnpaidCanceller.php';
require_once $lix_shop_dir . 'Order/LixOrderTrackingGuard.php';

// Checkout & Payment
require_once $lix_shop_dir . 'Checkout/LixPaypalFee.php';
require_once $lix_shop_dir . 'Checkout/LixPaypalUsd.php';
require_once $lix_shop_dir . 'Payment/LixBankTransfer.php';
require_once $lix_shop_dir . 'Payment/LixSepayWebhook.php';

// Shipping Core & DTOs
require_once $lix_shop_dir . 'Shipping/LixHttp.php';
require_once $lix_shop_dir . 'Shipping/DTO/LixPackage.php';
require_once $lix_shop_dir . 'Shipping/DTO/LixRate.php';
require_once $lix_shop_dir . 'Shipping/DTO/LixShipment.php';
require_once $lix_shop_dir . 'Shipping/DTO/LixTrackingEvent.php';
require_once $lix_shop_dir . 'Shipping/Contracts/LixCarrier.php';
require_once $lix_shop_dir . 'Shipping/LixCarrierRegistry.php';
require_once $lix_shop_dir . 'Shipping/LixPackageBuilder.php';

// Carriers
require_once $lix_shop_dir . 'Shipping/Carriers/LixGhnAddress.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixGhnCarrier.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixVtpClient.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixVtpAddress.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixVtpCarrier.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixDhlClient.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixDhlCarrier.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixUpsClient.php';
require_once $lix_shop_dir . 'Shipping/Carriers/LixUpsCarrier.php';

// Checkout VN Address, Service, Admin Metabox, Webhook
require_once $lix_shop_dir . 'Shipping/LixVnAddressFields.php';
require_once $lix_shop_dir . 'Shipping/LixShipmentService.php';
require_once $lix_shop_dir . 'Shipping/Admin/LixShippingMetaBox.php';
require_once $lix_shop_dir . 'Shipping/Front/LixOrderTracking.php';
require_once $lix_shop_dir . 'Shipping/LixShippingWebhook.php';

// Khởi tạo các module chính.
new LixShopSettings();
LixShopHealth::registerCacheInvalidation();
new LixShopHealthAjax();
if (is_admin()) {
    new LixShopHealthPage();
    new LixShopGuide();
}
new LixOrderLocale();
new LixOrderStatuses();
new LixPaypalFee();
new LixPaypalUsd();
new LixBankTransfer();
new LixSepayWebhook();
new LixUnpaidCanceller();
new LixOrderTrackingGuard();
new LixVnAddressFields();
new LixShipmentService();
new LixShippingMetaBox();
new LixOrderTracking();
new LixShippingWebhook();

// Đăng ký các phương thức vận chuyển API khi WooCommerce khởi tạo shipping.
add_filter('woocommerce_shipping_methods', static function (array $methods) use ($lix_shop_dir): array {
    require_once $lix_shop_dir . 'Shipping/Methods/LixApiShippingMethod.php';
    require_once $lix_shop_dir . 'Shipping/Methods/LixGhnShippingMethod.php';
    require_once $lix_shop_dir . 'Shipping/Methods/LixVtpShippingMethod.php';
    require_once $lix_shop_dir . 'Shipping/Methods/LixDhlShippingMethod.php';
    require_once $lix_shop_dir . 'Shipping/Methods/LixUpsShippingMethod.php';
    $methods[LixGhnShippingMethod::METHOD_ID] = 'LixGhnShippingMethod';
    $methods[LixVtpShippingMethod::METHOD_ID] = 'LixVtpShippingMethod';
    $methods[LixDhlShippingMethod::METHOD_ID] = 'LixDhlShippingMethod';
    $methods[LixUpsShippingMethod::METHOD_ID] = 'LixUpsShippingMethod';

    return $methods;
});

// Đăng ký email khách "Đơn hàng đã được gửi đi" và action trigger đi kèm.
add_filter('woocommerce_email_actions', static function (array $actions): array {
    $action = 'woocommerce_order_status_' . LixOrderStatuses::SLUG_SHIPPED;
    if (!in_array($action, $actions, true)) {
        $actions[] = $action;
    }

    return $actions;
});

add_filter('woocommerce_email_classes', static function (array $emails) use ($lix_shop_dir): array {
    require_once $lix_shop_dir . 'Shipping/Emails/LixEmailShipped.php';
    $emails['LixEmailShipped'] = new LixEmailShipped();

    return $emails;
});
