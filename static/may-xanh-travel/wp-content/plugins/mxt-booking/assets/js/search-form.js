/**
 * Mây Xanh – form tìm chuyến (T09). Nâng cấp form chạy được không JS:
 * - select sân bay → combobox ARIA có gợi ý (gõ không dấu vẫn khớp, Lên/Xuống/Enter/Esc);
 * - ô số khách → bộ đếm −/+ (chặn tổng > 9, em bé > người lớn), cập nhật nhãn tóm tắt;
 * - một chiều/khứ hồi, nút đổi chiều, "+ Thêm ngày về";
 * - kiểm lỗi tại chỗ (câu tiếng Việt cạnh trường), gửi GET tới /tim-chuyen/ với ngày dạng YYYY-MM-DD.
 * Server kiểm lại toàn bộ (mxt_search_parse()).
 */
( function () {
	'use strict';
	var cfg = window.mxtCfg || {};
	var t = cfg.i18n || {};
	var D = window.mxtDate;
	var d = document;
	var uid = 0;

	function norm( s ) {
		return ( s || '' )
			.toString()
			.toLowerCase()
			.replace( /đ/g, 'd' )
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.replace( /[^a-z0-9 ]/g, ' ' )
			.replace( /\s+/g, ' ' )
			.trim();
	}
	function fill( tpl, n ) {
		return ( tpl || '' ).replace( '%d', n );
	}
	function airport( code ) {
		var list = cfg.airports || [];
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ].code === code ) {
				return list[ i ];
			}
		}
		return null;
	}

	/* ---------- Báo lỗi cạnh trường ---------- */
	function fieldOf( el ) {
		return el.closest( '.mxt-field' );
	}
	function setError( field, control, msg ) {
		if ( ! field ) {
			return;
		}
		var p = field.querySelector( '.mxt-error-msg' );
		field.classList.toggle( 'has-error', !! msg );
		if ( p ) {
			p.querySelector( 'span' ).textContent = msg || '';
			p.hidden = ! msg;
		}
		if ( control ) {
			if ( msg ) {
				control.setAttribute( 'aria-invalid', 'true' );
				if ( p && ( control.getAttribute( 'aria-describedby' ) || '' ).indexOf( p.id ) < 0 ) {
					control.setAttribute( 'aria-describedby', ( ( control.getAttribute( 'aria-describedby' ) || '' ) + ' ' + p.id ).trim() );
				}
			} else {
				control.removeAttribute( 'aria-invalid' );
			}
		}
	}

	/* ---------- Combobox sân bay ---------- */
	function combobox( select ) {
		var field = fieldOf( select );
		var id = select.id;
		var input = d.createElement( 'input' );
		var list = d.createElement( 'ul' );
		var items = [];
		var active = -1;

		input.type = 'text';
		input.className = 'mxt-input';
		input.id = id;
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'aria-controls', id + '-list' );
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'spellcheck', 'false' );
		input.placeholder = select.getAttribute( 'data-placeholder' ) || '';
		[ 'aria-invalid', 'aria-describedby' ].forEach( function ( a ) {
			if ( select.hasAttribute( a ) ) {
				input.setAttribute( a, select.getAttribute( a ) );
				select.removeAttribute( a );
			}
		} );
		var sel = airport( select.value );
		input.value = sel ? sel.city : '';
		select.id = id + '-select';
		select.hidden = true;
		select.tabIndex = -1;
		select.setAttribute( 'aria-hidden', 'true' );
		select.parentNode.insertBefore( input, select );

		list.id = id + '-list';
		list.className = 'mxt-ac-list';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', field.querySelector( 'label' ).textContent );
		list.hidden = true;
		select.parentNode.parentNode.insertBefore( list, select.parentNode.nextSibling );

		function render() {
			var q = norm( input.value );
			var cur = airport( select.value );
			if ( cur && input.value === cur.city ) {
				q = '';
			}
			items = ( cfg.airports || [] ).filter( function ( a ) {
				if ( ! q ) {
					return true;
				}
				var hay = ' ' + norm( a.city + ' ' + a.code + ' ' + a.name );
				return hay.indexOf( ' ' + q ) >= 0 || norm( a.city ).indexOf( q ) >= 0;
			} );
			list.innerHTML = '';
			if ( ! items.length ) {
				var li = d.createElement( 'li' );
				li.className = 'is-empty';
				li.setAttribute( 'role', 'option' );
				li.setAttribute( 'aria-disabled', 'true' );
				li.textContent = t.noMatch;
				list.appendChild( li );
			}
			items.forEach( function ( a, i ) {
				var li = d.createElement( 'li' );
				li.id = id + '-opt-' + a.code;
				li.setAttribute( 'role', 'option' );
				li.setAttribute( 'aria-selected', 'false' );
				li.setAttribute( 'data-i', i );
				var code = d.createElement( 'span' );
				code.className = 'code';
				code.textContent = a.code;
				var txt = d.createElement( 'span' );
				var city = d.createElement( 'strong' );
				city.textContent = a.city + ' (' + a.code + ')';
				var small = d.createElement( 'small' );
				small.textContent = a.name;
				txt.appendChild( city );
				txt.appendChild( small );
				li.appendChild( code );
				li.appendChild( txt );
				list.appendChild( li );
			} );
			setActive( items.length && q ? 0 : -1 );
		}
		function setActive( i ) {
			active = i;
			[].forEach.call( list.querySelectorAll( '[role=option]' ), function ( li, k ) {
				li.setAttribute( 'aria-selected', k === i ? 'true' : 'false' );
				if ( k === i ) {
					li.scrollIntoView( { block: 'nearest' } );
				}
			} );
			if ( i >= 0 && items[ i ] ) {
				input.setAttribute( 'aria-activedescendant', id + '-opt-' + items[ i ].code );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		}
		function show() {
			render();
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}
		function hide() {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
		}
		function pick( a ) {
			select.value = a ? a.code : '';
			input.value = a ? a.city : '';
			hide();
			setError( field, input, '' );
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		function commit() {
			var q = norm( input.value );
			if ( ! q ) {
				pick( null );
				return;
			}
			var cur = airport( select.value );
			if ( cur && input.value === cur.city ) {
				return;
			}
			var exact = ( cfg.airports || [] ).filter( function ( a ) {
				return norm( a.city ) === q || norm( a.code ) === q || norm( a.city + ' ' + a.code ) === q;
			} );
			var starts = ( cfg.airports || [] ).filter( function ( a ) {
				return norm( a.city ).indexOf( q ) === 0;
			} );
			if ( exact.length === 1 ) {
				pick( exact[ 0 ] );
			} else if ( starts.length === 1 ) {
				pick( starts[ 0 ] );
			} else {
				select.value = '';
			}
		}

		input.addEventListener( 'input', function () {
			select.value = '';
			show();
		} );
		input.addEventListener( 'focus', function () {
			input.select();
		} );
		input.addEventListener( 'click', show );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( list.hidden ) {
					show();
				}
				var n = items.length;
				if ( n ) {
					setActive( 'ArrowDown' === e.key ? ( active + 1 ) % n : ( active - 1 + n ) % n );
				}
			} else if ( 'Enter' === e.key ) {
				if ( ! list.hidden && active >= 0 && items[ active ] ) {
					e.preventDefault();
					pick( items[ active ] );
				}
			} else if ( 'Escape' === e.key ) {
				if ( ! list.hidden ) {
					e.preventDefault();
					hide();
				}
			} else if ( 'Tab' === e.key ) {
				if ( ! list.hidden && active >= 0 && items[ active ] ) {
					pick( items[ active ] );
				}
				hide();
			}
		} );
		input.addEventListener( 'blur', function () {
			setTimeout( function () {
				if ( d.activeElement !== input ) {
					commit();
					hide();
				}
			}, 120 );
		} );
		list.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault();
		} );
		list.addEventListener( 'click', function ( e ) {
			var li = e.target.closest( 'li[data-i]' );
			if ( li ) {
				pick( items[ +li.getAttribute( 'data-i' ) ] );
				input.focus();
				hide();
			}
		} );
		return {
			input: input,
			select: select,
			set: function ( code ) {
				var a = airport( code );
				select.value = a ? a.code : '';
				input.value = a ? a.city : '';
			},
		};
	}

	/* ---------- Hành khách ---------- */
	function paxBox( form ) {
		var det = form.querySelector( '.mxt-pax' );
		if ( ! det ) {
			return null;
		}
		var inputs = {};
		[].forEach.call( det.querySelectorAll( '[data-mxt-pax]' ), function ( inp ) {
			inputs[ inp.getAttribute( 'data-mxt-pax' ) ] = inp;
		} );
		var cabin = det.querySelector( '[data-mxt-cabin]' );
		var field = fieldOf( det );
		var summary = det.querySelector( 'summary' );

		function val( k ) {
			var n = parseInt( inputs[ k ].value, 10 );
			return isNaN( n ) ? 0 : n;
		}
		function error() {
			var a = val( 'adults' );
			var c = val( 'children' );
			var i = val( 'infants' );
			if ( a < 1 ) {
				return t.errAdults;
			}
			if ( a + c + i > ( parseInt( cfg.maxPax, 10 ) || 9 ) ) {
				return t.errPaxMax;
			}
			if ( i > a ) {
				return t.errInfants;
			}
			return '';
		}
		function update() {
			var a = val( 'adults' );
			var c = val( 'children' );
			var i = val( 'infants' );
			var total = a + c + i;
			var max = parseInt( cfg.maxPax, 10 ) || 9;
			var cab = cabin ? cabin.options[ cabin.selectedIndex ].text : '';
			var parts = [ fill( t.adults, a ) ];
			if ( c ) {
				parts.push( fill( t.children, c ) );
			}
			if ( i ) {
				parts.push( fill( t.infants, i ) );
			}
			var long = parts.join( ', ' ) + ' · ' + cab;
			det.querySelector( '[data-mxt-pax-long]' ).textContent = long;
			det.querySelector( '[data-mxt-pax-short]' ).textContent = fill( t.paxShort, total );
			summary.title = long;
			[].forEach.call( det.querySelectorAll( '.mxt-stepper' ), function ( st ) {
				var inp = st.querySelector( 'input' );
				var k = inp.getAttribute( 'data-mxt-pax' );
				var v = val( k );
				var min = 'adults' === k ? 1 : 0;
				var plus = st.querySelector( '[data-step="1"]' );
				var minus = st.querySelector( '[data-step="-1"]' );
				minus.disabled = v <= min || ( 'adults' === k && v <= i );
				plus.disabled = total >= max || ( 'infants' === k && v >= a );
			} );
			if ( field.classList.contains( 'has-error' ) ) {
				setError( field, summary, error() );
			}
		}
		[].forEach.call( det.querySelectorAll( '.mxt-stepper' ), function ( st ) {
			st.classList.add( 'is-js' );
			[].forEach.call( st.querySelectorAll( 'button' ), function ( b ) {
				b.hidden = false;
				b.addEventListener( 'click', function () {
					var inp = st.querySelector( 'input' );
					var v = parseInt( inp.value, 10 ) || 0;
					inp.value = Math.max( 0, v + +b.getAttribute( 'data-step' ) );
					update();
				} );
			} );
		} );
		Object.keys( inputs ).forEach( function ( k ) {
			inputs[ k ].addEventListener( 'input', update );
		} );
		if ( cabin ) {
			cabin.addEventListener( 'change', update );
		}
		var done = det.querySelector( '.mxt-pax-done' );
		if ( done ) {
			done.hidden = false;
			done.addEventListener( 'click', function () {
				det.open = false;
				summary.focus();
			} );
		}
		det.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && det.open ) {
				e.preventDefault();
				det.open = false;
				summary.focus();
			}
		} );
		d.addEventListener( 'pointerdown', function ( e ) {
			// Danh sách "Hạng ghế" (form-controls.js) nằm trong <body>: bấm vào đó không phải bấm ra ngoài hộp.
			if ( det.open && ! det.contains( e.target ) && ! ( e.target.closest && e.target.closest( '.mxt-fc-pop' ) ) ) {
				det.open = false;
			}
		} );
		// Popover nổi (≥ 1280) vượt đáy một trang ngắn sẽ bị .site { overflow: clip } của theme cắt → nới đáy form cho vừa.
		det.addEventListener( 'toggle', function () {
			var host = det.closest( 'form' );
			var pop = det.querySelector( '.mxt-pax-pop' );
			host.style.marginBottom = '';
			if ( ! det.open || ! pop || 'absolute' !== window.getComputedStyle( pop ).position ) {
				return;
			}
			// Chỉ nới khi popover vượt đáy vùng cắt; nới đủ để đáy form + lề ≥ đáy popover (bỏ qua khoảng trống min-height).
			var clip = host.parentElement;
			while ( clip && clip !== d.body && 'visible' === window.getComputedStyle( clip ).overflowY ) {
				clip = clip.parentElement;
			}
			var bottom = pop.getBoundingClientRect().bottom + 16;
			if ( bottom > ( clip || d.body ).getBoundingClientRect().bottom ) {
				host.style.marginBottom = Math.ceil( bottom - host.getBoundingClientRect().bottom ) + 'px';
			}
		} );
		update();
		return {
			error: error,
			field: field,
			summary: summary,
			details: det,
			values: function () {
				return { adults: val( 'adults' ), children: val( 'children' ), infants: val( 'infants' ), cabin: cabin ? cabin.value : 'eco' };
			},
		};
	}

	/* ---------- Form ---------- */
	function initForm( form ) {
		if ( form.getAttribute( 'data-mxt-ready' ) ) {
			return;
		}
		form.setAttribute( 'data-mxt-ready', '1' );
		var combos = {};
		[].forEach.call( form.querySelectorAll( 'select[data-mxt-airport]' ), function ( s ) {
			combos[ s.getAttribute( 'data-mxt-airport' ) ] = combobox( s );
		} );
		var dep = form.querySelector( '[data-mxt-date="dep"]' );
		var ret = form.querySelector( '[data-mxt-date="ret"]' );
		var pax = paxBox( form );
		var swap = form.querySelector( '.mxt-sf-swap' );
		var addRet = form.querySelector( '.mxt-add-ret' );
		var radios = form.querySelectorAll( 'input[name="trip"]' );

		function oneway() {
			var r = form.querySelector( 'input[name="trip"]:checked' );
			return r && 'oneway' === r.value;
		}
		function syncTrip() {
			form.classList.toggle( 'is-oneway', oneway() );
			if ( oneway() ) {
				setError( fieldOf( ret ), ret, '' );
			}
		}
		[].forEach.call( radios, function ( r ) {
			r.addEventListener( 'change', syncTrip );
		} );
		if ( addRet ) {
			addRet.hidden = false;
			addRet.addEventListener( 'click', function () {
				var r = form.querySelector( 'input[name="trip"][value="return"]' );
				if ( r ) {
					r.checked = true;
				}
				syncTrip();
				ret.focus();
				ret.dispatchEvent( new Event( 'mxt:open-date' ) );
			} );
		}
		if ( swap && combos.from && combos.to ) {
			swap.hidden = false;
			swap.addEventListener( 'click', function () {
				var a = combos.from.select.value;
				combos.from.set( combos.to.select.value );
				combos.to.set( a );
				setError( fieldOf( combos.to.input ), combos.to.input, '' );
				setError( fieldOf( combos.from.input ), combos.from.input, '' );
			} );
		}
		[ dep, ret ].forEach( function ( inp ) {
			inp.addEventListener( 'change', function () {
				setError( fieldOf( inp ), inp, '' );
			} );
		} );
		syncTrip();

		function dateError( inp, required, msgEmpty ) {
			var v = inp.value.trim();
			if ( ! v ) {
				return required ? msgEmpty : '';
			}
			var x = D.parse( v );
			if ( ! x ) {
				return t.errFormat;
			}
			if ( x < D.today ) {
				return t.errPast;
			}
			if ( x > D.max ) {
				return t.errFar;
			}
			return '';
		}

		form.addEventListener( 'submit', function ( e ) {
			var errs = [];
			var from = combos.from ? combos.from.select.value : form.elements.from.value;
			var to = combos.to ? combos.to.select.value : form.elements.to.value;
			var fromCtl = combos.from ? combos.from.input : form.elements.from;
			var toCtl = combos.to ? combos.to.input : form.elements.to;
			var check = function ( ctl, msg ) {
				setError( fieldOf( ctl ), ctl, msg );
				if ( msg ) {
					errs.push( ctl );
				}
			};
			check( fromCtl, from ? '' : t.errFrom );
			check( toCtl, ! to ? t.errTo : ( to === from ? t.errSame : '' ) );
			var depErr = dateError( dep, true, t.errDate );
			check( dep, depErr );
			var retErr = '';
			if ( ! oneway() ) {
				retErr = dateError( ret, true, t.errRet );
				if ( ! retErr && ! depErr && D.parse( ret.value ) < D.parse( dep.value ) ) {
					retErr = t.errRetOrder;
				}
			}
			check( ret, retErr );
			if ( pax ) {
				var pe = pax.error();
				setError( pax.field, pax.summary, pe );
				if ( pe ) {
					pax.details.open = true;
					errs.push( pax.summary );
				}
			}
			e.preventDefault();
			if ( errs.length ) {
				errs[ 0 ].focus();
				return;
			}
			var v = pax ? pax.values() : { adults: 1, children: 0, infants: 0, cabin: 'eco' };
			var params = new URLSearchParams();
			params.set( 'trip', oneway() ? 'oneway' : 'return' );
			params.set( 'from', from );
			params.set( 'to', to );
			params.set( 'date', D.iso( D.parse( dep.value ) ) );
			if ( ! oneway() ) {
				params.set( 'return_date', D.iso( D.parse( ret.value ) ) );
			}
			params.set( 'adults', v.adults );
			params.set( 'children', v.children );
			params.set( 'infants', v.infants );
			params.set( 'cabin', v.cabin );
			var action = form.getAttribute( 'action' );
			window.location.assign( action + ( action.indexOf( '?' ) >= 0 ? '&' : '?' ) + params.toString() );
		} );
	}

	function boot() {
		[].forEach.call( d.querySelectorAll( 'form[data-mxt-search]' ), initForm );
	}
	window.mxtSearchForm = { init: initForm };
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
