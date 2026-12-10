/**
 * Tương tác trang Thanh toán classic (CHECKOUT-DESIGN):
 * - Đồng bộ trạng thái floating label (kể cả autofill / select2 / cập nhật quốc gia).
 * - Áp dụng mã giảm giá inline (gọi `wc-ajax=apply_coupon` giống WooCommerce, chặn Enter submit form).
 * - Tăng/giảm số lượng và xoá sản phẩm ngay trong cột CART qua `CartAjaxHandler`
 *   (`laca_cart_update_qty` / `laca_cart_remove`), sau đó kích hoạt `update_checkout`.
 * - Thanh gập Giỏ hàng trên mobile (`aria-expanded` / `aria-controls`).
 *
 * 100% Vanilla ES6+; chỉ dùng `window.jQuery` làm cầu sự kiện `update_checkout`/`updated_checkout` của WC.
 */

const triggerWcCheckoutUpdate = () => {
	if ( window.jQuery ) {
		window.jQuery( document.body ).trigger( 'update_checkout' );
	}
};

const syncFloatingLabels = ( form ) => {
	const rows = form.querySelectorAll( '.lix-field--float' );
	rows.forEach( ( row ) => {
		const label = row.querySelector( ':scope > label' );
		if ( label && label.classList.contains( 'screen-reader-text' ) ) {
			label.classList.remove( 'screen-reader-text' );
		}
		const input = row.querySelector( 'input, textarea' );
		if ( ! input ) {
			return;
		}
		if ( input.getAttribute( 'placeholder' ) !== ' ' ) {
			input.setAttribute( 'placeholder', ' ' );
		}
		const hasVal = String( input.value || '' ).trim() !== '';
		row.classList.toggle( 'has-value', hasVal );
	} );
};

const syncChoiceHighlight = ( form ) => {
	form.querySelectorAll( '.lix-shipping-list__item' ).forEach( ( item ) => {
		const radio = item.querySelector( 'input[type="radio"]' );
		item.classList.toggle(
			'is-selected',
			Boolean( radio && radio.checked )
		);
	} );

	form.querySelectorAll( '.lix-payment__item' ).forEach( ( item ) => {
		const radio = item.querySelector( 'input[type="radio"]' );
		const checked = Boolean( radio && radio.checked );
		item.classList.toggle( 'is-selected', checked );
		const box = item.querySelector( '.lix-payment__box' );
		if ( box ) {
			box.classList.toggle( 'is-hidden', ! checked );
		}
	} );
};

const renderNotice = ( form, html ) => {
	if ( ! html ) {
		return;
	}
	let wrapper = document.querySelector(
		'.woocommerce > .woocommerce-notices-wrapper'
	);
	if ( ! wrapper ) {
		wrapper = form.querySelector( '.woocommerce-notices-wrapper' );
	}
	if ( ! wrapper ) {
		wrapper = document.createElement( 'div' );
		wrapper.className = 'woocommerce-notices-wrapper';
		form.parentNode.insertBefore( wrapper, form );
	}

	const tpl = document.createElement( 'template' );
	tpl.innerHTML = html;
	wrapper.textContent = '';
	wrapper.appendChild( tpl.content );
	wrapper.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
};

const buildErrorNoticeHtml = ( message ) => {
	const ul = document.createElement( 'ul' );
	ul.className = 'woocommerce-error';
	ul.setAttribute( 'role', 'alert' );
	const li = document.createElement( 'li' );
	li.textContent = message;
	ul.appendChild( li );
	return ul.outerHTML;
};

