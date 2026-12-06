<?php
/**
 * Khối "Mây Xanh" tự viết (QC-BACKEND BE-MXT-08, quyết định A5 của chủ dự án): thay 8 block pattern + synced pattern.
 *
 * - Mỗi khối đăng ký bằng `blocks/<tên>/block.json` (apiVersion 3, nhóm "Mây Xanh", `supports.html` false) + render PHP
 *   bên dưới + editor dùng chung `assets/js/blocks.js` (JS thuần, không cần build).
 * - Khối section (hero, đường bay phổ biến, khuyến mãi, lý do, đánh giá, FAQ, liên hệ) là khối động: `save()` trả
 *   `InnerBlocks.Content` (khi có khối con) hoặc null; chữ lưu trong thuộc tính và sửa trực tiếp trên khung soạn thảo.
 * - Render dựng lại ĐÚNG markup block lõi mà các pattern cũ in ra (group/heading/paragraph/image/list/details/quote…)
 *   rồi `do_blocks()` – nên DOM/class, CSS lõi, bộ lọc ảnh hero (LCP) và aria-labelledby giữ nguyên từng điểm ảnh.
 * - Mục lặp là khối cha + khối con (`parent`): chip hero, thẻ khuyến mãi, lý do, nhận xét, câu hỏi FAQ.
 * - Dải bản tin `mxt/newsletter` dùng chung: KHÔNG có nội dung riêng, đọc Mây Xanh → Cài đặt website.
 * - Form và phần động: `mxt/search-form`, `mxt/popular-routes`, `mxt/contact-form`, `mxt/newsletter-form`,
 *   `mxt/lookup-form`, `mxt/contact-info` (gọi lại hàm của shortcode; shortcode vẫn giữ).
 * - Số liệu trong chữ (giữ chỗ, thuế phí, % trẻ em/em bé, số tiền giảm của mã) là ô giá trị `mxt/setting-token`
 *   (includes/setting-tokens.php): trình soạn thảo hiện giá trị, trang công khai thay bằng giá trị mới nhất. Mã cũ
 *   [mxt_hold], [mxt_tax]… và [mxt_icon …] vẫn chạy (do_shortcode của the_content xử lý).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tên các khối (thư mục trong `blocks/`).
 *
 * @return string[]
 */
function mxt_block_names() {
	return array( 'hero', 'hero-chip', 'search-form', 'route-badge', 'popular-routes', 'promos', 'promo-card', 'why', 'why-item', 'reviews', 'review', 'faq', 'faq-item', 'newsletter', 'contact', 'contact-info', 'contact-form', 'newsletter-form', 'lookup-form' );
}

/**
 * Nhóm khối "Mây Xanh" (đầu danh sách trình chèn).
 *
 * @param array $categories Nhóm hiện có.
 * @return array
 */
function mxt_block_category( $categories ) {
	foreach ( $categories as $category ) {
		if ( isset( $category['slug'] ) && 'mxt' === $category['slug'] ) {
			return $categories;
		}
	}
	array_unshift(
		$categories,
		array(
			'slug'  => 'mxt',
			'title' => __( 'Mây Xanh', 'mxt' ),
			'icon'  => null,
		)
	);
	return $categories;
}
add_filter( 'block_categories_all', 'mxt_block_category' );

/**
 * Nội dung bên trong thẻ <svg> của các biểu tượng (cho editor vẽ icon giống trang thật, không cần sprite).
 *
 * @return array<string, string>
 */
function mxt_block_icon_paths() {
	$out = array();
	foreach ( MXT_ICONS as $name ) {
		$file = MXT_BOOKING_DIR . 'assets/icons/' . $name . '.svg';
		$svg  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp cục bộ của plugin.
		if ( 1 === preg_match( '#<svg[^>]*>(.*)</svg>#s', $svg, $m ) ) {
			$out[ $name ] = wp_kses( $m[1], mxt_svg_kses() );
		}
	}
	return $out;
}

/**
 * Đăng ký script/style editor và các khối.
 *
 * @return void
 */
function mxt_blocks_register() {
	$ver = MXT_BOOKING_VERSION . '.' . (string) filemtime( MXT_BOOKING_DIR . 'assets/js/blocks.js' );
	wp_register_script(
		'mxt-blocks',
		MXT_BOOKING_URL . 'assets/js/blocks.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-data', 'wp-core-data', 'wp-url' ),
		$ver,
		true
	);
	wp_set_script_translations( 'mxt-blocks', 'mxt', MXT_BOOKING_DIR . 'languages' );
	// CSS của form/thẻ tuyến cho khung soạn thảo (trang thật nạp các tệp này theo trang).
	$css = MXT_BOOKING_URL . 'assets/css/';
	wp_register_style( 'mxt-blocks-forms', $css . 'forms.css', array(), MXT_BOOKING_VERSION );
	wp_register_style( 'mxt-blocks-search', $css . 'search-form.css', array(), MXT_BOOKING_VERSION );
	wp_register_style( 'mxt-blocks-routes', $css . 'routes.css', array(), MXT_BOOKING_VERSION );
	wp_register_style( 'mxt-blocks-editor', $css . 'blocks-editor.css', array( 'mxt-blocks-forms', 'mxt-blocks-search', 'mxt-blocks-routes' ), MXT_BOOKING_VERSION . '.' . (string) filemtime( MXT_BOOKING_DIR . 'assets/css/blocks-editor.css' ) );

	foreach ( mxt_block_names() as $name ) {
		register_block_type(
			MXT_BOOKING_DIR . 'blocks/' . $name,
			array( 'render_callback' => 'mxt_block_render_' . str_replace( '-', '_', $name ) )
		);
	}
}
add_action( 'init', 'mxt_blocks_register' );

