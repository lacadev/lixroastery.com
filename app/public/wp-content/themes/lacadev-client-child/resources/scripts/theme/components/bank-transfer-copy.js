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
	const button = event.target.closest( '.lix-bank-transfer__copy' );
	if ( ! button ) {
		return;
	}

	const value = button.dataset.copyValue || '';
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
