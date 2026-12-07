/**
 * Form hành khách (T11): kiểm lỗi phía client cùng luật với server (tuổi tại ngày bay về nếu khứ hồi),
 * hộp tóm tắt lỗi (DR-11), mask ngày sinh dd/mm/yyyy, chống bấm gửi hai lần, đồng hồ giữ chỗ.
 * Không có JS: form vẫn gửi và server kiểm lại toàn bộ.
 */
( function () {
	'use strict';

	var cfg = window.mxtPax || { today: '', i18n: {} };
	var t = cfg.i18n;

	function sprintf( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str ).replace( /%(\d+\$)?([sd])/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return v === undefined ? '' : String( v );
		} );
	}

	/* dd/mm/yyyy → { y, m, d, iso } hoặc null (ngày có thật). */
	function parseDob( s ) {
		var m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec( s );
		if ( ! m ) {
			return null;
		}
		var d = +m[ 1 ], mo = +m[ 2 ], y = +m[ 3 ];
		var dt = new Date( Date.UTC( y, mo - 1, d ) );
		if ( dt.getUTCFullYear() !== y || dt.getUTCMonth() !== mo - 1 || dt.getUTCDate() !== d ) {
			return null;
		}
		return { y: y, m: mo, d: d, iso: m[ 3 ] + '-' + m[ 2 ] + '-' + m[ 1 ] };
	}

	/* Tuổi tròn tại ngày ISO `on` (giống DateTime::diff()->y). */
	function ageOn( dob, on ) {
		var p = on.split( '-' ).map( Number );
		var age = p[ 0 ] - dob.y;
		if ( p[ 1 ] < dob.m || ( p[ 1 ] === dob.m && p[ 2 ] < dob.d ) ) {
			age--;
		}
		return age;
	}

	function typeOf( age ) {
		if ( age >= 12 ) {
			return 'adult';
		}
		return age >= 2 ? 'child' : 'infant';
	}

	function fmtIso( iso ) {
		var p = iso.split( '-' );
		return p[ 2 ] + '/' + p[ 1 ] + '/' + p[ 0 ];
	}

	/* Mask dd/mm/yyyy: chỉ giữ số, tự chèn "/". */
	function maskDob( input ) {
		input.addEventListener( 'input', function ( e ) {
			if ( e.inputType && e.inputType.indexOf( 'delete' ) === 0 ) {
				return;
			}
			var digits = input.value.replace( /\D/g, '' ).slice( 0, 8 );
			var out = digits.slice( 0, 2 );
			if ( digits.length > 2 || ( digits.length === 2 && input.value.length > 1 ) ) {
				out += '/' + digits.slice( 2, 4 );
			}
			if ( digits.length > 4 || ( digits.length === 4 && input.value.length > 4 ) ) {
				out += '/' + digits.slice( 4 );
			}
			if ( out !== input.value ) {
				input.value = out;
			}
		} );
	}

	function initForm( form ) {
		var ref = form.getAttribute( 'data-ref-date' );
		var round = form.getAttribute( 'data-round' ) === '1';
		var back = form.getAttribute( 'data-back' );
		var box = form.querySelector( '[data-mxt-err-summary]' );
		var boxTitle = box.querySelector( '[data-mxt-err-title]' );
		var boxList = box.querySelector( '[data-mxt-err-list]' );
		var touched = {};
		var sending = false;

		form.querySelectorAll( '[data-mxt-dob]' ).forEach( maskDob );

		function el( key ) {
			return form.querySelector( '#mxt-' + key );
		}

		var labels = {};
		try {
			labels = JSON.parse( form.getAttribute( 'data-labels' ) || '{}' );
		} catch ( err ) {
			labels = {};
		}

		function labelOf( key ) {
			return labels[ key ] || key;
		}

		/* Lỗi của một trường ('' = hợp lệ) + có kèm link "Đổi số khách" không. */
		function check( key ) {
			var v;
			if ( key === 'contact_name' ) {
				v = el( key ).value.replace( /\s+/g, ' ' ).trim();
				if ( ! v ) {
					return [ t.required ];
				}
				return v.length >= 2 && /^\p{L}[\p{L}\s'.-]*$/u.test( v ) ? [ '' ] : [ t.contactName ];
			}
			if ( key === 'contact_phone' ) {
				v = el( key ).value.replace( /[\s.\-()]/g, '' ).replace( /^\+84/, '0' );
				return [ /^0\d{9}$/.test( v ) ? '' : t.phone ];
			}
			if ( key === 'contact_email' ) {
				v = el( key ).value.trim();
				return [ /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( v ) && v === el( key ).value ? '' : t.email ];
			}
			if ( key === 'agree' ) {
				return [ el( key ).checked ? '' : t.agree ];
			}
			var m = /^(name|dob|gender)_(\d+)$/.exec( key );
			if ( ! m ) {
				return [ '' ];
			}
			if ( m[ 1 ] === 'gender' ) {
				return [ form.querySelector( 'input[name="' + key + '"]:checked' ) ? '' : t.gender ];
			}
			v = el( key ).value.replace( /\s+/g, ' ' ).trim();
			if ( m[ 1 ] === 'name' ) {
				if ( ! v ) {
					return [ t.required ];
				}
				return [ /^\p{L}+( \p{L}+)+$/u.test( v ) ? '' : t.nameWords ];
			}
			if ( ! v ) {
				return [ t.dobRequired ];
			}
			var dob = parseDob( v );
			if ( ! dob ) {
				return [ t.dobFormat ];
			}
			if ( ( cfg.today && dob.iso > cfg.today ) || dob.iso < '1900-01-01' ) {
				return [ t.dobInvalid ];
			}
			var type = el( key ).closest( '[data-mxt-pax]' ).getAttribute( 'data-mxt-pax' );
			if ( dob.iso > ref ) {
				return [ t.dobInvalid ];
			}
			var age = ageOn( dob, ref );
			if ( typeOf( age ) === type ) {
				return [ '' ];
			}
			var tpl = { adult: t.ageAdult, child: t.ageChild, infant: t.ageInfant }[ type ];
			return [ sprintf( tpl, round ? t.whenRound : t.whenOne, fmtIso( ref ), age < 1 ? t.under1 : sprintf( t.age, age ) ), true ];
		}

		/* Hiện/ẩn lỗi tại chỗ cho một trường. */
		function show( key, res ) {
			var msg = form.querySelector( '#mxt-' + key + '-err' );
			if ( ! msg ) {
				return;
			}
			var span = msg.querySelector( 'span' );
			var wrap = msg.closest( '.mxt-field' );
			var target = key.indexOf( 'gender_' ) === 0 ? form.querySelector( '[aria-labelledby="mxt-' + key + '-l"]' ) : el( key );
			var errId = 'mxt-' + key + '-err';
			var ids = ( target.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( function ( id ) {
				return id && id !== errId;
			} );
			span.textContent = res[ 0 ];
			if ( res[ 0 ] && res[ 1 ] && back ) {
				var a = document.createElement( 'a' );
				a.href = back;
				a.textContent = t.changePax;
				span.appendChild( document.createTextNode( ' ' ) );
				span.appendChild( a );
			}
			msg.hidden = ! res[ 0 ];
			wrap.classList.toggle( 'has-error', !! res[ 0 ] );
			if ( res[ 0 ] ) {
				target.setAttribute( 'aria-invalid', 'true' );
				ids.push( errId );
			} else {
				target.removeAttribute( 'aria-invalid' );
			}
			if ( ids.length ) {
				target.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				target.removeAttribute( 'aria-describedby' );
			}
		}

		function keys() {
			var list = [ 'contact_name', 'contact_phone', 'contact_email' ];
			form.querySelectorAll( '[data-mxt-pax]' ).forEach( function ( card ) {
				var i = card.getAttribute( 'data-index' );
				list.push( 'name_' + i, 'dob_' + i, 'gender_' + i );
			} );
			list.push( 'agree' );
			return list;
		}

		function keyOf( target ) {
			var name = target && target.name;
			return name && keys().indexOf( name ) !== -1 ? name : '';
		}

		function renderSummary( bad ) {
			boxList.textContent = '';
			bad.forEach( function ( key ) {
				var li = document.createElement( 'li' );
				var a = document.createElement( 'a' );
				a.href = '#mxt-' + ( key.indexOf( 'gender_' ) === 0 ? key + '-m' : key );
				a.textContent = labelOf( key );
				li.appendChild( a );
				boxList.appendChild( li );
			} );
			boxTitle.textContent = sprintf( t.summary, bad.length );
			box.hidden = ! bad.length;
		}

		/* Bấm link trong hộp tóm tắt → focus đúng ô (kể cả khi trình duyệt không focus theo hash). */
		box.addEventListener( 'click', function ( e ) {
			var a = e.target.closest( 'a[href^="#mxt-"]' );
			var target = a && form.querySelector( a.getAttribute( 'href' ) );
			if ( target ) {
				e.preventDefault();
				target.focus();
				target.scrollIntoView( { block: 'center' } );
			}
		} );

		/* Sửa lại ô đã báo lỗi → kiểm lại ngay khi rời ô (không báo lỗi khi đang gõ lần đầu). */
		form.addEventListener( 'focusout', function ( e ) {
			var key = keyOf( e.target );
			if ( key && touched[ key ] ) {
				show( key, check( key ) );
			}
		} );
		form.addEventListener( 'change', function ( e ) {
			var key = keyOf( e.target );
			if ( key && touched[ key ] && ( e.target.type === 'radio' || e.target.type === 'checkbox' ) ) {
				show( key, check( key ) );
			}
		} );

		/* Chọn ngày sinh trên lịch (datepicker.js) = giá trị đầy đủ → kiểm tuổi/loại khách ngay. */
		form.addEventListener( 'mxt-dp:pick', function ( e ) {
			var key = keyOf( e.target );
			if ( key ) {
				touched[ key ] = true;
				show( key, check( key ) );
			}
		} );

		form.addEventListener( 'submit', function ( e ) {
			if ( sending ) {
				e.preventDefault();
				return;
			}
			var bad = [];
			keys().forEach( function ( key ) {
				var res = check( key );
				touched[ key ] = true;
				show( key, res );
				if ( res[ 0 ] ) {
					bad.push( key );
				}
			} );
			renderSummary( bad );
			if ( bad.length ) {
				e.preventDefault();
				box.focus();
				box.scrollIntoView( { block: 'start' } );
				return;
			}
			sending = true;
			document.querySelectorAll( 'button[type="submit"]' ).forEach( function ( b ) {
				if ( b.form === form ) {
					b.setAttribute( 'aria-disabled', 'true' );
				}
			} );
		} );

		/* Đặt focus vào hộp tóm tắt khi server trả lỗi (sau PRG). */
		if ( ! box.hidden ) {
			box.focus();
		}
	}

	function initTimer( node ) {
		var end = Date.parse( node.getAttribute( 'data-expires' ) );
		var out = node.querySelector( '[data-mxt-timer-v]' );
		var done = document.querySelector( '[data-mxt-timer-end]' );
		if ( isNaN( end ) || ! out ) {
			return;
		}
		function tick() {
			var left = Math.max( 0, Math.round( ( end - Date.now() ) / 1000 ) );
			out.textContent = String( Math.floor( left / 60 ) ).padStart( 2, '0' ) + ':' + String( left % 60 ).padStart( 2, '0' );
			node.classList.toggle( 'is-urgent', left <= 180 );
			if ( left <= 0 ) {
				clearInterval( id );
				node.hidden = true;
				if ( done ) {
					done.hidden = false;
				}
				document.querySelectorAll( '.mxt-pax-page a.mxt-btn-cta' ).forEach( function ( a ) {
					a.removeAttribute( 'href' );
					a.setAttribute( 'aria-disabled', 'true' );
				} );
			}
		}
		var id = setInterval( tick, 1000 );
		tick();
	}

	function init() {
		document.querySelectorAll( '[data-mxt-pax-form]' ).forEach( initForm );
		document.querySelectorAll( '[data-mxt-timer]' ).forEach( initTimer );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