/**
 * Dữ liệu cho editor: biểu tượng, sân bay, mã ưu đãi, đường dẫn trang cài đặt. Chỉ in khi trình soạn thảo nạp script.
 *
 * @return void
 */
function mxt_blocks_editor_data() {
	$coupons = array();
	if ( function_exists( 'wc_get_coupon_id_by_code' ) ) {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$code             = (string) get_the_title( $id );
			$coupons[ $code ] = mxt_format_vnd( function_exists( 'mxt_promo_amount' ) ? (int) mxt_promo_amount( $code, true ) : 0 );
		}
	}
	$airports = array();
	foreach ( mxt_airports() as $code => $airport ) {
		$airports[ $code ] = $airport['city'];
	}
	$data = array(
		'icons'       => mxt_block_icon_paths(),
		'iconNames'   => MXT_ICONS,
		'airports'    => $airports,
		'coupons'     => $coupons,
		'settingsUrl' => admin_url( 'admin.php?page=mxt-settings' ),
		'templates'   => mxt_block_editor_templates(),
	);
	wp_add_inline_script( 'mxt-blocks', 'window.mxtBlocks = ' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . ';', 'before' );
}
add_action( 'enqueue_block_editor_assets', 'mxt_blocks_editor_data' );

// ------------------------------------------------------------
// Tiện ích dựng markup block lõi.
// ------------------------------------------------------------

/**
 * Thẻ nội dòng được phép trong chữ của khối (RichText).
 *
 * @return array<string, array<string, bool>>
 */
function mxt_block_inline_tags() {
	return array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'br'     => array(),
		'span'   => array( 'class' => true ),
		'code'   => array(),
		'mark'   => array( 'class' => true ),
		's'      => array(),
		'sub'    => array(),
		'sup'    => array(),
	);
}

/**
 * Làm sạch chữ RichText: bỏ chú thích HTML (không để lọt dấu phân cách khối), thay ô giá trị (`mxt-token`,
 * includes/setting-tokens.php) bằng giá trị hiện tại, chỉ giữ thẻ nội dòng an toàn.
 *
 * @param mixed  $value  Giá trị thuộc tính.
 * @param string $coupon Mã ưu đãi cho ô "số tiền giảm" không ghi mã (thẻ khuyến mãi).
 * @return string
 */
function mxt_block_rich( $value, $coupon = '' ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = (string) preg_replace( '/<!--.*?(-->|$)/s', '', $value );
	return trim( wp_kses( mxt_token_replace( $value, $coupon ), mxt_block_inline_tags() ) );
}

/**
 * Chữ thuần (nhãn nút, mã…): bỏ mọi thẻ, giữ thực thể HTML.
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function mxt_block_plain( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	return trim( wp_kses( mxt_token_replace( (string) preg_replace( '/<!--.*?(-->|$)/s', '', $value ) ), array() ) );
}

/**
 * Thuộc tính chuỗi của khối (đã gộp mặc định của block.json).
 *
 * @param array  $attrs Thuộc tính.
 * @param string $key   Khóa.
 * @return string
 */
function mxt_block_attr( $attrs, $key ) {
	return isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) ? $attrs[ $key ] : '';
}

/**
 * ID HTML duy nhất trong trang: lần đầu dùng đúng `$base` (giữ neo cũ như #mxt-hero), lần sau thêm hậu tố -2, -3…
 *
 * @param string $base ID gốc.
 * @return string
 */
function mxt_block_id( $base ) {
	static $used = array();
	$base        = sanitize_html_class( $base );
	if ( ! isset( $used[ $base ] ) ) {
		$used[ $base ] = 1;
		return $base;
	}
	++$used[ $base ];
	return $base . '-' . $used[ $base ];
}

/**
 * Markup một block (comment phân cách + HTML).
 *
 * @param string $name         Tên khối, vd `group`, `mxt/search-form`.
 * @param array  $attrs Thuộc tính.
 * @param string $html         HTML bên trong ('' + $self_closing = khối tự đóng).
 * @param bool   $self_closing Khối tự đóng.
 * @return string
 */
function mxt_block_markup( $name, array $attrs, $html = '', $self_closing = false ) {
	$json = $attrs ? ' ' . serialize_block_attributes( $attrs ) : '';
	if ( $self_closing ) {
		return '<!-- wp:' . $name . $json . ' /-->';
	}
	return '<!-- wp:' . $name . $json . ' -->' . "\n" . $html . "\n" . '<!-- /wp:' . $name . ' -->';
}

/**
 * Block Group.
 *
 * @param string $classes Class (không gồm wp-block-group).
 * @param string $inner   Nội dung (markup block con).
 * @param string $tag     div | section | article.
 * @param string $id      ID HTML ('' = không).
 * @return string
 */
