/**
 * Trang "Hướng dẫn cài đặt", ngăn trượt hướng dẫn nhanh (Phương án B) và tra mã địa chỉ kho GHN.
 *
 * - 100% Vanilla ES6+, không jQuery, không ghi cứng câu chữ (đọc nhãn từ thuộc tính `data-*`).
 * - Drawer `role="dialog" aria-modal="true"`: bẫy focus, đóng bằng Esc/nút đóng/nền mờ,
 *   trả focus về đúng nút đã mở. Khi tắt JS, link vẫn mở trang `lix_shop_guide#anchor`.
 */

const FOCUSABLE_SELECTOR = [
	'a[href]',
	'button:not([disabled])',
	'input:not([disabled])',
	'select:not([disabled])',
	'textarea:not([disabled])',
	'[tabindex]:not([tabindex="-1"])',
].join( ', ' );

const parseAnchorFromTrigger = ( el ) => {
	if ( ! el ) {
		return '';
	}
	const explicit = ( el.dataset && el.dataset.lixGuideOpen ) || '';
	if ( explicit ) {
		return explicit.trim();
	}
	const href = el.getAttribute( 'href' ) || '';
	const hashIndex = href.indexOf( '#' );
	if ( hashIndex === -1 ) {
		return '';
	}
	return href
		.slice( hashIndex + 1 )
		.trim()
		.replace( /[^a-z0-9-]/gi, '' )
		.toLowerCase();
};

const initGuideDrawer = () => {
	const drawer = document.querySelector( '[data-lix-guide-drawer]' );
	const backdrop = document.querySelector( '[data-lix-guide-backdrop]' );
	if ( ! drawer || ! backdrop || drawer.dataset.lixGuideBound === '1' ) {
		return;
	}
	drawer.dataset.lixGuideBound = '1';

	const titleEl = drawer.querySelector( '[data-lix-drawer-title]' );
	const bodyEl = drawer.querySelector( '[data-lix-drawer-body]' );
	const fullLinkEl = drawer.querySelector( '[data-lix-drawer-full-link]' );
	const closeBtn = drawer.querySelector( '[data-lix-guide-close]' );
	const baseUrl = drawer.dataset.baseUrl || '';
	const topicEls = Array.from(
		drawer.querySelectorAll( '[data-lix-drawer-topic]' )
	);
	const chipEls = Array.from(
		drawer.querySelectorAll( '[data-lix-drawer-switch]' )
	);

	let lastTrigger = null;
	let isOpen = false;

	const showTopic = ( anchor ) => {
		const target =
			topicEls.find(
				( node ) => node.dataset.lixDrawerTopic === anchor
			) || topicEls[ 0 ];
		if ( ! target ) {
			return;
		}
		const activeAnchor = target.dataset.lixDrawerTopic || '';

		topicEls.forEach( ( node ) => {
			node.hidden = node !== target;
		} );

		chipEls.forEach( ( chip ) => {
			const isMatch = chip.dataset.lixDrawerSwitch === activeAnchor;
			chip.setAttribute( 'aria-pressed', isMatch ? 'true' : 'false' );
		} );

		if ( titleEl ) {
			titleEl.textContent = target.dataset.topicTitle || '';
		}
		if ( fullLinkEl && baseUrl ) {
			fullLinkEl.setAttribute(
				'href',
				activeAnchor ? `${ baseUrl }#${ activeAnchor }` : baseUrl
			);
		}
		if ( bodyEl ) {
			bodyEl.scrollTop = 0;
		}
	};

	const closeDrawer = () => {
		if ( ! isOpen ) {
			return;
		}
		isOpen = false;
		drawer.hidden = true;
		backdrop.hidden = true;
		document.body.classList.remove( 'lix-guide-drawer-open' );
		if ( lastTrigger && typeof lastTrigger.focus === 'function' ) {
			lastTrigger.focus();
		}
		lastTrigger = null;
	};

	const openDrawer = ( anchor, triggerEl ) => {
		const ownerDoc = drawer.ownerDocument;
		lastTrigger = triggerEl || ( ownerDoc ? ownerDoc.activeElement : null );
		showTopic( anchor );
		isOpen = true;
		backdrop.hidden = false;
		drawer.hidden = false;
		document.body.classList.add( 'lix-guide-drawer-open' );
		if ( closeBtn ) {
			closeBtn.focus();
		}
	};

	document.addEventListener( 'click', ( event ) => {
		if (
			event.defaultPrevented ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}

		const trigger =
			event.target && event.target.closest
				? event.target.closest( '.lix-guide-trigger' )
				: null;
		if ( ! trigger ) {
			return;
		}

		const anchor = parseAnchorFromTrigger( trigger );
		if ( ! anchor ) {
			return;
		}

		event.preventDefault();
		openDrawer( anchor, trigger );
	} );

	chipEls.forEach( ( chip ) => {
		chip.addEventListener( 'click', () => {
			const anchor = chip.dataset.lixDrawerSwitch || '';
			if ( anchor ) {
				showTopic( anchor );
			}
		} );
	} );

	if ( closeBtn ) {
		closeBtn.addEventListener( 'click', closeDrawer );
	}
	backdrop.addEventListener( 'click', closeDrawer );

	document.addEventListener( 'keydown', ( event ) => {
		if ( ! isOpen ) {
			return;
		}

		if ( event.key === 'Escape' ) {
			event.preventDefault();
			closeDrawer();
			return;
		}

		if ( event.key !== 'Tab' ) {
			return;
		}

		const focusables = Array.from(
			drawer.querySelectorAll( FOCUSABLE_SELECTOR )
		).filter( ( node ) => ! node.closest( '[hidden]' ) );

		if ( focusables.length === 0 ) {
			return;
		}

		const first = focusables[ 0 ];
		const last = focusables[ focusables.length - 1 ];
		const ownerDoc = drawer.ownerDocument;
		const activeEl = ownerDoc ? ownerDoc.activeElement : null;

		if ( event.shiftKey && activeEl === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && activeEl === last ) {
			event.preventDefault();
			first.focus();
		}
	} );
};

