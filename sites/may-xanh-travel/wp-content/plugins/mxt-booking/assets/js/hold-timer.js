/**
 * Đồng hồ giữ chỗ ở trang thanh toán (T15). Không thư viện.
 * - `[data-mxt-timer]` có `data-expires` (ISO UTC); số đếm `[data-mxt-timer-v]`; còn ≤ 3 phút thêm `.is-urgent`.
 * - Vùng `aria-live="polite"` `[data-mxt-timer-sr]` báo khi còn 5 phút và 1 phút (role=timer không tự đọc).
 * - Hết giờ: ẩn đồng hồ, hiện `[data-mxt-timer-end]` (role=alert, link tìm chuyến lại), khóa nút "Đặt vé".
 *   Server vẫn từ chối thanh toán khi giữ chỗ hết hạn – JS chỉ giúp người dùng biết sớm.
 */
( function () {
	'use strict';

	var cfg = window.mxtTimer || {};

	function lockOrderButton() {
		// Nút "Đặt vé" của WooCommerce + nút trên thanh bám đáy di động (T20).
		[ document.getElementById( 'place_order' ), document.querySelector( '[data-mxt-co-submit]' ) ].forEach( function ( btn ) {
			if ( btn ) {
				btn.disabled = true;
				btn.setAttribute( 'aria-disabled', 'true' );
			}
		} );
	}

	function initTimer( node ) {
		var end = Date.parse( node.getAttribute( 'data-expires' ) );
		var out = node.querySelector( '[data-mxt-timer-v]' );
		var done = document.querySelector( '[data-mxt-timer-end]' );
		var sr = document.querySelector( '[data-mxt-timer-sr]' );
		var said = {};
		var expired = false;
		var id;
		if ( isNaN( end ) || ! out ) {
			return;
		}
		function tick() {
			var left = Math.max( 0, Math.round( ( end - Date.now() ) / 1000 ) );
			out.textContent = String( Math.floor( left / 60 ) ).padStart( 2, '0' ) + ':' + String( left % 60 ).padStart( 2, '0' );
			node.classList.toggle( 'is-urgent', left <= 180 );
			[ 5, 1 ].forEach( function ( min ) {
				if ( sr && cfg.left && left <= min * 60 && left > ( min - 1 ) * 60 && ! said[ min ] ) {
					said[ min ] = true;
					sr.textContent = cfg.left.replace( '%d', String( min ) );
				}
			} );
			if ( left <= 0 && ! expired ) {
				expired = true;
				clearInterval( id );
				node.hidden = true;
				if ( done ) {
					done.hidden = false;
				}
				lockOrderButton();
			}
		}
		id = setInterval( tick, 1000 );
		tick();
		// WooCommerce vẽ lại khối thanh toán (kể cả nút) sau mỗi lần tính lại giỏ.
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_checkout', function () {
				if ( expired ) {
					lockOrderButton();
				}
			} );
		}
	}

	function init() {
		document.querySelectorAll( '[data-mxt-timer]' ).forEach( initTimer );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
