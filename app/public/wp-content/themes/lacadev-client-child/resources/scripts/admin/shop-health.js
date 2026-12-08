/**
 * Trang "Kiểm tra trước khi bán" & ẩn thông báo admin 24 giờ (Vanilla ES6, không jQuery).
 *
 * - Nút "Thử kết nối" gửi POST tới `wp_ajax_lix_shop_health_test`, khoá nút trong lúc chạy
 *   và in kết quả vào vùng `aria-live="polite"`.
 * - Nút "Ẩn 24 giờ" trên notice gửi POST tới `wp_ajax_lix_shop_health_dismiss_notice` rồi ẩn khối.
 * - Toàn bộ câu hiển thị lấy từ thuộc tính `data-*` do PHP in ra (đã qua gettext).
 */

const initShopHealthTests = () => {
	const root = document.querySelector( '.lix-health' );
	if ( ! root ) {
		return;
	}

	const ajaxUrl = root.dataset.ajaxUrl || window.ajaxurl || '';
	const action = root.dataset.action || 'lix_shop_health_test';
	const nonce = root.dataset.nonce || '';
	const testingText = root.dataset.testingText || '';
	const errorText = root.dataset.errorText || '';
	const msUnit = root.dataset.msUnit || 'ms';

	if ( ! ajaxUrl || ! nonce ) {
		return;
	}

	const buttons = root.querySelectorAll( '[data-lix-test-carrier]' );
	buttons.forEach( ( button ) => {
		button.addEventListener( 'click', async () => {
			const carrier = ( button.dataset.lixTestCarrier || '' ).trim();
			if ( ! carrier || button.disabled ) {
				return;
			}

			const row = button.closest( '.lix-health__carrier-row' );
			const resultEl =
				( row &&
					row.querySelector(
						`[data-lix-result-for="${ carrier }"]`
					) ) ||
				root.querySelector( `[data-lix-result-for="${ carrier }"]` );

			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );

			if ( resultEl ) {
				resultEl.classList.remove(
					'lix-health__test-result--ok',
					'lix-health__test-result--error'
				);
				resultEl.textContent = testingText;
			}

			const body = new URLSearchParams();
			body.set( 'action', action );
			body.set( 'nonce', nonce );
			body.set( 'carrier', carrier );

			try {
				const response = await fetch( ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type':
							'application/x-www-form-urlencoded; charset=UTF-8',
					},
					body: body.toString(),
				} );

				let json = null;
				try {
					json = await response.json();
				} catch ( parseErr ) {
					json = null;
				}

				const payload = json && json.data ? json.data : {};
				const isOk = Boolean( json && json.success && payload.ok );
				const msg = payload.message || errorText;
				const ms =
					typeof payload.ms === 'number' && payload.ms > 0
						? ` (${ payload.ms } ${ msUnit })`
						: '';

				if ( resultEl ) {
					resultEl.classList.toggle(
						'lix-health__test-result--ok',
						isOk
					);
					resultEl.classList.toggle(
						'lix-health__test-result--error',
						! isOk
					);
					resultEl.textContent = `${ msg }${ ms }`;
				}
			} catch ( err ) {
				if ( resultEl ) {
					resultEl.classList.add( 'lix-health__test-result--error' );
					resultEl.textContent = errorText;
				}
			} finally {
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
			}
		} );
	} );
};

const initShopHealthNotice = () => {
	const dismissLinks = document.querySelectorAll(
		'[data-lix-health-dismiss]'
	);
	dismissLinks.forEach( ( link ) => {
		link.addEventListener( 'click', async ( event ) => {
			const ajaxUrl = link.dataset.ajaxUrl || window.ajaxurl || '';
			const action = link.dataset.action || '';
			const nonce = link.dataset.nonce || '';
			if ( ! ajaxUrl || ! action || ! nonce ) {
				return;
			}

			event.preventDefault();
			const notice = link.closest( '.lix-health-notice' );

			const body = new URLSearchParams();
			body.set( 'action', action );
			body.set( 'nonce', nonce );

			try {
				await fetch( ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type':
							'application/x-www-form-urlencoded; charset=UTF-8',
					},
					body: body.toString(),
				} );
			} catch ( err ) {
				// Nếu lỗi mạng vẫn ẩn tạm trên màn hình hiện tại.
			}

			if ( notice ) {
				notice.hidden = true;
			}
		} );
	} );
};

const bootShopHealth = () => {
	initShopHealthTests();
	initShopHealthNotice();
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', bootShopHealth );
} else {
	bootShopHealth();
}
