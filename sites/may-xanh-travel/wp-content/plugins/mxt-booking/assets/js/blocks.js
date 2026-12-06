/**
 * Trình soạn thảo cho các khối "Mây Xanh" (QC-BACKEND BE-MXT-08 / A5). JS thuần, không cần bước build.
 *
 * - Chữ sửa trực tiếp trên khung soạn thảo (RichText) trong đúng DOM/class của trang thật; CSS của theme nạp vào
 *   trình soạn thảo (add_editor_style) nên khung soạn thảo trông như trang công khai.
 * - Ảnh: bấm vào ảnh để chọn ảnh khác trong Thư viện; nút "Thay ảnh" trên thanh công cụ; alt sửa ở cột phải.
 * - Mục lặp (chip, thẻ khuyến mãi, lý do, nhận xét, câu hỏi) là khối con: thêm/xoá/kéo thả như khối thường.
 * - Phần động (lưới tuyến, form, thông tin liên hệ, dải bản tin) xem trước bằng ServerSideRender.
 * - Dữ liệu từ PHP: window.mxtBlocks (biểu tượng, sân bay, mã ưu đãi, giá trị mã số liệu, mục con mẫu).
 */
( function ( wp, data ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.blockEditor || ! wp.element ) {
		return;
	}
	data = data || {};

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var be = wp.blockEditor;
	var cmp = wp.components;
	var RichText = be.RichText;
	var useBlockProps = be.useBlockProps;
	var useInnerBlocksProps = be.useInnerBlocksProps;
	var InnerBlocks = be.InnerBlocks;
	var InspectorControls = be.InspectorControls;
	var BlockControls = be.BlockControls;
	var MediaUpload = be.MediaUpload;
	var MediaUploadCheck = be.MediaUploadCheck;
	var MediaReplaceFlow = be.MediaReplaceFlow;
	var MediaPlaceholder = be.MediaPlaceholder;
	var URLInput = be.URLInput;
	var PanelBody = cmp.PanelBody;
	var ToggleControl = cmp.ToggleControl;
	var TextControl = cmp.TextControl;
	var TextareaControl = cmp.TextareaControl;
	var SelectControl = cmp.SelectControl;
	var RangeControl = cmp.RangeControl;
	var Button = cmp.Button;
	var Notice = cmp.Notice;
	var Disabled = cmp.Disabled;
	var SSR = wp.serverSideRender;

	var icons = data.icons || {};
	var templates = data.templates || {};
	// 'mxt/setting-token': ô giá trị từ Cài đặt website (assets/js/setting-tokens.js) dùng được trong mọi ô chữ.
	var INLINE = [ 'core/bold', 'core/italic', 'core/link', 'core/strikethrough', 'core/subscript', 'core/superscript', 'mxt/setting-token' ];
	var PLAIN = [ 'mxt/setting-token' ];

	/* ---------------------------------------------------------------- Tiện ích. */

	/**
	 * Biểu tượng SVG giống mxt_icon() (vẽ inline, không cần sprite).
	 *
	 * @param {string} name Tên.
	 * @param {string} cls  Class thêm.
	 * @return {Object|null} Phần tử.
	 */
	function ico( name, cls ) {
		if ( ! icons[ name ] ) {
			return null;
		}
		return el( 'svg', {
			className: 'mxt-ic' + ( cls ? ' ' + cls : '' ),
			'aria-hidden': 'true',
			focusable: 'false',
			viewBox: '0 0 24 24',
			fill: 'none',
			stroke: 'currentColor',
			strokeWidth: 1.75,
			strokeLinecap: 'round',
			strokeLinejoin: 'round',
			dangerouslySetInnerHTML: { __html: icons[ name ] },
		} );
	}

	/**
	 * Hàm đặt một thuộc tính.
	 *
	 * @param {Object} props Props khối.
	 * @param {string} key   Khóa.
	 * @return {Function} onChange.
	 */
	function setter( props, key ) {
		return function ( value ) {
			var next = {};
			next[ key ] = value;
			props.setAttributes( next );
		};
	}

	/**
	 * Ô chữ sửa trực tiếp.
	 *
	 * @param {Object} props   Props khối.
	 * @param {string} key     Thuộc tính.
	 * @param {string} tag     Thẻ.
	 * @param {string} cls     Class.
	 * @param {string} hint    Chữ gợi ý khi trống.
	 * @param {Array}  formats Định dạng cho phép (mặc định: đậm, nghiêng, liên kết…).
	 * @return {Object} Phần tử.
	 */
	function text( props, key, tag, cls, hint, formats ) {
		return el( RichText, {
			identifier: key,
			tagName: tag,
			className: cls || undefined,
			value: props.attributes[ key ] || '',
			onChange: setter( props, key ),
			placeholder: hint,
			allowedFormats: formats || INLINE,
		} );
	}

	/**
	 * Danh sách lựa chọn từ một đối tượng { giá trị: nhãn }.
	 *
	 * @param {Object} map   Đối tượng.
	 * @param {string} empty Nhãn dòng trống ('' = không có).
	 * @return {Array} Lựa chọn.
	 */
	function options( map, empty ) {
		var out = empty ? [ { value: '', label: empty } ] : [];
		Object.keys( map || {} ).forEach( function ( key ) {
			out.push( { value: key, label: map[ key ] } );
		} );
		return out;
	}

	function iconOptions() {
		return ( data.iconNames || Object.keys( icons ) ).map( function ( name ) {
			return { value: name, label: name };
		} );
	}

	function airportOptions() {
		var map = {};
		Object.keys( data.airports || {} ).forEach( function ( code ) {
			map[ code ] = data.airports[ code ] + ' (' + code + ')';
		} );
		return map;
	}

	/**
	 * Hướng dẫn ô giá trị trong chữ (giữ chỗ, thuế phí, % trẻ em…) + giá trị hiện tại ở Cài đặt website.
	 *
	 * @return {Object} Panel.
	 */
	function rulesPanel() {
		var list = ( window.mxtTokens && window.mxtTokens.items ) || [];
		return el(
			PanelBody,
			{ title: __( 'Số liệu tự cập nhật trong chữ', 'mxt' ), initialOpen: false },
			el( 'p', null, __( 'Đặt con trỏ trong chữ → bấm nút "Chèn giá trị từ Cài đặt website" trên thanh công cụ → chọn giá trị. Ô có nền nhạt tự đổi theo Mây Xanh → Cài đặt website.', 'mxt' ) ),
			el(
				'ul',
				{ className: 'mxt-ed-token-list' },
				list.map( function ( item ) {
					return el( 'li', { key: item.token + ( item.code || '' ) }, item.label + ': ', el( 'strong', null, item.text ) );
				} )
			),
			settingsLink()
		);
	}

	function settingsLink() {
		return data.settingsUrl ? el( 'a', { href: data.settingsUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'Sửa trong Cài đặt website', 'mxt' ) ) : null;
	}

	/**
	 * Panel đầu thanh bên của khối đọc nội dung từ Cài đặt website: ghi chú + liên kết "Sửa trong Cài đặt website".
	 *
	 * @param {string} msg Ghi chú.
	 * @return {Object} Panel.
	 */
	function settingsPanel( msg ) {
		return el(
			PanelBody,
			{ title: __( 'Nội dung dùng chung', 'mxt' ), initialOpen: true, className: 'mxt-ed-settings-panel' },
			el( 'p', null, msg ),
			data.settingsUrl ? el( Button, { variant: 'secondary', href: data.settingsUrl, target: '_blank', rel: 'noopener noreferrer', icon: 'admin-generic' }, __( 'Sửa trong Cài đặt website', 'mxt' ) ) : null
		);
	}

	/**
	 * Ghi chú "nội dung đọc từ Cài đặt website".
	 *
	 * @param {string} msg Nội dung.
	 * @return {Object} Notice.
	 */
	function settingsNotice( msg ) {
		return el( Notice, { status: 'info', isDismissible: false, className: 'mxt-ed-notice' }, msg, ' ', settingsLink() );
	}

	/**
	 * Xem trước phía máy chủ (không bấm được bên trong).
	 *
	 * @param {string} name  Khối.
	 * @param {Object} attrs Thuộc tính.
	 * @return {Object} Phần tử.
	 */
	function preview( name, attrs ) {
		return el( Disabled, null, el( SSR, { block: name, attributes: attrs || {}, httpMethod: 'POST' } ) );
	}

	/**
	 * Nút "Liên kết" trên thanh công cụ của khối (như khối Button của lõi): bấm mở popover LinkControl để dán/tìm liên kết.
	 *
	 * @param {Object} p { value, onChange, label }.
	 * @return {Object} Phần tử.
	 */
	function LinkToolbar( p ) {
		var state = wp.element.useState( false );
		var open = state[ 0 ];
		var setOpen = state[ 1 ];
		var LinkControl = be.LinkControl || be.__experimentalLinkControl;
		var change = function ( url ) {
			p.onChange( url || '' );
		};
		var editor = LinkControl
			? el( LinkControl, {
				value: { url: p.value || '' },
				settings: [],
				onChange: function ( v ) {
					change( v && v.url ? v.url : '' );
				},
				onRemove: function () {
					change( '' );
					setOpen( false );
				},
			} )
			: el( URLInput, { value: p.value || '', onChange: change, __nextHasNoMarginBottom: true } );
		return el(
			BlockControls,
			{ group: 'block' },
			el( cmp.ToolbarButton, {
				icon: 'admin-links',
				label: p.label,
				isPressed: !! p.value,
				onClick: function () {
					setOpen( ! open );
				},
			} ),
			open ? el( cmp.Popover, { placement: 'bottom', focusOnMount: 'firstElement', onClose: function () {
				setOpen( false );
			} }, el( 'div', { className: 'mxt-ed-linkpop' }, editor ) ) : null
		);
	}

	/**
	 * Nút liên kết cho một thuộc tính.
	 *
	 * @param {Object} props Props khối.
	 * @param {string} key   Thuộc tính URL.
	 * @param {string} label Nhãn nút.
	 * @return {Object} Phần tử.
	 */
	function linkTool( props, key, label ) {
		return el( LinkToolbar, { value: props.attributes[ key ], onChange: setter( props, key ), label: label } );
	}

	/**
	 * Ảnh trong Thư viện: bấm ảnh để thay, thanh công cụ có "Thay ảnh", chưa có ảnh → ô chọn ảnh.
	 *
	 * @param {Object} props   Props khối (imageId, imageUrl, imageAlt).
	 * @param {string} size    Cỡ ảnh ưu tiên.
	 * @param {string} figCls  Class của figure.
	 * @return {Object} Phần tử.
	 */
	function imageField( props, size, figCls ) {
		var a = props.attributes;
		var onSelect = function ( media ) {
			if ( ! media || ! media.id ) {
				return;
			}
			var url = media.sizes && media.sizes[ size ] ? media.sizes[ size ].url : media.url;
			props.setAttributes( {
				imageId: media.id,
				imageUrl: url,
				imageAlt: media.alt || a.imageAlt || '',
			} );
		};
		var toolbar = el(
			BlockControls,
			{ group: 'other' },
			el( MediaReplaceFlow, {
				mediaId: a.imageId,
				mediaURL: a.imageUrl,
				allowedTypes: [ 'image' ],
				accept: 'image/*',
				onSelect: onSelect,
				name: a.imageUrl ? __( 'Thay ảnh', 'mxt' ) : __( 'Chọn ảnh', 'mxt' ),
			} )
		);
		if ( ! a.imageUrl ) {
			return el(
				Fragment,
				null,
				toolbar,
				el( MediaPlaceholder, {
					icon: 'format-image',
					labels: { title: __( 'Ảnh', 'mxt' ), instructions: __( 'Chọn ảnh trong Thư viện hoặc tải ảnh mới.', 'mxt' ) },
					allowedTypes: [ 'image' ],
					accept: 'image/*',
					onSelect: onSelect,
				} )
			);
		}
		// BE-MXT-R3-02: ảnh nằm trong một nút phủ kín khung ảnh (CSS lõi đặt pointer-events:none cho img trong khối),
		// nên bấm thẳng vào ảnh (hoặc Tab tới rồi Enter) là mở Thư viện.
		var label = a.imageAlt
			/* translators: %s: mô tả ảnh (alt). */
			? sprintf( __( 'Thay ảnh: %s', 'mxt' ), a.imageAlt )
			: __( 'Thay ảnh', 'mxt' );
		return el(
			Fragment,
			null,
			toolbar,
			el(
				'figure',
				{ className: 'wp-block-image size-' + size + ' ' + figCls },
				el(
					MediaUploadCheck,
					{ fallback: el( 'img', { src: a.imageUrl, alt: a.imageAlt || '' } ) },
					el( MediaUpload, {
						onSelect: onSelect,
						allowedTypes: [ 'image' ],
						value: a.imageId,
						render: function ( obj ) {
							return el(
								'button',
								{
									type: 'button',
									className: 'mxt-ed-pick',
									'aria-label': label,
									title: __( 'Bấm để thay ảnh', 'mxt' ),
									onClick: function ( e ) {
										e.preventDefault();
										obj.open();
									},
								},
								el( 'img', { src: a.imageUrl, alt: a.imageAlt || '' } ),
								el( 'span', { className: 'mxt-ed-pick__hint', 'aria-hidden': 'true' }, __( 'Bấm để thay ảnh', 'mxt' ) )
							);
						},
					} )
				)
			)
		);
	}

	/**
	 * Panel ảnh ở cột phải: alt + bỏ ảnh.
	 *
	 * @param {Object} props Props.
	 * @return {Array} Phần tử.
	 */
	function imagePanelControls( props ) {
		return [
			el( TextareaControl, {
				key: 'alt',
				label: __( 'Mô tả ảnh (alt)', 'mxt' ),
				help: __( 'Trống nếu ảnh chỉ để trang trí.', 'mxt' ),
				value: props.attributes.imageAlt || '',
				onChange: setter( props, 'imageAlt' ),
				__nextHasNoMarginBottom: true,
			} ),
			props.attributes.imageUrl ? el(
				Button,
				{
					key: 'rm',
					variant: 'secondary',
					isDestructive: true,
					onClick: function () {
						props.setAttributes( { imageId: 0, imageUrl: '' } );
					},
				},
				__( 'Bỏ ảnh', 'mxt' )
			) : null,
		];
	}

	/**
	 * Đầu section: tiêu đề h2 + mô tả (trái), liên kết "xem thêm" (phải).
	 *
	 * @param {Object}  props  Props.
	 * @param {boolean} intro  Có mô tả.
	 * @param {boolean} more   Có liên kết.
	 * @param {string}  arrow  Class biểu tượng mũi tên.
	 * @return {Object} Phần tử.
	 */
	function sectionHead( props, intro, more, arrow ) {
		return el(
			'div',
			{ className: 'wp-block-group mxt-section-head' },
			el(
				'div',
				{ className: 'wp-block-group' },
				text( props, 'heading', 'h2', 'wp-block-heading', __( 'Tiêu đề section', 'mxt' ) ),
				intro ? text( props, 'intro', 'p', '', __( 'Mô tả ngắn (tuỳ chọn)', 'mxt' ) ) : null
			),
			more ? el(
				'p',
				{ className: 'mxt-more' },
				el( 'a', { href: props.attributes.moreUrl || '#', onClick: function ( e ) {
					e.preventDefault();
				} }, text( props, 'moreText', 'span', '', __( 'Chữ liên kết', 'mxt' ), PLAIN ), ico( 'arrow-right', arrow ) )
			) : null
		);
	}

	/**
	 * Vỏ section dùng chung (div ngoài cùng mang class mxt-site để CSS của theme áp dụng như trang thật).
	 *
	 * @param {Object} props    Props.
	 * @param {string} cls      Class section.
	 * @param {Array}  children Nội dung trong .mxt-container.
	 * @param {Object} side     Cột phải.
	 * @return {Object} Phần tử.
	 */
	function section( props, cls, children, side ) {
		return el(
			'div',
			useBlockProps( { className: 'mxt-site mxt-ed' } ),
			side,
			el( 'section', { className: 'wp-block-group ' + cls }, el( 'div', { className: 'wp-block-group mxt-container' }, children ) )
		);
	}

	/**
	 * Lưới khối con.
	 *
	 * @param {string} parent  Khối cha.
	 * @param {string} child   Khối con.
	 * @param {string} cls     Class lưới.
	 * @param {string} tag     Thẻ.
	 * @param {string} orient  Hướng.
	 * @return {Object} Phần tử.
	 */
	function ChildGrid( p ) {
		var inner = useInnerBlocksProps(
			{ className: p.cls },
			{
				allowedBlocks: [ p.child ],
				template: templates[ p.parent ] || [],
				orientation: p.orient || 'horizontal',
				renderAppender: InnerBlocks.ButtonBlockAppender,
			}
		);
		return el( p.tag || 'div', inner );
	}

	function grid( parent, child, cls, tag, orient ) {
		return el( ChildGrid, { parent: parent, child: child, cls: cls, tag: tag, orient: orient } );
	}

	function saveInner() {
		return el( InnerBlocks.Content );
	}

	function saveNull() {
		return null;
	}

	function register( name, settings ) {
		if ( wp.blocks.getBlockType( name ) ) {
			return;
		}
		wp.blocks.registerBlockType( name, settings );
	}

	/* ---------------------------------------------------------------- Form tìm chuyến (dùng chung cho hero). */

	/**
	 * Bản dựng của form tìm chuyến với ghi chú + chữ nút sửa trực tiếp (các ô còn lại chỉ để xem).
	 *
	 * @param {Object} props   Props khối.
	 * @param {string} noteKey Thuộc tính ghi chú.
	 * @param {string} btnKey  Thuộc tính chữ nút.
	 * @param {boolean} compact Dạng thu gọn.
	 * @return {Object} Phần tử.
	 */
	function searchForm( props, noteKey, btnKey, compact ) {
		var stop = function ( e ) {
			e.preventDefault();
		};
		var field = function ( key, cls, label, icon, control ) {
			return el(
				'div',
				{ key: key, className: 'mxt-field mxt-fr ' + cls },
				el( 'label', null, label ),
				el( 'div', { className: 'mxt-input-ic' }, ico( icon ), control )
			);
		};
		var select = function ( hint ) {
			return el( 'select', { className: 'mxt-input', disabled: true, tabIndex: -1 }, el( 'option', null, hint ) );
		};
		var input = el( 'input', { className: 'mxt-input', readOnly: true, tabIndex: -1, placeholder: 'dd/mm/yyyy' } );
		return el(
			'div',
			{ className: 'mxt-ui mxt-sf' + ( compact ? ' mxt-sf--compact' : '' ) },
			el(
				'div',
				{ className: 'mxt-sf-top' },
				el(
					'div',
					{ className: 'mxt-seg' },
					el( 'label', null, el( 'input', { type: 'radio', disabled: true, tabIndex: -1 } ), el( 'span', null, __( 'Một chiều', 'mxt' ) ) ),
					el( 'label', null, el( 'input', { type: 'radio', checked: true, readOnly: true, disabled: true, tabIndex: -1 } ), el( 'span', null, __( 'Khứ hồi', 'mxt' ) ) )
				),
				text( props, noteKey, 'p', 'mxt-sf-note mxt-sf-note-top', __( 'Ghi chú cạnh nút chọn hành trình', 'mxt' ), PLAIN )
			),
			el(
				'div',
				{ className: 'mxt-sf-grid' },
				el(
					'div',
					{ className: 'mxt-sf-route' },
					field( 'from', 'mxt-ac', __( 'Điểm đi', 'mxt' ), 'plane-takeoff', select( __( 'Chọn điểm đi', 'mxt' ) ) ),
					field( 'to', 'mxt-ac', __( 'Điểm đến', 'mxt' ), 'plane-landing', select( __( 'Chọn thành phố', 'mxt' ) ) )
				),
				field( 'dep', 'mxt-sf-dep', __( 'Ngày đi', 'mxt' ), 'calendar', input ),
				field( 'ret', 'mxt-sf-ret', __( 'Ngày về', 'mxt' ), 'calendar', input ),
				el(
					'div',
					{ className: 'mxt-field mxt-fr mxt-sf-pax' },
					el( 'span', { className: 'mxt-lbl' }, __( 'Hành khách', 'mxt' ) ),
					el(
						'details',
						{ className: 'mxt-pax' },
						el( 'summary', { onClick: stop }, ico( 'users' ), el( 'span', { className: 'mxt-pax-l' }, __( '1 người lớn', 'mxt' ) ), el( 'span', { className: 'mxt-pax-s' }, __( '1 khách', 'mxt' ) ), ico( 'chevron-down' ) )
					)
				),
				el(
					'div',
					{ className: 'mxt-sf-submit' },
					el( 'div', { className: 'mxt-btn mxt-btn-cta' }, ico( 'search' ), text( props, btnKey, 'span', '', __( 'Chữ trên nút', 'mxt' ), PLAIN ) )
				)
			),
			text( props, noteKey, 'p', 'mxt-sf-note mxt-sf-note-bot', __( 'Ghi chú dưới form (di động)', 'mxt' ), PLAIN )
		);
	}

	register( 'mxt/search-form', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps( { className: 'mxt-site mxt-ed' } ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Hiển thị', 'mxt' ) },
						el( ToggleControl, {
							label: __( 'Dạng thu gọn', 'mxt' ),
							checked: !! props.attributes.compact,
							onChange: setter( props, 'compact' ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				searchForm( props, 'note', 'buttonText', props.attributes.compact )
			);
		},
		save: saveNull,
	} );

	/* ---------------------------------------------------------------- Hero. */

	register( 'mxt/route-badge', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps( { className: 'mxt-site mxt-ed' } ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Tuyến', 'mxt' ) },
						el( SelectControl, { label: __( 'Điểm đi', 'mxt' ), value: a.from, options: options( airportOptions() ), onChange: setter( props, 'from' ), __nextHasNoMarginBottom: true } ),
						el( SelectControl, { label: __( 'Điểm đến', 'mxt' ), value: a.to, options: options( airportOptions() ), onChange: setter( props, 'to' ), __nextHasNoMarginBottom: true } )
					)
				),
				badge( props, 'label', a.from, a.to )
			);
		},
		save: saveNull,
	} );

	/**
	 * Huy hiệu "Giá tốt hôm nay" (giá tự tính trên trang thật).
	 *
	 * @param {Object} props Props.
	 * @param {string} key   Thuộc tính nhãn.
	 * @param {string} from  Mã đi.
	 * @param {string} to    Mã đến.
	 * @return {Object} Phần tử.
	 */
	function badge( props, key, from, to ) {
		var cities = data.airports || {};
		return el(
			'div',
			{ className: 'mxt-hero-badge mxt-ed-badge' },
			ico( 'plane' ),
			el(
				'span',
				null,
				text( props, key, 'strong', '', __( 'Giá tốt hôm nay', 'mxt' ), PLAIN ),
				/* translators: 1: thành phố đi, 2: thành phố đến. */
				sprintf( __( '%1$s → %2$s từ … (giá tự tính)', 'mxt' ), cities[ from ] || from, cities[ to ] || to )
			)
		);
	}

	register( 'mxt/hero', {
		edit: function ( props ) {
			var a = props.attributes;
			var side = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Ảnh', 'mxt' ) },
					imagePanelControls( props ),
					el( ToggleControl, {
						label: __( 'Ưu tiên tải ảnh (ảnh đầu trang)', 'mxt' ),
						help: __( 'Bật cho hero ở đầu trang: ảnh tải trước (fetchpriority="high"). Tắt khi hero nằm giữa trang.', 'mxt' ),
						checked: !! a.priority,
						onChange: setter( props, 'priority' ),
						__nextHasNoMarginBottom: true,
					} )
				),
				el(
					PanelBody,
					{ title: __( 'Huy hiệu giá tốt', 'mxt' ), initialOpen: false },
					el( ToggleControl, { label: __( 'Hiện huy hiệu trên ảnh', 'mxt' ), checked: !! a.showBadge, onChange: setter( props, 'showBadge' ), __nextHasNoMarginBottom: true } ),
					el( SelectControl, { label: __( 'Điểm đi', 'mxt' ), value: a.badgeFrom, options: options( airportOptions() ), onChange: setter( props, 'badgeFrom' ), __nextHasNoMarginBottom: true } ),
					el( SelectControl, { label: __( 'Điểm đến', 'mxt' ), value: a.badgeTo, options: options( airportOptions() ), onChange: setter( props, 'badgeTo' ), __nextHasNoMarginBottom: true } )
				),
				el(
					PanelBody,
					{ title: __( 'Form tìm chuyến', 'mxt' ), initialOpen: false },
					el( ToggleControl, { label: __( 'Hiện form tìm chuyến', 'mxt' ), checked: !! a.showSearch, onChange: setter( props, 'showSearch' ), __nextHasNoMarginBottom: true } )
				),
				rulesPanel()
			);
			var media = el(
				'div',
				{ className: 'wp-block-group mxt-hero-media' },
				imageField( props, 'full', 'mxt-hero-img' ),
				a.showBadge ? badge( props, 'badgeLabel', a.badgeFrom, a.badgeTo ) : null
			);
			var copy = el(
				'div',
				{ className: 'wp-block-group mxt-hero-copy' },
				el( 'p', { className: 'mxt-eyebrow' }, ico( 'plane', 'mxt-ic-sm' ), text( props, 'eyebrow', 'span', '', __( 'Dòng nhỏ trên tiêu đề', 'mxt' ) ) ),
				text( props, 'heading', 'h1', 'wp-block-heading', __( 'Tiêu đề trang (H1)', 'mxt' ) ),
				text( props, 'lead', 'p', 'mxt-lead', __( 'Mô tả ngắn', 'mxt' ) ),
				grid( 'mxt/hero', 'mxt/hero-chip', 'wp-block-list mxt-chips mxt-chips-d', 'ul' )
			);
			return el(
				'div',
				useBlockProps( { className: 'mxt-site mxt-ed' } ),
				side,
				el(
					'section',
					{ className: 'wp-block-group mxt-hero' },
					el(
						'div',
						{ className: 'wp-block-group mxt-container' },
						el( 'div', { className: 'wp-block-group mxt-hero-grid' }, media, copy ),
						a.showSearch ? el( 'div', { className: 'wp-block-group mxt-hero-form' }, searchForm( props, 'searchNote', 'searchButton', false ) ) : null
					)
				)
			);
		},
		save: saveInner,
	} );

	register( 'mxt/hero-chip', {
		edit: function ( props ) {
			return el(
				'li',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el( PanelBody, { title: __( 'Biểu tượng', 'mxt' ) }, el( SelectControl, { label: __( 'Biểu tượng', 'mxt' ), value: props.attributes.icon, options: iconOptions(), onChange: setter( props, 'icon' ), __nextHasNoMarginBottom: true } ) )
				),
				ico( props.attributes.icon ),
				text( props, 'text', 'span', '', __( 'Chữ chip', 'mxt' ) )
			);
		},
		save: saveNull,
	} );

	/* ---------------------------------------------------------------- Đường bay phổ biến. */

	register( 'mxt/popular-routes', {
		edit: function ( props ) {
			var a = props.attributes;
			var isSection = 'section' === a.layout;
			var side = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Hiển thị', 'mxt' ) },
					el( SelectControl, {
						label: __( 'Kiểu', 'mxt' ),
						value: a.layout,
						options: [
							{ value: 'section', label: __( 'Section đầy đủ (tiêu đề + lưới)', 'mxt' ) },
							{ value: 'grid', label: __( 'Chỉ lưới thẻ tuyến', 'mxt' ) },
						],
						onChange: setter( props, 'layout' ),
						__nextHasNoMarginBottom: true,
					} ),
					el( RangeControl, { label: __( 'Số thẻ', 'mxt' ), min: 1, max: 20, value: a.limit, onChange: setter( props, 'limit' ), __nextHasNoMarginBottom: true } ),
					el( SelectControl, { label: __( 'Chỉ tuyến đi từ', 'mxt' ), value: a.from, options: options( airportOptions(), __( 'Mọi điểm đi', 'mxt' ) ), onChange: setter( props, 'from' ), __nextHasNoMarginBottom: true } )
				)
			);
			if ( isSection ) {
				side = el( Fragment, null, side, linkTool( props, 'moreUrl', __( 'Liên kết "Xem tất cả chuyến"', 'mxt' ) ) );
			}
			var cards = preview( 'mxt/popular-routes', { layout: 'grid', limit: a.limit, from: a.from } );
			if ( ! isSection ) {
				return el( 'div', useBlockProps( { className: 'mxt-site mxt-ed' } ), side, cards );
			}
			return section( props, 'mxt-section', [ el( Fragment, { key: 'h' }, sectionHead( props, true, true, 'mxt-ic-sm' ) ), el( Fragment, { key: 'g' }, cards ) ], side );
		},
		save: saveNull,
	} );

	if ( wp.blocks.registerBlockVariation ) {
		wp.blocks.registerBlockVariation( 'mxt/popular-routes', {
			name: 'section',
			title: __( 'Đường bay phổ biến', 'mxt' ),
			description: __( 'Tiêu đề, mô tả, liên kết và lưới thẻ tuyến.', 'mxt' ),
			attributes: { layout: 'section' },
			isDefault: true,
			scope: [ 'inserter', 'transform' ],
			isActive: [ 'layout' ],
		} );
		wp.blocks.registerBlockVariation( 'mxt/popular-routes', {
			name: 'grid',
			title: __( 'Lưới thẻ tuyến', 'mxt' ),
			description: __( 'Chỉ các thẻ tuyến (không tiêu đề).', 'mxt' ),
			attributes: { layout: 'grid' },
			scope: [ 'inserter', 'transform' ],
			isActive: [ 'layout' ],
		} );
	}

	/* ---------------------------------------------------------------- Khuyến mãi. */

	register( 'mxt/promos', {
		edit: function ( props ) {
			var a = props.attributes;
			var isGrid = 'grid' === a.layout;
			var side = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Hiển thị', 'mxt' ) },
					el( SelectControl, {
						label: __( 'Kiểu', 'mxt' ),
						value: a.layout,
						options: [
							{ value: 'section', label: __( 'Section có tiêu đề (trang chủ)', 'mxt' ) },
							{ value: 'grid', label: __( 'Chỉ lưới thẻ (trang Khuyến mãi)', 'mxt' ) },
						],
						onChange: setter( props, 'layout' ),
						__nextHasNoMarginBottom: true,
					} ),
					el( SelectControl, {
						label: __( 'Cấp tiêu đề thẻ', 'mxt' ),
						value: String( a.cardLevel ),
						options: [
							{ value: '2', label: 'H2' },
							{ value: '3', label: 'H3' },
						],
						onChange: function ( v ) {
							props.setAttributes( { cardLevel: parseInt( v, 10 ) } );
						},
						__nextHasNoMarginBottom: true,
					} )
				),
				rulesPanel()
			);
			if ( ! isGrid ) {
				side = el( Fragment, null, side, linkTool( props, 'moreUrl', __( 'Liên kết "Xem khuyến mãi"', 'mxt' ) ) );
			}
			if ( isGrid ) {
				return el( 'div', useBlockProps( { className: 'mxt-site mxt-ed' } ), side, grid( 'mxt/promos', 'mxt/promo-card', 'wp-block-group mxt-promo-grid mxt-wide' ) );
			}
			return section( props, 'mxt-section mxt-alt', [ el( Fragment, { key: 'h' }, sectionHead( props, true, true, '' ) ), el( Fragment, { key: 'g' }, grid( 'mxt/promos', 'mxt/promo-card', 'wp-block-group mxt-promo-grid mxt-home-promos' ) ) ], side );
		},
		save: saveInner,
	} );

	register( 'mxt/promo-card', {
		edit: function ( props ) {
			var a = props.attributes;
			var level = 2 === parseInt( ( props.context || {} )[ 'mxt/cardLevel' ], 10 ) ? 'h2' : 'h3';
			var coupons = data.coupons || {};
			var couponMap = {};
			Object.keys( coupons ).forEach( function ( code ) {
				couponMap[ code ] = code.toUpperCase() + ' (' + coupons[ code ] + ')';
			} );
			return el(
				'article',
				useBlockProps( { className: 'wp-block-group mxt-card mxt-lift mxt-promo' } ),
				linkTool( props, 'url', __( 'Liên kết của thẻ', 'mxt' ) ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Thẻ khuyến mãi', 'mxt' ) },
						el( SelectControl, {
							label: __( 'Mã ưu đãi của thẻ', 'mxt' ),
							help: __( 'Muốn chữ hiện số tiền giảm của mã: đặt con trỏ trong chữ → nút "Chèn giá trị từ Cài đặt website" → "Số tiền giảm của mã …" (lấy từ WooCommerce → Mã ưu đãi).', 'mxt' ),
							value: a.coupon,
							options: options( couponMap, __( 'Không dùng', 'mxt' ) ),
							onChange: setter( props, 'coupon' ),
							__nextHasNoMarginBottom: true,
						} )
					),
					el( PanelBody, { title: __( 'Ảnh', 'mxt' ), initialOpen: false }, imagePanelControls( props ) ),
					rulesPanel()
				),
				el(
					'div',
					{ className: 'wp-block-group mxt-zoom' },
					imageField( props, 'medium_large', 'mxt-card-img' ),
					text( props, 'badge', 'p', 'mxt-badge-t mxt-badge-t-cta', __( 'Nhãn', 'mxt' ), PLAIN )
				),
				el(
					'div',
					{ className: 'wp-block-group mxt-card-body' },
					text( props, 'title', level, 'wp-block-heading mxt-promo-t', __( 'Tiêu đề thẻ', 'mxt' ), PLAIN ),
					text( props, 'text', 'p', '', __( 'Mô tả', 'mxt' ) ),
					text( props, 'code', 'p', 'mxt-code-chip', __( 'Mã (tuỳ chọn)', 'mxt' ), PLAIN ),
					text( props, 'cue', 'p', 'mxt-link-arrow', __( 'Xem chuyến', 'mxt' ), PLAIN )
				)
			);
		},
		save: saveNull,
	} );

	/* ---------------------------------------------------------------- Vì sao chọn, đánh giá, FAQ. */

	register( 'mxt/why', {
		edit: function ( props ) {
			var side = el( InspectorControls, null, rulesPanel() );
			return section( props, 'mxt-section', [
				el( 'div', { key: 'h', className: 'wp-block-group mxt-section-head' }, text( props, 'heading', 'h2', 'wp-block-heading', __( 'Tiêu đề section', 'mxt' ) ) ),
				el( Fragment, { key: 'g' }, grid( 'mxt/why', 'mxt/why-item', 'wp-block-group mxt-why' ) ),
			], side );
		},
		save: saveInner,
	} );

	register( 'mxt/why-item', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps( { className: 'wp-block-group mxt-why-item' } ),
				el(
					InspectorControls,
					null,
					el( PanelBody, { title: __( 'Biểu tượng', 'mxt' ) }, el( SelectControl, { label: __( 'Biểu tượng', 'mxt' ), value: props.attributes.icon, options: iconOptions(), onChange: setter( props, 'icon' ), __nextHasNoMarginBottom: true } ) )
				),
				el( 'p', { className: 'mxt-why-ico' }, ico( props.attributes.icon ) ),
				el(
					'div',
					{ className: 'wp-block-group' },
					text( props, 'title', 'h3', 'wp-block-heading', __( 'Tiêu đề lý do', 'mxt' ) ),
					text( props, 'text', 'p', '', __( 'Mô tả', 'mxt' ) )
				)
			);
		},
		save: saveNull,
	} );

	register( 'mxt/reviews', {
		edit: function ( props ) {
			return section( props, 'mxt-section mxt-alt', [
				el(
					'div',
					{ key: 'h', className: 'wp-block-group mxt-section-head' },
					text( props, 'heading', 'h2', 'wp-block-heading', __( 'Tiêu đề section', 'mxt' ) ),
					text( props, 'summary', 'p', 'mxt-rating-sum', __( 'Tóm tắt điểm đánh giá', 'mxt' ) )
				),
				el( Fragment, { key: 'g' }, grid( 'mxt/reviews', 'mxt/review', 'wp-block-group mxt-reviews' ) ),
			], null );
		},
		save: saveInner,
	} );

	register( 'mxt/review', {
		edit: function ( props ) {
			var a = props.attributes;
			var stars = [];
			var n = Math.max( 1, Math.min( 5, parseInt( a.stars, 10 ) || 5 ) );
			var words = String( a.name || '' ).replace( /<[^>]*>/g, '' ).trim().split( /\s+/ );
			var initial = ( words[ words.length - 1 ] || '' ).charAt( 0 ).toUpperCase();
			for ( var i = 0; i < n; i++ ) {
				stars.push( el( Fragment, { key: i }, ico( 'star' ) ) );
			}
			return el(
				'div',
				useBlockProps( { className: 'wp-block-group mxt-card mxt-review' } ),
				el(
					InspectorControls,
					null,
					el( PanelBody, { title: __( 'Nhận xét', 'mxt' ) }, el( RangeControl, { label: __( 'Số sao', 'mxt' ), min: 1, max: 5, value: n, onChange: setter( props, 'stars' ), __nextHasNoMarginBottom: true } ) )
				),
				el( 'p', { className: 'mxt-stars' }, stars ),
				el( 'blockquote', { className: 'wp-block-quote' }, text( props, 'quote', 'p', '', __( 'Lời nhận xét', 'mxt' ) ) ),
				el(
					'p',
					{ className: 'mxt-who' },
					el( 'span', { className: 'mxt-avatar', 'aria-hidden': 'true' }, initial ),
					el(
						'span',
						null,
						text( props, 'name', 'strong', '', __( 'Tên khách', 'mxt' ), PLAIN ),
						text( props, 'city', 'span', 'mxt-muted', __( 'Thành phố', 'mxt' ), PLAIN )
					)
				)
			);
		},
		save: saveNull,
	} );

	register( 'mxt/faq', {
		edit: function ( props ) {
			var side = el( InspectorControls, null, rulesPanel() );
			return section( props, 'mxt-section', [
				el( 'div', { key: 'h', className: 'wp-block-group mxt-section-head' }, text( props, 'heading', 'h2', 'wp-block-heading', __( 'Tiêu đề section', 'mxt' ) ) ),
				el( Fragment, { key: 'g' }, grid( 'mxt/faq', 'mxt/faq-item', 'wp-block-group mxt-faq', 'div', 'vertical' ) ),
			], side );
		},
		save: saveInner,
	} );

	register( 'mxt/faq-item', {
		edit: function ( props ) {
			var stop = function ( e ) {
				// Gõ chữ trong dòng hỏi không được đóng/mở câu hỏi.
				if ( 'click' === e.type || ' ' === e.key || 'Enter' === e.key ) {
					e.preventDefault();
				}
			};
			return el(
				'details',
				useBlockProps( { className: 'wp-block-details mxt-faq-item', open: true } ),
				el(
					InspectorControls,
					null,
					el( PanelBody, { title: __( 'Câu hỏi', 'mxt' ) }, el( ToggleControl, { label: __( 'Mở sẵn khi tải trang', 'mxt' ), checked: !! props.attributes.open, onChange: setter( props, 'open' ), __nextHasNoMarginBottom: true } ) )
				),
				el( 'summary', { onClick: stop, onKeyUp: stop }, text( props, 'question', 'span', '', __( 'Câu hỏi', 'mxt' ), PLAIN ), ico( 'chevron-down' ) ),
				text( props, 'answer', 'p', 'mxt-faq-a', __( 'Câu trả lời', 'mxt' ) )
			);
		},
		save: saveNull,
	} );

	/* ---------------------------------------------------------------- Bản tin, liên hệ, form. */

	var MSG_NEWSLETTER = __( 'Dải bản tin dùng chung cho mọi trang: tiêu đề, mô tả và ảnh sửa ở Mây Xanh → Cài đặt website (mục Dải bản tin).', 'mxt' );
	var MSG_CONTACT = __( 'Hotline, email, giờ làm việc, địa chỉ và danh sách chủ đề của form đọc từ Mây Xanh → Cài đặt website.', 'mxt' );

	register( 'mxt/newsletter', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps( { className: 'mxt-site mxt-ed' } ),
				el(
					InspectorControls,
					null,
					settingsPanel( MSG_NEWSLETTER ),
					el(
						PanelBody,
						{ title: __( 'Hiển thị', 'mxt' ) },
						el( ToggleControl, { label: __( 'Ảnh nền', 'mxt' ), checked: !! a.showImage, onChange: setter( props, 'showImage' ), __nextHasNoMarginBottom: true } ),
						el( ToggleControl, { label: __( 'Dòng mô tả', 'mxt' ), checked: !! a.showText, onChange: setter( props, 'showText' ), __nextHasNoMarginBottom: true } )
					)
				),
				settingsNotice( MSG_NEWSLETTER ),
				preview( 'mxt/newsletter', a )
			);
		},
		save: saveNull,
	} );

	register( 'mxt/contact', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps( { className: 'mxt-site mxt-ed' } ),
				el(
					InspectorControls,
					null,
					settingsPanel( MSG_CONTACT ),
					el( PanelBody, { title: __( 'Hiển thị', 'mxt' ) }, el( ToggleControl, { label: __( '4 thẻ thông tin liên hệ', 'mxt' ), checked: !! a.showInfo, onChange: setter( props, 'showInfo' ), __nextHasNoMarginBottom: true } ) )
				),
				settingsNotice( MSG_CONTACT ),
				el(
					'div',
					{ className: 'wp-block-group mxt-wide mxt-contact-grid' },
					a.showInfo ? preview( 'mxt/contact-info', {} ) : null,
					el(
						'div',
						{ className: 'wp-block-group mxt-panel mxt-contact-form' },
						text( props, 'heading', 'h2', 'wp-block-heading', __( 'Tiêu đề khung form', 'mxt' ) ),
						text( props, 'intro', 'p', '', __( 'Lời dẫn', 'mxt' ) ),
						preview( 'mxt/contact-form', {} )
					)
				)
			);
		},
		save: saveNull,
	} );

	[
		[ 'mxt/contact-info', __( 'Hotline, email, giờ làm việc, địa chỉ đọc từ Mây Xanh → Cài đặt website.', 'mxt' ) ],
		[ 'mxt/contact-form', __( 'Chủ đề và thông báo gửi thành công sửa ở Mây Xanh → Cài đặt website; tin nhắn lưu ở Mây Xanh → Liên hệ.', 'mxt' ) ],
		[ 'mxt/newsletter-form', __( 'Email đăng ký lưu ở Mây Xanh → Bản tin; thông báo thành công sửa ở Cài đặt website.', 'mxt' ) ],
		[ 'mxt/lookup-form', '' ],
	].forEach( function ( item ) {
		register( item[ 0 ], {
			edit: function () {
				return el(
					'div',
					useBlockProps( { className: 'mxt-site mxt-ed' } ),
					item[ 1 ] ? el( InspectorControls, null, settingsPanel( item[ 1 ] ) ) : null,
					item[ 1 ] ? settingsNotice( item[ 1 ] ) : null,
					preview( item[ 0 ], {} )
				);
			},
			save: saveNull,
		} );
	} );
} )( window.wp, window.mxtBlocks );