const initCheckoutDesign = () => {
	const form = document.querySelector( 'form.woocommerce-checkout' );
	if ( ! form || form.dataset.lixCheckoutBound === '1' ) {
		return;
	}
	form.dataset.lixCheckoutBound = '1';

	syncFloatingLabels( form );
	syncChoiceHighlight( form );

	form.addEventListener( 'input', ( event ) => {
		const row = event.target.closest?.( '.lix-field--float' );
		if ( row ) {
			row.classList.toggle(
				'has-value',
				String( event.target.value || '' ).trim() !== ''
			);
		}
	} );

	form.addEventListener( 'change', ( event ) => {
		const target = event.target;
		if ( ! target ) {
			return;
		}
		if ( target.closest?.( '.lix-field--float' ) ) {
			syncFloatingLabels( form );
		}
		if (
			target.matches?.( 'input[name^="shipping_method"]' ) ||
			target.matches?.( 'input[name="payment_method"]' )
		) {
			syncChoiceHighlight( form );
		}
	} );

	// Thanh gập Giỏ hàng trên mobile
	const mobileToggle = form.querySelector( '[data-lix-cart-toggle]' );
	const cartPanel = document.getElementById( 'lix-checkout-cart-panel' );
	if ( mobileToggle && cartPanel ) {
		mobileToggle.addEventListener( 'click', () => {
			const nextOpen =
				mobileToggle.getAttribute( 'aria-expanded' ) !== 'true';
			mobileToggle.setAttribute(
				'aria-expanded',
				nextOpen ? 'true' : 'false'
			);
			cartPanel.classList.toggle( 'is-open', nextOpen );
		} );
	}

	// Áp dụng mã giảm giá inline (không dùng <form> lồng)
	const applyCoupon = async ( cartBox ) => {
		const input = cartBox.querySelector( '#lix_coupon_code' );
		const btn = cartBox.querySelector( '[data-lix-apply-coupon]' );
		if ( ! input || ! btn ) {
			return;
		}

		const code = String( input.value || '' ).trim();
		if ( ! code ) {
			const emptyMsg = cartBox.dataset.couponEmpty || '';
			if ( emptyMsg ) {
				renderNotice( form, buildErrorNoticeHtml( emptyMsg ) );
			}
			input.focus();
			return;
		}

		const wcParams = window.wc_checkout_params || {};
		const ajaxTemplate = wcParams.wc_ajax_url || '';
		const nonce = wcParams.apply_coupon_nonce || '';
		if ( ! ajaxTemplate || ! nonce ) {
			return;
		}

		const url = ajaxTemplate.replace( '%%endpoint%%', 'apply_coupon' );
		btn.disabled = true;
		cartBox.setAttribute( 'aria-busy', 'true' );

		try {
			const body = new URLSearchParams( {
				security: nonce,
				coupon_code: code,
			} );
			const res = await window.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type':
						'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: body.toString(),
			} );
			const html = await res.text();
			const isError =
				! res.ok || ( html && html.includes( 'woocommerce-error' ) );
			if ( html ) {
				renderNotice( form, html );
			} else if ( ! res.ok ) {
				const errMsg = cartBox.dataset.couponError || '';
				if ( errMsg ) {
					renderNotice( form, buildErrorNoticeHtml( errMsg ) );
				}
			}
			if ( ! isError ) {
				input.value = '';
				if ( window.jQuery ) {
					window
						.jQuery( document.body )
						.trigger( 'applied_coupon_in_checkout', [ code ] );
				}
				triggerWcCheckoutUpdate();
			}
		} catch ( _err ) {
			const errMsg = cartBox.dataset.couponError || '';
			if ( errMsg ) {
				renderNotice( form, buildErrorNoticeHtml( errMsg ) );
			}
		} finally {
			btn.disabled = false;
			cartBox.removeAttribute( 'aria-busy' );
		}
	};

	// Chặn Enter trong ô mã giảm giá làm submit form checkout
	form.addEventListener( 'keydown', ( event ) => {
		if (
			event.key === 'Enter' &&
			event.target &&
			event.target.id === 'lix_coupon_code'
		) {
			event.preventDefault();
			const cartBox = event.target.closest( '[data-lix-cart]' );
			if ( cartBox ) {
				applyCoupon( cartBox );
			}
		}
	} );

	// Thao tác giỏ hàng trong cột CART (delegation vì fragment WC thay thế DOM)
	const postCartAction = async ( cartBox, action, payload ) => {
		const ajaxUrl = cartBox.dataset.ajaxUrl || '';
		const nonce = cartBox.dataset.cartNonce || '';
		if ( ! ajaxUrl || ! nonce ) {
			return;
		}

		cartBox.setAttribute( 'aria-busy', 'true' );
		cartBox.classList.add( 'is-updating' );
		const unlockedButtons = Array.from(
			cartBox.querySelectorAll(
				'[data-lix-cart-qty], [data-lix-cart-remove]'
			)
		).filter( ( b ) => ! b.disabled );
		unlockedButtons.forEach( ( b ) => {
			b.disabled = true;
		} );

		let keepLocked = false;

		try {
			const body = new URLSearchParams( {
				action,
				nonce,
				...payload,
			} );
			const res = await window.fetch( ajaxUrl, {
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
				json = await res.json();
			} catch ( _parseErr ) {
				json = null;
			}
			if ( res.ok && json && json.success && json.data ) {
				const count = Number( json.data.count || 0 );
				document
					.querySelectorAll( '.header__cart-count' )
					.forEach( ( el ) => {
						el.textContent = String( count );
					} );
				if ( count <= 0 ) {
					keepLocked = true;
					window.location.reload();
					return;
				}
				keepLocked = Boolean( window.jQuery );
				triggerWcCheckoutUpdate();
				return;
			}
			const errMsg = cartBox.dataset.cartError || '';
			if ( errMsg ) {
				renderNotice( form, buildErrorNoticeHtml( errMsg ) );
			}
		} catch ( _err ) {
			const errMsg = cartBox.dataset.cartError || '';
			if ( errMsg ) {
				renderNotice( form, buildErrorNoticeHtml( errMsg ) );
			}
		} finally {
			if ( ! keepLocked ) {
				cartBox.removeAttribute( 'aria-busy' );
				cartBox.classList.remove( 'is-updating' );
				unlockedButtons.forEach( ( b ) => {
					b.disabled = false;
				} );
			}
		}
	};

	form.addEventListener( 'click', ( event ) => {
		const target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}

		const couponBtn = target.closest( '[data-lix-apply-coupon]' );
		if ( couponBtn ) {
			event.preventDefault();
			const cartBox = couponBtn.closest( '[data-lix-cart]' );
			if ( cartBox ) {
				applyCoupon( cartBox );
			}
			return;
		}

		const removeBtn = target.closest( '[data-lix-cart-remove]' );
		if ( removeBtn ) {
			event.preventDefault();
			const cartBox = removeBtn.closest( '[data-lix-cart]' );
			const cartKey = removeBtn.dataset.cartKey || '';
			if ( cartBox && cartKey ) {
				postCartAction( cartBox, 'laca_cart_remove', {
					cart_key: cartKey,
				} );
			}
			return;
		}

		const qtyBtn = target.closest( '[data-lix-cart-qty]' );
		if ( qtyBtn ) {
			event.preventDefault();
			const cartBox = qtyBtn.closest( '[data-lix-cart]' );
			const item = qtyBtn.closest( '[data-cart-key]' );
			if ( ! cartBox || ! item ) {
				return;
			}
			const cartKey = item.dataset.cartKey || '';
			const current = parseInt( item.dataset.qty || '1', 10 ) || 1;
			const maxQty = parseInt( item.dataset.maxQty || '-1', 10 );
			const isInc = qtyBtn.dataset.lixCartQty === 'increase';
			let next = isInc ? current + 1 : current - 1;
			if ( next < 1 ) {
				next = 1;
			}
			if ( maxQty > 0 && next > maxQty ) {
				next = maxQty;
			}
			if ( next === current ) {
				return;
			}
			postCartAction( cartBox, 'laca_cart_update_qty', {
				cart_key: cartKey,
				quantity: String( next ),
			} );
		}
	} );

	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_checkout', () => {
			syncFloatingLabels( form );
			syncChoiceHighlight( form );
		} );
		window.jQuery( document.body ).on( 'country_to_state_changed', () => {
			syncFloatingLabels( form );
			window.setTimeout( () => syncFloatingLabels( form ), 0 );
		} );
	}
};

const initTrackingFormLabels = () => {
	const trackForm = document.querySelector( 'form.track_order' );
	if ( ! trackForm || trackForm.dataset.lixFloatBound === '1' ) {
		return;
	}
	trackForm.dataset.lixFloatBound = '1';
	syncFloatingLabels( trackForm );
	trackForm.addEventListener( 'input', ( event ) => {
		const row = event.target.closest?.( '.lix-field--float' );
		if ( row ) {
			row.classList.toggle(
				'has-value',
				String( event.target.value || '' ).trim() !== ''
			);
		}
	} );
};

const bootShopDesign = () => {
	initCheckoutDesign();
	initTrackingFormLabels();
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', bootShopDesign );
} else {
	bootShopDesign();
}
