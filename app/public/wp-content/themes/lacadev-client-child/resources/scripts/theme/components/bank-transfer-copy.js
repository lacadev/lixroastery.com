// Nút sao chép số tài khoản / nội dung chuyển khoản (chữ nút đọc từ data-* đã i18n).
const copyText = async ( value ) => {
	if ( navigator.clipboard && navigator.clipboard.writeText ) {
		await navigator.clipboard.writeText( value );
		return true;
	}

	// Dự phòng cho môi trường HTTP nội bộ khi Clipboard API không khả dụng.
	const textarea = document.createElement( 'textarea' );
	textarea.value = value;
	textarea.setAttribute( 'readonly', '' );
	textarea.style.position = 'fixed';
	textarea.style.opacity = '0';
	document.body.appendChild( textarea );
	textarea.select();

	let copied = false;
	try {
		copied = document.execCommand( 'copy' );
	} finally {
		document.body.removeChild( textarea );
	}

	return copied;
};

document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest(
		'.lix-bank-transfer__copy, [data-lix-copy]'
	);
	if ( ! button ) {
		return;
	}

	const value = button.dataset.copyValue || button.dataset.lixCopy || '';
	if ( ! value ) {
		return;
	}

	const defaultLabel = button.dataset.labelDefault || button.textContent;
	const copiedLabel = button.dataset.labelCopied || defaultLabel;

	copyText( value )
		.then( ( ok ) => {
			if ( ! ok ) {
				return;
			}

			button.textContent = copiedLabel;
			button.classList.add( 'is-copied' );

			if ( button._lixCopyTimer ) {
				window.clearTimeout( button._lixCopyTimer );
			}

			button._lixCopyTimer = window.setTimeout( () => {
				button.textContent = defaultLabel;
				button.classList.remove( 'is-copied' );
			}, 2000 );
		} )
		.catch( () => {} );
} );

// Tự động kiểm tra trạng thái thanh toán trên trang cảm ơn (mỗi 5s, tối đa 20 phút, tạm dừng khi tab ẩn).
const POLL_INTERVAL_MS = 5000;
const POLL_MAX_DURATION_MS = 20 * 60 * 1000;

const initOrderStatusPolling = () => {
	const boxes = document.querySelectorAll(
		'.lix-bank-transfer[data-status-url]'
	);
	if ( ! boxes.length ) {
		return;
	}

	boxes.forEach( ( box ) => {
		const statusUrl = box.dataset.statusUrl || '';
		if ( ! statusUrl ) {
			return;
		}

		const paidText = box.dataset.paidText || '';
		const statusEl = box.querySelector( '.lix-bank-transfer__status' );
		const startedAt = Date.now();
		let timerId = null;
		let stopped = false;
		let inFlight = false;

		const stopPolling = () => {
			stopped = true;
			if ( timerId !== null ) {
				window.clearInterval( timerId );
				timerId = null;
			}
			document.removeEventListener(
				'visibilitychange',
				handleVisibilityChange
			);
		};

		const markPaid = () => {
			stopPolling();
			box.classList.add( 'is-paid' );

			[
				'.lix-bank-transfer__desc',
				'.lix-bank-transfer__body',
				'.lix-bank-transfer__note',
			].forEach( ( selector ) => {
				const el = box.querySelector( selector );
				if ( el ) {
					el.hidden = true;
				}
			} );

			if ( statusEl ) {
				statusEl.textContent = paidText;
				statusEl.hidden = false;
			}

			// Ẩn khối "Our bank details" của WooCommerce nằm cùng trang cảm ơn.
			const orderContainer = box.closest( '.woocommerce-order' );
			if ( orderContainer ) {
				orderContainer
					.querySelectorAll( '.woocommerce-bacs-bank-details' )
					.forEach( ( bacsEl ) => {
						bacsEl.hidden = true;
					} );
			}
		};

		const pollOnce = () => {
			if ( stopped || inFlight ) {
				return;
			}

			if ( Date.now() - startedAt >= POLL_MAX_DURATION_MS ) {
				stopPolling();
				return;
			}

			if ( document.visibilityState === 'hidden' ) {
				return;
			}

			inFlight = true;
			window
				.fetch( statusUrl, {
					credentials: 'same-origin',
					cache: 'no-store',
				} )
				.then( ( res ) => ( res.ok ? res.json() : null ) )
				.then( ( data ) => {
					if ( data && data.paid === true ) {
						markPaid();
					}
				} )
				.catch( () => {} )
				.finally( () => {
					inFlight = false;
				} );
		};

		function handleVisibilityChange() {
			if ( document.visibilityState === 'visible' ) {
				pollOnce();
			}
		}

		document.addEventListener( 'visibilitychange', handleVisibilityChange );
		timerId = window.setInterval( pollOnce, POLL_INTERVAL_MS );
	} );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initOrderStatusPolling );
} else {
	initOrderStatusPolling();
}
