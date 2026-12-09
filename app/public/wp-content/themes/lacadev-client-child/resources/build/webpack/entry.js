/**
 * The internal dependencies.
 */
const utils = require('../lib/utils');
const path = require('path');

// Trỏ trực tiếp source scripts về parent theme
const parentSrc = path.resolve(__dirname, '../../../../lacadev-client/resources/scripts');
const childSrc  = path.resolve(__dirname, '../../scripts');

module.exports = {
  'theme': path.join(parentSrc, 'theme/index.js'),
  'admin': path.join(parentSrc, 'admin/index.js'),
  'login': path.join(parentSrc, 'login/index.js'),
  // 'editor' vốn chỉ trỏ vào parent (Quicksand) — bundle thêm fonts.scss của
  // child (Oswald/Afacad) để trang soạn thảo Gutenberg cũng load được các
  // font riêng của site, không chỉ frontend. Cùng pattern với entry 'child'.
  'editor': [
    path.join(parentSrc, 'editor/index.js'),
    utils.srcStylesPath('theme/base/_fonts.scss'),
  ],
  'editor-quote': path.join(childSrc, 'editor/quote-customization.js'),
  // Child theme: SCSS override + custom JS (archive-gallery, etc.)
  // Dùng array entry để webpack bundle cả 2 vào dist/child.js + dist/styles/child.css
  'child': [
    utils.srcStylesPath('child.scss'),
    path.join(childSrc, 'theme/index.js'),
  ],
  // Child theme admin overrides (nhãn trạng thái đơn hàng WooCommerce, metabox vận chuyển, kiểm tra trước khi bán...)
  'admin-child': [
    utils.srcStylesPath('admin-child.scss'),
    path.join(childSrc, 'admin/shipping-metabox.js'),
    path.join(childSrc, 'admin/shop-health.js'),
    path.join(childSrc, 'admin/shop-settings.js'),
    path.join(childSrc, 'admin/shop-guide.js'),
  ],
  // Laca SEO Admin Bundle (Phase 0 & 1)
  'laca-seo': [
    path.join(parentSrc, 'admin/laca-seo/index.js'),
    path.resolve(__dirname, '../../../../lacadev-client/resources/styles/admin/laca-seo/index.scss'),
  ],
  // Laca SEO Editor Bundle (Phase 2)
  'laca-seo-editor': [
    path.join(parentSrc, 'admin/laca-seo/editor.js'),
    path.resolve(__dirname, '../../../../lacadev-client/resources/styles/admin/laca-seo/editor.scss'),
  ],
};
