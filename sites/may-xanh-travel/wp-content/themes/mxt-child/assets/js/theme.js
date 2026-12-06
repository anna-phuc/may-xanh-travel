/**
 * Mây Xanh Travel – JS nhỏ của child theme (defer, không thư viện).
 * Menu di động là <details> (chạy không cần JS); JS chỉ thêm: Esc đóng menu và trả focus về nút, bấm ra ngoài thì đóng.
 */
( function () {
	'use strict';
	var nav = document.querySelector( '[data-mxt-mnav]' );
	if ( ! nav ) {
		return;
	}
	var summary = nav.querySelector( 'summary' );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && nav.open ) {
			nav.open = false;
			summary.focus();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( nav.open && ! nav.contains( e.target ) ) {
			nav.open = false;
		}
	} );
} )();
