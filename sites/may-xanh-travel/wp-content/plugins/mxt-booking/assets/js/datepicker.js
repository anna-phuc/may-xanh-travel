/**
 * Mây Xanh – lịch chọn ngày (DR-03), date picker DUY NHẤT của site. Vanilla, không thư viện, nạp defer chỉ ở trang cần.
 *
 * 1. Form tìm chuyến – ô [data-mxt-date="dep|ret"] trong cùng một form: ô hiển thị dd/mm/yyyy, gõ tay được (tự chèn "/"),
 *    bấm vào ô hoặc phím ↓ mở lịch. ≥ 768 px: popover 2 tháng; < 768 px: <dialog> toàn màn hình, các tháng cuộn dọc.
 *    Ràng buộc: từ hôm nay tới hôm nay + 365; ngày về ≥ ngày đi; tuần bắt đầu thứ Hai.
 * 2. Ngày sinh hành khách – ô [data-mxt-dob] (text dd/mm/yyyy, gõ tay vẫn là cách chính): thêm nút lịch 44 × 44 trong ô,
 *    mở popover 1 tháng có ô chọn THÁNG + NĂM (dropdown của form-controls.js trên desktop, select native sáng trên
 *    cảm ứng) để tới năm sinh nhanh. Giới hạn data-mxt-dob-min / -max (PHP in từ mxt_pax_dob_bounds(), cùng nguồn
 *    với kiểm tra server); data-mxt-dob-start = tháng mở lịch gợi ý theo loại khách.
 *
 * Popover: đặt trong popupHost của form-controls.js (MXT: <main>, mặc định <body>), mở DƯỚI ô, lật LÊN khi dưới thiếu chỗ, bám theo khi cuộn; role="dialog" aria-modal="true";
 * Tab/Shift+Tab xoay vòng trong lịch; Esc đóng và trả focus (ô ngày / nút lịch). Bàn phím trên lưới (mẫu APG Date Picker
 * Dialog): ← → ±1 ngày, ↑ ↓ ±7, PageUp/PageDown ±1 tháng (Shift: ±1 năm), Home/End đầu/cuối tuần, Enter/Space chọn.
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
	// Tên ô ngày cho trình đọc màn hình: chứa đúng số ngày đang hiển thị ("ngày 5 …", WCAG 2.5.3 Label in Name).
	function dayLabel( x ) {
		return ( t.dayLabel || '%1$s, %2$s/%3$s/%4$s' ).replace( '%1$s', ( t.weekdays || [] )[ x.getDay() ] ).replace( '%2$s', x.getDate() ).replace( '%3$s', x.getMonth() + 1 ).replace( '%4$s', x.getFullYear() );
	}
	function mIndex( x ) {
		return x.getFullYear() * 12 + x.getMonth();
	}

	var TODAY = fromIso( cfg.today ) || new Date( new Date().setHours( 0, 0, 0, 0 ) );
	var MAX = fromIso( cfg.maxDate ) || addDays( TODAY, 365 );
	var ICON_CAL = '<svg class="mxt-ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';

	window.mxtDate = { parse: parse, fmt: fmt, iso: iso, fromIso: fromIso, addDays: addDays, today: TODAY, max: MAX };

	var cur = null; // { input, el, dlg, dob, view, focus, months, … }
	var frame = 0;

	function isDob( input ) {
		return input.hasAttribute( 'data-mxt-dob' );
	}
	function partner( input, role ) {
		return input.form && ! isDob( input ) ? input.form.querySelector( '[data-mxt-date="' + role + '"]' ) : null;
	}
	function bounds( input ) {
		if ( isDob( input ) ) {
			return {
				min: fromIso( input.getAttribute( 'data-mxt-dob-min' ) ) || new Date( 1900, 0, 1 ),
				max: fromIso( input.getAttribute( 'data-mxt-dob-max' ) ) || TODAY,
			};
		}
		var min = TODAY;
		if ( 'ret' === input.getAttribute( 'data-mxt-date' ) ) {
			var dep = parse( ( partner( input, 'dep' ) || {} ).value );
			if ( dep && dep > min ) {
				min = dep;
			}
		}
		return { min: min, max: MAX };
	}
	function clamp( x, b ) {
		if ( x < b.min ) {
			return b.min;
		}
		return x > b.max ? b.max : x;
	}

	/* Một tháng. `nav` = in nút tháng trước/sau trong tiêu đề; `bare` = không tiêu đề (lịch ngày sinh có thanh riêng). */
	function monthHtml( y, m, st, nav, bare ) {
		var first = new Date( y, m, 1 );
		var lead = ( first.getDay() + 6 ) % 7;
		var days = new Date( y, m + 1, 0 ).getDate();
		var b = bounds( st.input );
		var sel = parse( st.input.value );
		var dep = parse( ( partner( st.input, 'dep' ) || {} ).value );
		var ret = parse( ( partner( st.input, 'ret' ) || {} ).value );
		var form = st.input.form;
		var oneway = form && form.classList.contains( 'is-oneway' );
		var id = bare ? st.titleId : 'mxt-dp-t' + y + '-' + m;
		var h = '<div class="mxt-dp-m">';
		if ( ! bare ) {
			h += '<div class="mxt-dp-h">';
			h += nav ? '<button type="button" class="mxt-dp-nav" data-n="-1" aria-label="' + t.prevMonth + '"' + ( y * 12 + m <= mIndex( b.min ) ? ' disabled' : '' ) + '>‹</button>' : '<span></span>';
			h += '<strong id="' + id + '" aria-live="polite">' + ( t.months || [] )[ m ] + ', ' + y + '</strong>';
			h += nav ? '<button type="button" class="mxt-dp-nav" data-n="1" aria-label="' + t.nextMonth + '"' + ( y * 12 + m + 1 >= mIndex( b.max ) ? ' disabled' : '' ) + '>›</button>' : '<span></span>';
			h += '</div>';
		}
		h += '<table role="grid" aria-labelledby="' + id + '"><thead><tr>';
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
			var today = same( x, TODAY );
			if ( today ) {
				cls += ' is-today';
			}
			if ( ! oneway && dep && ret && x > dep && x < ret ) {
				cls += ' in-range';
			}
			h += '<td><button type="button" class="' + cls + '" data-v="' + iso( x ) + '" tabindex="' + ( same( x, st.focus ) ? '0' : '-1' ) + '" aria-pressed="' + ( same( x, sel ) ? 'true' : 'false' ) + '" aria-label="' + dayLabel( x ) + '"' + ( today ? ' aria-current="date"' : '' ) + ( dis ? ' disabled' : '' ) + '>' + k + '</button></td>';
		}
		while ( col % 7 ) {
			h += '<td></td>';
			col++;
		}
		return h + '</tr></tbody></table></div>';
	}

	function draw( st ) {
		var html = '';
		if ( st.dob ) {
			var b = bounds( st.input );
			st.grid.innerHTML = monthHtml( st.view.getFullYear(), st.view.getMonth(), st, false, true );
			st.live.textContent = ( t.months || [] )[ st.view.getMonth() ] + ', ' + st.view.getFullYear();
			// Gán value cho select thật → dropdown form-controls.js tự cập nhật nhãn.
			st.month.value = String( st.view.getMonth() );
			st.year.value = String( st.view.getFullYear() );
			st.prev.disabled = mIndex( st.view ) <= mIndex( b.min );
			st.next.disabled = mIndex( st.view ) >= mIndex( b.max );
			return;
		}
		if ( st.dlg ) {
			for ( var i = 0; i < st.count; i++ ) {
				var x = addMonths( st.view, i );
				html += monthHtml( x.getFullYear(), x.getMonth(), st, false );
			}
			var lastShown = addMonths( st.view, st.count - 1 );
			if ( mIndex( lastShown ) < mIndex( MAX ) ) {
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
		var btn = ( st.body || st.grid || st.el ).querySelector( '[data-v="' + iso( st.focus ) + '"]' );
		if ( btn ) {
			btn.focus();
		}
	}

	function inView( st, x ) {
		var n = st.dlg ? st.count : st.months;
		var a = mIndex( st.view );
		var v = mIndex( x );
		return v >= a && v < a + n;
	}

	/* ---------- Vị trí popover: dưới ô, lật lên khi thiếu chỗ (cùng quy tắc với dropdown form-controls.js) ---------- */
	function place( st ) {
		var pop = st.el;
		var r = st.anchor.getBoundingClientRect();
		var vw = d.documentElement.clientWidth;
		var vh = window.innerHeight;
		var gap = 8;
		var edge = 8;
		var h = pop.offsetHeight;
		var w = pop.offsetWidth;
		var below = vh - r.bottom - gap - edge;
		var above = r.top - gap - edge;
		var up = h > below && above > below;
		var left = Math.max( edge, Math.min( r.left, vw - edge - w ) );
		// Tọa độ theo khối chứa của popover (cùng cách với form-controls.js): trang, hoặc phần tử có position chứa nó.
		var parent = pop.offsetParent || d.body;
		var ox = -window.scrollX;
		var oy = -window.scrollY;
		if ( parent !== d.body || 'static' !== window.getComputedStyle( parent ).position ) {
			var br = parent.getBoundingClientRect();
			ox = br.left + parent.clientLeft - ( parent === d.body ? 0 : parent.scrollLeft );
			oy = br.top + parent.clientTop - ( parent === d.body ? 0 : parent.scrollTop );
		}
		pop.style.left = left - ox + 'px';
		pop.style.top = ( up ? r.top - gap - h : r.bottom + gap ) - oy + 'px';
		pop.classList.toggle( 'is-above', up );
	}
	function follow() {
		if ( cur && ! cur.dlg && ! frame ) {
			frame = window.requestAnimationFrame( function () {
				frame = 0;
				if ( cur && ! cur.dlg ) {
					place( cur );
				}
			} );
		}
	}
	function onResize() {
		if ( ! cur ) {
			return;
		}
		// Lịch tìm chuyến đổi kiểu (popover ↔ toàn màn hình) ở 768 px: đóng; còn lại chỉ đặt lại vị trí.
		if ( ! cur.dob && window.matchMedia( '(max-width: 767px)' ).matches !== cur.dlg ) {
			close( false );
		} else {
			follow();
		}
	}

	function close( restore ) {
		if ( ! cur ) {
			return;
		}
		var st = cur;
		cur = null;
		d.removeEventListener( 'pointerdown', outside, true );
		d.removeEventListener( 'focusin', outsideFocus );
		window.removeEventListener( 'resize', onResize );
		window.removeEventListener( 'scroll', follow, true );
		if ( st.dlg && st.el.open ) {
			st.el.close();
		}
		if ( st.el.parentNode ) {
			st.el.parentNode.removeChild( st.el );
		}
		if ( st.dob && window.mxtFormControls && window.mxtFormControls.prune ) {
			window.mxtFormControls.prune(); // gỡ danh sách tháng/năm của lịch vừa đóng
		}
		st.opener.setAttribute( 'aria-expanded', 'false' );
		st.opener.removeAttribute( 'aria-controls' );
		if ( st.dob ) {
			updateToggle( st.input, st.opener );
		}
		if ( false !== restore ) {
			st.opener.focus( { preventScroll: true } );
		}
	}
	// Nằm trong lịch: chính popover, ô/nút mở lịch, hoặc danh sách tháng/năm (form-controls.js đặt trong <body>).
	function inside( node ) {
		return !! cur && !! node && ( cur.el.contains( node ) || node === cur.input || cur.opener.contains( node ) || !! ( node.closest && node.closest( '.mxt-fc-pop' ) ) );
	}
	function outside( e ) {
		if ( cur && ! cur.dlg && ! inside( e.target ) ) {
			close( false );
		}
	}
	function outsideFocus( e ) {
		if ( cur && ! cur.dlg && ! inside( e.target ) ) {
			close( false );
		}
	}

	function choose( st, value ) {
		var x = fromIso( value );
		if ( ! x ) {
			return;
		}
		st.input.value = fmt( x );
		st.input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		st.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		st.input.dispatchEvent( new CustomEvent( 'mxt-dp:pick', { bubbles: true } ) );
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

	// Tab / Shift+Tab xoay vòng trong popover (nút tháng, ô tháng/năm, ngày đang focus).
	function trap( st, e ) {
		var items = [].filter.call( st.el.querySelectorAll( 'button, select, [tabindex]' ), function ( n ) {
			return ! n.disabled && n.tabIndex >= 0 && null !== n.offsetParent;
		} );
		if ( ! items.length ) {
			return;
		}
		var pos = items.indexOf( d.activeElement );
		e.preventDefault();
		pos = -1 === pos ? 0 : ( pos + ( e.shiftKey ? -1 : 1 ) + items.length ) % items.length;
		items[ pos ].focus();
	}

	function onKey( e ) {
		var st = cur;
		if ( ! st ) {
			return;
		}
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			e.stopPropagation();
			close( true );
			return;
		}
		if ( 'Tab' === e.key && ! st.dlg ) {
			trap( st, e );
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
		nf = clamp( nf, bounds( st.input ) );
		st.focus = nf;
		if ( ! inView( st, nf ) ) {
			if ( st.dlg ) {
				while ( ! inView( st, nf ) && st.count < 16 ) {
					st.count++;
				}
			} else if ( 1 === st.months ) {
				st.view = new Date( nf.getFullYear(), nf.getMonth(), 1 );
			} else {
				st.view = new Date( nf.getFullYear(), nf.getMonth() - ( nf < st.view ? 0 : 1 ), 1 );
			}
		}
		draw( st );
		focusDay( st );
		if ( ! st.dlg ) {
			place( st );
		}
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
			var n = b.getAttribute( 'data-n' );
			st.view = addMonths( new Date( st.view.getFullYear(), st.view.getMonth(), 1 ), +n );
			st.focus = clamp( new Date( st.view.getFullYear(), st.view.getMonth(), 1 ), bounds( st.input ) );
			draw( st );
			var nav = st.dob ? b : st.el.querySelector( '.mxt-dp-nav[data-n="' + n + '"]' );
			if ( nav && ! nav.disabled ) {
				nav.focus();
			} else {
				focusDay( st );
			}
			place( st );
		} else if ( b.hasAttribute( 'data-v' ) && ! b.disabled ) {
			choose( st, b.getAttribute( 'data-v' ) );
		}
	}

	/* ---------- Lịch ngày sinh: thanh tháng/năm ---------- */
	function dobHeader( st ) {
		var b = bounds( st.input );
		var head = d.createElement( 'div' );
		head.className = 'mxt-dp-h mxt-dp-h--dob';
		st.prev = d.createElement( 'button' );
		st.prev.type = 'button';
		st.prev.className = 'mxt-dp-nav';
		st.prev.setAttribute( 'data-n', '-1' );
		st.prev.setAttribute( 'aria-label', t.prevMonth || '' );
		st.prev.textContent = '‹';
		st.next = st.prev.cloneNode( false );
		st.next.setAttribute( 'data-n', '1' );
		st.next.setAttribute( 'aria-label', t.nextMonth || '' );
		st.next.textContent = '›';
		st.month = d.createElement( 'select' );
		st.month.className = 'mxt-input mxt-dp-sel mxt-dp-sel--m';
		st.month.setAttribute( 'aria-label', t.month || '' );
		( t.months || [] ).forEach( function ( name, i ) {
			st.month.add( new Option( name, String( i ) ) );
		} );
		st.year = d.createElement( 'select' );
		st.year.className = 'mxt-input mxt-dp-sel mxt-dp-sel--y';
		st.year.setAttribute( 'aria-label', t.year || '' );
		for ( var y = b.max.getFullYear(); y >= b.min.getFullYear(); y-- ) {
			st.year.add( new Option( String( y ), String( y ) ) );
		}
		var selects = d.createElement( 'div' );
		selects.className = 'mxt-dp-sels';
		selects.appendChild( st.month );
		selects.appendChild( st.year );
		head.appendChild( st.prev );
		head.appendChild( selects );
		head.appendChild( st.next );
		function onPick() {
			var v = clamp( new Date( +st.year.value, +st.month.value, 1 ), b );
			st.view = new Date( v.getFullYear(), v.getMonth(), 1 );
			var day = Math.min( st.focus.getDate(), new Date( v.getFullYear(), v.getMonth() + 1, 0 ).getDate() );
			st.focus = clamp( new Date( v.getFullYear(), v.getMonth(), day ), b );
			draw( st );
		}
		st.month.addEventListener( 'change', onPick );
		st.year.addEventListener( 'change', onPick );
		return head;
	}

	function open( input ) {
		if ( cur && cur.input === input ) {
			return;
		}
		close( false );
		var dob = isDob( input );
		var b = bounds( input );
		var sel = parse( input.value );
		var start = dob ? fromIso( input.getAttribute( 'data-mxt-dob-start' ) ) : null;
		var focus = sel && sel >= b.min && sel <= b.max ? sel : clamp( start || b.min, b );
		var narrow = ! dob && window.matchMedia( '(max-width: 767px)' ).matches && 'function' === typeof window.HTMLDialogElement;
		var label = dob ? t.pickDob : ( 'ret' === input.getAttribute( 'data-mxt-date' ) ? t.pickRet : t.pickDep );
		var st = {
			input: input,
			opener: dob ? input.mxtToggle : input,
			anchor: dob ? input.parentNode : input.closest( '.mxt-input-ic' ) || input,
			dlg: narrow,
			dob: dob,
			months: dob ? 1 : 2,
			focus: focus,
			view: new Date( focus.getFullYear(), focus.getMonth(), 1 ),
		};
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
			st.el.className = 'mxt-ui mxt-dp' + ( dob ? ' mxt-dp--dob' : '' );
			st.el.setAttribute( 'role', 'dialog' );
			st.el.setAttribute( 'aria-modal', 'true' );
			st.el.setAttribute( 'aria-label', label );
			if ( dob ) {
				st.titleId = input.id + '-dp-t';
				st.live = d.createElement( 'span' );
				st.live.id = st.titleId;
				st.live.className = 'mxt-sr-only';
				st.live.setAttribute( 'aria-live', 'polite' );
				st.grid = d.createElement( 'div' );
				st.grid.className = 'mxt-dp-g';
				st.el.appendChild( dobHeader( st ) );
				st.el.appendChild( st.live );
				st.el.appendChild( st.grid );
			}
			// Cùng nơi đặt với dropdown (popupHost, MXT: <main> – trong landmark); <dialog> < 768 px vẫn ở <body>.
			( window.mxtFormControls && window.mxtFormControls.host ? window.mxtFormControls.host( input ) : d.body ).appendChild( st.el );
			if ( dob && window.mxtFormControls && window.mxtFormControls.select ) {
				window.mxtFormControls.select( st.month );
				window.mxtFormControls.select( st.year );
			}
		}
		st.el.addEventListener( 'keydown', onKey );
		st.el.addEventListener( 'click', onClick );
		cur = st;
		draw( st );
		st.el.id = input.id + '-dp';
		st.opener.setAttribute( 'aria-controls', st.el.id );
		st.opener.setAttribute( 'aria-expanded', 'true' );
		if ( narrow ) {
			st.el.showModal();
			var btn = st.body.querySelector( '[data-v="' + iso( focus ) + '"]' );
			if ( btn ) {
				btn.focus();
				btn.scrollIntoView( { block: 'center' } );
			}
		} else {
			place( st );
			d.addEventListener( 'pointerdown', outside, true );
			d.addEventListener( 'focusin', outsideFocus );
			window.addEventListener( 'resize', onResize );
			window.addEventListener( 'scroll', follow, { capture: true, passive: true } );
			if ( dob ) {
				focusDay( st ); // mở bằng nút lịch: focus vào ngày (APG Date Picker Dialog)
			}
		}
	}

	/* ---------- Ô ngày sinh: nút lịch trong ô ---------- */
	function updateToggle( input, btn ) {
		var x = parse( input.value );
		btn.setAttribute( 'aria-label', x ? ( t.changeDob || '%s' ).replace( '%s', longLabel( x ) ) : t.pickDob || '' );
	}
	function initDob( input ) {
		if ( input.getAttribute( 'data-mxt-dp' ) ) {
			return;
		}
		input.setAttribute( 'data-mxt-dp', '1' );
		var wrap = d.createElement( 'div' );
		wrap.className = 'mxt-dp-field';
		input.parentNode.insertBefore( wrap, input );
		wrap.appendChild( input );
		var btn = d.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'mxt-dp-toggle';
		btn.setAttribute( 'aria-haspopup', 'dialog' );
		btn.setAttribute( 'aria-expanded', 'false' );
		btn.innerHTML = ICON_CAL;
		wrap.appendChild( btn );
		input.mxtToggle = btn;
		updateToggle( input, btn );
		input.addEventListener( 'change', function () {
			updateToggle( input, btn );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key && e.altKey ) {
				e.preventDefault();
				open( input );
			}
		} );
		btn.addEventListener( 'click', function () {
			if ( cur && cur.input === input ) {
				close( true );
			} else {
				open( input );
			}
		} );
	}

	/* ---------- Ô ngày đi / về ---------- */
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
		[].forEach.call( d.querySelectorAll( 'input[data-mxt-dob]' ), initDob );
	}
	window.mxtDatepicker = { init: init, initDob: initDob, open: open, close: close };
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
