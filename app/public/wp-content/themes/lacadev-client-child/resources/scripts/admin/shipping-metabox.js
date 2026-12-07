/**
 * Admin Shipping Metabox interactions (Vanilla ES6, zero jQuery).
 *
 * Handles GHN rate quoting, GHN shipment creation, manual tracking entry,
 * A5 label printing, and shipment cancellation via admin-ajax.
 */

const initShippingMetaBox = () => {
	const box = document.querySelector( '.lix-ship-box' );
	const config = window.lixShipMetaBox || null;

	if ( ! box || ! config || ! config.ajaxUrl ) {
		return;
	}

	const orderId = box.dataset.orderId || '';
	const nonce = box.dataset.nonce || '';
	const labels = config.labels || {};
	const noticeEl = box.querySelector( '.lix-ship-notice' );

	const showNotice = ( message, isError = false ) => {
		if ( ! noticeEl ) {
			return;
		}
		noticeEl.textContent = message || '';
		noticeEl.classList.toggle( 'lix-ship-notice--error', isError );
		noticeEl.classList.toggle( 'lix-ship-notice--success', ! isError );
		noticeEl.hidden = ! message;
	};

	const setBusy = ( busy ) => {
		box.classList.toggle( 'is-busy', busy );
		box.querySelectorAll( 'button' ).forEach( ( btn ) => {
			btn.disabled = busy;
		} );
	};

	const readDims = () => {
		const weight = box.querySelector( '#lix-ship-weight' );
		const length = box.querySelector( '#lix-ship-length' );
		const width = box.querySelector( '#lix-ship-width' );
		const height = box.querySelector( '#lix-ship-height' );

		return {
			weight_g: weight ? weight.value : '',
			length_cm: length ? length.value : '',
			width_cm: width ? width.value : '',
			height_cm: height ? height.value : '',
		};
	};

	const postAjax = async ( action, extra = {} ) => {
		const body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'order_id', orderId );
		body.set( 'nonce', nonce );

		Object.entries( extra ).forEach( ( [ key, value ] ) => {
			if ( value !== undefined && value !== null ) {
				body.set( key, String( value ) );
			}
		} );

		const response = await fetch( config.ajaxUrl, {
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
		} catch ( err ) {
			throw new Error( labels.networkError || '' );
		}

		if ( ! json || ! json.success ) {
			const msg =
				json && json.data && json.data.message
					? json.data.message
					: labels.networkError || '';
			throw new Error( msg );
		}

		return json.data || {};
	};

	const apiCarrierSelect = box.querySelector( '#lix-ship-api-carrier' );
	const quoteBtn = box.querySelector( '.lix-ship-btn-quote' );
	const serviceSelect = box.querySelector( '#lix-ship-api-service' );

	const resetServices = () => {
		if ( ! serviceSelect ) {
			return;
		}
		serviceSelect.innerHTML = '';
		const opt = document.createElement( 'option' );
		opt.value = '';
		opt.textContent = labels.fetchRatesPrompt || '';
		serviceSelect.appendChild( opt );
	};

	if ( apiCarrierSelect && serviceSelect ) {
		apiCarrierSelect.addEventListener( 'change', () => {
			resetServices();
			showNotice( '', false );
		} );
	}

	if ( quoteBtn && serviceSelect && apiCarrierSelect ) {
		quoteBtn.addEventListener( 'click', async () => {
			const carrierId = apiCarrierSelect.value.trim();
			if ( ! carrierId ) {
				showNotice( labels.selectCarrier || '', true );
				return;
			}

			setBusy( true );
			showNotice( labels.loading || '', false );
			try {
				const data = await postAjax( 'lix_ship_quote', {
					...readDims(),
					carrier: carrierId,
				} );
				const rates = Array.isArray( data.rates ) ? data.rates : [];
				const preferredCarrier =
					serviceSelect.dataset.selectedCarrier || '';
				const preferredService =
					preferredCarrier === carrierId
						? serviceSelect.dataset.selectedService || ''
						: '';

				serviceSelect.innerHTML = '';

				if ( ! rates.length ) {
					const opt = document.createElement( 'option' );
					opt.value = '';
					opt.textContent = labels.noRates || '';
					serviceSelect.appendChild( opt );
					showNotice( labels.noRates || '', true );
					return;
				}

				rates.forEach( ( rate ) => {
					const opt = document.createElement( 'option' );
					opt.value = rate.service_code || '';
					opt.textContent = `${ rate.label || '' } — ${
						rate.cost_text || ''
					}`;
					if ( preferredService && opt.value === preferredService ) {
						opt.selected = true;
					}
					serviceSelect.appendChild( opt );
				} );

				showNotice( labels.ratesLoaded || '', false );
			} catch ( err ) {
				showNotice( err.message, true );
			} finally {
				setBusy( false );
			}
		} );
	}

	const createBtn = box.querySelector( '.lix-ship-btn-create' );
	if ( createBtn && serviceSelect && apiCarrierSelect ) {
		createBtn.addEventListener( 'click', async () => {
			const carrierId = apiCarrierSelect.value.trim();
			if ( ! carrierId ) {
				showNotice( labels.selectCarrier || '', true );
				return;
			}

			const serviceCode = serviceSelect.value.trim();
			if ( ! serviceCode ) {
				showNotice( labels.selectService || '', true );
				return;
			}

			setBusy( true );
			showNotice( labels.loading || '', false );
			try {
				const data = await postAjax( 'lix_ship_create', {
					...readDims(),
					carrier: carrierId,
					service_code: serviceCode,
				} );
				showNotice( data.message || '', false );
				window.location.reload();
			} catch ( err ) {
				showNotice( err.message, true );
				setBusy( false );
			}
		} );
	}

	const manualBtn = box.querySelector( '.lix-ship-btn-manual' );
	const carrierSelect = box.querySelector( '#lix-ship-manual-carrier' );
	const trackingInput = box.querySelector( '#lix-ship-manual-tracking' );

	if ( manualBtn && carrierSelect && trackingInput ) {
		manualBtn.addEventListener( 'click', async () => {
			const trackingNo = trackingInput.value.trim();
			if ( ! trackingNo ) {
				showNotice( labels.enterTracking || '', true );
				trackingInput.focus();
				return;
			}

			setBusy( true );
			showNotice( labels.loading || '', false );
			try {
				const data = await postAjax( 'lix_ship_manual', {
					carrier: carrierSelect.value,
					tracking_no: trackingNo,
				} );
				showNotice( data.message || '', false );
				window.location.reload();
			} catch ( err ) {
				showNotice( err.message, true );
				setBusy( false );
			}
		} );
	}

	box.addEventListener( 'click', async ( event ) => {
		const printBtn = event.target.closest( '.lix-ship-btn-print' );
		if ( printBtn ) {
			setBusy( true );
			showNotice( labels.loading || '', false );
			try {
				const data = await postAjax( 'lix_ship_print', {
					index: printBtn.dataset.index || '0',
				} );
				if ( data.url ) {
					const win = window.open(
						data.url,
						'_blank',
						'noopener,noreferrer'
					);
					if ( ! win ) {
						showNotice( labels.popupBlocked || '', true );
					} else {
						showNotice( '', false );
					}
				}
			} catch ( err ) {
				showNotice( err.message, true );
			} finally {
				setBusy( false );
			}
			return;
		}

		const cancelBtn = event.target.closest( '.lix-ship-btn-cancel' );
		if ( cancelBtn ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( labels.confirmCancel || '' ) ) {
				return;
			}

			setBusy( true );
			showNotice( labels.loading || '', false );
			try {
				const data = await postAjax( 'lix_ship_cancel', {
					index: cancelBtn.dataset.index || '0',
				} );
				showNotice( data.message || '', false );
				window.location.reload();
			} catch ( err ) {
				showNotice( err.message, true );
				setBusy( false );
			}
		}
	} );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initShippingMetaBox );
} else {
	initShippingMetaBox();
}