const initGuidePage = () => {
	const page = document.querySelector( '[data-lix-guide-page]' );
	if ( ! page || page.dataset.lixGuideBound === '1' ) {
		return;
	}
	page.dataset.lixGuideBound = '1';

	const mobileSelect = page.querySelector( '[data-lix-guide-mobile-toc]' );
	const tocLinks = Array.from(
		page.querySelectorAll( '[data-lix-toc-link]' )
	);

	const markActive = ( anchor ) => {
		const target = anchor || 'start';
		tocLinks.forEach( ( link ) => {
			if ( link.dataset.lixTocLink === target ) {
				link.setAttribute( 'aria-current', 'location' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
		if ( mobileSelect ) {
			const optVal = `#${ target }`;
			if (
				Array.from( mobileSelect.options ).some(
					( opt ) => opt.value === optVal
				)
			) {
				mobileSelect.value = optVal;
			}
		}
	};

	const syncFromHash = () => {
		const raw = ( window.location.hash || '' ).replace( /^#/, '' );
		markActive( raw || 'start' );
	};

	syncFromHash();
	window.addEventListener( 'hashchange', syncFromHash );

	if ( mobileSelect ) {
		mobileSelect.addEventListener( 'change', () => {
			const hash = mobileSelect.value || '';
			if ( ! hash ) {
				return;
			}
			const targetEl = document.querySelector( hash );
			if ( targetEl ) {
				targetEl.scrollIntoView( {
					behavior: 'smooth',
					block: 'start',
				} );
				targetEl.focus( { preventScroll: true } );
			}
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', hash );
			}
			markActive( hash.replace( /^#/, '' ) );
		} );
	}
};

const initGhnLookup = () => {
	const root = document.querySelector( '[data-lix-ghn-lookup]' );
	if ( ! root || root.dataset.lixGuideBound === '1' ) {
		return;
	}
	root.dataset.lixGuideBound = '1';

	const toggleBtn = root.querySelector( '[data-lix-ghn-toggle]' );
	const panel = root.querySelector( '[data-lix-ghn-panel]' );
	const provSelect = root.querySelector( '[data-lix-ghn-select="province"]' );
	const distSelect = root.querySelector( '[data-lix-ghn-select="district"]' );
	const wardSelect = root.querySelector( '[data-lix-ghn-select="ward"]' );

	if (
		! toggleBtn ||
		! panel ||
		! provSelect ||
		! distSelect ||
		! wardSelect
	) {
		return;
	}

	const statusEl = root.querySelector( '[data-lix-ghn-status]' );

	const ajaxUrl = root.dataset.ajaxUrl || '';
	const action = root.dataset.action || '';
	const nonce = root.dataset.nonce || '';
	let provincesLoaded = false;

	const setStatus = ( text ) => {
		if ( statusEl ) {
			statusEl.textContent = text || '';
		}
	};

	const fillSelect = ( selectEl, placeholder, items ) => {
		selectEl.textContent = '';
		const firstOpt = document.createElement( 'option' );
		firstOpt.value = '';
		firstOpt.textContent = placeholder;
		selectEl.appendChild( firstOpt );

		items.forEach( ( item ) => {
			const opt = document.createElement( 'option' );
			opt.value = String( item.id );
			opt.textContent = `${ item.name } (${ item.id })`;
			selectEl.appendChild( opt );
		} );
	};

	const setInputValue = ( id, val ) => {
		const input = document.getElementById( id );
		if ( ! input ) {
			return;
		}
		input.value = String( val || '' );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};

	const fetchLevel = async ( level, parentId ) => {
		setStatus( root.dataset.loadingText || '' );
		const body = new URLSearchParams();
		body.set( 'action', action );
		body.set( 'nonce', nonce );
		body.set( 'level', level );
		if ( parentId ) {
			body.set( 'parent_id', String( parentId ) );
		}

		try {
			const res = await window.fetch( ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type':
						'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: body.toString(),
			} );
			const json = await res.json();
			const items =
				json &&
				json.success &&
				json.data &&
				Array.isArray( json.data.items )
					? json.data.items
					: [];
			if ( items.length === 0 ) {
				setStatus(
					( json && json.data && json.data.message ) ||
						root.dataset.emptyText ||
						''
				);
				return [];
			}
			setStatus( '' );
			return items;
		} catch ( _err ) {
			setStatus( root.dataset.emptyText || '' );
			return [];
		}
	};

	toggleBtn.addEventListener( 'click', async () => {
		const nextOpen = panel.hidden;
		panel.hidden = ! nextOpen;
		toggleBtn.setAttribute( 'aria-expanded', nextOpen ? 'true' : 'false' );

		if ( nextOpen && ! provincesLoaded ) {
			provincesLoaded = true;
			const items = await fetchLevel( 'provinces', 0 );
			fillSelect( provSelect, root.dataset.selectProvince || '', items );
			if ( items.length === 0 ) {
				provincesLoaded = false;
			}
		}
	} );

	provSelect.addEventListener( 'change', async () => {
		const pid = provSelect.value;
		fillSelect( distSelect, root.dataset.selectDistrict || '', [] );
		fillSelect( wardSelect, root.dataset.selectWard || '', [] );
		distSelect.disabled = true;
		wardSelect.disabled = true;
		if ( ! pid ) {
			return;
		}
		setInputValue( 'lix_ship_sender_province_id', pid );
		const items = await fetchLevel( 'districts', pid );
		if ( items.length > 0 ) {
			fillSelect( distSelect, root.dataset.selectDistrict || '', items );
			distSelect.disabled = false;
		}
	} );

	distSelect.addEventListener( 'change', async () => {
		const did = distSelect.value;
		fillSelect( wardSelect, root.dataset.selectWard || '', [] );
		wardSelect.disabled = true;
		if ( ! did ) {
			return;
		}
		setInputValue( 'lix_ship_sender_district_id', did );
		const items = await fetchLevel( 'wards', did );
		if ( items.length > 0 ) {
			fillSelect( wardSelect, root.dataset.selectWard || '', items );
			wardSelect.disabled = false;
		}
	} );

	wardSelect.addEventListener( 'change', () => {
		const wcode = wardSelect.value;
		if ( ! wcode ) {
			return;
		}
		setInputValue( 'lix_ship_sender_ward_code', wcode );
		setStatus( root.dataset.appliedText || '' );
	} );
};

const bootShopGuide = () => {
	initGuideDrawer();
	initGuidePage();
	initGhnLookup();
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', bootShopGuide );
} else {
	bootShopGuide();
}
