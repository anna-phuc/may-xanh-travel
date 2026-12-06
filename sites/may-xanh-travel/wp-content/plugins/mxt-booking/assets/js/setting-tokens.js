/**
 * Mây Xanh – ô giá trị động trong chữ (định dạng RichText `mxt/setting-token`, includes/setting-tokens.php).
 *
 * - Nút "Chèn giá trị từ Cài đặt website" trên thanh công cụ của mọi ô chữ (đoạn văn, tiêu đề, mục danh sách, chữ trong
 *   khối "Mây Xanh"): chọn thời gian giữ chỗ, thuế phí, % trẻ em, % em bé, số khách tối đa, số tiền giảm của mã ưu đãi.
 * - Ô được lưu là <span class="mxt-token" data-mxt-token="hold">15 phút</span>: trình soạn thảo hiện giá trị (nền nhạt,
 *   chú thích khi rê chuột), trang công khai luôn in giá trị mới nhất ở Mây Xanh → Cài đặt website.
 * - Đặt con trỏ vào ô: hiện hộp nhỏ cho biết ô lấy giá trị gì, kèm liên kết "Sửa trong Cài đặt website".
 * JS thuần (wp.*), không cần bước build. Dữ liệu từ PHP: window.mxtTokens.
 */
( function ( wp, data ) {
	'use strict';

	if ( ! wp || ! wp.richText || ! wp.blockEditor || ! wp.components || ! wp.element ) {
		return;
	}
	data = data || {};

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var rt = wp.richText;
	var cmp = wp.components;
	var NAME = 'mxt/setting-token';
	var items = data.items || [];

	var settings = {
		title: __( 'Giá trị từ Cài đặt website', 'mxt' ),
		tagName: 'span',
		className: 'mxt-token',
		attributes: { token: 'data-mxt-token', code: 'data-mxt-code', from: 'data-mxt-from' },
	};

	/**
	 * Mục dữ liệu ứng với một ô (theo loại + mã ưu đãi).
	 *
	 * @param {Object} attrs Thuộc tính định dạng.
	 * @return {Object|null} Mục.
	 */
	function findItem( attrs ) {
		attrs = attrs || {};
		for ( var i = 0; i < items.length; i++ ) {
			if ( items[ i ].token === attrs.token && ( items[ i ].code || '' ) === ( attrs.code || '' ) ) {
				return items[ i ];
			}
		}
		return null;
	}

	/**
	 * Chèn một ô tại vị trí con trỏ (thay vùng đang chọn). Thêm một dấu cách thường sau ô khi cần để chữ gõ tiếp không
	 * nằm trong ô.
	 *
	 * @param {Object} props Props của định dạng.
	 * @param {Object} item  Mục (token, code, text).
	 */
	function insertToken( props, item ) {
		var value = props.value;
		var label = item.text || item.label;
		var next = value.text.charAt( value.end );
		var tail = next && /\s/.test( next ) ? '' : ' ';
		var attrs = { token: item.token };
		if ( item.code ) {
			attrs.code = item.code;
		}
		var piece = rt.applyFormat( rt.create( { text: label + tail } ), { type: NAME, attributes: attrs }, 0, label.length );
		var out = rt.insert( value, piece );
		out.activeFormats = [];
		props.onChange( out );
	}

	/**
	 * Hộp nhỏ khi con trỏ nằm trong ô: ô lấy giá trị gì + liên kết tới Cài đặt website.
	 *
	 * @param {Object} props Props của định dạng.
	 * @return {Object} Popover.
	 */
	function TokenInfo( props ) {
		var anchor = rt.useAnchor ? rt.useAnchor( { editableContentElement: props.contentRef && props.contentRef.current, settings: settings } ) : undefined;
		var item = findItem( props.activeAttributes );
		var isPromo = props.activeAttributes && 'promo_amount' === props.activeAttributes.token;
		var label = item ? item.label : __( 'Giá trị từ Cài đặt website', 'mxt' );
		if ( props.activeAttributes && props.activeAttributes.from ) {
			/* translators: %s: tên giá trị. */
			label = sprintf( __( '%s – số tiền còn phải trả sau khi giảm (ví dụ minh hoạ)', 'mxt' ), label );
		}
		return el(
			cmp.Popover,
			{ anchor: anchor, placement: 'bottom-start', focusOnMount: false, className: 'mxt-token-pop', variant: 'toolbar' },
			el(
				'div',
				// Kiểu đặt trực tiếp: popover nằm ở trang quản trị (ngoài khung soạn thảo), không có CSS của khối.
				{ className: 'mxt-token-pop__in', style: { width: '264px', padding: '10px 12px', fontSize: '13px', lineHeight: 1.45 } },
				el( 'strong', null, label ),
				el( 'p', { style: { margin: '4px 0 6px' } }, __( 'Tự cập nhật từ Cài đặt website: đổi giá trị ở đó thì mọi trang đổi theo. Muốn bỏ, xoá cả ô.', 'mxt' ) ),
				el( 'a', { href: isPromo ? data.couponsUrl : data.settingsUrl, target: '_blank', rel: 'noopener noreferrer' }, isPromo ? __( 'Sửa mã ưu đãi (WooCommerce)', 'mxt' ) : __( 'Sửa trong Cài đặt website', 'mxt' ) )
			)
		);
	}

	function Edit( props ) {
		var menu = el( cmp.ToolbarDropdownMenu, {
			icon: 'database',
			label: __( 'Chèn giá trị từ Cài đặt website', 'mxt' ),
			controls: items.map( function ( item ) {
				return {
					title: item.label + ': ' + item.text,
					onClick: function () {
						insertToken( props, item );
					},
				};
			} ),
		} );
		return el(
			Fragment,
			null,
			el( wp.blockEditor.BlockControls, { group: 'other' }, el( cmp.ToolbarGroup, null, menu ) ),
			props.isActive ? el( TokenInfo, props ) : null
		);
	}

	if ( rt.registerFormatType && ! ( rt.store && wp.data && wp.data.select( rt.store ).getFormatType( NAME ) ) ) {
		rt.registerFormatType( NAME, Object.assign( {}, settings, { edit: Edit } ) );
	}
} )( window.wp, window.mxtTokens );