function mxt_block_group( $classes, $inner, $tag = 'div', $id = '' ) {
	$attrs = array();
	if ( 'div' !== $tag ) {
		$attrs['tagName'] = $tag;
	}
	if ( '' !== $classes ) {
		$attrs['className'] = $classes;
	}
	$open = '<' . $tag . ' class="wp-block-group' . ( '' !== $classes ? ' ' . esc_attr( $classes ) : '' ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
	return mxt_block_markup( 'group', $attrs, $open . $inner . '</' . $tag . '>' );
}

/**
 * Block Heading.
 *
 * @param string $html    Chữ (đã làm sạch).
 * @param int    $level   1–6.
 * @param string $id      ID ('' = không).
 * @param string $classes Class thêm.
 * @return string
 */
function mxt_block_heading( $html, $level = 2, $id = '', $classes = '' ) {
	$level = max( 1, min( 6, (int) $level ) );
	$attrs = array();
	if ( 2 !== $level ) {
		$attrs['level'] = $level;
	}
	if ( '' !== $classes ) {
		$attrs['className'] = $classes;
	}
	return mxt_block_markup( 'heading', $attrs, '<h' . $level . ' class="wp-block-heading' . ( '' !== $classes ? ' ' . esc_attr( $classes ) : '' ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . $html . '</h' . $level . '>' );
}

/**
 * Block Paragraph.
 *
 * @param string $html    Chữ (đã làm sạch).
 * @param string $classes Class.
 * @return string
 */
function mxt_block_paragraph( $html, $classes = '' ) {
	$attrs = '' !== $classes ? array( 'className' => $classes ) : array();
	return mxt_block_markup( 'paragraph', $attrs, '<p' . ( '' !== $classes ? ' class="' . esc_attr( $classes ) . '"' : '' ) . '>' . $html . '</p>' );
}

/**
 * Block Image theo ID ảnh Thư viện (URL dự phòng khi chưa có ảnh). Bộ lọc `render_block_core/image` của
 * includes/patterns.php đặt fetchpriority/lazy/srcset/sizes theo class (mxt-hero-img, mxt-card-img, mxt-nl-img).
 *
 * @param int    $id       ID ảnh.
 * @param string $fallback URL dự phòng.
 * @param string $alt      Alt.
 * @param string $size     Cỡ ảnh.
 * @param string $classes  Class của figure.
 * @return string '' nếu không có ảnh.
 */
function mxt_block_image( $id, $fallback, $alt, $size, $classes ) {
	$id  = (int) $id;
	$src = $id && wp_attachment_is_image( $id ) ? ( 'full' === $size ? wp_get_attachment_image_url( $id, 'full' ) : wp_get_attachment_image_url( $id, $size ) ) : false;
	if ( ! $src ) {
		$id  = 0;
		$src = $fallback;
	}
	if ( ! $src ) {
		return '';
	}
	$attrs = array(
		'sizeSlug'        => $size,
		'linkDestination' => 'none',
		'className'       => $classes,
	);
	if ( $id ) {
		$attrs = array( 'id' => $id ) + $attrs;
	}
	return mxt_block_markup(
		'image',
		$attrs,
		'<figure class="wp-block-image size-' . esc_attr( $size ) . ' ' . esc_attr( $classes ) . '"><img src="' . esc_url( wp_make_link_relative( (string) $src ) ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/></figure>'
	);
}

/**
 * Dòng "Xem tất cả …" ở đầu section (đoạn văn class mxt-more chứa liên kết + mũi tên).
 *
 * @param string $text  Chữ.
 * @param string $url   Liên kết.
 * @param string $after Markup sau chữ (biểu tượng).
 * @return string '' khi thiếu chữ hoặc liên kết.
 */
function mxt_block_more_link( $text, $url, $after ) {
	if ( '' === $text || '' === $url ) {
		return '';
	}
	return mxt_block_paragraph( '<a href="' . esc_url( $url ) . '">' . $text . $after . '</a>', 'mxt-more' );
}

/**
 * Đầu section: tiêu đề h2 (+ mô tả) bên trái, liên kết "xem thêm" bên phải.
 *
 * @param string $heading Tiêu đề.
 * @param string $id      ID tiêu đề.
 * @param string $intro   Mô tả.
 * @param string $more    Markup liên kết xem thêm.
 * @return string
 */
function mxt_block_section_head( $heading, $id, $intro, $more ) {
	$title = ( '' !== $heading ? mxt_block_heading( $heading, 2, $id ) : '' ) . ( '' !== $intro ? "\n\n" . mxt_block_paragraph( $intro ) : '' );
	if ( '' === $title && '' === $more ) {
		return '';
	}
	return mxt_block_group( 'mxt-section-head', mxt_block_group( '', $title ) . ( '' !== $more ? "\n\n" . $more : '' ) );
}

/**
 * Dựng markup block lõi rồi render (bộ lọc render_block và the_content xử lý như nội dung trang thường). Xem trước trong
 * trình soạn thảo (REST block-renderer, không qua the_content) → tự chạy shortcode ([mxt_icon], form…).
 *
 * @param string $markup Markup block.
 * @return string
 */
function mxt_block_do( $markup ) {
	if ( '' === $markup ) {
		return '';
	}
	$html = do_blocks( $markup );
	return defined( 'REST_REQUEST' ) && REST_REQUEST ? do_shortcode( $html ) : $html;
}

/**
 * Thuộc tính của khối con (WP_Block) theo thứ tự, chỉ khối có tên đúng.
 *
 * @param WP_Block|null $block Khối cha.
 * @param string        $name  Tên khối con.
 * @return array<int, array>
 */
function mxt_block_children( $block, $name ) {
	$out = array();
	if ( $block instanceof WP_Block && $block->inner_blocks ) {
		foreach ( $block->inner_blocks as $child ) {
			if ( $child instanceof WP_Block && $name === $child->name ) {
				$out[] = (array) $child->attributes;
			}
		}
	}
	return $out;
}

// ------------------------------------------------------------
// Hero.
// ------------------------------------------------------------

/**
 * Markup lõi của hero (dùng chung cho render và dự phòng của theme).
 *
 * @param array $a     Thuộc tính khối mxt/hero.
 * @param array $chips Danh sách [icon, text].
 * @return string
 */
function mxt_block_hero_markup( array $a, array $chips ) {
	$alt      = mxt_block_plain( mxt_block_attr( $a, 'imageAlt' ) );
	$priority = ! isset( $a['priority'] ) || ! empty( $a['priority'] );
	$fallback = mxt_block_attr( $a, 'imageUrl' );
	$image    = mxt_block_image( isset( $a['imageId'] ) ? (int) $a['imageId'] : 0, $fallback, $alt, 'full', $priority ? 'mxt-hero-img' : 'mxt-hero-img mxt-img-lazy' );
	$badge    = '';
	if ( ! empty( $a['showBadge'] ) ) {
		$badge = mxt_block_markup(
			'mxt/route-badge',
			array(
				'from'  => strtoupper( substr( mxt_block_plain( mxt_block_attr( $a, 'badgeFrom' ) ), 0, 3 ) ),
				'to'    => strtoupper( substr( mxt_block_plain( mxt_block_attr( $a, 'badgeTo' ) ), 0, 3 ) ),
				'label' => mxt_block_plain( mxt_block_attr( $a, 'badgeLabel' ) ),
			),
			'',
			true
		);
	}
	$media = ( '' !== $image || '' !== $badge ) ? mxt_block_group( 'mxt-hero-media', $image . ( '' !== $badge ? "\n\n" . $badge : '' ) ) : '';

	$copy    = array();
	$eyebrow = mxt_block_rich( mxt_block_attr( $a, 'eyebrow' ) );
	if ( '' !== $eyebrow ) {
		$copy[] = mxt_block_paragraph( '[mxt_icon name="plane" class="mxt-ic-sm"]' . $eyebrow, 'mxt-eyebrow' );
	}
	$heading = mxt_block_rich( mxt_block_attr( $a, 'heading' ) );
	if ( '' !== $heading ) {
		$copy[] = mxt_block_heading( $heading, 1, mxt_block_id( 'mxt-hero-h' ) );
	}
	$lead = mxt_block_rich( mxt_block_attr( $a, 'lead' ) );
	if ( '' !== $lead ) {
		$copy[] = mxt_block_paragraph( $lead, 'mxt-lead' );
	}
	$items = array();
	foreach ( $chips as $chip ) {
		$text = mxt_block_rich( mxt_block_attr( $chip, 'text' ) );
		if ( '' === $text ) {
			continue;
		}
		$icon    = sanitize_key( mxt_block_attr( $chip, 'icon' ) );
		$items[] = mxt_block_markup( 'list-item', array(), '<li>' . ( in_array( $icon, MXT_ICONS, true ) ? '[mxt_icon name="' . $icon . '"]' : '' ) . $text . '</li>' );
	}
	if ( $items ) {
		$copy[] = mxt_block_markup( 'list', array( 'className' => 'mxt-chips mxt-chips-d' ), '<ul class="wp-block-list mxt-chips mxt-chips-d">' . implode( "\n\n", $items ) . '</ul>' );
	}
	$grid = mxt_block_group( 'mxt-hero-grid', $media . ( '' !== $media ? "\n\n" : '' ) . mxt_block_group( 'mxt-hero-copy', implode( "\n\n", $copy ) ) );
	$form = '';
	if ( ! isset( $a['showSearch'] ) || ! empty( $a['showSearch'] ) ) {
		$form = "\n\n" . mxt_block_group(
			'mxt-hero-form',
			mxt_block_markup(
				'mxt/search-form',
				array(
					'note'       => mxt_block_attr( $a, 'searchNote' ),
					'buttonText' => mxt_block_attr( $a, 'searchButton' ),
				),
				'',
				true
			)
		);
	}
	return mxt_block_group( 'mxt-hero', mxt_block_group( 'mxt-container', $grid . $form ), 'section', mxt_block_id( 'mxt-hero' ) );
}

/**
 * Render mxt/hero.
 *
 * @param array    $attributes Thuộc tính.
 * @param string   $content    HTML khối con (không dùng: chip dựng từ thuộc tính khối con).
 * @param WP_Block $block      Khối.
 * @return string
 */
function mxt_block_render_hero( $attributes, $content = '', $block = null ) {
	return mxt_block_do( mxt_block_hero_markup( (array) $attributes, mxt_block_children( $block, 'mxt/hero-chip' ) ) );
}

/**
 * Render mxt/hero-chip: khối cha dựng chip từ thuộc tính.
 *
 * @return string
 */
function mxt_block_render_hero_chip() {
	return '';
}

/**
 * Render mxt/route-badge (huy hiệu "Giá tốt hôm nay" trên ảnh hero).
 *
 * @param array $attributes Thuộc tính.
 * @return string
 */
function mxt_block_render_route_badge( $attributes ) {
	return mxt_core_route_badge_html( mxt_block_attr( $attributes, 'from' ), mxt_block_attr( $attributes, 'to' ), mxt_block_plain( mxt_block_attr( $attributes, 'label' ) ) );
}

/**
 * Render mxt/search-form: form tìm chuyến (hàm của shortcode [mxt_search_form]); chữ ghi chú + nút sửa được.
 *
 * @param array $attributes Thuộc tính.
 * @return string
 */
function mxt_block_render_search_form( $attributes ) {
	return mxt_core_search_form_shortcode(
		array(
			'compact' => ! empty( $attributes['compact'] ) ? '1' : '0',
			'note'    => mxt_block_plain( mxt_block_attr( $attributes, 'note' ) ),
			'button'  => mxt_block_plain( mxt_block_attr( $attributes, 'buttonText' ) ),
		)
	);
}

// ------------------------------------------------------------
// Đường bay phổ biến.
// ------------------------------------------------------------

/**
 * Render mxt/popular-routes. `layout` = section (tiêu đề, mô tả, liên kết + lưới thẻ) | grid (chỉ lưới thẻ – cách
 * dùng cũ, giữ tương thích nội dung đã có).
 *
 * @param array $attributes Thuộc tính.
 * @return string
 */
function mxt_block_render_popular_routes( $attributes ) {
	$a     = (array) $attributes;
	$limit = isset( $a['limit'] ) ? max( 1, min( 20, (int) $a['limit'] ) ) : 8;
	$from  = strtoupper( substr( mxt_block_plain( mxt_block_attr( $a, 'from' ) ), 0, 3 ) );
	if ( 'section' !== mxt_block_attr( $a, 'layout' ) ) {
		return mxt_core_popular_routes_shortcode(
			array(
				'limit' => (string) $limit,
				'from'  => $from,
			)
		);
	}
	$grid_attrs = array( 'limit' => $limit );
	if ( '' !== $from ) {
		$grid_attrs['from'] = $from;
	}
	$more = mxt_block_more_link( mxt_block_rich( mxt_block_attr( $a, 'moreText' ) ), mxt_block_attr( $a, 'moreUrl' ), '[mxt_icon name="arrow-right" class="mxt-ic-sm"]' );
	$head = mxt_block_section_head( mxt_block_rich( mxt_block_attr( $a, 'heading' ) ), mxt_block_id( 'mxt-routes-h' ), mxt_block_rich( mxt_block_attr( $a, 'intro' ) ), $more );
	$body = ( '' !== $head ? $head . "\n\n" : '' ) . mxt_block_markup( 'mxt/popular-routes', $grid_attrs, '', true );
	return mxt_block_do( mxt_block_group( 'mxt-section', mxt_block_group( 'mxt-container', $body ), 'section', mxt_block_id( 'mxt-routes' ) ) );
}

// ------------------------------------------------------------
// Khuyến mãi.
// ------------------------------------------------------------

/**
 * Markup một thẻ khuyến mãi (khối con mxt/promo-card).
 *
 * @param array $c     Thuộc tính thẻ.
 * @param int   $level Cấp tiêu đề (2 ở trang Khuyến mãi, 3 ở trang chủ).
 * @return string
 */
function mxt_block_promo_card_markup( array $c, $level ) {
	$coupon = strtolower( preg_replace( '/[^A-Za-z0-9]/', '', mxt_block_attr( $c, 'coupon' ) ) );
	$amount = static function ( $html ) use ( $coupon ) {
		// [mxt_promo_amount] không có code → số tiền của mã chọn cho thẻ.
		return '' !== $coupon ? str_replace( '[mxt_promo_amount]', '[mxt_promo_amount code="' . $coupon . '"]', $html ) : $html;
	};
	$badge  = $amount( mxt_block_rich( mxt_block_attr( $c, 'badge' ), $coupon ) );
	$title  = $amount( mxt_block_rich( mxt_block_attr( $c, 'title' ), $coupon ) );
	$text   = $amount( mxt_block_rich( mxt_block_attr( $c, 'text' ), $coupon ) );
	$code   = mxt_block_plain( mxt_block_attr( $c, 'code' ) );
	$cue    = mxt_block_plain( mxt_block_attr( $c, 'cue' ) );
	$url    = mxt_block_attr( $c, 'url' );
	$image  = mxt_block_image( isset( $c['imageId'] ) ? (int) $c['imageId'] : 0, mxt_block_attr( $c, 'imageUrl' ), mxt_block_plain( mxt_block_attr( $c, 'imageAlt' ) ), 'medium_large', 'mxt-card-img' );
	$media  = '' !== $image || '' !== $badge ? mxt_block_group( 'mxt-zoom', $image . ( '' !== $badge ? "\n\n" . mxt_block_paragraph( $badge, 'mxt-badge-t mxt-badge-t-cta' ) : '' ) ) : '';
	$body   = array();
	if ( '' !== $title ) {
		$body[] = mxt_block_heading( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $title . '</a>' : $title, $level, '', 'mxt-promo-t' );
	}
	if ( '' !== $text ) {
		$body[] = mxt_block_paragraph( $text );
	}
	if ( '' !== $code ) {
		$body[] = mxt_block_paragraph( $code, 'mxt-code-chip' );
	}
	if ( '' !== $cue ) {
		$body[] = mxt_block_paragraph( $cue, 'mxt-link-arrow' );
	}
	return mxt_block_group( 'mxt-card mxt-lift mxt-promo mxt-reveal', $media . ( '' !== $media ? "\n\n" : '' ) . mxt_block_group( 'mxt-card-body', implode( "\n\n", $body ) ), 'article' );
}

/**
 * Render mxt/promos. `layout` = section (trang chủ: tiêu đề + lưới, nền xen kẽ) | grid (trang Khuyến mãi: chỉ lưới
 * rộng, tiêu đề thẻ h2).
 *
 * @param array    $attributes Thuộc tính.
 * @param string   $content    HTML khối con (không dùng).
 * @param WP_Block $block      Khối.
 * @return string
 */
function mxt_block_render_promos( $attributes, $content = '', $block = null ) {
	$a     = (array) $attributes;
	$grid  = 'grid' === mxt_block_attr( $a, 'layout' );
	$level = isset( $a['cardLevel'] ) && 2 === (int) $a['cardLevel'] ? 2 : 3;
	$cards = array();
	foreach ( mxt_block_children( $block, 'mxt/promo-card' ) as $card ) {
		$cards[] = mxt_block_promo_card_markup( $card, $level );
	}
	if ( $grid ) {
		return mxt_block_do( mxt_block_group( 'mxt-promo-grid mxt-wide', implode( "\n\n", $cards ) ) );
	}
	$more = mxt_block_more_link( mxt_block_rich( mxt_block_attr( $a, 'moreText' ) ), mxt_block_attr( $a, 'moreUrl' ), ' [mxt_icon name="arrow-right"]' );
	$head = mxt_block_section_head( mxt_block_rich( mxt_block_attr( $a, 'heading' ) ), mxt_block_id( 'mxt-promos-h' ), mxt_block_rich( mxt_block_attr( $a, 'intro' ) ), $more );
	$body = ( '' !== $head ? $head . "\n\n" : '' ) . mxt_block_group( 'mxt-promo-grid mxt-home-promos', implode( "\n\n", $cards ) );
	return mxt_block_do( mxt_block_group( 'mxt-section mxt-alt', mxt_block_group( 'mxt-container', $body ), 'section', mxt_block_id( 'mxt-promos' ) ) );
}

/**
 * Render mxt/promo-card: khối cha dựng thẻ từ thuộc tính.
 *
 * @return string
 */
function mxt_block_render_promo_card() {
	return '';
}

// ------------------------------------------------------------
// Vì sao chọn, đánh giá, FAQ.
// ------------------------------------------------------------

/**
 * Section có đầu đơn giản (chỉ tiêu đề h2 + phần phụ) bao quanh một lưới mục.
 *
 * @param string $section_class Class section.
 * @param string $id_base       Gốc ID (section; tiêu đề thêm -h).
 * @param string $heading       Tiêu đề.
 * @param string $head_extra    Markup thêm trong đầu section (sau tiêu đề).
 * @param string $list_class    Class lưới.
 * @param array  $items         Markup từng mục.
 * @return string
 */
function mxt_block_simple_section( $section_class, $id_base, $heading, $head_extra, $list_class, array $items ) {
	$head = ( '' !== $heading ? mxt_block_heading( $heading, 2, mxt_block_id( $id_base . '-h' ) ) : '' ) . ( '' !== $head_extra ? "\n\n" . $head_extra : '' );
	$body = ( '' !== $head ? mxt_block_group( 'mxt-section-head', $head ) . "\n\n" : '' ) . mxt_block_group( $list_class, "\n" . implode( "\n", $items ) . "\n" );
	return mxt_block_group( $section_class, mxt_block_group( 'mxt-container', $body ), 'section', mxt_block_id( $id_base ) );
}

/**
 * Render mxt/why ("Vì sao chọn Mây Xanh").
 *
 * @param array    $attributes Thuộc tính.
 * @param string   $content    HTML khối con (không dùng).
 * @param WP_Block $block      Khối.
 * @return string
 */
function mxt_block_render_why( $attributes, $content = '', $block = null ) {
	$items = array();
	foreach ( mxt_block_children( $block, 'mxt/why-item' ) as $item ) {
		$title = mxt_block_rich( mxt_block_attr( $item, 'title' ) );
		$text  = mxt_block_rich( mxt_block_attr( $item, 'text' ) );
		if ( '' === $title && '' === $text ) {
			continue;
		}
		$icon    = sanitize_key( mxt_block_attr( $item, 'icon' ) );
		$inner   = ( '' !== $title ? mxt_block_heading( $title, 3 ) : '' ) . ( '' !== $text ? "\n\n" . mxt_block_paragraph( $text ) : '' );
		$items[] = mxt_block_group( 'mxt-why-item mxt-reveal', ( in_array( $icon, MXT_ICONS, true ) ? mxt_block_paragraph( '[mxt_icon name="' . $icon . '"]', 'mxt-why-ico' ) . "\n\n" : '' ) . mxt_block_group( '', $inner ) );
	}
	return mxt_block_do( mxt_block_simple_section( 'mxt-section', 'mxt-why', mxt_block_rich( mxt_block_attr( $attributes, 'heading' ) ), '', 'mxt-why', $items ) );
}

/**
 * Render mxt/why-item: khối cha dựng mục từ thuộc tính.
 *
 * @return string
 */
function mxt_block_render_why_item() {
	return '';
}

/**
 * Render mxt/reviews ("Khách hàng nói gì").
 *
 * @param array    $attributes Thuộc tính.
 * @param string   $content    HTML khối con (không dùng).
 * @param WP_Block $block      Khối.
 * @return string
 */
function mxt_block_render_reviews( $attributes, $content = '', $block = null ) {
	$items = array();
	foreach ( mxt_block_children( $block, 'mxt/review' ) as $review ) {
		$quote = mxt_block_rich( mxt_block_attr( $review, 'quote' ) );
		if ( '' === $quote ) {
			continue;
		}
		$stars = isset( $review['stars'] ) ? max( 1, min( 5, (int) $review['stars'] ) ) : 5;
		$name  = mxt_block_plain( mxt_block_attr( $review, 'name' ) );
		$city  = mxt_block_plain( mxt_block_attr( $review, 'city' ) );
		$inner = mxt_block_paragraph( '[mxt_stars n="' . $stars . '"]', 'mxt-stars' ) . "\n\n"
			. mxt_block_markup( 'quote', array(), '<blockquote class="wp-block-quote">' . mxt_block_paragraph( $quote ) . '</blockquote>' );
		if ( '' !== $name ) {
			$inner .= "\n\n" . mxt_block_paragraph( '[mxt_reviewer name="' . esc_attr( $name ) . '" city="' . esc_attr( $city ) . '"]', 'mxt-who' );
		}
		$items[] = mxt_block_group( 'mxt-card mxt-review mxt-reveal', $inner );
	}
	$summary = mxt_block_rich( mxt_block_attr( $attributes, 'summary' ) );
	return mxt_block_do( mxt_block_simple_section( 'mxt-section mxt-alt', 'mxt-reviews', mxt_block_rich( mxt_block_attr( $attributes, 'heading' ) ), '' !== $summary ? mxt_block_paragraph( $summary, 'mxt-rating-sum' ) : '', 'mxt-reviews', $items ) );
}

/**
 * Render mxt/review: khối cha dựng thẻ từ thuộc tính.
 *
 * @return string
 */
function mxt_block_render_review() {
	return '';
}

/**
 * Render mxt/faq ("Câu hỏi thường gặp"; trang chủ in JSON-LD FAQPage từ các câu hỏi này – includes/seo.php).
 *
 * @param array    $attributes Thuộc tính.
 * @param string   $content    HTML khối con (không dùng).
 * @param WP_Block $block      Khối.
 * @return string
 */
function mxt_block_render_faq( $attributes, $content = '', $block = null ) {
	$items = array();
	foreach ( mxt_block_children( $block, 'mxt/faq-item' ) as $item ) {
		$q = mxt_block_rich( mxt_block_attr( $item, 'question' ) );
		$a = mxt_block_rich( mxt_block_attr( $item, 'answer' ) );
		if ( '' === $q || '' === $a ) {
			continue;
		}
		$open    = ! empty( $item['open'] );
		$attrs   = $open ? array(
			'showContent' => true,
			'className'   => 'mxt-faq-item mxt-reveal',
		) : array( 'className' => 'mxt-faq-item mxt-reveal' );
		$items[] = mxt_block_markup( 'details', $attrs, '<details class="wp-block-details mxt-faq-item mxt-reveal"' . ( $open ? ' open' : '' ) . '><summary>' . $q . '</summary>' . mxt_block_paragraph( $a, 'mxt-faq-a' ) . '</details>' );
	}
	return mxt_block_do( mxt_block_simple_section( 'mxt-section', 'mxt-faq', mxt_block_rich( mxt_block_attr( $attributes, 'heading' ) ), '', 'mxt-faq', $items ) );
}

/**
 * Render mxt/faq-item: khối cha dựng câu hỏi từ thuộc tính.
 *
 * @return string
 */
function mxt_block_render_faq_item() {
	return '';
}

/**
 * Cặp hỏi/đáp của các khối mxt/faq trong một nội dung (cho JSON-LD FAQPage).
 *
 * @param string $content post_content.
 * @return array<int, array{q: string, a: string}>
 */
function mxt_block_faq_pairs( $content ) {
	$pairs = array();
	$walk  = static function ( $blocks ) use ( &$walk, &$pairs ) {
		foreach ( $blocks as $b ) {
			if ( 'mxt/faq-item' === $b['blockName'] ) {
				$q = isset( $b['attrs']['question'] ) && is_string( $b['attrs']['question'] ) ? $b['attrs']['question'] : '';
				$a = isset( $b['attrs']['answer'] ) && is_string( $b['attrs']['answer'] ) ? $b['attrs']['answer'] : '';
				if ( '' !== trim( $q ) && '' !== trim( $a ) ) {
					$pairs[] = array(
						'q' => $q,
						'a' => $a,
					);
				}
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$walk( $b['innerBlocks'] );
			}
		}
	};
	if ( false !== strpos( (string) $content, 'wp:mxt/faq' ) ) {
		$walk( parse_blocks( (string) $content ) );
	}
	return $pairs;
}

// ------------------------------------------------------------
// Dải bản tin (dùng chung), liên hệ, form.
// ------------------------------------------------------------

/**
 * Markup dải bản tin – nội dung lấy từ Mây Xanh → Cài đặt website (một nguồn cho mọi trang).
 *
 * @param array $a Thuộc tính (showImage, showText).
 * @return string
 */
function mxt_block_newsletter_markup( array $a ) {
	$image = '';
	if ( ! isset( $a['showImage'] ) || ! empty( $a['showImage'] ) ) {
		$id = (int) mxt_site_setting( 'nl_image' );
		if ( ! $id && function_exists( 'mxt_pattern_image' ) ) {
			$seed = mxt_pattern_image( 'hero-wing-sunset' );
			$id   = $seed ? (int) $seed['id'] : 0;
		}
		$image = mxt_block_image( $id, defined( 'MXT_CHILD_URI' ) ? MXT_CHILD_URI . '/assets/img/hero-800.webp' : '', '', 'full', 'mxt-nl-img' );
	}
	$heading = esc_html( mxt_site_setting( 'nl_heading' ) );
	$text    = ( ! isset( $a['showText'] ) || ! empty( $a['showText'] ) ) ? esc_html( mxt_site_setting( 'nl_text' ) ) : '';
	$inner   = mxt_block_heading( $heading, 2, mxt_block_id( 'mxt-nl-h' ) ) . ( '' !== $text ? "\n\n" . mxt_block_paragraph( $text ) : '' )
		. "\n\n" . mxt_block_markup( 'shortcode', array(), '[mxt_newsletter_form]' );
	$bg      = '' !== $image ? mxt_block_group( 'mxt-nl-bg', $image ) . "\n\n" : '';
	return mxt_block_group( 'mxt-nl', $bg . mxt_block_group( 'mxt-container', mxt_block_group( 'mxt-nl-in mxt-reveal', $inner ) ), 'section', mxt_block_id( 'mxt-newsletter' ) );
}

/**
 * Render mxt/newsletter (dải "Nhận ưu đãi vé rẻ mỗi tuần" dùng chung).
 *
 * @param array $attributes Thuộc tính.
 * @return string
 */
function mxt_block_render_newsletter( $attributes ) {
	if ( function_exists( 'mxt_form_enqueue' ) ) {
		mxt_form_enqueue();
	}
	return mxt_block_do( mxt_block_newsletter_markup( (array) $attributes ) );
}

/**
 * Render mxt/contact: 4 thẻ liên hệ (Cài đặt website) + khung form có tiêu đề/lời dẫn sửa trực tiếp.
 *
 * @param array $attributes Thuộc tính.
 * @return string
 */
function mxt_block_render_contact( $attributes ) {
	$heading = mxt_block_rich( mxt_block_attr( $attributes, 'heading' ) );
	$intro   = mxt_block_rich( mxt_block_attr( $attributes, 'intro' ) );
	$panel   = ( '' !== $heading ? mxt_block_heading( $heading ) . "\n\n" : '' ) . ( '' !== $intro ? mxt_block_paragraph( $intro ) . "\n\n" : '' ) . mxt_block_markup( 'shortcode', array(), '[mxt_contact_form]' );
	$info    = ! isset( $attributes['showInfo'] ) || ! empty( $attributes['showInfo'] ) ? mxt_block_markup( 'shortcode', array(), '[mxt_contact_info]' ) . "\n\n" : '';
	return mxt_block_do( mxt_block_group( 'mxt-wide mxt-contact-grid', $info . mxt_block_group( 'mxt-panel mxt-contact-form', $panel ) ) );
}

/**
 * Render mxt/contact-info (4 thẻ liên hệ đọc từ Cài đặt website).
 *
 * @return string
 */
function mxt_block_render_contact_info() {
	return mxt_core_contact_info_shortcode();
}

/**
 * Render mxt/contact-form.
 *
 * @return string
 */
function mxt_block_render_contact_form() {
	return mxt_core_contact_shortcode();
}

/**
 * Render mxt/newsletter-form (form một hàng).
 *
 * @return string
 */
function mxt_block_render_newsletter_form() {
	return mxt_core_newsletter_shortcode();
}

/**
 * Render mxt/lookup-form (tra cứu đặt chỗ).
 *
 * @return string
 */
function mxt_block_render_lookup_form() {
	return mxt_core_lookup_shortcode();
}

/**
 * Nội dung dự phòng của trang chủ khi trang "Trang chủ" trống (cài mới, chưa chạy seed): hero + đường bay phổ biến
 * bằng khối Mây Xanh với nội dung mặc định (includes/blocks-content.php).
 *
 * @return string Markup block.
 */
function mxt_block_front_fallback() {
	return mxt_block_seed_markup( 'hero' ) . "\n\n" . mxt_block_seed_markup( 'popular-routes' );
}
