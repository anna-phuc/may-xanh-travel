/* Trang quản trị Mây Xanh (T18): hỏi lại trước khi xác nhận thanh toán / huỷ đặt chỗ. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest ? e.target.closest( 'a[data-mxt-confirm]' ) : null;
		if ( a && ! window.confirm( a.getAttribute( 'data-mxt-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'submit', function ( e ) {
		var f = e.target;
		if ( f.hasAttribute && f.hasAttribute( 'data-mxt-confirm' ) && ! window.confirm( f.getAttribute( 'data-mxt-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
}() );
