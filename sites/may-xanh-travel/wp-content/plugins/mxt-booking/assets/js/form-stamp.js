/**
 * Bẫy thời gian trên trang có cache (QC-LK-005): form in ô token RỖNG (giá trị in sẵn sẽ bị "đóng băng" trong bản
 * cache). Sau khi trang tải xong, lấy token ký HMAC từ endpoint không cache (data-mxt-token-url, REST GET no-store)
 * và điền vào ô [data-mxt-tt]. Form gửi khi chưa có token thì chờ token (tối đa 3 s) rồi mới gửi; server từ chối mọi
 * lần gửi < 3 s kể từ lúc cấp token. Không có JS: ô để trống, server vẫn nhận (honeypot + rate limit, cờ no_js).
 */
( function () {
	'use strict';
	var forms = document.querySelectorAll( 'form[data-mxt-token-url]' );
	if ( ! forms.length || ! window.fetch || ! window.Promise ) {
		return;
	}
	var jobs = [];

	function load( form, i ) {
		var input = form.querySelector( '[data-mxt-tt]' );
		if ( ! input ) {
			return Promise.resolve();
		}
		if ( ! jobs[ i ] ) {
			jobs[ i ] = fetch( form.getAttribute( 'data-mxt-token-url' ), { credentials: 'same-origin', cache: 'no-store' } )
				.then( function ( r ) { return r.ok ? r.json() : null; } )
				.then( function ( d ) { if ( d && d.token ) { input.value = d.token; } } )
				.catch( function () {} );
		}
		return jobs[ i ];
	}

	function all() {
		[].forEach.call( forms, load );
	}
	if ( 'complete' === document.readyState ) {
		all();
	} else {
		window.addEventListener( 'load', all );
	}

	// Pha capture: chạy trước handler riêng của form (vd kiểm hợp lệ phía client).
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		var i = [].indexOf.call( forms, form );
		var input = i > -1 ? form.querySelector( '[data-mxt-tt]' ) : null;
		if ( ! input || input.value || form.hasAttribute( 'data-mxt-stamped' ) ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		var submitter = e.submitter;
		Promise.race( [ load( form, i ), new Promise( function ( r ) { setTimeout( r, 3000 ); } ) ] ).then( function () {
			setTimeout( function () {
				form.setAttribute( 'data-mxt-stamped', '1' );
				if ( form.requestSubmit ) {
					form.requestSubmit( submitter || undefined );
				} else {
					form.submit();
				}
			}, 0 );
		} );
	}, true );
}() );
