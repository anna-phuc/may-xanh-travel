/**
 * Tra cứu đặt chỗ (T17): lấy token thời gian (endpoint không cache), kiểm nhanh phía client, gửi REST
 * POST /mxt/v1/lookup với X-WP-Nonce, dựng kết quả bằng DOM (textContent – không chèn HTML từ server).
 */
( function () {
	'use strict';
	var form = document.querySelector( 'form[data-mxt-lookup]' );
	if ( ! form || ! window.fetch ) {
		return;
	}
	var cfg = window.mxtLookup || { i18n: {} };
	var t = cfg.i18n;
	var out = document.querySelector( '[data-mxt-lookup-out]' );
	var btn = form.querySelector( 'button[type=submit]' );
	var tt = form.querySelector( 'input[name=mxt_tt]' );
	var REF = /^[A-HJ-NP-Z2-9]{6}$/;
	var MAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
	var busy = false;

	function getToken() {
		fetch( form.getAttribute( 'data-token-url' ), { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) { return r.ok ? r.json() : null; } )
			.then( function ( d ) { if ( d && d.token ) { tt.value = d.token; } } )
			.catch( function () {} );
	}
	getToken();

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) { n.className = cls; }
		if ( text ) { n.textContent = text; }
		return n;
	}
	function icon( name ) {
		var ns = 'http://www.w3.org/2000/svg';
		var s = document.createElementNS( ns, 'svg' );
		s.setAttribute( 'class', 'mxt-ic' );
		s.setAttribute( 'aria-hidden', 'true' );
		s.setAttribute( 'focusable', 'false' );
		var u = document.createElementNS( ns, 'use' );
		u.setAttribute( 'href', '#mxt-i-' + name );
		s.appendChild( u );
		return s;
	}
	function setFieldError( name, msg ) {
		var wrap = form.querySelector( '[data-field="' + name + '"]' );
		if ( ! wrap ) { return; }
		var input = wrap.querySelector( 'input' );
		var p = wrap.querySelector( '.mxt-error-msg' );
		wrap.classList.toggle( 'has-error', !! msg );
		if ( msg ) { input.setAttribute( 'aria-invalid', 'true' ); } else { input.removeAttribute( 'aria-invalid' ); }
		p.querySelector( 'span' ).textContent = msg || '';
		p.hidden = ! msg;
	}
	function showAlert( msg ) {
		out.textContent = '';
		var box = el( 'div', 'mxt-alert mxt-alert-err' );
		box.setAttribute( 'role', 'alert' );
		box.appendChild( icon( 'alert' ) );
		box.appendChild( el( 'p', '', msg ) );
		out.appendChild( box );
	}
	function showResult( b ) {
		out.textContent = '';
		var badge = { confirmed: [ 'mxt-badge-ok', 'check' ], pending: [ 'mxt-badge-warn', 'clock' ], cancelled: [ 'mxt-badge-err', 'close' ] }[ b.status ] || [ '', 'info' ];
		var sec = el( 'section', 'mxt-card mxt-lookup-result' );
		sec.setAttribute( 'aria-labelledby', 'mxt-lr-h' );
		sec.setAttribute( 'tabindex', '-1' );
		sec.setAttribute( 'data-mxt-lookup-result', '' );
		var head = el( 'div', 'mxt-pcard-h' );
		var h = el( 'h2', '', t.booking + ' ' );
		h.id = 'mxt-lr-h';
		h.appendChild( el( 'span', 'mxt-mono', b.ref ) );
		head.appendChild( h );
		var bd = el( 'span', 'mxt-badge ' + badge[ 0 ] );
		bd.setAttribute( 'data-mxt-status', b.status );
		bd.appendChild( icon( badge[ 1 ] ) );
		bd.appendChild( document.createTextNode( b.status_label ) );
		head.appendChild( bd );
		sec.appendChild( head );
		sec.appendChild( el( 'p', 'mxt-muted', b.route + ' · ' + b.pax_label ) );
		var ol = el( 'ol', 'mxt-timeline' );
		( b.legs || [] ).forEach( function ( l ) {
			var li = el( 'li' );
			li.appendChild( el( 'strong', '', l.route ) );
			li.appendChild( el( 'span', '', l.type + ' · ' + l.meta ) );
			ol.appendChild( li );
		} );
		sec.appendChild( ol );
		sec.appendChild( el( 'h3', '', t.passengers ) );
		var ul = el( 'ul', 'mxt-lookup-pax' );
		( b.passengers || [] ).forEach( function ( p ) {
			var li = el( 'li' );
			li.appendChild( el( 'span', 'mxt-mono', p.name ) );
			li.appendChild( document.createTextNode( ' ' ) );
			li.appendChild( el( 'small', '', p.type ) );
			ul.appendChild( li );
		} );
		sec.appendChild( ul );
		sec.appendChild( el( 'p', 'mxt-hint', b.note ) );
		out.appendChild( sec );
		sec.focus();
	}

	var refInput = form.querySelector( '[name=ref]' );
	refInput.addEventListener( 'input', function () {
		var v = refInput.value.toUpperCase().replace( /\s+/g, '' );
		if ( v !== refInput.value ) { refInput.value = v; }
	} );

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		if ( busy ) { return; }
		var ref = refInput.value.toUpperCase().replace( /\s+/g, '' );
		var email = form.querySelector( '[name=email]' ).value.trim();
		var bad = false;
		setFieldError( 'ref', REF.test( ref ) ? '' : ( bad = true, t.ref ) );
		setFieldError( 'email', MAIL.test( email ) ? '' : ( bad = true, t.email ) );
		if ( bad ) {
			out.textContent = '';
			var first = form.querySelector( '[aria-invalid=true]' );
			if ( first ) { first.focus(); }
			return;
		}
		busy = true;
		btn.setAttribute( 'aria-disabled', 'true' );
		form.setAttribute( 'aria-busy', 'true' );
		fetch( form.getAttribute( 'data-endpoint' ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.getAttribute( 'data-nonce' ) },
			body: JSON.stringify( { ref: ref, email: email, website: form.querySelector( '[name=website]' ).value, mxt_tt: tt.value } )
		} ).then( function ( r ) {
			return r.json().catch( function () { return {}; } ).then( function ( d ) { return { status: r.status, data: d }; } );
		} ).then( function ( res ) {
			var d = res.data || {};
			if ( 200 === res.status && d.booking ) {
				showResult( d.booking );
				return;
			}
			// Không tìm thấy: 200 + found:false (BUG-014 – không sinh lỗi console).
			if ( 200 === res.status && false === d.found ) {
				showAlert( d.message || t.error );
				return;
			}
			var params = ( d.data && d.data.params ) || {};
			if ( params.ref || params.email ) {
				setFieldError( 'ref', params.ref || '' );
				setFieldError( 'email', params.email || '' );
				out.textContent = '';
				return;
			}
			if ( 403 === res.status ) {
				showAlert( t.nonce );
				return;
			}
			showAlert( d.message || t.error );
		} ).catch( function () {
			showAlert( t.error );
		} ).then( function () {
			busy = false;
			btn.removeAttribute( 'aria-disabled' );
			form.removeAttribute( 'aria-busy' );
		} );
	} );
}() );
