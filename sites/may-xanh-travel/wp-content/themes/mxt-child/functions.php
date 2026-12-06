<?php
/**
 * Mây Xanh Travel – child theme của Kadence.
 *
 * Chỉ phần hiển thị (T20): header/footer riêng theo design.md (thay header/footer builder của Kadence qua hook),
 * token màu/chữ/khoảng cách, font Be Vietnam Pro tự host, template trang chủ, trang thường, Cẩm nang, 404.
 * Dữ liệu và nghiệp vụ nằm trong plugin mxt-booking (theme chỉ gọi hàm của plugin khi có `function_exists`).
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

define( 'MXT_CHILD_VERSION', '0.3.0' );
define( 'MXT_CHILD_DIR', get_stylesheet_directory() );
define( 'MXT_CHILD_URI', get_stylesheet_directory_uri() );

require_once MXT_CHILD_DIR . '/inc/template-tags.php';

/**
 * Bản dịch, vị trí menu, hỗ trợ theme.
 *
 * @return void
 */
function mxt_child_setup() {
	load_child_theme_textdomain( 'mxt', MXT_CHILD_DIR . '/languages' );
	register_nav_menus(
		array(
			'primary' => __( 'Menu chính', 'mxt' ),
			'footer'  => __( 'Menu footer (Hỗ trợ)', 'mxt' ),
		)
	);
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
	add_image_size( 'mxt-card', 640, 427, true );
	// QC-BACKEND BE-MXT-11: logo tùy chỉnh (Giao diện → Tùy biến → Nhận diện website). Chưa chọn → biểu tượng SVG + tên site.
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 80,
			'width'       => 240,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);
	// QC-BACKEND BE-MXT-08: khối "Mây Xanh" trong trình soạn thảo trông như trang thật (WYSIWYG).
	add_theme_support( 'editor-styles' );
	add_editor_style( array( 'assets/fonts/fonts.css', 'assets/css/main.css', 'assets/css/editor.css' ) );
	add_image_size( 'mxt-hero', 1400, 934, true );
}
add_action( 'after_setup_theme', 'mxt_child_setup', 20 );

/**
 * Thay header/footer builder của Kadence bằng markup của child theme (khớp wireframe, không phụ thuộc Customizer).
 * Chạy ở `wp` để chắc chắn sau khi Kadence đã gắn hook trong template-hooks.php.
 *
 * @return void
 */
function mxt_child_swap_header_footer() {
	remove_action( 'kadence_header', 'Kadence\header_markup' );
	remove_action( 'kadence_footer', 'Kadence\footer_markup' );
	remove_action( 'wp_footer', 'Kadence\scroll_up' );
	add_action( 'kadence_header', 'mxt_child_header_markup' );
	add_action( 'kadence_footer', 'mxt_child_footer_markup' );
}
add_action( 'wp', 'mxt_child_swap_header_footer' );

/**
 * Đổi chữ skip link của Kadence ("Skip to content") theo design.
 *
 * @param string $translation Bản dịch.
 * @param string $text        Chuỗi gốc.
 * @param string $domain      Text domain.
 * @return string
 */
function mxt_child_gettext( $translation, $text, $domain ) {
	if ( 'kadence' === $domain && 'Skip to content' === $text ) {
		return __( 'Bỏ qua, tới nội dung chính', 'mxt' );
	}
	return $translation;
}
add_filter( 'gettext', 'mxt_child_gettext', 10, 3 );

/**
 * Đường dẫn + phiên bản (filemtime) của một tệp trong theme.
 *
 * @param string $rel Đường dẫn tương đối, vd `assets/css/main.css`.
 * @return array{0: string, 1: string}
 */
function mxt_child_asset( $rel ) {
	$file = MXT_CHILD_DIR . '/' . $rel;
	return array( MXT_CHILD_URI . '/' . $rel, MXT_CHILD_VERSION . '.' . ( is_readable( $file ) ? (string) filemtime( $file ) : '0' ) );
}

/**
 * CSS/JS của child theme: font tự host → CSS chính (sau CSS toàn cục của Kadence) → JS menu nhỏ (defer).
 *
 * @return void
 */
