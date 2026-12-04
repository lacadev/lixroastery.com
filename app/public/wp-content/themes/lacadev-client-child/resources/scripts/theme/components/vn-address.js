/**
 * Cascading Vietnam administrative address selects on WooCommerce checkout.
 *
 * Active only when `window.lixVnAddress` is localized (GHN ready).
 * Vanilla ES6; the sole `window.jQuery` call triggers WooCommerce's native
 * `update_checkout` event to recalculate shipping rates when ward changes.
 */

const initVnAddressFields = () => {
	const config = window.lixVnAddress || null;
	const form = document.querySelector( 'form.checkout' );

	if ( ! config || ! config.endpoints || ! form ) {
		return;
	}

	const isNewMode = config.mode === 'new';
	const labels = config.labels || {};
	const cache = new Map();

	const fetchList = async ( url ) => {
		if ( cache.has( url ) ) {
			return cache.get( url );
		}

		const res = await fetch( url, { credentials: 'same-origin' } );
		if ( ! res.ok ) {
			return [];
		}

		const data = await res.json();
		const list = Array.isArray( data ) ? data : [];
		cache.set( url, list );
		return list;
	};

	const setOptions = ( select, items, placeholder, selectedValue = '' ) => {
		if ( ! select ) {
			return;
		}
		select.innerHTML = '';

		const emptyOpt = document.createElement( 'option' );
		emptyOpt.value = '';
		emptyOpt.textContent = placeholder || '';
		select.appendChild( emptyOpt );

		items.forEach( ( item ) => {
			const opt = document.createElement( 'option' );
			opt.value = String( item.id ?? '' );
			opt.textContent = String( item.name ?? '' );
			if ( selectedValue && opt.value === String( selectedValue ) ) {
				opt.selected = true;
			}
			select.appendChild( opt );
		} );
	};

	const triggerUpdateCheckout = () => {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'update_checkout' );
		}
	};

	const setupGroup = ( group ) => {
		const prefix = `${ group }_`;
		const provinceEl = form.querySelector( `#${ prefix }lix_province` );
		const wardEl = form.querySelector( `#${ prefix }lix_ward` );

		if ( ! provinceEl || ! wardEl ) {
			return;
		}

		const countryEl = form.querySelector( `#${ prefix }country` );
		const districtEl = isNewMode
			? null
			: form.querySelector( `#${ prefix }lix_district` );
		const cityEl = form.querySelector( `#${ prefix }city` );
		const stateEl = form.querySelector( `#${ prefix }state` );

		const rows = [
			form.querySelector( `#${ prefix }lix_province_field` ),
			districtEl
				? form.querySelector( `#${ prefix }lix_district_field` )
				: null,
			form.querySelector( `#${ prefix }lix_ward_field` ),
		].filter( Boolean );

		let provincesLoaded = false;
		let initialProvince = provinceEl.dataset.initialValue || '';
		let initialDistrict = districtEl
			? districtEl.dataset.initialValue || ''
			: '';
		let initialWard = wardEl.dataset.initialValue || '';

		const isVietnam = () => {
			const val = countryEl
				? String( countryEl.value || '' ).toUpperCase()
				: 'VN';
			return val === 'VN';
		};

		const syncProvinceTextToCityState = () => {
			const selected = provinceEl.options[ provinceEl.selectedIndex ];
			const name =
				selected && provinceEl.value ? selected.textContent.trim() : '';
			if ( ! name ) {
				return;
			}
			if ( cityEl ) {
				cityEl.value = name;
			}
			if ( stateEl && stateEl.tagName === 'INPUT' ) {
				stateEl.value = name;
			}
		};

		const loadWards = async ( parentId, selectedValue = '' ) => {
			setOptions( wardEl, [], labels.loading || '' );
			const url = `${
				config.endpoints.wards
			}?parent=${ encodeURIComponent( parentId ) }`;
			const wards = await fetchList( url );
			setOptions(
				wardEl,
				wards,
				labels.wardPlaceholder || '',
				selectedValue
			);
		};

		const loadDistricts = async ( provinceId, selectedValue = '' ) => {
			if ( ! districtEl ) {
				return;
			}
			setOptions( districtEl, [], labels.loading || '' );
			const url = `${
				config.endpoints.districts
			}?province=${ encodeURIComponent( provinceId ) }`;
			const districts = await fetchList( url );
			setOptions(
				districtEl,
				districts,
				labels.districtPlaceholder || '',
				selectedValue
			);
		};

		const loadProvinces = async () => {
			if ( provincesLoaded ) {
				return;
			}
			provincesLoaded = true;

			const savedProvince = initialProvince;
			const savedDistrict = initialDistrict;
			const savedWard = initialWard;
			initialProvince = '';
			initialDistrict = '';
			initialWard = '';

			setOptions( provinceEl, [], labels.loading || '' );
			const list = await fetchList( config.endpoints.provinces );
			setOptions(
				provinceEl,
				list,
				labels.provincePlaceholder || '',
				savedProvince
			);

			if ( ! provinceEl.value ) {
				return;
			}

			syncProvinceTextToCityState();

			if ( isNewMode ) {
				await loadWards( provinceEl.value, savedWard );
			} else if ( districtEl ) {
				await loadDistricts( provinceEl.value, savedDistrict );
				if ( districtEl.value ) {
					await loadWards( districtEl.value, savedWard );
				}
			}

			if ( wardEl.value ) {
				triggerUpdateCheckout();
			}
		};

		const syncVisibility = () => {
			const vn = isVietnam();
			rows.forEach( ( row ) => {
				row.classList.toggle( 'lix-vn-field--hidden', ! vn );
				row.hidden = ! vn;
			} );

			provinceEl.required = vn;
			if ( districtEl ) {
				districtEl.required = vn;
			}
			wardEl.required = vn;

			if ( vn ) {
				loadProvinces();
			}
		};

		provinceEl.addEventListener( 'change', async () => {
			const provinceId = provinceEl.value;
			syncProvinceTextToCityState();

			if ( districtEl ) {
				setOptions( districtEl, [], labels.districtPlaceholder || '' );
			}
			setOptions( wardEl, [], labels.wardPlaceholder || '' );

			if ( ! provinceId ) {
				triggerUpdateCheckout();
				return;
			}

			if ( isNewMode ) {
				await loadWards( provinceId );
			} else if ( districtEl ) {
				await loadDistricts( provinceId );
			}
		} );

		if ( districtEl ) {
			districtEl.addEventListener( 'change', async () => {
				const districtId = districtEl.value;
				setOptions( wardEl, [], labels.wardPlaceholder || '' );

				if ( ! districtId ) {
					triggerUpdateCheckout();
					return;
				}

				await loadWards( districtId );
			} );
		}

		wardEl.addEventListener( 'change', () => {
			triggerUpdateCheckout();
		} );

		if ( countryEl ) {
			countryEl.addEventListener( 'change', syncVisibility );
		}
		if ( window.jQuery ) {
			window
				.jQuery( document.body )
				.on( 'country_to_state_changed', syncVisibility );
		}

		syncVisibility();
	};

	setupGroup( 'billing' );
	setupGroup( 'shipping' );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initVnAddressFields );
} else {
	initVnAddressFields();
}
