/**
 * Mobile Menu — phần bổ sung của child.
 *
 * Mở/đóng overlay + accordion submenu do parent theme lo (theme.js →
 * lacadev-client/resources/scripts/theme/components/mobile-menu.js). Child
 * KHÔNG gắn lại click vào #btn-hamburger hay link submenu: trước đây cả 2
 * cùng gắn nên mỗi lần bấm toggle 2 lần (mở rồi đóng ngay) → hamburger và
 * danh mục con trên mobile "bấm không được".
 *
 * Child chỉ thêm những gì parent chưa có: phím Escape, bàn phím Enter/Space
 * cho div role="button", đồng bộ aria-expanded / aria-hidden.
 */

export function initMobileMenu() {
	const burgerBtn = document.getElementById( 'btn-hamburger' );
	const overlay = document.querySelector( '.header__overlay' );
	if ( ! burgerBtn || ! overlay ) {
		return;
	}

	const syncAria = () => {
		const isOpen = overlay.classList.contains( 'active' );
		burgerBtn.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
		overlay.setAttribute( 'aria-hidden', isOpen ? 'false' : 'true' );
	};
	new window.MutationObserver( syncAria ).observe( overlay, {
		attributes: true,
		attributeFilter: [ 'class' ],
	} );

	// div role="button" không tự nhận Enter/Space như <button>.
	burgerBtn.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Enter' || e.key === ' ' ) {
			e.preventDefault();
			burgerBtn.click();
		}
	} );

	// Đóng bằng nút đóng của chính overlay → dùng lại đúng logic đóng của parent.
	document.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' && overlay.classList.contains( 'active' ) ) {
			overlay.querySelector( '.header__overlay-close' )?.click();
		}
	} );
}
