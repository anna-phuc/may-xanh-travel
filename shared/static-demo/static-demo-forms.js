/*
 * WP Portfolio – demo forms for the STATIC copy (Vercel) of every site.
 *
 * Only the static copy loads this file: scripts/static-export.sh copies it to /wpp-static-demo/ and adds the
 * <script> tag to every exported page. The WordPress build never prints it, so real forms there are unchanged.
 * Docs: docs/static-demo-forms.md.
 *
 * What it does (no network request at all, nothing stored in the browser):
 * (a) Lead forms (contact, newsletter, quote, reservation…) – the site prints, only while exporting, a
 *     <template data-wpp-demo-success data-wpp-demo-form="<form selector>" data-wpp-demo-config="{json}">
 *     holding the success message rendered by the site's own PHP (same markup as after a real submit), plus
 *     optional <template data-wpp-demo-summary> (error summary) and <template data-wpp-demo-error> (one field
 *     error with {{id}} / {{message}}). On submit: client-side checks with the site's own messages
 *     (config.rules, else the HTML attributes) → field errors in the site's markup, or the success message,
 *     form reset as after the real Post/Redirect/Get.
 * (b) Everything that needs the server (search, add to cart, cart/checkout links, AJAX filters…) – the action
 *     is stopped and a short notice explains that it runs in the full WordPress build. Look and words come
 *     from the site: <script type="application/json" id="wpp-static-demo-site"> (mu-plugin static-export-helper.php).
 */