function mxt_child_enqueue_assets() {
	list( $fonts_url, $fonts_ver ) = mxt_child_asset( 'assets/fonts/fonts.css' );
	list( $main_url, $main_ver )   = mxt_child_asset( 'assets/css/main.css' );
	list( $js_url, $js_ver )       = mxt_child_asset( 'assets/js/theme.js' );
	wp_enqueue_style( 'mxt-fonts', $fonts_url, array(), $fonts_ver );
	// @font-face nhỏ (3 KB) → core in thẳng vào <head> (wp_maybe_inline_styles), bớt một request chặn hiển thị.
	wp_style_add_data( 'mxt-fonts', 'path', MXT_CHILD_DIR . '/assets/fonts/fonts.css' );
	wp_enqueue_style( 'mxt-child', $main_url, array( 'kadence-global', 'mxt-fonts' ), $main_ver );
	// RV-MXT-01: header/footer của Kadence đã được thay bằng markup mxt-* (mxt_child_swap_header_footer) nên
	// header.min.css (25 KB, chặn hiển thị) và footer.min.css (20 KB) 100 % không dùng → bỏ trên mọi trang.
	// Gỡ đăng ký để Kadence cũng không in <link> preload/print_styles cho hai handle này.
	foreach ( array( 'kadence-header', 'kadence-footer' ) as $mxt_child_handle ) {
		wp_dequeue_style( $mxt_child_handle );
		wp_deregister_style( $mxt_child_handle );
	}
	wp_enqueue_script(
		'mxt-child',
		$js_url,
		array(),
		$js_ver,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
	// Thẻ tuyến dùng ở trang chủ/404 do theme in trực tiếp (không qua nội dung bài) → nạp CSS trong <head>.
	if ( ( is_front_page() || is_404() ) && wp_style_is( 'mxt-routes', 'registered' ) ) {
		wp_enqueue_style( 'mxt-routes' );
	}
	if ( ( is_front_page() || is_404() ) && function_exists( 'mxt_core_enqueue' ) ) {
		mxt_core_enqueue( 'search' );
	}
	// Band bản tin (template-parts/newsletter.php) do theme in → CSS form + JS token của plugin nạp trong <head>.
	if ( mxt_child_has_newsletter() && function_exists( 'mxt_form_enqueue' ) ) {
		mxt_form_enqueue();
	}
	// T25: trang chủ dựng bằng template riêng (front-page.php, class mxt-*), không dùng CSS nội dung bài của Kadence
	// (34 KB chặn hiển thị). Đã so ảnh chụp toàn trang 375/1280 có và không có tệp này: giống hệt từng điểm ảnh.
	if ( is_front_page() ) {
		wp_dequeue_style( 'kadence-content' );
	}
	// T24: chuyển động nhỏ (reveal, nút lên đầu trang, parallax) – defer, không thư viện.
	list( $motion_url, $motion_ver ) = mxt_child_asset( 'assets/js/motion.js' );
	wp_enqueue_script(
		'mxt-motion',
		$motion_url,
		array(),
		$motion_ver,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'mxt_child_enqueue_assets', 30 );

/**
 * Trang chủ (QC-BACKEND BE-MXT-02/08): các section là khối "Mây Xanh" (dựng từ block lõi) nhưng giao diện do main.css đảm nhiệm (đã so
 * ảnh toàn trang có/không) → bỏ CSS từng block của lõi (image 8,9 KB, heading, quote, paragraph, list, group, details;
 * lõi in thẳng vào <head>) để HTML của trang LCP không nặng thêm ~12 KB.
 *
 * @return void
 */
function mxt_child_front_block_css() {
	if ( ! is_front_page() ) {
		return;
	}
	foreach ( array( 'wp-block-image', 'wp-block-heading', 'wp-block-paragraph', 'wp-block-quote', 'wp-block-list', 'wp-block-group', 'wp-block-details' ) as $mxt_child_handle ) {
		wp_dequeue_style( $mxt_child_handle );
	}
}
add_action( 'wp_footer', 'mxt_child_front_block_css', 1 );

/**
 * Trang có band "Đăng ký nhận tin": trang chủ và trang Khuyến mãi.
 *
 * @return bool
 */
function mxt_child_has_newsletter() {
	$show = is_front_page() || is_page( 'khuyen-mai' );
	/**
	 * Lọc việc hiển thị band bản tin ở trang hiện tại.
	 *
	 * @param bool $show Có hiển thị.
	 */
	return (bool) apply_filters( 'mxt_child_has_newsletter', $show );
}

/**
 * Preload 2 file font dùng nhiều nhất (400 + 700 latin) và favicon SVG.
 *
 * @return void
 */
function mxt_child_head_links() {
	foreach ( array( '400', '700' ) as $weight ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( MXT_CHILD_URI . '/assets/fonts/be-vietnam-pro-' . $weight . '-latin.woff2' )
		);
	}
	if ( ! has_site_icon() ) {
		printf( '<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url( MXT_CHILD_URI . '/assets/img/favicon.svg' ) );
	}
}
add_action( 'wp_head', 'mxt_child_head_links', 2 );

/**
 * Preload ảnh hero (LCP) ở trang chủ: đúng ảnh của block Image `mxt-hero-img` trong trang Trang chủ (srcset/sizes
 * giống thẻ <img> do plugin in, nên trình duyệt dùng lại bản đã preload). Chưa có block đó → ảnh mặc định của theme.
 *
 * @return void
 */
function mxt_child_preload_hero() {
	if ( ! is_front_page() ) {
		return;
	}
	$hero = function_exists( 'mxt_core_front_hero_image_id' ) ? mxt_core_hero_image_attrs( mxt_core_front_hero_image_id() ) : null;
	if ( $hero ) {
		printf(
			'<link rel="preload" as="image" href="%1$s" imagesrcset="%2$s" imagesizes="%3$s" fetchpriority="high"%4$s>' . "\n",
			esc_url( $hero['src'] ),
			esc_attr( $hero['srcset'] ),
			esc_attr( $hero['sizes'] ),
			'' !== $hero['type'] ? ' type="' . esc_attr( $hero['type'] ) . '"' : ''
		);
		return;
	}
	printf(
		'<link rel="preload" as="image" type="image/webp" href="%1$s" imagesrcset="%2$s 800w, %1$s 1400w" imagesizes="(min-width: 1024px) 50vw, 100vw" fetchpriority="high">' . "\n",
		esc_url( MXT_CHILD_URI . '/assets/img/hero-1400.webp' ),
		esc_url( MXT_CHILD_URI . '/assets/img/hero-800.webp' )
	);
}
add_action( 'wp_head', 'mxt_child_preload_hero', 3 );

/**
 * Class trên <body> cho CSS của child theme.
 *
 * @param string[] $classes Class.
 * @return string[]
 */
function mxt_child_body_class( $classes ) {
	$classes[] = 'mxt-site';
	return $classes;
}
add_filter( 'body_class', 'mxt_child_body_class' );

/*
 * Menu Tài khoản WooCommerce (QC r2 BUG-020): tắt khối ảnh đại diện của Kadence (không có ảnh nên tên bị thụt ~70 px,
 * kèm liên kết rỗng ra gravatar.com). Dòng tên khách do plugin mxt-booking in (woo-account.php); bố cục ở checkout.css.
 */
add_filter( 'theme_mod_woo_account_navigation_avatar', '__return_false' );

/**
 * Tắt bình luận toàn site ở tầng hiển thị (option đã đóng trong seed/setup.sh).
 *
 * @return bool
 */
function mxt_child_comments_closed() {
	return false;
}
add_filter( 'comments_open', 'mxt_child_comments_closed', 20 );
add_filter( 'pings_open', 'mxt_child_comments_closed', 20 );

/**
 * Excerpt ngắn cho thẻ bài Cẩm nang.
 *
 * @return int
 */
function mxt_child_excerpt_length() {
	return 28;
}
add_filter( 'excerpt_length', 'mxt_child_excerpt_length' );

/**
 * Dấu "…" cuối excerpt tự sinh.
 *
 * @return string
 */
function mxt_child_excerpt_more() {
	return '…';
}
add_filter( 'excerpt_more', 'mxt_child_excerpt_more' );

/**
 * Bảng nội dung (block core/table) cuộn ngang ở màn hẹp: khung <figure> nhận focus bằng bàn phím và có tên vùng,
 * để người dùng bàn phím cuộn được bảng (axe scrollable-region-focusable, QC r1 BUG-005). Không gắn role="region":
 * <figure> có figcaption không được nhận role khác (axe aria-allowed-role); vai trò figure + aria-label đã đủ tên.
 *
 * @param string $block_content HTML của block.
 * @return string
 */
function mxt_child_table_region( $block_content ) {
	if ( ! is_string( $block_content ) || false === strpos( $block_content, '<figure' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $block_content;
	}
	$tags = new WP_HTML_Tag_Processor( $block_content );
	if ( $tags->next_tag( 'figure' ) && null === $tags->get_attribute( 'tabindex' ) ) {
		$tags->set_attribute( 'tabindex', '0' );
		$tags->set_attribute( 'aria-label', __( 'Bảng (kéo ngang để xem đủ cột)', 'mxt' ) );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_core/table', 'mxt_child_table_region' );
