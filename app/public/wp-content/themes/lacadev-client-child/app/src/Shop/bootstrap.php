<?php

/**
 * Bootstrap module tự động hoá đơn hàng WooCommerce (SHOP-AUTO).
 *
 * Nạp qua `C/app/hooks.php`, chỉ kích hoạt khi WooCommerce đang hoạt động.
 * Tất cả class sử dụng tên global với tiền tố `Lix` (cùng quy ước với
 * `CartAjaxHandler`, `NewsletterMailer` của child theme).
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

require_once $lix_shop_dir . 'Support/LixShopSettings.php';
require_once $lix_shop_dir . 'Order/LixOrderLocale.php';
require_once $lix_shop_dir . 'Order/LixOrderStatuses.php';
require_once $lix_shop_dir . 'Checkout/LixPaypalFee.php';
require_once $lix_shop_dir . 'Checkout/LixPaypalUsd.php';
require_once $lix_shop_dir . 'Payment/LixBankTransfer.php';
require_once $lix_shop_dir . 'Payment/LixSepayWebhook.php';
require_once $lix_shop_dir . 'Order/LixUnpaidCanceller.php';

new LixShopSettings();
new LixOrderLocale();
new LixOrderStatuses();
new LixPaypalFee();
new LixPaypalUsd();
new LixBankTransfer();
new LixSepayWebhook();
new LixUnpaidCanceller();
