/* Mây Xanh – dropdown theo giao diện site (WAI-ARIA APG "Select-Only Combobox") cho <select> ở form front end.
   Port từ bản mẫu An Khang Dental (docs/form-controls-ux.md), CHỈ phần select: ô ngày của MXT dùng
   assets/js/datepicker.js (một date picker duy nhất cho cả site – lịch tìm chuyến + lịch ngày sinh).
   - chỉ chạy khi có chuột/trackpad (hover + pointer fine); điện thoại/tablet giữ <select> native (forms.css
     đặt `color-scheme: only light` + `accent-color` nên không bao giờ nền đen);
   - không JS → <select> native như cũ;
   - <select> thật vẫn trong DOM (gửi đi, phát `change`/`input`, label[for] vẫn trỏ vào nó);
   - danh sách đặt trong `popupHost` (MXT: <main>, để nằm trong landmark; mặc định <body>), mở DƯỚI ô, rộng tối thiểu
     bằng ô, lật lên khi thiếu chỗ; place() tính tọa độ theo offsetParent của danh sách.
   Bỏ qua một select: data-mxt-fc="off". Select sân bay của form tìm chuyến có combobox gõ-tìm riêng (search-form.js).
   API: window.mxtFormControls.enhance(root) · .select(selectEl) (một select ngoài <form>, vd. tháng/năm trong lịch
   ngày sinh) · .prune() (dọn danh sách của select đã bị gỡ khỏi DOM). */
