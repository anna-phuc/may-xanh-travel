/* Mây Xanh Travel – chuyển động nhỏ (T24): hiện dần khi cuộn, nút lên đầu trang, parallax nền. Không thư viện.
   prefers-reduced-motion: reduce → không reveal/parallax, cuộn tức thời. Hero/LCP và form tìm chuyến không có .mxt-reveal. */
( function () {
	'use strict';
	var d = document, w = window;
	var rm = w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var io = ! rm && 'IntersectionObserver' in w;
	var els = [].slice.call( d.querySelectorAll( '.mxt-reveal' ) );

	// Phần tử đã nằm trong màn hình lúc tải: hiện ngay (không nháy ẩn rồi hiện).
	els.forEach( function ( el ) {
		if ( ! io || el.getBoundingClientRect().top < w.innerHeight ) {
			el.classList.add( 'is-in' );
		}
	} );
	d.documentElement.classList.add( 'mxt-js' );
	if ( io ) {
		var ob = new IntersectionObserver( function ( es ) {
			var n = 0;
			es.forEach( function ( e ) {
				if ( e.isIntersecting ) {
					e.target.style.transitionDelay = Math.min( n++, 3 ) * 60 + 'ms';
					e.target.classList.add( 'is-in' );
					ob.unobserve( e.target );
				}
			} );
		}, { rootMargin: '0px 0px -8% 0px' } );
		els.forEach( function ( el ) {
			if ( ! el.classList.contains( 'is-in' ) ) {
				ob.observe( el );
			}
		} );
	}

	// Nút "Lên đầu trang": hiện khi cuộn quá 600 px; bấm → lên đầu, focus về #main.
	var b = d.querySelector( '.mxt-btt' );
	var main = d.getElementById( 'main' );
	if ( b ) {
		var t = function () {
			b.classList.toggle( 'is-visible', w.scrollY > 600 );
		};
		w.addEventListener( 'scroll', t, { passive: true } );
		t();
		b.addEventListener( 'click', function () {
			w.scrollTo( { top: 0, behavior: rm ? 'auto' : 'smooth' } );
			if ( main ) {
				main.focus( { preventScroll: true } );
			}
		} );
	}

	// Parallax lớp ảnh nền (band bản tin, hero Cẩm nang): translate3d theo rAF, biên độ ≤ 14% chiều cao khung.
	var ps = rm ? [] : [].slice.call( d.querySelectorAll( '[data-parallax]' ) );
	var tick = false;
	function move() {
		tick = false;
		ps.forEach( function ( el ) {
			var r = el.parentNode.getBoundingClientRect();
			if ( r.bottom < 0 || r.top > w.innerHeight ) {
				return;
			}
			var y = ( r.top + r.height / 2 - w.innerHeight / 2 ) * -0.12;
			var m = r.height * 0.14;
			el.style.transform = 'translate3d(0,' + Math.max( -m, Math.min( m, y ) ).toFixed( 1 ) + 'px,0)';
		} );
	}
	if ( ps.length ) {
		w.addEventListener( 'scroll', function () {
			if ( ! tick ) {
				tick = true;
				w.requestAnimationFrame( move );
			}
		}, { passive: true } );
		move();
	}
}() );
