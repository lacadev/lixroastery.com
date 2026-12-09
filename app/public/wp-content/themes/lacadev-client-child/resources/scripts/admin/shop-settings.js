/**
 * Trang cài đặt "Lix – Tự động hoá đơn hàng" (Phương án B — Vanilla ES6, không jQuery).
 *
 * - Kích hoạt lớp `.lix-settings--js` để progressive enhancement (tắt JS vẫn dùng đầy đủ).
 * - Điều hướng mobile `<select>` chuyển đúng tab `lix_tab`.
 * - Đồng bộ công tắc Bật/Tắt ở đầu thẻ hãng với checkbox WooCommerce thật & thu gọn khi tắt.
 */

const initLixShopSettings = () => {
	const root = document.querySelector( '.lix-settings' );
	if ( ! root ) {
		return;
	}

	root.classList.add( 'lix-settings--js' );

	const mobileSelect = root.querySelector( '[data-lix-mobile-nav]' );
	if ( mobileSelect ) {
		mobileSelect.addEventListener( 'change', () => {
			const selected =
				mobileSelect.options &&
				mobileSelect.options[ mobileSelect.selectedIndex ];
			const targetUrl =
				selected && selected.dataset ? selected.dataset.url || '' : '';
			if ( targetUrl ) {
				window.location.assign( targetUrl );
			}
		} );
	}

	const cards = root.querySelectorAll( '[data-lix-toggle-target]' );
	cards.forEach( ( card ) => {
		const targetId = ( card.dataset.lixToggleTarget || '' ).trim();
		if ( ! targetId ) {
			return;
		}

		const realCheckbox = document.getElementById( targetId );
		const switchInput = card.querySelector( '[data-lix-switch]' );
		if ( ! realCheckbox || ! switchInput ) {
			return;
		}

		const switchLabel = card.querySelector( '[data-lix-switch-label]' );

		const onLabel =
			( switchLabel && switchLabel.dataset.onLabel ) ||
			( switchLabel && switchLabel.textContent ) ||
			'';
		const offLabel =
			( switchLabel && switchLabel.dataset.offLabel ) ||
			( switchLabel && switchLabel.textContent ) ||
			'';

		const syncState = ( isChecked ) => {
			switchInput.checked = isChecked;
			switchInput.setAttribute(
				'aria-expanded',
				isChecked ? 'true' : 'false'
			);
			card.classList.toggle( 'is-collapsed', ! isChecked );
			card.classList.toggle( 'lix-settings__card--off', ! isChecked );
			if ( switchLabel ) {
				switchLabel.textContent = isChecked ? onLabel : offLabel;
			}
		};

		syncState( Boolean( realCheckbox.checked ) );

		switchInput.addEventListener( 'change', () => {
			const next = Boolean( switchInput.checked );
			realCheckbox.checked = next;
			syncState( next );
			realCheckbox.dispatchEvent(
				new Event( 'change', { bubbles: true } )
			);
			realCheckbox.dispatchEvent(
				new Event( 'input', { bubbles: true } )
			);
		} );

		realCheckbox.addEventListener( 'change', () => {
			syncState( Boolean( realCheckbox.checked ) );
		} );
	} );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initLixShopSettings );
} else {
	initLixShopSettings();
}
