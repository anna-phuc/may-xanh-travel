/**
 * Thanh tổng tiền bám đáy ở trang thanh toán (< 1024 px, design DR-05 / checkout.html `.buybar`). Không thư viện.
 * - Thanh render sẵn `hidden` (không JS thì dùng nút "Đặt vé" trong form như cũ); JS bỏ `hidden`.
 * - Nút trên thanh bấm hộ #place_order của WooCommerce (Woo vẽ lại nút này sau mỗi lần tính lại giỏ nên luôn tìm lại).
 * - Tổng tiền cập nhật sau sự kiện `updated_checkout` (áp/bỏ mã giảm giá) từ tóm tắt di động.
 */
( function () {
	'use strict';

	function init() {
		var bar = document.querySelector( '[data-mxt-co-buybar]' );
		if ( ! bar ) {
			return;
		}
		var btn = bar.querySelector( '[data-mxt-co-submit]' );
		var total = bar.querySelector( '[data-mxt-co-total]' );
		var page = bar.closest( '.mxt-co-page' );

		function sync() {
			var src = document.querySelector( '.mxt-co-sum .mxt-mob-sum summary .mxt-price' );
			if ( src && total ) {
				total.textContent = src.textContent;
			}
			var order = document.getElementById( 'place_order' );
			if ( order && order.disabled ) {
				btn.disabled = true;
				btn.setAttribute( 'aria-disabled', 'true' );
			}
		}

		btn.addEventListener( 'click', function () {
			var order = document.getElementById( 'place_order' );
			if ( order && ! order.disabled && ! btn.disabled ) {
				order.click();
			}
		} );
		bar.hidden = false;
		if ( page ) {
			page.classList.add( 'has-co-buybar' );
		}
		sync();
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_checkout checkout_error', sync );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