( function ( w, d ) {
	'use strict';

	var NS = 'mxt';
	var C = NS + '-fc';                      // class và tiền tố id: mxt-fc-…
	var ATTR = 'data-' + NS + '-fc';         // data-mxt-fc="off" bỏ qua; "on" = đã nâng cấp
	var CFG = w[ NS + 'FormControls' ] || {}; // PHP in trước file này (chuỗi tiếng Việt)
	// Select đã được thư viện khác thay (Select2 / selectWoo của WooCommerce) thì để nguyên.
	var SEL_SELECT = 'form select:not([multiple]):not(.select2-hidden-accessible):not([' + ATTR + '])';
	var uid = 0;
	var current = null;   // danh sách đang mở (chỉ một)
	var instances = [];

	function finePointer() {
		return !! ( w.matchMedia && w.matchMedia( '(hover: hover) and (pointer: fine)' ).matches );
	}

	function el( tag, cls, attrs ) {
		var node = d.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		return node;
	}

	function nextId( base ) {
		uid += 1;
		return ( base || C ) + '-' + uid;
	}

	function fire( node, type ) {
		node.dispatchEvent( new Event( type, { bubbles: true } ) );
	}

	function signal( node, type ) {
		node.dispatchEvent( new CustomEvent( C + ':' + type, { bubbles: true } ) );
	}

	function labelFor( id ) {
		var labels = d.getElementsByTagName( 'label' );
		for ( var i = 0; i < labels.length; i++ ) {
			if ( labels[ i ].htmlFor === id ) {
				if ( ! labels[ i ].id ) {
					labels[ i ].id = id + '-label';
				}
				return labels[ i ];
			}
		}
		return null;
	}

	// Trạng thái ARIA do form đặt trên select thật được chép sang ô hiển thị.
	function mirrorAria( from, to ) {
		[ 'aria-invalid', 'aria-describedby' ].forEach( function ( a ) {
			if ( from.hasAttribute( a ) ) {
				to.setAttribute( a, from.getAttribute( a ) );
			} else {
				to.removeAttribute( a );
			}
		} );
		if ( from.required ) {
			to.setAttribute( 'aria-required', 'true' );
		} else {
			to.removeAttribute( 'aria-required' );
		}
	}

	/*
	 * Đặt danh sách: dưới ô, cùng mép trái; lên trên khi dưới không đủ chỗ và trên rộng hơn.
	 * Tọa độ tuyệt đối trong <body> (tọa độ trang).
	 */
	function place( pop, anchor, matchWidth ) {
		var r = anchor.getBoundingClientRect();
		var vw = d.documentElement.clientWidth;
		var vh = w.innerHeight;
		var gap = 6;
		var edge = 8;
		// Tọa độ theo khối chứa của popup: trang (<body> static) hoặc phần tử có position mà popup nằm trong.
		var parent = pop.offsetParent || d.body;
		var origin = { left: -w.scrollX, top: -w.scrollY };

		if ( parent !== d.body || 'static' !== w.getComputedStyle( parent ).position ) {
			var br = parent.getBoundingClientRect();
			origin = {
				left: br.left + parent.clientLeft - ( parent === d.body ? 0 : parent.scrollLeft ),
				top: br.top + parent.clientTop - ( parent === d.body ? 0 : parent.scrollTop ),
			};
		}

		pop.style.maxHeight = '';
		if ( matchWidth ) {
			// Ít nhất bằng ô; ô hẹp (Hạng ghế 190 px) thì danh sách nở theo chữ dài nhất (CSS giới hạn max-width).
			pop.style.minWidth = r.width + 'px';
		}
		var h = pop.offsetHeight;
		var pw = pop.offsetWidth;
		var below = vh - r.bottom - gap - edge;
		var above = r.top - gap - edge;
		var up = h > below && above > below;
		var room = up ? above : below;

		if ( h > room ) {
			pop.style.maxHeight = Math.max( 120, room ) + 'px';
			h = pop.offsetHeight;
		}

		var left = Math.min( r.left, vw - edge - pw );
		pop.style.left = Math.max( edge, left ) - origin.left + 'px';
		pop.style.top = ( up ? r.top - gap - h : r.bottom + gap ) - origin.top + 'px';
		pop.classList.toggle( 'is-above', up );
	}

	// Nơi đặt popup. Mặc định <body>. `popupHost` trong cấu hình (selector, MXT: 'main') giữ popup trong landmark của
	// ô → axe "region" sạch; chỉ dùng khi phần tử đó không cắt (không overflow:hidden/transform). MXT: <main
	// id="inner-wrap"> static, không cắt; .site { overflow: clip } bên ngoài cũng static nên không cắt popup.
	function popupHost( field ) {
		var host = 'string' === typeof CFG.popupHost && CFG.popupHost && field.closest ? field.closest( CFG.popupHost ) : null;
		return host || d.body;
	}

	var selectProto = w.HTMLSelectElement && w.HTMLSelectElement.prototype;
	var valueDesc = selectProto && Object.getOwnPropertyDescriptor( selectProto, 'value' );
	var indexDesc = selectProto && Object.getOwnPropertyDescriptor( selectProto, 'selectedIndex' );

	function Combo( sel ) {
		var self = this;
		var id = sel.id || ( sel.id = nextId() );
		var label = labelFor( id );
		var aria = sel.getAttribute( 'aria-label' );

		this.kind = 'select';
		this.sel = sel;
		this.isOpen = false;
		this.active = -1;
		this.typed = '';
		this.typedAt = 0;

		this.wrap = el( 'div', C + '-select' );
		sel.parentNode.insertBefore( this.wrap, sel );
		this.wrap.appendChild( sel );

		this.listId = id + '-' + C + '-list';
		// Cùng class với select (mxt-input…) → giống các ô khác, kể cả trạng thái lỗi.
		this.btn = el( 'div', sel.className + ' ' + C + '-select__button', {
			id: id + '-' + C,
			role: 'combobox',
			tabindex: '0',
			'aria-haspopup': 'listbox',
			'aria-expanded': 'false',
			'aria-controls': this.listId,
		} );
		this.value = el( 'span', C + '-select__value' );
		this.btn.appendChild( this.value );
		this.wrap.insertBefore( this.btn, sel );

		this.pop = el( 'div', C + '-pop ' + C + '-listbox', {
			id: this.listId,
			role: 'listbox',
			tabindex: '-1',
		} );
		if ( label ) {
			this.btn.setAttribute( 'aria-labelledby', label.id );
			this.pop.setAttribute( 'aria-labelledby', label.id );
		} else if ( aria ) {
			this.btn.setAttribute( 'aria-label', aria );
			this.pop.setAttribute( 'aria-label', aria );
		}
		this.pop.hidden = true;
		popupHost( sel ).appendChild( this.pop );

		// Select thật: ra khỏi thứ tự Tab, ẩn với công nghệ hỗ trợ, vẫn được gửi.
		sel.classList.add( C + '-native' );
		sel.setAttribute( 'tabindex', '-1' );
		sel.setAttribute( 'aria-hidden', 'true' );
		sel.setAttribute( ATTR, 'on' );

		this.build();
		this.syncAttrs();
		this.sync();

		// Script khác gán select.value / selectedIndex → ô hiển thị tự cập nhật.
		if ( valueDesc && indexDesc ) {
			[ [ 'value', valueDesc ], [ 'selectedIndex', indexDesc ] ].forEach( function ( pair ) {
				Object.defineProperty( sel, pair[ 0 ], {
					configurable: true,
					get: function () {
						return pair[ 1 ].get.call( this );
					},
					set: function ( v ) {
						pair[ 1 ].set.call( this, v );
						self.sync();
					},
				} );
			} );
		}
		sel.addEventListener( 'change', function () {
			self.sync();
		} );
		// label[for] và link #id của hộp tóm tắt lỗi rơi vào select thật → chuyển focus sang ô hiển thị.
		sel.addEventListener( 'focus', function () {
			self.btn.focus();
		} );
		if ( sel.form ) {
			sel.form.addEventListener( 'reset', function () {
				w.setTimeout( function () {
					self.sync();
				}, 0 );
			} );
		}
		if ( w.MutationObserver ) {
			new MutationObserver( function ( list ) {
				var rebuild = list.some( function ( m ) {
					return 'childList' === m.type || 'OPTION' === m.target.nodeName || 'OPTGROUP' === m.target.nodeName;
				} );
				if ( rebuild ) {
					self.build();
				}
				self.syncAttrs();
				self.sync();
			} ).observe( sel, {
				attributes: true,
				attributeFilter: [ 'aria-invalid', 'aria-describedby', 'disabled', 'required', 'label', 'hidden', 'class' ],
				childList: true,
				subtree: true,
				characterData: true,
			} );
		}

		this.btn.addEventListener( 'click', function () {
			if ( self.disabled() ) {
				return;
			}
			if ( self.isOpen ) {
				self.close();
			} else {
				self.open( sel.selectedIndex );
			}
		} );
		this.btn.addEventListener( 'keydown', function ( e ) {
			self.onKey( e );
		} );
		this.btn.addEventListener( 'blur', function ( e ) {
			if ( self.isOpen && ! self.pop.contains( e.relatedTarget ) ) {
				self.close();
			}
		} );
		// Giữ focus trên combobox khi thao tác chuột trong danh sách.
		this.pop.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault();
		} );
		this.pop.addEventListener( 'click', function ( e ) {
			var opt = e.target.closest( '[role="option"]' );
			if ( ! opt || 'true' === opt.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			self.choose( +opt.getAttribute( 'data-index' ) );
			self.close();
			self.btn.focus();
		} );
		this.pop.addEventListener( 'mousemove', function ( e ) {
			var opt = e.target.closest( '[role="option"]' );
			self.pop.setAttribute( 'data-input', 'pointer' );
			if ( opt && 'true' !== opt.getAttribute( 'aria-disabled' ) ) {
				self.setActive( +opt.getAttribute( 'data-index' ), false );
			}
		} );
	}

	Combo.prototype.disabled = function () {
		return this.sel.disabled;
	};

	// Placeholder = option đầu có value rỗng. Select bắt buộc không liệt kê nó (không chọn được);
	// select không bắt buộc có liệt kê để xóa lựa chọn như select native.
	Combo.prototype.isPlaceholder = function ( opt ) {
		return !! opt && 0 === opt.index && '' === opt.value;
	};

	Combo.prototype.listed = function ( opt ) {
		return ! opt.hidden && ! ( this.isPlaceholder( opt ) && this.sel.required );
	};

	Combo.prototype.build = function () {
		var self = this;
		var pop = this.pop;
		var base = this.listId + '-';

		this.items = [];
		pop.textContent = '';

		Array.prototype.forEach.call( this.sel.children, function ( child ) {
			if ( 'OPTGROUP' === child.nodeName ) {
				var gid = nextId( base + 'g' );
				var group = el( 'div', C + '-group', { role: 'group', 'aria-labelledby': gid } );
				var head = el( 'div', C + '-group__label', { id: gid, role: 'presentation' } );
				head.textContent = child.label;
				group.appendChild( head );
				Array.prototype.forEach.call( child.children, function ( opt ) {
					self.addOption( opt, group, child.disabled );
				} );
				pop.appendChild( group );
			} else if ( 'OPTION' === child.nodeName ) {
				self.addOption( child, pop, false );
			}
		} );
	};

	Combo.prototype.addOption = function ( opt, parent, groupDisabled ) {
		if ( ! this.listed( opt ) ) {
			return;
		}
		var item = el( 'div', C + '-option', {
			id: this.listId + '-' + opt.index,
			role: 'option',
			'aria-selected': 'false',
			'data-index': String( opt.index ),
		} );
		if ( opt.disabled || groupDisabled ) {
			item.setAttribute( 'aria-disabled', 'true' );
		}
		if ( this.isPlaceholder( opt ) ) {
			item.classList.add( 'is-placeholder' );
		}
		var text = el( 'span', C + '-option__text' );
		text.textContent = opt.label || opt.text;
		item.appendChild( el( 'span', C + '-option__check', { 'aria-hidden': 'true' } ) );
		item.appendChild( text );
		parent.appendChild( item );
		this.items[ opt.index ] = item;
	};

	Combo.prototype.syncAttrs = function () {
		mirrorAria( this.sel, this.btn );
		if ( this.disabled() ) {
			this.btn.setAttribute( 'aria-disabled', 'true' );
			this.btn.setAttribute( 'tabindex', '-1' );
		} else {
			this.btn.removeAttribute( 'aria-disabled' );
			this.btn.setAttribute( 'tabindex', '0' );
		}
		// Class của select có thể đổi (script thêm class lỗi): giữ ô hiển thị đồng bộ.
		var keep = this.btn.className.split( ' ' ).filter( function ( c ) {
			return 0 === c.indexOf( C + '-' );
		} );
		var native = this.sel.className.split( ' ' ).filter( function ( c ) {
			return c && C + '-native' !== c;
		} );
		this.btn.className = native.concat( keep.filter( function ( c ) {
			return C + '-native' !== c;
		} ) ).join( ' ' );
	};

	Combo.prototype.sync = function () {
		var sel = this.sel;
		var opt = sel.options[ sel.selectedIndex ];
		this.value.textContent = opt ? opt.label || opt.text : '';
		this.btn.classList.toggle( 'is-placeholder', ! opt || this.isPlaceholder( opt ) );
		this.items.forEach( function ( item, i ) {
			if ( item ) {
				item.setAttribute( 'aria-selected', i === sel.selectedIndex ? 'true' : 'false' );
			}
		} );
	};

	// Chỉ số (trong select.options) của các mục được liệt kê và không bị khóa, theo thứ tự.
	Combo.prototype.enabled = function () {
		var out = [];
		this.items.forEach( function ( item, i ) {
			if ( item && 'true' !== item.getAttribute( 'aria-disabled' ) ) {
				out.push( i );
			}
		} );
		return out;
	};

	Combo.prototype.setActive = function ( index, scroll ) {
		var prev = this.items[ this.active ];
		var item = this.items[ index ];
		if ( prev ) {
			prev.classList.remove( 'is-active' );
		}
		this.active = item ? index : -1;
		if ( ! item ) {
			this.btn.removeAttribute( 'aria-activedescendant' );
			return;
		}
		item.classList.add( 'is-active' );
		this.btn.setAttribute( 'aria-activedescendant', item.id );
		if ( false !== scroll ) {
			// Chỉ cuộn danh sách (scrollIntoView sẽ cuộn cả trang).
			var top = item.offsetTop;
			var bottom = top + item.offsetHeight;
			if ( top < this.pop.scrollTop ) {
				this.pop.scrollTop = top - 6;
			} else if ( bottom > this.pop.scrollTop + this.pop.clientHeight ) {
				this.pop.scrollTop = bottom - this.pop.clientHeight + 6;
			}
		}
	};

	Combo.prototype.move = function ( step ) {
		var list = this.enabled();
		if ( ! list.length ) {
			return;
		}
		var pos = list.indexOf( this.active );
		if ( 'first' === step ) {
			pos = 0;
		} else if ( 'last' === step ) {
			pos = list.length - 1;
		} else if ( -1 === pos ) {
			pos = step > 0 ? 0 : list.length - 1;
		} else {
			pos = Math.max( 0, Math.min( list.length - 1, pos + step ) );
		}
		this.pop.setAttribute( 'data-input', 'keyboard' );
		this.setActive( list[ pos ] );
	};

	Combo.prototype.open = function ( index ) {
		if ( this.isOpen || this.disabled() ) {
			return;
		}
		closeCurrent();
		current = this;
		this.isOpen = true;
		this.sync();
		this.btn.setAttribute( 'aria-expanded', 'true' );
		this.wrap.classList.add( 'is-open' );
		this.pop.hidden = false;
		place( this.pop, this.btn, true );
		var list = this.enabled();
		this.setActive( -1 !== list.indexOf( index ) ? index : list.length ? list[ 0 ] : -1 );
		this.pop.classList.add( 'is-open' );
		signal( this.sel, 'open' );
	};

	Combo.prototype.close = function () {
		if ( ! this.isOpen ) {
			return;
		}
		this.isOpen = false;
		if ( current === this ) {
			current = null;
		}
		this.btn.setAttribute( 'aria-expanded', 'false' );
		this.btn.removeAttribute( 'aria-activedescendant' );
		this.wrap.classList.remove( 'is-open' );
		this.pop.hidden = true;
		this.pop.classList.remove( 'is-open' );
		signal( this.sel, 'close' );
	};

	Combo.prototype.reposition = function () {
		place( this.pop, this.btn, true );
	};

	// Chọn trên <select> thật rồi báo cho mọi script (search-form.js nghe `change` của hạng ghế).
	Combo.prototype.choose = function ( index ) {
		var item = this.items[ index ];
		if ( ! item || 'true' === item.getAttribute( 'aria-disabled' ) ) {
			return;
		}
		if ( indexDesc.get.call( this.sel ) !== index ) {
			indexDesc.set.call( this.sel, index );
			this.sync();
			fire( this.sel, 'input' );
			fire( this.sel, 'change' );
		}
	};

	// Gõ tìm: các phím trong 500 ms ghép thành tiền tố; gõ lặp một chữ thì quay vòng các mục khớp.
	Combo.prototype.typeahead = function ( ch ) {
		var now = Date.now();
		this.typed = now - this.typedAt > 500 ? ch : this.typed + ch;
		this.typedAt = now;
		var sel = this.sel;
		var list = this.enabled();
		var term = this.typed.toLowerCase();
		var same = term.split( '' ).every( function ( c ) {
			return c === term[ 0 ];
		} );
		var start = list.indexOf( this.isOpen ? this.active : sel.selectedIndex );
		var from = -1 === start ? 0 : start + ( same ? 1 : 0 );
		var order = list.slice( from ).concat( list.slice( 0, from ) );
		var probe = same ? term[ 0 ] : term;
		for ( var i = 0; i < order.length; i++ ) {
			var opt = sel.options[ order[ i ] ];
			if ( ( opt.label || opt.text ).trim().toLowerCase().indexOf( probe ) === 0 ) {
				this.pop.setAttribute( 'data-input', 'keyboard' );
				this.setActive( order[ i ] );
				return;
			}
		}
	};

	Combo.prototype.onKey = function ( e ) {
		var k = e.key;
		if ( this.disabled() || e.ctrlKey || e.metaKey ) {
			return;
		}
		var printable = 1 === k.length && ' ' !== k;
		var typing = ' ' === k && this.typed && Date.now() - this.typedAt < 500;

		if ( ! this.isOpen ) {
			if ( 'ArrowDown' === k || 'Enter' === k || ( ' ' === k && ! typing ) ) {
				e.preventDefault();
				this.open( this.sel.selectedIndex );
			} else if ( 'ArrowUp' === k || 'Home' === k ) {
				e.preventDefault();
				this.open( this.sel.selectedIndex );
				this.move( 'first' );
			} else if ( 'End' === k ) {
				e.preventDefault();
				this.open( this.sel.selectedIndex );
				this.move( 'last' );
			} else if ( printable || typing ) {
				e.preventDefault();
				this.open( this.sel.selectedIndex );
				this.typeahead( k );
			}
			return;
		}

		switch ( k ) {
			case 'ArrowDown':
				e.preventDefault();
				this.move( 1 );
				break;
			case 'ArrowUp':
				e.preventDefault();
				if ( e.altKey ) {
					this.choose( this.active );
					this.close();
				} else {
					this.move( -1 );
				}
				break;
			case 'Home':
				e.preventDefault();
				this.move( 'first' );
				break;
			case 'End':
				e.preventDefault();
				this.move( 'last' );
				break;
			case 'PageUp':
				e.preventDefault();
				this.move( -10 );
				break;
			case 'PageDown':
				e.preventDefault();
				this.move( 10 );
				break;
			case 'Enter':
				e.preventDefault();
				this.choose( this.active );
				this.close();
				break;
			case 'Escape':
				// Chỉ đóng danh sách: không để Esc lan lên popover cha (hộp số khách, lịch ngày sinh) và đóng luôn nó.
				e.preventDefault();
				e.stopPropagation();
				this.close();
				break;
			case 'Tab':
				// APG: Tab giữ mục đang sáng, đóng danh sách và đi tiếp (không preventDefault).
				this.choose( this.active );
				this.close();
				break;
			default:
				if ( typing ) {
					e.preventDefault();
					this.typeahead( k );
				} else if ( ' ' === k ) {
					e.preventDefault();
					this.choose( this.active );
					this.close();
				} else if ( printable ) {
					e.preventDefault();
					this.typeahead( k );
				}
		}
	};

	Combo.prototype.inside = function ( node ) {
		return this.wrap.contains( node ) || this.pop.contains( node );
	};

	/* ---------- Dùng chung cho cả trang ---------- */

	function closeCurrent() {
		if ( current ) {
			current.close();
		}
	}

	function bindGlobal() {
		var frame = 0;
		function follow() {
			if ( current && ! frame ) {
				frame = w.requestAnimationFrame( function () {
					frame = 0;
					if ( current ) {
						current.reposition();
					}
				} );
			}
		}
		// Bấm ra ngoài thì đóng (không đổi focus: nơi bấm quyết định focus).
		d.addEventListener( 'pointerdown', function ( e ) {
			if ( current && ! current.inside( e.target ) ) {
				closeCurrent();
			}
		}, true );
		w.addEventListener( 'resize', follow );
		w.addEventListener( 'scroll', follow, { capture: true, passive: true } );
	}

	// Gỡ danh sách (trong <body>) của các select đã rời DOM (vd. lịch ngày sinh đã đóng).
	function prune() {
		instances = instances.filter( function ( inst ) {
			if ( d.contains( inst.wrap ) ) {
				return true;
			}
			if ( current === inst ) {
				current = null;
			}
			if ( inst.pop.parentNode ) {
				inst.pop.parentNode.removeChild( inst.pop );
			}
			return false;
		} );
	}

	function add( sel ) {
		if ( sel.hasAttribute( ATTR ) || sel.multiple || ( sel.size && sel.size > 1 ) ) {
			return null;
		}
		var inst = new Combo( sel );
		instances.push( inst );
		d.documentElement.classList.add( C + '-ready' );
		return inst;
	}

	// Nâng cấp mọi select trong <form> dưới `root` (mặc định cả trang). Gọi lại vô hại.
	function enhance( root ) {
		if ( ! finePointer() ) {
			return;
		}
		root = root && root.querySelectorAll ? root : d;
		prune();
		Array.prototype.forEach.call( root.querySelectorAll( SEL_SELECT ), add );
	}

	// Một select bất kỳ (kể cả ngoài <form>); trả về null khi không nâng cấp (thiết bị cảm ứng, đã làm, bị tắt).
	function one( sel ) {
		return finePointer() && sel && 'SELECT' === sel.nodeName ? add( sel ) : null;
	}

	CFG.enhance = enhance;
	CFG.select = one;
	CFG.prune = prune;
	CFG.host = popupHost; // datepicker.js dùng cùng nơi đặt popup
	w[ NS + 'FormControls' ] = CFG;

	bindGlobal();
	if ( 'loading' === d.readyState ) {
		d.addEventListener( 'DOMContentLoaded', function () {
			enhance( d );
		} );
	} else {
		enhance( d );
	}
}( window, document ) );