( function ( w, d ) {
	'use strict';

	if ( ! d.querySelectorAll || ! w.JSON || ! Element.prototype.closest ) {
		return;
	}

	var SITE = readJson( d.getElementById( 'wpp-static-demo-site' ) );
	var STR = SITE.strings || {};
	var entries = [];
	var initial = typeof WeakMap === 'function' ? new WeakMap() : null;
	var reverting = false;
	var toast = null;
	var toastTimer = 0;
	var REF_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	function readJson( node ) {
		if ( ! node ) {
			return {};
		}
		try {
			return JSON.parse( node.textContent || node.getAttribute( 'data-wpp-demo-config' ) || '{}' ) || {};
		} catch ( e ) {
			return {};
		}
	}

	function str( key, fallback ) {
		return 'string' === typeof STR[ key ] && STR[ key ] ? STR[ key ] : fallback;
	}

	function esc( text ) {
		return String( text ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function fill( html, data ) {
		return String( html ).replace( /\{\{(\w+)\}\}/g, function ( all, key ) {
			return Object.prototype.hasOwnProperty.call( data, key ) ? esc( data[ key ] ) : all;
		} );
	}

	function toElement( html ) {
		var t = d.createElement( 'template' );
		t.innerHTML = String( html ).trim();
		return t.content.firstElementChild;
	}

	function safeMatches( node, selector ) {
		try {
			return !! selector && node.matches( selector );
		} catch ( e ) {
			return false;
		}
	}

	function reducedMotion() {
		return !! ( w.matchMedia && w.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	/* ------------------------------------------------------------------ CSS (loaded only when needed) */

	function loadCss() {
		var me = d.querySelector( 'script[src*="static-demo-forms.js"]' );
		if ( ! me || d.getElementById( 'wpp-static-demo-css' ) ) {
			return;
		}
		var link = d.createElement( 'link' );
		link.id = 'wpp-static-demo-css';
		link.rel = 'stylesheet';
		link.href = me.src.replace( /static-demo-forms\.js.*$/, 'static-demo-forms.css' );
		d.head.appendChild( link );
	}

	/* ------------------------------------------------------------------ (a) lead forms: set-up */

	function collect() {
		var parts = {};
		[].forEach.call( d.querySelectorAll( 'template[data-wpp-demo-form]' ), function ( t ) {
			var sel = t.getAttribute( 'data-wpp-demo-form' );
			parts[ sel ] = parts[ sel ] || { sel: sel };
			if ( t.hasAttribute( 'data-wpp-demo-success' ) ) {
				parts[ sel ].success = t.innerHTML;
				parts[ sel ].cfg = readJson( t );
			} else if ( t.hasAttribute( 'data-wpp-demo-summary' ) ) {
				parts[ sel ].summary = t.innerHTML;
			} else if ( t.hasAttribute( 'data-wpp-demo-error' ) ) {
				parts[ sel ].error = t.innerHTML;
			}
		} );
		Object.keys( parts ).forEach( function ( sel ) {
			if ( parts[ sel ].success ) {
				parts[ sel ].cfg = parts[ sel ].cfg || {};
				entries.push( parts[ sel ] );
			}
		} );
	}

	function entryFor( form ) {
		for ( var i = 0; i < entries.length; i++ ) {
			if ( safeMatches( form, entries[ i ].sel ) ) {
				return entries[ i ];
			}
		}
		return null;
	}

	// Values as printed (before any site script changes types, e.g. a date field turned into type=hidden),
	// so the form can be put back exactly as a freshly loaded page after a demo "send".
	function snapshot() {
		if ( ! initial ) {
			return;
		}
		entries.forEach( function ( entry ) {
			[].forEach.call( d.querySelectorAll( entry.sel ), function ( form ) {
				[].forEach.call( form.elements, function ( el ) {
					initial.set( el, { value: el.value, checked: el.checked } );
				} );
			} );
		} );
	}

	/* ------------------------------------------------------------------ (a) validation */

	function todayIso( tz ) {
		var now = new Date();
		if ( tz && w.Intl ) {
			try {
				var p = {};
				new Intl.DateTimeFormat( 'en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' } )
					.formatToParts( now ).forEach( function ( x ) {
						p[ x.type ] = x.value;
					} );
				return p.year + '-' + p.month + '-' + p.day;
			} catch ( e ) {}
		}
		return now.getFullYear() + '-' + pad( now.getMonth() + 1 ) + '-' + pad( now.getDate() );
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function parseIso( v ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( v );
		if ( ! m ) {
			return null;
		}
		var dt = new Date( Date.UTC( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ] ) );
		return dt.getUTCMonth() === +m[ 2 ] - 1 && dt.getUTCDate() === +m[ 3 ] ? dt : null;
	}

	function shiftIso( iso, spec ) {
		var dt = parseIso( iso );
		if ( ! dt ) {
			return iso;
		}
		if ( spec.years ) {
			dt.setUTCFullYear( dt.getUTCFullYear() + spec.years );
		}
		// Months roll over like PHP's "+6 months" (Aug 31 + 6 months = Mar 3 / Mar 2).
		if ( spec.months ) {
			dt.setUTCMonth( dt.getUTCMonth() + spec.months );
		}
		if ( spec.days ) {
			dt.setUTCDate( dt.getUTCDate() + spec.days );
		}
		return dt.toISOString().slice( 0, 10 );
	}

	function chars( v ) {
		return Array.from ? Array.from( v ).length : v.length;
	}

	// One field: the named control(s), its value, the id used by label/error, its wrapper.
	function field( form, cfg, name ) {
		var item = form.elements.namedItem( name );
		if ( ! item ) {
			return null;
		}
		var list = ( item.length !== undefined && ! item.tagName ) ? [].slice.call( item ) : [ item ];
		var ctl = list[ 0 ];
		var opts = ( cfg.fields && cfg.fields[ name ] ) || {};
		var value;
		if ( 'checkbox' === ctl.type || 'radio' === ctl.type ) {
			var on = list.filter( function ( x ) {
				return x.checked;
			} );
			value = on.length ? on[ 0 ].value : '';
		} else {
			value = String( ctl.value || '' );
		}
		// Themed date pickers keep the name on a hidden input "<id>-value" and give the id to the text field.
		var id = opts.id || ( 'hidden' === ctl.type ? ctl.id.replace( /-value$/, '' ) : ctl.id );
		var wrapSel = opts.wrap || cfg.wrap;
		return {
			name: name,
			list: list,
			ctl: ctl,
			value: value,
			id: id,
			errId: ( cfg.errorId || '{id}-err' ).replace( '{id}', id ),
			wrap: ( wrapSel ? ctl.closest( wrapSel ) : null ) || ctl.parentNode,
			wrapClass: undefined !== opts.wrapClass ? opts.wrapClass : cfg.wrapClass,
			place: opts.place || cfg.place || 'append',
			// 'append' only: put a new error line before this child of the wrapper (e.g. the hint), else at the end.
			before: undefined !== opts.before ? opts.before : cfg.errorBefore,
			label: ( cfg.labels && cfg.labels[ name ] ) || '',
			first: 'first' === ( opts.describedBy || cfg.describedBy ),
			// Radio groups: the site links the error to the <fieldset> (wrapper), not to each radio.
			onWrap: 'wrap' === opts.describeOn,
		};
	}

	// rules: { name: [ [ 'required', msg ], [ 'length', min, max, msg ], … ] } – first failing rule wins.
	function check( f, rules, cfg, form ) {
		var v = 'checkbox' === f.ctl.type || 'radio' === f.ctl.type ? f.value : f.value.trim();
		var today = todayIso( cfg.tz );
		for ( var i = 0; i < rules.length; i++ ) {
			var r = rules[ i ];
			var msg = r[ r.length - 1 ];
			switch ( r[ 0 ] ) {
				case 'optional':
					if ( '' === v ) {
						return '';
					}
					break;
				case 'required':
				case 'checked':
					if ( '' === v ) {
						return msg;
					}
					break;
				case 'length':
					if ( chars( v ) < r[ 1 ] || chars( v ) > r[ 2 ] ) {
						return msg;
					}
					break;
				case 'email':
					if ( ! /^[A-Za-z0-9.!#$%&'*+\/=?^_`{|}~-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/.test( v ) || /\.\.|^\.|\.@/.test( v ) ) {
						return msg;
					}
					break;
				case 'pattern':
					if ( ! new RegExp( r[ 1 ] ).test( v ) ) {
						return msg;
					}
					break;
				case 'int':
					if ( ! /^\d+$/.test( v ) || +v < r[ 1 ] || +v > r[ 2 ] ) {
						return msg;
					}
					break;
				case 'date':
					if ( ! parseIso( v ) ) {
						return msg;
					}
					break;
				case 'minDate':
					if ( v < shiftIso( today, r[ 1 ] ) ) {
						return msg;
					}
					break;
				case 'maxDate':
					if ( v > shiftIso( today, r[ 1 ] ) ) {
						return msg;
					}
					break;
				case 'weekdayNot':
					var dt = parseIso( v );
					var day = dt ? String( dt.getUTCDay() ) : '';
					if ( dt && -1 !== r[ 1 ].map( String ).indexOf( day ) ) {
						return 'object' === typeof msg ? msg[ day ] || '' : msg;
					}
					break;
				case 'timeAfterNow':
					// [ 'timeAfterNow', dateFieldName, msg ]: a time slot earlier than now is refused for today.
					var other = field( form, cfg, r[ 1 ] );
					if ( other && other.value === today && v && v <= nowTime( cfg.tz ) ) {
						return msg;
					}
					break;
			}
		}
		return '';
	}

	function nowTime( tz ) {
		try {
			var p = {};
			new Intl.DateTimeFormat( 'en-GB', { timeZone: tz || undefined, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } )
				.formatToParts( new Date() ).forEach( function ( x ) {
					p[ x.type ] = x.value;
				} );
			return p.hour + ':' + p.minute;
		} catch ( e ) {
			var n = new Date();
			return pad( n.getHours() ) + ':' + pad( n.getMinutes() );
		}
	}

	// Rules from the HTML attributes when the site gives none (required, type=email, min/maxlength, pattern, min/max).
	function attrRules( form ) {
		var rules = {};
		[].forEach.call( form.elements, function ( el ) {
			if ( ! el.name || el.disabled || /^(hidden|submit|button|reset|image)$/.test( el.type ) || el.closest( '[aria-hidden="true"]' ) ) {
				return;
			}
			var list = [];
			if ( el.required ) {
				list.push( [ 'checkbox' === el.type ? 'checked' : 'required', str( 'checkbox' === el.type ? 'consent' : 'required', 'Please fill in this field.' ) ] );
			} else {
				list.push( [ 'optional' ] );
			}
			if ( 'email' === el.type ) {
				list.push( [ 'email', str( 'email', 'Please enter a valid email address.' ) ] );
			}
			if ( el.minLength > 0 || el.maxLength > 0 ) {
				list.push( [ 'length', Math.max( 0, el.minLength ), el.maxLength > 0 ? el.maxLength : 1e9, str( 'length', 'Please check the length of this field.' ) ] );
			}
			if ( el.pattern ) {
				list.push( [ 'pattern', '^(?:' + el.pattern + ')$', str( 'pattern', 'Please match the requested format.' ) ] );
			}
			if ( 'number' === el.type && ( el.min || el.max ) ) {
				list.push( [ 'int', el.min ? +el.min : 0, el.max ? +el.max : 1e9, str( 'range', 'Please enter a number in the allowed range.' ) ] );
			}
			if ( ! rules[ el.name ] ) {
				rules[ el.name ] = list;
			}
		} );
		return rules;
	}

	/* ------------------------------------------------------------------ (a) errors in the site's markup */

	function described( ctl, id, add, first ) {
		var ids = ( ctl.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );
		var has = ids.indexOf( id );
		if ( add && -1 === has ) {
			ctl.setAttribute( 'data-wpp-demo-desc', id );
			if ( first ) {
				ids.unshift( id );
			} else {
				ids.push( id );
			}
		} else if ( ! add && -1 !== has && ctl.getAttribute( 'data-wpp-demo-desc' ) === id ) {
			ids.splice( has, 1 );
			ctl.removeAttribute( 'data-wpp-demo-desc' );
		}
		if ( ids.length ) {
			ctl.setAttribute( 'aria-describedby', ids.join( ' ' ) );
		} else {
			ctl.removeAttribute( 'aria-describedby' );
		}
	}

	function clearField( f ) {
		if ( f.wrap && f.wrapClass ) {
			f.wrap.classList.remove( f.wrapClass );
		}
		var err = d.getElementById( f.errId );
		if ( err ) {
			if ( err.hasAttribute( 'data-wpp-demo-made' ) ) {
				err.parentNode.removeChild( err );
			} else {
				err.hidden = true;
				( err.querySelector( 'span' ) || err ).textContent = '';
			}
		}
		( f.onWrap ? [ f.wrap ] : f.list ).forEach( function ( c ) {
			c.removeAttribute( 'aria-invalid' );
			described( c, f.errId, false );
		} );
	}

	function markField( f, msg, entry ) {
		if ( f.wrap && f.wrapClass ) {
			f.wrap.classList.add( f.wrapClass );
		}
		var err = d.getElementById( f.errId );
		if ( err ) {
			( err.querySelector( 'span' ) || err ).textContent = msg;
			err.hidden = false;
		} else if ( entry.error ) {
			err = toElement( fill( entry.error, { id: f.errId, message: msg } ) );
			err.setAttribute( 'data-wpp-demo-made', '' );
			if ( 'after' === f.place && f.wrap ) {
				f.wrap.parentNode.insertBefore( err, f.wrap.nextSibling );
			} else if ( f.wrap ) {
				var next = f.before ? f.wrap.querySelector( f.before ) : null;
				if ( next && next.parentNode === f.wrap ) {
					f.wrap.insertBefore( err, next );
				} else {
					f.wrap.appendChild( err );
				}
			}
		}
		( f.onWrap ? [ f.wrap ] : f.list ).forEach( function ( c ) {
			if ( ! f.onWrap ) {
				c.setAttribute( 'aria-invalid', 'true' );
			}
			if ( err ) {
				described( c, f.errId, true, f.first );
			}
		} );
	}

	/* ------------------------------------------------------------------ (a) status box: success / summary */

	function statusOf( entry, form ) {
		return form._wppDemoStatus && d.body.contains( form._wppDemoStatus ) ? form._wppDemoStatus : null;
	}

	// Show markup in the form's status box: the box already in the page (same id) keeps its element (live region)
	// and takes the new attributes + content; a box the site prints only after a submit is inserted.
	function showStatus( entry, form, html ) {
		var cfg = entry.cfg;
		var next = toElement( html );
		var old = statusOf( entry, form );
		if ( ! next ) {
			return null;
		}
		var same = next.id ? d.getElementById( next.id ) : null;
		if ( same && ! same.hasAttribute( 'data-wpp-demo-made' ) ) {
			if ( old && old !== same ) {
				old.parentNode.removeChild( old );
			}
			[].slice.call( same.attributes ).forEach( function ( a ) {
				if ( 'id' !== a.name && ! next.hasAttribute( a.name ) ) {
					same.removeAttribute( a.name );
				}
			} );
			[].slice.call( next.attributes ).forEach( function ( a ) {
				same.setAttribute( a.name, a.value );
			} );
			same.innerHTML = next.innerHTML;
			form._wppDemoStatus = same;
			return same;
		}
		next.setAttribute( 'data-wpp-demo-made', '' );
		if ( old ) {
			old.parentNode.replaceChild( next, old );
		} else if ( cfg.statusTarget && d.querySelector( cfg.statusTarget ) ) {
			var target = d.querySelector( cfg.statusTarget );
			target.textContent = '';
			target.appendChild( next );
		} else if ( 'after' === cfg.statusPlace ) {
			form.parentNode.insertBefore( next, form.nextSibling );
		} else {
			var before = cfg.statusBefore ? form.closest( cfg.statusBefore ) || form : form;
			before.parentNode.insertBefore( next, before );
		}
		form._wppDemoStatus = next;
		return next;
	}

	function clearStatus( entry, form ) {
		var box = statusOf( entry, form );
		if ( ! box ) {
			return;
		}
		if ( box.hasAttribute( 'data-wpp-demo-made' ) ) {
			box.parentNode.removeChild( box );
		} else if ( entry.cfg.idle ) {
			showStatus( entry, form, entry.cfg.idle );
		}
		form._wppDemoStatus = null;
	}

	// cfg.heads: { "<number of errors>": headline } – plural forms rendered by the site (e.g. _n( 'Please fix %d
	// field:', … )), written into cfg.headIn (default <b>). cfg.labels: field name => label, shown as "Label: message".
	function fillSummary( box, errors, cfg ) {
		var heads = cfg.heads || {};
		var head = heads[ String( errors.length ) ] ? box.querySelector( cfg.headIn || 'b' ) : null;
		if ( head ) {
			head.textContent = heads[ String( errors.length ) ];
		}
		var proto = box.querySelector( 'li' );
		if ( ! proto ) {
			return;
		}
		var list = proto.parentNode;
		errors.forEach( function ( e ) {
			var li = proto.cloneNode( true );
			var a = li.querySelector( 'a' );
			( a || li ).textContent = ( e.f.label ? e.f.label + ': ' : '' ) + e.msg;
			if ( a ) {
				a.setAttribute( 'href', '#' + e.f.id );
			}
			list.insertBefore( li, proto );
		} );
		list.removeChild( proto );
	}

	function makeRef( pattern ) {
		var year = String( new Date().getFullYear() );
		return pattern.replace( /\{Y\}/g, year ).replace( /\{9\}/g, function () {
			return String( Math.floor( Math.random() * 10 ) );
		} ).replace( /\{A\}/g, function () {
			return REF_CHARS.charAt( Math.floor( Math.random() * REF_CHARS.length ) );
		} );
	}

	function addNote( box, cfg ) {
		var text = false === cfg.note ? '' : cfg.note || str( 'note', '' );
		if ( ! text || ! box ) {
			return;
		}
		var host = ( cfg.noteIn && box.querySelector( cfg.noteIn ) ) || [].slice.call( box.querySelectorAll( 'p, span' ) ).pop() || box;
		var note = d.createElement( 'span' );
		note.className = 'wpp-demo-note';
		note.textContent = ' ' + text;
		host.appendChild( note );
	}

	function resetForm( form ) {
		var before = [].map.call( form.elements, function ( el ) {
			return { el: el, value: el.value, checked: el.checked };
		} );
		form.reset();
		before.forEach( function ( b ) {
			var el = b.el;
			var first = initial && initial.get( el );
			// Hidden inputs keep a value set by script through reset(): put back the printed value.
			if ( first && 'hidden' === el.type && el.value !== first.value ) {
				el.value = first.value;
			}
			if ( el.value !== b.value || el.checked !== b.checked ) {
				el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		} );
	}

	function scrollToAnchor( cfg, box ) {
		var anchor = ( cfg.anchor && d.getElementById( cfg.anchor ) ) || box;
		if ( anchor && anchor.scrollIntoView ) {
			var r = anchor.getBoundingClientRect();
			if ( r.top < 0 || r.top > ( w.innerHeight || 0 ) * 0.6 ) {
				anchor.scrollIntoView( { block: 'start', behavior: reducedMotion() ? 'auto' : 'smooth' } );
			}
		}
	}

	function runLead( form, entry ) {
		var cfg = entry.cfg;
		var rules = cfg.rules || attrRules( form );
		var errors = [];
		var fields = [];

		Object.keys( rules ).forEach( function ( name ) {
			var f = field( form, cfg, name );
			if ( ! f ) {
				return;
			}
			fields.push( f );
			clearField( f );
			var msg = check( f, rules[ name ], cfg, form );
			if ( msg ) {
				errors.push( { f: f, msg: msg } );
			}
		} );

		if ( errors.length ) {
			errors.forEach( function ( e ) {
				markField( e.f, e.msg, entry );
			} );
			var box = null;
			if ( entry.summary && false !== cfg.summary ) {
				box = showStatus( entry, form, entry.summary );
				if ( box ) {
					fillSummary( box, errors, cfg );
				}
			} else {
				clearStatus( entry, form );
			}
			if ( 'summary' === cfg.focus && box ) {
				if ( ! box.hasAttribute( 'tabindex' ) ) {
					box.setAttribute( 'tabindex', '-1' );
				}
				box.focus();
			} else {
				var first = d.getElementById( errors[ 0 ].f.id ) || errors[ 0 ].f.ctl;
				if ( first && first.focus ) {
					first.focus();
				}
			}
			return;
		}

		// Placeholders of the success text: {{ref}} (demo reference) and values shown on the page, e.g. the
		// live estimate the visitor saw ( vars: { estimate: { sel: '[data-est-amt]', strip: '^\\$' } } ).
		var data = {};
		if ( cfg.ref ) {
			data.ref = makeRef( cfg.ref );
		}
		Object.keys( cfg.vars || {} ).forEach( function ( key ) {
			var v = cfg.vars[ key ];
			var node = d.querySelector( v.sel );
			data[ key ] = node ? node.textContent.trim().replace( new RegExp( v.strip || '^$' ), '' ) : '';
		} );
		var html = fill( entry.success, data );
		var ok = showStatus( entry, form, html );
		addNote( ok, cfg );
		if ( false !== cfg.reset ) {
			resetForm( form );
		}
		scrollToAnchor( cfg, ok );
		if ( ok && ( 'status' === cfg.successFocus || ok.hasAttribute( 'tabindex' ) ) ) {
			if ( ! ok.hasAttribute( 'tabindex' ) ) {
				ok.setAttribute( 'tabindex', '-1' );
			}
			ok.focus( { preventScroll: true } );
		}
	}

	/* ------------------------------------------------------------------ (b) notice for server-only features */

	function closeToast() {
		if ( toast ) {
			w.clearTimeout( toastTimer );
			toast.classList.remove( 'is-in' );
			toast.hidden = true;
			toast.firstElementChild.textContent = '';
		}
	}

	function armTimer() {
		w.clearTimeout( toastTimer );
		toastTimer = w.setTimeout( function () {
			if ( toast && ! toast.matches( ':hover' ) && ! toast.contains( d.activeElement ) ) {
				closeToast();
			} else {
				armTimer();
			}
		}, 9000 );
	}

	function notice( kind ) {
		loadCss();
		if ( ! toast ) {
			toast = d.createElement( 'div' );
			toast.className = 'wpp-demo-toast';
			toast.hidden = true;
			var region = d.createElement( 'div' );
			region.className = 'wpp-demo-toast__live';
			region.setAttribute( 'role', 'status' );
			region.setAttribute( 'aria-live', 'polite' );
			toast.appendChild( region );
			// Inside <main> when there is one (every bit of content stays in a landmark).
			( d.querySelector( 'main' ) || d.body ).appendChild( toast );
			toast.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.wpp-demo-toast__close' ) ) {
					closeToast();
				}
			} );
		}
		var msg = str( kind, str( 'generic', 'This feature runs only in the full WordPress build of the site.' ) );
		var tpl = SITE.noticeTpl || '<div class="wpp-demo-toast__box"><p>{{message}}</p></div>';
		var box = toElement( fill( tpl, { message: msg } ) ) || toElement( '<div class="wpp-demo-toast__box"></div>' );
		var live = toast.firstElementChild;
		if ( ! box.textContent.trim() ) {
			box.textContent = msg;
		}
		box.classList.add( 'wpp-demo-toast__item' );
		box.removeAttribute( 'role' );
		var close = d.createElement( 'button' );
		close.type = 'button';
		close.className = 'wpp-demo-toast__close';
		close.setAttribute( 'aria-label', str( 'close', 'Close' ) );
		close.innerHTML = '<span aria-hidden="true">&times;</span>';
		box.appendChild( close );
		toast.hidden = false;
		live.textContent = '';
		// Next frame: the live region is in the page before its text changes, so it is announced.
		w.requestAnimationFrame( function () {
			live.appendChild( box );
			toast.classList.add( 'is-in' );
		} );
		armTimer();
	}

	function blockFor( form ) {
		var list = SITE.block || [];
		for ( var i = 0; i < list.length; i++ ) {
			if ( safeMatches( form, list[ i ].sel ) ) {
				return list[ i ].kind || 'generic';
			}
		}
		if ( form.querySelector( '[name="s"]' ) ) {
			return 'search';
		}
		if ( form.classList.contains( 'cart' ) || form.querySelector( '[name="add-to-cart"]' ) ) {
			return 'cart';
		}
		return 'generic';
	}

	function allowed( form ) {
		return ( SITE.allow || [] ).some( function ( sel ) {
			return safeMatches( form, sel );
		} );
	}

	/* ------------------------------------------------------------------ events */

	// Capture phase on document: runs before the site's own handlers and the form's default action (POST to
	// admin-post.php / the page itself, which the static host answers with 403/405).
	d.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form || 'FORM' !== form.nodeName || allowed( form ) ) {
			return;
		}
		var entry = entryFor( form );
		e.preventDefault();
		e.stopImmediatePropagation();
		if ( entry ) {
			runLead( form, entry );
		} else {
			notice( blockFor( form ) );
		}
	}, true );

	// Server-only links and buttons: AJAX add to cart, cart/checkout/account pages (not exported).
	d.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ) {
			return;
		}
		var t = e.target.closest ? e.target.closest( 'a, button' ) : null;
		if ( ! t ) {
			return;
		}
		var kind = '';
		if ( t.matches( '.ajax_add_to_cart, a[href*="add-to-cart="]' ) ) {
			kind = 'cart';
		} else if ( 'A' === t.nodeName && SITE.links ) {
			var href = t.getAttribute( 'href' ) || '';
			SITE.links.some( function ( l ) {
				if ( new RegExp( l.re ).test( href ) ) {
					kind = l.kind || 'generic';
					return true;
				}
				return false;
			} );
		}
		if ( kind ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			notice( kind );
		}
	}, true );

	// Live (AJAX) filters that react to `change`: put the control back and explain.
	d.addEventListener( 'change', function ( e ) {
		var el = e.target;
		if ( reverting || ! el || ! el.form || ! SITE.live ) {
			return;
		}
		var hit = SITE.live.filter( function ( l ) {
			return safeMatches( el.form, l.sel );
		} )[ 0 ];
		if ( ! hit ) {
			return;
		}
		e.stopImmediatePropagation();
		reverting = true;
		if ( 'checkbox' === el.type || 'radio' === el.type ) {
			el.checked = el.defaultChecked;
		} else if ( 'SELECT' === el.nodeName ) {
			[].forEach.call( el.options, function ( o ) {
				o.selected = o.defaultSelected;
			} );
		} else {
			el.value = el.defaultValue;
		}
		// Not bubbling: themed controls listening on the element resync, page-level AJAX handlers do not run.
		el.dispatchEvent( new Event( 'change' ) );
		reverting = false;
		notice( hit.kind || 'filter' );
	}, true );

	d.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && toast && ! toast.hidden ) {
			closeToast();
		}
	} );

	function boot() {
		collect();
		snapshot();
		if ( entries.length ) {
			loadCss();
		}
	}

	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}( window, document ) );
