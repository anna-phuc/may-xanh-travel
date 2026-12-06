/**
 * Mây Xanh – trang kết quả /tim-chuyen/ (T10). Vanilla, defer, không thư viện.
 * - Gọi REST GET /mxt/v1/search (cả hai chiều trong một lần) và /mxt/v1/fares (dải 7 ngày).
 * - Lọc hãng / khung giờ / giá tối đa và sắp xếp tại chỗ, không tải lại trang; số kết quả trong role="status".
 * - Trạng thái: skeleton + aria-busy, "Không tìm thấy chuyến bay", lỗi REST/mạng có nút "Thử lại", "Hết chỗ" (nút tắt).
 * - Khứ hồi 2 bước: chọn chiều đi → thanh "Chiều đi" + tab "Chọn chiều về" (+ thanh tạm tính dưới 1024 px).
 * - Chọn xong: /hanh-khach/?mxt_sel=<id>.<hạng>[,<id>.<hạng>]&adults=…; giá không đi theo URL, server tính lại.
 */
( function () {
	'use strict';
	var d = document;
	var root = d.querySelector( '[data-mxt-results][data-query]' );
	var R = window.mxtResults;
	if ( ! root || ! R || ! window.fetch ) {
		return;
	}
	// Phần chỉ chạy được với JS (tab chiều, bộ lọc, sắp xếp, danh sách) ẩn sẵn trong HTML cho trình duyệt tắt JS.
	[].forEach.call( root.querySelectorAll( '[data-mxt-js]' ), function ( n ) {
		n.hidden = false;
	} );
	var t = R.i18n;
	var Q = JSON.parse( root.getAttribute( 'data-query' ) );
	var round = !! Q.return_date;
	var paxTotal = Q.adults + Q.children + Q.infants;
	var el = {
		list: root.querySelector( '[data-mxt-list]' ),
		status: root.querySelector( '[data-mxt-status]' ),
		filters: root.querySelector( '[data-mxt-filters]' ),
		fbox: root.querySelector( '[data-mxt-fbox]' ),
		fcount: root.querySelector( '[data-mxt-fcount]' ),
		strip: root.querySelector( '[data-mxt-dstrip]' ),
		picked: root.querySelector( '[data-mxt-picked]' ),
		buybar: root.querySelector( '[data-mxt-buybar]' ),
		tabOut: root.querySelector( '#mxt-tab-out' ),
		tabRet: root.querySelector( '#mxt-tab-ret' ),
	};
	var S = {
		leg: 'out',
		data: null,
		out: null,
		sort: 'price_asc',
		f: { airlines: [], slots: [], max: 0, rangeMax: 0, rangeMin: 0 },
		fares: {},
	};

	/* ---------- Tiện ích ---------- */
	function esc( s ) {
		return String( null == s ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function f( tpl ) {
		var args = [].slice.call( arguments, 1 );
		var i = 0;
		return String( tpl ).replace( /%(\d\$)?[sd]/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}
	function vnd( n ) {
		return String( Math.round( n ) ).replace( /\B(?=(\d{3})+(?!\d))/g, '.' ) + ' ₫';
	}
	function nb( label ) {
		return String( label || '' ).replace( ' ₫', ' ₫' );
	}
	function ic( name ) {
		return '<svg class="mxt-ic" aria-hidden="true" focusable="false"><use href="#mxt-i-' + name + '"></use></svg>';
	}
	function mins( hm ) {
		return parseInt( hm.slice( 0, 2 ), 10 ) * 60 + parseInt( hm.slice( 3, 5 ), 10 );
	}
	function qs( obj ) {
		var p = new URLSearchParams();
		Object.keys( obj ).forEach( function ( k ) {
			if ( '' !== obj[ k ] && null != obj[ k ] ) {
				p.set( k, obj[ k ] );
			}
		} );
		return p.toString();
	}
	function pageUrl( extra ) {
		var base = {
			trip: round ? 'return' : 'oneway',
			from: Q.from,
			to: Q.to,
			date: Q.date,
			return_date: Q.return_date,
			adults: Q.adults,
			children: Q.children,
			infants: Q.infants,
			cabin: Q.cabin,
		};
		Object.keys( extra || {} ).forEach( function ( k ) {
			base[ k ] = extra[ k ];
		} );
		return R.pageUrl + ( R.pageUrl.indexOf( '?' ) >= 0 ? '&' : '?' ) + qs( base );
	}
	function legCards() {
		if ( ! S.data ) {
			return [];
		}
		return ( 'ret' === S.leg ? S.data.return_results : S.data.results ) || [];
	}
	function legRoute() {
		return 'ret' === S.leg ? { from: Q.to, to: Q.from, date: Q.return_date, min: Q.date } : { from: Q.from, to: Q.to, date: Q.date, min: '' };
	}

	/* ---------- Tải dữ liệu ---------- */
	function setBusy( on ) {
		el.list.setAttribute( 'aria-busy', on ? 'true' : 'false' );
	}
	function skeleton() {
		var h = '';
		for ( var i = 0; i < 3; i++ ) {
			h += '<div class="mxt-fc mxt-fc--skeleton" aria-hidden="true"><span class="mxt-skel mxt-skel-a"></span><span class="mxt-skel mxt-skel-b"></span><span class="mxt-skel mxt-skel-c"></span></div>';
		}
		el.list.innerHTML = h;
	}
	function load() {
		setBusy( true );
		skeleton();
		el.status.textContent = t.loading;
		var params = {
			from: Q.from,
			to: Q.to,
			date: Q.date,
			return_date: Q.return_date,
			adults: Q.adults,
			children: Q.children,
			infants: Q.infants,
			cabin: Q.cabin,
			sort: 'price_asc',
		};
		fetch( R.rest + 'search?' + qs( params ), { headers: { Accept: 'application/json' }, credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.json().then(
					function ( body ) {
						return { ok: res.ok, body: body };
					},
					function () {
						return { ok: false, body: {} };
					}
				);
			} )
			.then( function ( r ) {
				if ( ! r.ok ) {
					showError( r.body && r.body.message ? r.body.message : t.errorNet );
					return;
				}
				S.data = r.body;
				restoreOut();
				render( true );
			} )
			.catch( function () {
				showError( t.errorNet );
			} );
	}
	function showError( msg ) {
		setBusy( false );
		el.status.textContent = t.errorTitle;
		el.list.innerHTML = '<div class="mxt-empty mxt-empty--error" role="alert">' + ic( 'alert' ) + '<h2>' + esc( t.errorTitle ) + '</h2><p>' + esc( msg ) + '</p><button type="button" class="mxt-btn mxt-btn-primary" data-retry>' + esc( t.retry ) + '</button></div>';
	}
	function restoreOut() {
		var sel = new URLSearchParams( window.location.search ).get( 'out' ) || root.getAttribute( 'data-out' ) || '';
		var m = /^(\d+)\.(eco|prem|biz)$/.exec( sel );
		S.out = null;
		S.leg = 'out';
		if ( round && m ) {
			( S.data.results || [] ).forEach( function ( c ) {
				if ( c.id === +m[ 1 ] && ! c.cabins[ m[ 2 ] ].sold_out ) {
					S.out = { card: c, cabin: m[ 2 ] };
					S.leg = 'ret';
				}
			} );
		}
	}

	/* ---------- Dải 7 ngày ---------- */
	function loadStrip() {
		var r = legRoute();
		var key = S.leg;
		if ( S.fares[ key ] ) {
			drawStrip( S.fares[ key ] );
			return;
		}
		var params = { from: r.from, to: r.to, date: r.date, min_date: r.min, cabin: Q.cabin, adults: Q.adults, children: Q.children };
		fetch( R.rest + 'fares?' + qs( params ), { headers: { Accept: 'application/json' }, credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.ok ? res.json() : null;
			} )
			.then( function ( body ) {
				if ( body && body.days ) {
					S.fares[ key ] = body.days;
					if ( S.leg === key ) {
						drawStrip( body.days );
					}
				} else {
					el.strip.hidden = true;
				}
			} )
			.catch( function () {
				el.strip.hidden = true;
			} );
	}
	function drawStrip( days ) {
		var r = legRoute();
		var h = '';
		days.forEach( function ( day ) {
			var cur = day.date === r.date;
			var blocked = 'out' === S.leg && round && day.date > Q.return_date;
			// Tên truy cập lấy từ chữ trong thẻ (ngày đầy đủ cho trình đọc màn hình + giá hiển thị), không dùng aria-label
			// để tên luôn chứa chữ nhìn thấy (WCAG 2.5.3).
			var sr = day.available ? f( t.dayPick, day.long ) : f( t.dayNone, day.long );
			var inner = '<span aria-hidden="true">' + esc( day.weekday + ' ' + day.label ) + '</span><span class="mxt-sr-only">' + esc( sr ) + ' </span>' +
				( day.available ? '<strong class="mxt-price">' + esc( nb( day.price_label ) ) + '</strong>' : '<strong class="mxt-price" aria-hidden="true">' + esc( t.noFare ) + '</strong>' );
			if ( cur ) {
				h += '<a href="' + esc( pageUrl( 'ret' === S.leg && S.out ? { out: S.out.card.id + '.' + S.out.cabin } : {} ) ) + '" aria-current="date">' + inner + '</a>';
			} else if ( ! day.available || blocked ) {
				h += '<span class="is-off">' + inner + '</span>';
			} else {
				var extra = 'ret' === S.leg ? { return_date: day.date, out: S.out ? S.out.card.id + '.' + S.out.cabin : '' } : { date: day.date };
				h += '<a href="' + esc( pageUrl( extra ) ) + '">' + inner + '</a>';
			}
		} );
		el.strip.innerHTML = h;
		el.strip.hidden = false;
		var c = el.strip.querySelector( '[aria-current]' );
		if ( c && el.strip.scrollWidth > el.strip.clientWidth ) {
			el.strip.scrollLeft = c.offsetLeft - ( el.strip.clientWidth - c.offsetWidth ) / 2;
		}
	}

	/* ---------- Bộ lọc ---------- */
	function buildFilters() {
		var cards = legCards();
		var air = {};
		var slots = {};
		var min = 0;
		var max = 0;
		cards.forEach( function ( c ) {
			air[ c.airline.code ] = ( air[ c.airline.code ] || 0 ) + 1;
			slots[ c.time_slot ] = ( slots[ c.time_slot ] || 0 ) + 1;
			if ( c.price > 0 ) {
				min = min ? Math.min( min, c.price ) : c.price;
				max = Math.max( max, c.price );
			}
		} );
		var step = 10000;
		min = Math.floor( min / step ) * step;
		max = Math.ceil( max / step ) * step;
		S.f = { airlines: [], slots: [], max: max, rangeMax: max, rangeMin: min };
		if ( ! cards.length ) {
			el.filters.innerHTML = '<p class="mxt-muted">' + esc( t.noneTitle ) + '</p>';
			updateFilterCount();
			return;
		}
		var h = '<div class="mxt-fbox-top"><strong>' + esc( t.filters ) + '</strong><button type="button" class="mxt-link-btn" data-clear>' + esc( t.clearFilters ) + '</button></div>';
		h += '<fieldset><legend>' + esc( t.airlines ) + '</legend>';
		Object.keys( R.airlines ).forEach( function ( code ) {
			if ( air[ code ] ) {
				h += '<label class="mxt-check"><input type="checkbox" value="' + esc( code ) + '" data-f="airline"><span>' + esc( R.airlines[ code ].name ) + ' <span class="mxt-muted">(' + air[ code ] + ')</span></span></label>';
			}
		} );
		h += '</fieldset><fieldset><legend>' + esc( t.slots ) + '</legend>';
		Object.keys( R.slots ).forEach( function ( code ) {
			h += '<label class="mxt-check"><input type="checkbox" value="' + esc( code ) + '" data-f="slot"' + ( slots[ code ] ? '' : ' disabled' ) + '><span>' + esc( R.slots[ code ] ) + ' <span class="mxt-muted">(' + ( slots[ code ] || 0 ) + ')</span></span></label>';
		} );
		h += '</fieldset>';
		if ( max > min ) {
			h += '<fieldset><legend><label for="mxt-maxp">' + esc( t.maxPrice ) + '</label></legend>';
			h += '<input id="mxt-maxp" class="mxt-range" type="range" min="' + min + '" max="' + max + '" step="' + step + '" value="' + max + '" aria-valuetext="' + esc( f( t.dong, vnd( max ).replace( ' ₫', '' ) ) ) + '" data-f="max">';
			h += '<div class="mxt-fbox-top"><span class="mxt-muted mxt-price">' + vnd( min ) + '</span><strong class="mxt-price" data-mxt-maxv>' + vnd( max ) + '</strong></div></fieldset>';
		}
		h += '<button type="button" class="mxt-btn mxt-btn-primary mxt-btn-block mxt-fbox-apply" data-close></button>';
		el.filters.innerHTML = h;
		updateFilterCount();
	}
	function updateFilterCount() {
		var n = ( S.f.airlines.length ? 1 : 0 ) + ( S.f.slots.length ? 1 : 0 ) + ( S.f.max < S.f.rangeMax ? 1 : 0 );
		el.fcount.textContent = n ? f( t.nFilters, n ) : t.noFilter;
		return n;
	}
	function filtered() {
		var list = legCards().filter( function ( c ) {
			if ( S.f.airlines.length && S.f.airlines.indexOf( c.airline.code ) < 0 ) {
				return false;
			}
			if ( S.f.slots.length && S.f.slots.indexOf( c.time_slot ) < 0 ) {
				return false;
			}
			return ! ( S.f.max < S.f.rangeMax && c.price > S.f.max );
		} );
		list.sort( function ( a, b ) {
			var ka = 'time_asc' === S.sort ? [ a.dep_time, a.price, a.id ] : [ a.price, a.dep_time, a.id ];
			var kb = 'time_asc' === S.sort ? [ b.dep_time, b.price, b.id ] : [ b.price, b.dep_time, b.id ];
			for ( var i = 0; i < 3; i++ ) {
				if ( ka[ i ] < kb[ i ] ) {
					return -1;
				}
				if ( ka[ i ] > kb[ i ] ) {
					return 1;
				}
			}
			return 0;
		} );
		return list;
	}

	/* ---------- Thẻ chuyến ---------- */
	function tooClose( c ) {
		if ( 'ret' !== S.leg || ! S.out || Q.return_date !== Q.date ) {
			return false;
		}
		return mins( c.dep_time ) < mins( S.out.card.arr_time ) + ( parseInt( R.minGap, 10 ) || 120 );
	}
	function fareHtml( c, code, best, close ) {
		var cab = c.cabins[ code ];
		var info = R.cabins[ code ];
		var out = cab.sold_out || close;
		var isBest = best && code === Q.cabin && ! out;
		var cls = 'mxt-fare' + ( isBest ? ' is-best' : '' ) + ( out ? ' is-out' : '' );
		var status = close ? t.tooClose : cab.seat_label;
		var sIcon = out ? 'close' : 'low' === cab.seat_status ? 'alert' : 'check';
		var sCls = out ? ' out' : 'low' === cab.seat_status ? ' low' : '';
		var h = '<div class="' + cls + '"' + ( isBest ? ' data-best-label="' + esc( t.best ) + '"' : '' ) + '>';
		h += '<span class="n">' + esc( info.label ) + '</span>';
		h += '<span class="d">' + esc( info.bag ) + '</span><span class="rf">' + esc( info.rules ) + '</span>';
		h += '<span class="p mxt-price">' + esc( nb( cab.adult_price_label ) ) + '<small> ' + esc( t.perAdult ) + '</small></span>';
		if ( paxTotal > 1 ) {
			h += '<span class="tot">' + esc( f( t.totalN, paxTotal, nb( cab.total_label ) ) ) + '</span>';
		}
		h += '<span class="s' + sCls + '">' + ic( sIcon ) + esc( status ) + '</span>';
		if ( out ) {
			h += '<button type="button" class="mxt-btn mxt-btn-sm" disabled aria-disabled="true">' + esc( t.soldOut ) + '</button>';
		} else {
			h += '<button type="button" class="mxt-btn mxt-btn-sm ' + ( isBest ? 'mxt-btn-cta' : 'mxt-btn-outline' ) + '" data-sel="' + c.id + '.' + code + '" aria-label="' + esc( t.choose + ' ' + info.label + ', ' + f( t.flight, c.flight_no ) + ', ' + cab.adult_price_label + ' ' + t.perAdult ) + '">' + esc( t.choose ) + '</button>';
		}
		return h + '</div>';
	}
	function cardHtml( c ) {
		var close = tooClose( c );
		var air = R.airlines[ c.airline.code ] || { name: c.airline.name, logo: c.airline.logo };
		var best = c.best_price && ! close;
		var chosen = c.cabins[ Q.cabin ];
		var allOut = close || [ 'eco', 'prem', 'biz' ].every( function ( k ) {
			return c.cabins[ k ].sold_out;
		} );
		var id = 'mxt-fc-' + S.leg + '-' + c.id;
		var h = '<article class="mxt-fc' + ( allOut ? ' is-sold' : '' ) + '" aria-labelledby="' + id + '-h">';
		h += '<h3 class="mxt-sr-only" id="' + id + '-h">' + esc( f( t.flight, c.flight_no ) + ', ' + air.name + ', ' + c.dep_time + ' – ' + c.arr_time ) + '</h3>';
		h += '<div class="mxt-fc-main"><div class="mxt-fc-air">' + ( air.logo ? '<img src="' + esc( air.logo ) + '" width="44" height="44" alt="' + esc( f( t.logo, air.name ) ) + '">' : '' );
		h += '<div><strong>' + esc( air.name ) + '</strong><small>' + esc( c.flight_no ) + '</small></div>' + ( best ? '<span class="mxt-badge mxt-badge-cta mxt-fc-bestm">' + esc( t.best ) + '</span>' : '' ) + '</div>';
		h += '<div class="mxt-fc-times"><div><span class="mxt-fc-t">' + esc( c.dep_time ) + '</span><span class="mxt-fc-ap">' + esc( c.origin ) + '</span></div>';
		h += '<div class="mxt-fc-line">' + ic( 'plane' ) + '<span class="mxt-nowrap">' + esc( c.duration_label ) + '<span class="stp"> · ' + esc( t.direct ) + '</span></span></div>';
		h += '<div class="ta-r"><span class="mxt-fc-t">' + esc( c.arr_time ) + '</span><span class="mxt-fc-ap">' + esc( c.destination ) + '</span></div></div></div>';
		h += '<div class="mxt-fc-sum"><span class="mxt-fcc-price">' + ( 'eco' === Q.cabin ? '<small>' + esc( t.from ) + '</small>' : '<small>' + esc( R.cabins[ Q.cabin ].label ) + '</small>' );
		h += ( allOut ? esc( close ? t.tooCloseS : t.soldOut ) : esc( nb( chosen.adult_price_label ) ) + '<small>' + esc( t.perAdult ) + '</small>' ) + '</span>';
		h += '<button type="button" class="mxt-fcc-btn" aria-expanded="false" aria-controls="' + id + '-fares">' + esc( t.chooseCabin ) + ic( 'chevron-down' ) + '</button></div>';
		h += '<div class="mxt-fc-fares" id="' + id + '-fares">';
		[ 'eco', 'prem', 'biz' ].forEach( function ( code ) {
			h += fareHtml( c, code, best, close );
		} );
		return h + '</div></article>';
	}

	/* ---------- Vẽ ---------- */
	function renderList() {
		var all = legCards();
		var list = filtered();
		var n = updateFilterCount();
		setBusy( false );
		if ( ! list.length ) {
			el.status.textContent = t.noneTitle;
			el.list.innerHTML = '<div class="mxt-empty">' + ic( 'plane' ) + '<h2>' + esc( t.noneTitle ) + '</h2><p>' + esc( all.length ? t.noneFilter : t.noneDay ) + '</p>' + ( all.length && n ? '<button type="button" class="mxt-btn mxt-btn-primary" data-clear>' + esc( t.clearFilters ) + '</button>' : '' ) + '</div>';
		} else {
			el.status.textContent = list.length === all.length ? f( t.found, list.length ) : f( t.foundOf, list.length, all.length );
			el.list.innerHTML = list.map( cardHtml ).join( '' );
		}
		var apply = el.filters.querySelector( '[data-close]' );
		if ( apply ) {
			apply.textContent = f( t.showN, list.length );
		}
	}
	function renderLeg() {
		if ( round && el.tabOut ) {
			var onRet = 'ret' === S.leg;
			( onRet ? el.tabRet : el.tabOut ).setAttribute( 'aria-current', 'step' );
			( onRet ? el.tabOut : el.tabRet ).removeAttribute( 'aria-current' );
			el.tabRet.disabled = ! S.out;
			el.tabOut.classList.toggle( 'is-done', !! S.out );
			el.tabOut.innerHTML = ic( S.out ? 'check' : 'plane-takeoff' ) + '<span>' + esc( S.out ? t.outDone : f( t.outTab, Q.date.slice( 8, 10 ) + '/' + Q.date.slice( 5, 7 ) ) ) + '</span>';
			if ( S.out ) {
				var c = S.out.card;
				var cab = c.cabins[ S.out.cabin ];
				el.picked.innerHTML = '<span><strong>' + esc( t.pickedOut ) + '</strong> ' + esc( c.dep_time + ' ' + c.origin + ' → ' + c.arr_time + ' ' + c.destination + ' · ' + c.flight_no + ' · ' + R.cabins[ S.out.cabin ].label + ' · ' ) + '<b class="mxt-price">' + esc( nb( cab.total_label ) ) + '</b> (' + esc( f( t.paxN, paxTotal ) ) + ')</span><button type="button" class="mxt-link-btn" data-change-out>' + esc( t.changeOut ) + '</button>';
				el.picked.hidden = false;
				el.buybar.querySelector( '[data-mxt-buybar-label]' ).textContent = f( t.subOut, paxTotal );
				el.buybar.querySelector( '[data-mxt-buybar-total]' ).textContent = nb( cab.total_label );
				el.buybar.hidden = false;
				root.classList.add( 'has-buybar' );
			} else {
				el.picked.hidden = true;
				el.buybar.hidden = true;
				root.classList.remove( 'has-buybar' );
			}
		}
		buildFilters();
		loadStrip();
		renderList();
	}
	function render() {
		renderLeg();
	}

	function go( sel ) {
		el.status.textContent = t.going;
		var p = { mxt_sel: sel, adults: Q.adults, children: Q.children, infants: Q.infants };
		window.location.assign( R.paxUrl + ( R.paxUrl.indexOf( '?' ) >= 0 ? '&' : '?' ) + qs( p ) );
	}
	function setLeg( leg, push ) {
		S.leg = leg;
		if ( push ) {
			var url = pageUrl( S.out ? { out: S.out.card.id + '.' + S.out.cabin } : {} );
			window.history.pushState( { out: S.out ? S.out.card.id + '.' + S.out.cabin : '' }, '', url );
		}
		renderLeg();
		var target = round ? root.querySelector( '.mxt-leg-tabs' ) : el.status;
		if ( target ) {
			target.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
		}
		el.status.setAttribute( 'tabindex', '-1' );
		el.status.focus( { preventScroll: true } );
	}

	/* ---------- Sự kiện ---------- */
	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( 'button' );
		if ( ! b || ! root.contains( b ) ) {
			return;
		}
		if ( b.hasAttribute( 'data-retry' ) ) {
			load();
		} else if ( b.hasAttribute( 'data-clear' ) ) {
			buildFilters();
			renderList();
		} else if ( b.hasAttribute( 'data-close' ) ) {
			el.fbox.open = false;
			el.status.setAttribute( 'tabindex', '-1' );
			el.status.focus();
		} else if ( b.classList.contains( 'mxt-fcc-btn' ) ) {
			var card = b.closest( '.mxt-fc' );
			var open = ! card.classList.contains( 'is-open' );
			card.classList.toggle( 'is-open', open );
			b.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} else if ( b.hasAttribute( 'data-sel' ) && ! b.disabled ) {
			var sel = b.getAttribute( 'data-sel' );
			if ( ! round ) {
				go( sel );
			} else if ( 'out' === S.leg ) {
				var m = /^(\d+)\.(\w+)$/.exec( sel );
				( S.data.results || [] ).forEach( function ( c ) {
					if ( c.id === +m[ 1 ] ) {
						S.out = { card: c, cabin: m[ 2 ] };
					}
				} );
				setLeg( 'ret', true );
			} else {
				go( S.out.card.id + '.' + S.out.cabin + ',' + sel );
			}
		} else if ( b.hasAttribute( 'data-change-out' ) || ( b === el.tabOut && S.out ) ) {
			S.out = null;
			setLeg( 'out', true );
		} else if ( b === el.tabRet && S.out ) {
			setLeg( 'ret', false );
		}
	} );
	root.addEventListener( 'change', function ( e ) {
		var x = e.target;
		if ( x.hasAttribute( 'data-mxt-sort' ) ) {
			S.sort = x.value;
			renderList();
		} else if ( 'airline' === x.getAttribute( 'data-f' ) || 'slot' === x.getAttribute( 'data-f' ) ) {
			var key = 'airline' === x.getAttribute( 'data-f' ) ? 'airlines' : 'slots';
			S.f[ key ] = [].map.call( el.filters.querySelectorAll( '[data-f="' + x.getAttribute( 'data-f' ) + '"]:checked' ), function ( i ) {
				return i.value;
			} );
			renderList();
		}
	} );
	root.addEventListener( 'input', function ( e ) {
		var x = e.target;
		if ( 'max' === x.getAttribute( 'data-f' ) ) {
			S.f.max = +x.value;
			var label = vnd( S.f.max );
			x.setAttribute( 'aria-valuetext', f( t.dong, label.replace( ' ₫', '' ) ) );
			var out = el.filters.querySelector( '[data-mxt-maxv]' );
			if ( out ) {
				out.textContent = label;
			}
			renderList();
		}
	} );
	window.addEventListener( 'popstate', function () {
		if ( S.data ) {
			restoreOut();
			renderLeg();
		}
	} );
	if ( el.fbox && window.matchMedia( '(min-width: 1024px)' ).matches ) {
		el.fbox.open = true;
	}
	load();
} )();
