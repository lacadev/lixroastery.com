<?php
/**
 * App Layout: layouts/app.php
 *
 * Archive thẻ journal-tags (/journal-tags/{slug}) — dùng chung bố cục
 * Journal (tiêu đề + mô tả + lưới bài viết AJAX), xem taxonomy-journal-cat.php.
 * Thẻ không phân cấp nên chỉ có 1 "tab" là chính nó (không hiện thanh tab).
 * Trước đây rơi về archive.php chung: tiêu đề in lộ "<span>", mô tả tràn
 * mép màn hình, lưới bài không có style.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/taxonomy-journal-cat.php';
