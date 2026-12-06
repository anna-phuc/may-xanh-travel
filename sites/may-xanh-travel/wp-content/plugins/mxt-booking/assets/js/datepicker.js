/**
 * Mây Xanh – lịch chọn ngày (DR-03). Vanilla, không thư viện, nạp defer chỉ ở trang có form tìm chuyến.
 * Gắn cho mọi ô [data-mxt-date="dep|ret"] trong cùng một form. Ô hiển thị dd/mm/yyyy, vẫn gõ tay được (tự chèn "/").
 * ≥ 768 px: popover 2 tháng; < 768 px: <dialog> toàn màn hình, các tháng cuộn dọc.
 * Bàn phím (mẫu ARIA date picker grid): mũi tên, PageUp/PageDown (Shift = năm), Home/End, Enter/Space chọn, Esc đóng.
 */
( function () {
	'use strict';
	var cfg = window.mxtCfg || {};
	var t = cfg.i18n || {};
	var d = document;

	function p2( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}
	function fromIso( s ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( s || '' );
		return m ? new Date( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ] ) : null;
	}
	function iso( x ) {
		return x.getFullYear() + '-' + p2( x.getMonth() + 1 ) + '-' + p2( x.getDate() );
	}
	function fmt( x ) {
		return p2( x.getDate() ) + '/' + p2( x.getMonth() + 1 ) + '/' + x.getFullYear();
	}
	function parse( s ) {
		var m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec( ( s || '' ).trim() );
		if ( ! m ) {
			return null;
		}
		var x = new Date( +m[ 3 ], +m[ 2 ] - 1, +m[ 1 ] );
		return x.getDate() === +m[ 1 ] && x.getMonth() === +m[ 2 ] - 1 ? x : null;
	}
	function addDays( x, n ) {
		return new Date( x.getFullYear(), x.getMonth(), x.getDate() + n );
	}
	function addMonths( x, n ) {
		var y = new Date( x.getFullYear(), x.getMonth() + n, 1 );
		var last = new Date( y.getFullYear(), y.getMonth() + 1, 0 ).getDate();
		return new Date( y.getFullYear(), y.getMonth(), Math.min( x.getDate(), last ) );
	}
	function same( a, b ) {
		return a && b && +a === +b;
	}
	function longLabel( x ) {
		return ( t.weekdays || [] )[ x.getDay() ] + ', ' + fmt( x );
	}

	var TODAY = fromIso( cfg.today ) || new Date( new Date().setHours( 0, 0, 0, 0 ) );
	var MAX = fromIso( cfg.maxDate ) || addDays( TODAY, 365 );

	window.mxtDate = { parse: parse, fmt: fmt, iso: iso, fromIso: fromIso, addDays: addDays, today: TODAY, max: MAX };

	var cur = null; // { input, el, dlg, view, focus, min }

	function partner( input, role ) {
		return input.form ? input.form.querySelector( '[data-mxt-date="' + role + '"]' ) : null;
	}
	function bounds( input ) {
		var min = TODAY;
		if ( 'ret' === input.getAttribute( 'data-mxt-date' ) ) {
			var dep = parse( ( partner( input, 'dep' ) || {} ).value );
			if ( dep && dep > min ) {
				min = dep;
			}
		}
		return { min: min, max: MAX };
	}

	function monthHtml( y, m, st, nav ) {
		var first = new Date( y, m, 1 );
		var lead = ( first.getDay() + 6 ) % 7;
		var days = new Date( y, m + 1, 0 ).getDate();
		var b = bounds( st.input );
		var sel = parse( st.input.value );
		var dep = parse( ( partner( st.input, 'dep' ) || {} ).value );
		var ret = parse( ( partner( st.input, 'ret' ) || {} ).value );
		var form = st.input.form;
		var oneway = form && form.classList.contains( 'is-oneway' );
		var id = 'mxt-dp-t' + y + '-' + m;
		var h = '<div class="mxt-dp-m"><div class="mxt-dp-h">';
		h += nav ? '<button type="button" class="mxt-dp-nav" data-n="-1" aria-label="' + t.prevMonth + '"' + ( y * 12 + m <= b.min.getFullYear() * 12 + b.min.getMonth() ? ' disabled' : '' ) + '>‹</button>' : '<span></span>';
		h += '<strong id="' + id + '" aria-live="polite">' + ( t.months || [] )[ m ] + ', ' + y + '</strong>';
		h += nav ? '<button type="button" class="mxt-dp-nav" data-n="1" aria-label="' + t.nextMonth + '"' + ( y * 12 + m + 1 >= MAX.getFullYear() * 12 + MAX.getMonth() ? ' disabled' : '' ) + '>›</button>' : '<span></span>';
		h += '</div><table role="grid" aria-labelledby="' + id + '"><thead><tr>';
		( t.weekdaysMin || [] ).forEach( function ( w, i ) {
			h += '<th scope="col" abbr="' + ( t.weekdays || [] )[ ( i + 1 ) % 7 ] + '">' + w + '</th>';
		} );
		h += '</tr></thead><tbody><tr>';
		var col = 0;
		for ( var i = 0; i < lead; i++, col++ ) {
			h += '<td></td>';
		}
		for ( var k = 1; k <= days; k++, col++ ) {
			if ( col && 0 === col % 7 ) {
				h += '</tr><tr>';
			}
			var x = new Date( y, m, k );
			var dis = x < b.min || x > b.max;
			var cls = 'mxt-dp-d';
			if ( same( x, TODAY ) ) {
				cls += ' is-today';
			}
			if ( ! oneway && dep && ret && x > dep && x < ret ) {
				cls += ' in-range';
			}
			h += '<td><button type="button" class="' + cls + '" data-v="' + iso( x ) + '" tabindex="' + ( same( x, st.focus ) ? '0' : '-1' ) + '" aria-pressed="' + ( same( x, sel ) ? 'true' : 'false' ) + '" aria-label="' + longLabel( x ) + '"' + ( dis ? ' disabled' : '' ) + '>' + k + '</button></td>';
		}
		while ( col % 7 ) {
			h += '<td></td>';
			col++;
		}
		return h + '</tr></tbody></table></div>';
	}

	function draw( st ) {
		var html = '';
		if ( st.dlg ) {
			for ( var i = 0; i < st.count; i++ ) {
				var x = addMonths( st.view, i );
				html += monthHtml( x.getFullYear(), x.getMonth(), st, false );
			}
			var lastShown = addMonths( st.view, st.count - 1 );
			if ( lastShown.getFullYear() * 12 + lastShown.getMonth() < MAX.getFullYear() * 12 + MAX.getMonth() ) {
				html += '<button type="button" class="mxt-btn mxt-btn-light mxt-dp-more" data-more>' + t.moreMonths + '</button>';
			}
			st.body.innerHTML = html;
		} else {
			var nx = addMonths( st.view, 1 );
			st.el.innerHTML = monthHtml( st.view.getFullYear(), st.view.getMonth(), st, true ) + monthHtml( nx.getFullYear(), nx.getMonth(), st, false );
			// Nút "tháng sau" nằm ở tháng thứ hai: chuyển nút của tháng đầu sang cuối hàng tiêu đề tháng hai.
			var navs = st.el.querySelectorAll( '.mxt-dp-nav' );
			var heads = st.el.querySelectorAll( '.mxt-dp-h' );
			if ( navs[ 1 ] && heads[ 1 ] ) {
				heads[ 1 ].replaceChild( navs[ 1 ], heads[ 1 ].lastElementChild );
				heads[ 0 ].appendChild( d.createElement( 'span' ) );
			}
		}
	}

	function focusDay( st ) {
		var btn = ( st.body || st.el ).querySelector( '[data-v="' + iso( st.focus ) + '"]' );
		if ( btn ) {
			btn.focus();
		}
	}

	function inView( st, x ) {
		var n = st.dlg ? st.count : 2;
		var a = st.view.getFullYear() * 12 + st.view.getMonth();
		var v = x.getFullYear() * 12 + x.getMonth();
		return v >= a && v < a + n;
	}

	function close( restore ) {
		if ( ! cur ) {
			return;
		}
		var st = cur;
		cur = null;
		d.removeEventListener( 'pointerdown', outside, true );
		window.removeEventListener( 'resize', onResize );
		if ( st.dlg && st.el.open ) {
			st.el.close();
		}
		if ( st.el.parentNode ) {
			st.el.parentNode.removeChild( st.el );
		}
		st.input.setAttribute( 'aria-expanded', 'false' );
		if ( false !== restore ) {
			st.input.focus( { preventScroll: true } );
		}
	}
	function outside( e ) {
		if ( cur && ! cur.dlg && ! cur.el.contains( e.target ) && e.target !== cur.input ) {
			close( false );
		}
	}
	function onResize() {
		close( false );
	}

	function choose( st, value ) {
		var x = fromIso( value );
		if ( ! x ) {
			return;
		}
		st.input.value = fmt( x );
		st.input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		st.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		var isDep = 'dep' === st.input.getAttribute( 'data-mxt-date' );
		var ret = partner( st.input, 'ret' );
		var oneway = st.input.form && st.input.form.classList.contains( 'is-oneway' );
		var dlg = st.dlg;
		close( true );
		if ( isDep && ret && ! oneway ) {
			var rv = parse( ret.value );
			if ( rv && rv < x ) {
				ret.value = '';
			}
			if ( ! dlg && ! parse( ret.value ) ) {
				setTimeout( function () {
					ret.focus();
					open( ret );
				}, 0 );
			}
		}
	}

	function onKey( e ) {
		var st = cur;
		if ( ! st ) {
			return;
		}
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			close( true );
			return;
		}
		var btn = e.target.closest ? e.target.closest( '.mxt-dp-d' ) : null;
		if ( ! btn ) {
			return;
		}
		var f = fromIso( btn.getAttribute( 'data-v' ) );
		var nf = null;
		switch ( e.key ) {
			case 'ArrowLeft':
				nf = addDays( f, -1 );
				break;
			case 'ArrowRight':
				nf = addDays( f, 1 );
				break;
			case 'ArrowUp':
				nf = addDays( f, -7 );
				break;
			case 'ArrowDown':
				nf = addDays( f, 7 );
				break;
			case 'PageUp':
				nf = addMonths( f, e.shiftKey ? -12 : -1 );
				break;
			case 'PageDown':
				nf = addMonths( f, e.shiftKey ? 12 : 1 );
				break;
			case 'Home':
				nf = addDays( f, -( ( f.getDay() + 6 ) % 7 ) );
				break;
			case 'End':
				nf = addDays( f, 6 - ( ( f.getDay() + 6 ) % 7 ) );
				break;
			default:
				return;
		}
		e.preventDefault();
		var b = bounds( st.input );
		if ( nf < b.min ) {
			nf = b.min;
		}
		if ( nf > b.max ) {
			nf = b.max;
		}
		st.focus = nf;
		if ( ! inView( st, nf ) ) {
			if ( st.dlg ) {
				while ( ! inView( st, nf ) && st.count < 16 ) {
					st.count++;
				}
			} else {
				st.view = new Date( nf.getFullYear(), nf.getMonth() - ( nf < st.view ? 0 : 1 ), 1 );
			}
		}
		draw( st );
		focusDay( st );
	}

	function onClick( e ) {
		var st = cur;
		var b = e.target.closest ? e.target.closest( 'button' ) : null;
		if ( ! st || ! b ) {
			return;
		}
		if ( b.hasAttribute( 'data-x' ) ) {
			close( true );
		} else if ( b.hasAttribute( 'data-more' ) ) {
			st.count += 3;
			draw( st );
		} else if ( b.hasAttribute( 'data-n' ) ) {
			st.view = addMonths( new Date( st.view.getFullYear(), st.view.getMonth(), 1 ), +b.getAttribute( 'data-n' ) );
			st.focus = new Date( st.view.getFullYear(), st.view.getMonth(), 1 );
			var bd = bounds( st.input );
			if ( st.focus < bd.min ) {
				st.focus = bd.min;
			}
			draw( st );
			var nav = st.el.querySelector( '.mxt-dp-nav[data-n="' + b.getAttribute( 'data-n' ) + '"]' );
			if ( nav && ! nav.disabled ) {
				nav.focus();
			} else {
				focusDay( st );
			}
		} else if ( b.hasAttribute( 'data-v' ) && ! b.disabled ) {
			choose( st, b.getAttribute( 'data-v' ) );
		}
	}

	function open( input ) {
		if ( cur && cur.input === input ) {
			return;
		}
		close( false );
		var b = bounds( input );
		var sel = parse( input.value );
		var focus = sel && sel >= b.min && sel <= b.max ? sel : b.min;
		var narrow = window.matchMedia( '(max-width: 767px)' ).matches && 'function' === typeof window.HTMLDialogElement;
		var label = 'ret' === input.getAttribute( 'data-mxt-date' ) ? t.pickRet : t.pickDep;
		var st = { input: input, dlg: narrow, focus: focus, view: new Date( focus.getFullYear(), focus.getMonth(), 1 ) };
		if ( narrow ) {
			st.view = new Date( b.min.getFullYear(), b.min.getMonth(), 1 );
			st.count = Math.max( 4, ( focus.getFullYear() - st.view.getFullYear() ) * 12 + focus.getMonth() - st.view.getMonth() + 2 );
			st.el = d.createElement( 'dialog' );
			st.el.className = 'mxt-ui mxt-dp-dlg';
			st.el.setAttribute( 'aria-label', label );
			st.el.innerHTML = '<div class="mxt-dp-top"><span>' + label + '</span><button type="button" class="mxt-dp-nav" data-x aria-label="' + t.close + '">✕</button></div><div class="mxt-dp-body"></div><div class="mxt-dp-foot"><button type="button" class="mxt-btn mxt-btn-cta mxt-btn-block" data-x>' + t.done + '</button></div>';
			st.body = st.el.querySelector( '.mxt-dp-body' );
			d.body.appendChild( st.el );
			st.el.addEventListener( 'cancel', function ( ev ) {
				ev.preventDefault();
				close( true );
			} );
		} else {
			st.el = d.createElement( 'div' );
			st.el.className = 'mxt-ui mxt-dp';
			st.el.setAttribute( 'role', 'dialog' );
			st.el.setAttribute( 'aria-modal', 'false' );
			st.el.setAttribute( 'aria-label', label );
			d.body.appendChild( st.el );
		}
		st.el.addEventListener( 'keydown', onKey );
		st.el.addEventListener( 'click', onClick );
		cur = st;
		draw( st );
		input.setAttribute( 'aria-expanded', 'true' );
		if ( narrow ) {
			st.el.showModal();
			var btn = st.body.querySelector( '[data-v="' + iso( focus ) + '"]' );
			if ( btn ) {
				btn.focus();
				btn.scrollIntoView( { block: 'center' } );
			}
		} else {
			var r = input.getBoundingClientRect();
			var w = st.el.offsetWidth;
			st.el.style.top = window.scrollY + r.bottom + 8 + 'px';
			st.el.style.left = Math.max( 12, Math.min( window.scrollX + r.left, window.scrollX + d.documentElement.clientWidth - w - 12 ) ) + 'px';
			d.addEventListener( 'pointerdown', outside, true );
			window.addEventListener( 'resize', onResize );
		}
	}

	function init( input ) {
		if ( input.getAttribute( 'data-mxt-dp' ) ) {
			return;
		}
		input.setAttribute( 'data-mxt-dp', '1' );
		// Ô ngày mở hộp thoại lịch: vai trò combobox (cho phép aria-haspopup="dialog" + aria-expanded).
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-haspopup', 'dialog' );
		input.setAttribute( 'aria-expanded', 'false' );
		var hintId = 'mxt-dp-hint';
		if ( ! d.getElementById( hintId ) ) {
			var hint = d.createElement( 'span' );
			hint.id = hintId;
			hint.className = 'mxt-sr-only';
			hint.textContent = t.dateHint || '';
			// Đặt trong form (nằm trong vùng main) thay vì cuối body, để mọi nội dung thuộc một landmark.
			( input.form || input.parentNode ).appendChild( hint );
		}
		var desc = input.getAttribute( 'aria-describedby' );
		input.setAttribute( 'aria-describedby', ( desc ? desc + ' ' : '' ) + hintId );
		input.addEventListener( 'click', function () {
			open( input );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				open( input );
				if ( cur ) {
					focusDay( cur );
				}
			} else if ( 'Escape' === e.key ) {
				close( false );
			} else if ( 'Tab' === e.key && cur && ! cur.dlg ) {
				close( false );
			}
		} );
		input.addEventListener( 'input', function ( e ) {
			if ( e.inputType && 0 === e.inputType.indexOf( 'delete' ) ) {
				return;
			}
			var v = input.value.replace( /\D/g, '' ).slice( 0, 8 );
			var o = '';
			for ( var i = 0; i < v.length; i++ ) {
				if ( 2 === i || 4 === i ) {
					o += '/';
				}
				o += v[ i ];
			}
			if ( o !== input.value ) {
				input.value = o;
			}
		} );
		input.addEventListener( 'mxt:open-date', function () {
			open( input );
		} );
	}

	function boot() {
		[].forEach.call( d.querySelectorAll( '[data-mxt-date]' ), init );
	}
	window.mxtDatepicker = { init: init, open: open, close: close };
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
