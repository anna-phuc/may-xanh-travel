/* Mây Xanh → Cài đặt website: chọn/bỏ ảnh Thư viện cho ô kiểu "image" (QC-BACKEND BE-MXT-08). */
( function () {
	'use strict';
	var l10n = window.mxtSettingsL10n || {};
	document.addEventListener( 'click', function ( e ) {
		var pick = e.target.closest ? e.target.closest( '[data-mxt-media-pick]' ) : null;
		var clear = e.target.closest ? e.target.closest( '[data-mxt-media-clear]' ) : null;
		var box = ( pick || clear ) ? ( pick || clear ).closest( '[data-mxt-media]' ) : null;
		if ( ! box ) {
			return;
		}
		e.preventDefault();
		var input = box.querySelector( '[data-mxt-media-id]' );
		var preview = box.querySelector( '[data-mxt-media-preview]' );
		var clearBtn = box.querySelector( '[data-mxt-media-clear]' );
		if ( clear ) {
			input.value = '0';
			preview.innerHTML = '';
			clearBtn.hidden = true;
			return;
		}
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var frame = window.wp.media( {
			title: l10n.title || '',
			button: { text: l10n.button || '' },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			var size = att.sizes && att.sizes.medium ? att.sizes.medium : att;
			var img = document.createElement( 'img' );
			img.src = size.url;
			img.alt = '';
			img.style.maxWidth = '240px';
			img.style.height = 'auto';
			img.style.display = 'block';
			img.style.marginBottom = '8px';
			preview.innerHTML = '';
			preview.appendChild( img );
			input.value = String( att.id );
			clearBtn.hidden = false;
		} );
		frame.open();
	} );
}() );
