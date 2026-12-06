<?php
/**
 * Markup dùng chung của child theme: header, footer, logo, menu, breadcrumb, thẻ bài Cẩm nang.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Icon SVG (sprite của plugin mxt-booking). Trả '' nếu plugin tắt.
 *
 * @param string $name  Tên icon.
 * @param string $css_class Class thêm.
 * @return string
 */
function mxt_child_icon( $name, $css_class = '' ) {
	return function_exists( 'mxt_icon' ) ? mxt_icon( $name, $css_class ) : '';
}

/**
 * URL trang theo slug (dùng helper của plugin nếu có).
 *
 * @param string $slug Slug trang.
 * @return string
 */
function mxt_child_page_url( $slug ) {
	if ( function_exists( 'mxt_page_url' ) ) {
		return mxt_page_url( $slug );
	}
	$page = get_page_by_path( $slug );
	return $page instanceof WP_Post ? (string) get_permalink( $page ) : home_url( '/' . $slug . '/' );
}

/**
 * Dấu hiệu logo (mây xanh + máy bay giấy cam), SVG tĩnh.
 *
 * @return string
 */
function mxt_child_logo_mark() {
	return '<svg class="mxt-logo-mark" viewBox="0 0 56 56" width="40" height="40" aria-hidden="true" focusable="false"><path d="M16 44a11 11 0 0 1-1.8-21.9A15.5 15.5 0 0 1 43.6 20.2 12.8 12.8 0 0 1 44 44Z" fill="#1E88E5"/><path d="M53 8 31 36l-5-11.5L14 19Z" fill="#FF8A00"/><path d="M53 8 26 25.5 31 36Z" fill="#E87A00"/></svg>';
}

/**
 * Logo dạng liên kết về trang chủ (QC-BACKEND BE-MXT-11).
 *
 * - Có Custom Logo (Giao diện → Tùy biến → Nhận diện website): ảnh logo, alt = tên site, không lazy (logo header nằm trên
 *   màn hình đầu).
 * - Không có: biểu tượng SVG + chữ là Tiêu đề trang (Cài đặt → Tổng quan); từ cuối tô màu như thiết kế
 *   ("Mây Xanh <span>Travel</span>").
 *
 * @return string
 */
function mxt_child_logo() {
	$name    = (string) get_bloginfo( 'name' );
	$current = is_front_page() ? ' aria-current="page"' : '';
	/* translators: %s: tên website. */
	$label   = sprintf( __( '%s – Trang chủ', 'mxt' ), $name );
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( $logo_id && wp_attachment_is_image( $logo_id ) ) {
		$img = wp_get_attachment_image(
			$logo_id,
			'full',
			false,
			array(
				'class'         => 'mxt-logo-img',
				'alt'           => $name,
				'loading'       => false,
				'decoding'      => 'async',
				'fetchpriority' => 'auto',
			)
		);
		return '<a class="mxt-logo mxt-logo--custom" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr( $label ) . '"' . $current . '>' . $img . '</a>';
	}
	$words = preg_split( '/\s+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
	$last  = count( $words ) > 1 ? (string) array_pop( $words ) : '';
	$text  = esc_html( implode( ' ', $words ) ) . ( '' !== $last ? ' <span>' . esc_html( $last ) . '</span>' : '' );
	return '<a class="mxt-logo" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr( $label ) . '"' . $current . '>'
		. mxt_child_logo_mark() . $text . '</a>';
}

/**
 * Mục menu mặc định khi chưa gán menu (seed/seed.sh tạo menu thật).
 *
 * @param string $location primary | footer.
 * @return array<int, array{title: string, url: string, classes: string[], object_id: int}>
 */
function mxt_child_default_menu( $location ) {
	$slugs = 'footer' === $location
		? array(
			'dieu-kien-ve-hoan-huy' => __( 'Điều kiện vé & hoàn huỷ', 'mxt' ),
			'chinh-sach-bao-mat'    => __( 'Chính sách bảo mật', 'mxt' ),
			'lien-he'               => __( 'Liên hệ', 'mxt' ),
			'tra-cuu-dat-cho'       => __( 'Tra cứu đặt chỗ', 'mxt' ),
		)
		: array(
			'tim-chuyen'   => __( 'Tìm chuyến', 'mxt' ),
			'khuyen-mai'   => __( 'Khuyến mãi', 'mxt' ),
			'cam-nang-bay' => __( 'Cẩm nang bay', 'mxt' ),
			'gioi-thieu'   => __( 'Giới thiệu', 'mxt' ),
			'lien-he'      => __( 'Liên hệ', 'mxt' ),
		);
	$items = array();
	if ( 'primary' === $location ) {
		$items[] = array(
			'title'     => __( 'Trang chủ', 'mxt' ),
			'url'       => home_url( '/' ),
			'classes'   => array( 'mxt-mobile-only' ),
			'object_id' => (int) get_option( 'page_on_front' ),
		);
	}
	foreach ( $slugs as $slug => $title ) {
		$page    = get_page_by_path( $slug );
		$items[] = array(
			'title'     => $title,
			'url'       => mxt_child_page_url( $slug ),
			'classes'   => array(),
			'object_id' => $page instanceof WP_Post ? (int) $page->ID : 0,
		);
	}
	if ( 'primary' === $location ) {
		$page    = get_page_by_path( 'tra-cuu-dat-cho' );
		$items[] = array(
			'title'     => __( 'Tra cứu đặt chỗ', 'mxt' ),
			'url'       => mxt_child_page_url( 'tra-cuu-dat-cho' ),
			'classes'   => array( 'mxt-menu-cta' ),
			'object_id' => $page instanceof WP_Post ? (int) $page->ID : 0,
		);
	}
	return $items;
}

/**
 * Mục menu của một vị trí (menu đã gán hoặc mặc định), chỉ mục cấp 1.
 *
 * @param string $location primary | footer.
 * @return array<int, array{title: string, url: string, classes: string[], object_id: int}>
 */
function mxt_child_menu_items( $location ) {
	static $cache = array();
	if ( isset( $cache[ $location ] ) ) {
		return $cache[ $location ];
	}
	$locations = get_nav_menu_locations();
	$raw       = ! empty( $locations[ $location ] ) ? wp_get_nav_menu_items( (int) $locations[ $location ], array( 'update_post_term_cache' => false ) ) : false;
	if ( ! is_array( $raw ) || ! $raw ) {
		$cache[ $location ] = mxt_child_default_menu( $location );
		return $cache[ $location ];
	}
	$items = array();
	foreach ( $raw as $item ) {
		if ( (int) $item->menu_item_parent > 0 ) {
			continue;
		}
		$items[] = array(
			'title'     => (string) $item->title,
			'url'       => (string) $item->url,
			'classes'   => array_values( array_filter( array_map( 'sanitize_html_class', (array) $item->classes ) ) ),
			'object_id' => 'post_type' === $item->type ? (int) $item->object_id : 0,
		);
	}
	$cache[ $location ] = $items;
	return $items;
}

/**
 * Mục menu có phải trang đang xem không (gạch chân cam + aria-current).
 *
 * @param array $item Mục menu.
 * @return bool
 */
function mxt_child_is_current( array $item ) {
	$posts_page = (int) get_option( 'page_for_posts' );
	if ( $item['object_id'] > 0 ) {
		if ( $posts_page === $item['object_id'] && ( is_home() || is_singular( 'post' ) || is_category() || is_tag() ) ) {
			return true;
		}
		if ( (int) get_option( 'page_on_front' ) === $item['object_id'] ) {
			return is_front_page();
		}
		return is_singular() && (int) get_queried_object_id() === $item['object_id'];
	}
	$path = wp_parse_url( $item['url'], PHP_URL_PATH );
	$req  = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	return is_string( $path ) && '/' !== $path && is_string( $req ) && trailingslashit( $path ) === trailingslashit( $req );
}

/**
 * Header theo design.md: logo, menu ngang (≥ 1024), nút "Tra cứu đặt chỗ", menu di động `<details>` (không cần JS).
 *
 * @return void
 */
function mxt_child_header_markup() {
	$items   = mxt_child_menu_items( 'primary' );
	$cta     = null;
	$desktop = '';
	$mobile  = '';
	foreach ( $items as $item ) {
		if ( in_array( 'mxt-menu-cta', $item['classes'], true ) ) {
			$cta = $item;
			continue;
		}
		$current = mxt_child_is_current( $item ) ? ' aria-current="page"' : '';
		$link    = '<a href="' . esc_url( $item['url'] ) . '"' . $current . '>' . esc_html( $item['title'] ) . '</a>';
		$mobile .= '<li>' . $link . '</li>';
		if ( ! in_array( 'mxt-mobile-only', $item['classes'], true ) ) {
			$desktop .= '<li>' . $link . '</li>';
		}
	}
	if ( null === $cta ) {
		$cta = array(
			'title' => __( 'Tra cứu đặt chỗ', 'mxt' ),
			'url'   => mxt_child_page_url( 'tra-cuu-dat-cho' ),
		);
	}
	$cta_current = mxt_child_is_current( $cta + array( 'object_id' => 0 ) ) ? ' aria-current="page"' : '';
	?>
	<header class="mxt-hdr">
		<div class="mxt-container mxt-hdr-in">
			<?php echo mxt_child_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?>
			<nav class="mxt-nav" aria-label="<?php esc_attr_e( 'Menu chính', 'mxt' ); ?>">
				<ul><?php echo $desktop; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?></ul>
			</nav>
			<a class="mxt-btn-t mxt-btn-t-outline mxt-btn-t-sm mxt-hdr-cta" href="<?php echo esc_url( $cta['url'] ); ?>" aria-label="<?php echo esc_attr( $cta['title'] ); ?>"<?php echo $cta_current; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?>>
				<?php echo mxt_child_icon( 'ticket', 'mxt-ic-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
				<span><?php esc_html_e( 'Tra cứu', 'mxt' ); ?><span class="mxt-xl"> <?php esc_html_e( 'đặt chỗ', 'mxt' ); ?></span></span>
			</a>
			<details class="mxt-mnav" data-mxt-mnav>
				<summary aria-label="<?php esc_attr_e( 'Mở menu', 'mxt' ); ?>">
					<?php echo mxt_child_icon( 'menu', 'mxt-ic-menu' ) . mxt_child_icon( 'close', 'mxt-ic-close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
				</summary>
				<div class="mxt-mnav-panel">
					<nav aria-label="<?php esc_attr_e( 'Menu chính (di động)', 'mxt' ); ?>">
						<ul><?php echo $mobile; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?></ul>
					</nav>
					<a class="mxt-btn-t mxt-btn-t-outline mxt-btn-t-block" href="<?php echo esc_url( $cta['url'] ); ?>"><?php echo mxt_child_icon( 'ticket', 'mxt-ic-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( $cta['title'] ); ?></a>
				</div>
			</details>
		</div>
	</header>
	<?php
}

/**
 * Tên 3 hãng bay hư cấu (taxonomy của plugin; mặc định nếu plugin tắt).
 *
 * @return string[]
 */
function mxt_child_airline_names() {
	$names = array(
		'SM' => 'Sao Mai Air',
		'LS' => 'Lam Sơn Airlines',
		'BX' => 'Biển Xanh Jet',
	);
	if ( function_exists( 'mxt_airlines' ) ) {
		foreach ( mxt_airlines() as $code => $airline ) {
			$names[ $code ] = $airline['name'];
		}
	}
	return array_values( $names );
}

/**
 * Thông tin kinh doanh cho footer: đọc Mây Xanh → Cài đặt website của plugin (BE-MXT-01); plugin tắt → giá trị mặc định.
 *
 * @return array<string, string>
 */
function mxt_child_business() {
	if ( function_exists( 'mxt_site_settings' ) ) {
		return mxt_site_settings();
	}
	return array(
		'name'         => __( 'Mây Xanh Travel', 'mxt' ),
		'phone'        => __( '1900 12 34 (giả lập)', 'mxt' ),
		'phone_tel'    => '+84190012345',
		'email'        => 'hotro@mayxanhtravel.example',
		'hours'        => __( '08:00 – 21:00 hằng ngày', 'mxt' ),
		'footer_about' => __( 'Đại lý vé máy bay nội địa: tìm chuyến, giữ chỗ nhanh, nhận vé điện tử qua email. Giá hiển thị đã gồm thuế phí ngay từ bước chọn chuyến.', 'mxt' ),
	);
}

/**
 * Footer theo design.md: 4 cột + hàng đáy có dòng demo (đúng 1 lần mỗi trang).
 *
 * @return void
 */
function mxt_child_footer_markup() {
	$support = mxt_child_menu_items( 'footer' );
	$biz     = mxt_child_business();
	$allowed = array(
		'a'      => array(
			'href'  => true,
			'title' => true,
		),
		'strong' => array(),
		'em'     => array(),
		'br'     => array(),
	);
	?>
	<footer class="mxt-ftr">
		<div class="mxt-container">
			<div class="mxt-ftr-grid">
				<div class="mxt-ftr-about">
					<?php echo mxt_child_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?>
					<p><?php echo do_shortcode( wp_kses( $biz['footer_about'], $allowed ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã lọc bằng wp_kses; shortcode số liệu ([mxt_hold]) của plugin tự escape. ?></p>
				</div>
				<div>
					<h2><?php esc_html_e( 'Hãng bay hợp tác', 'mxt' ); ?></h2>
					<ul class="mxt-ftr-plain">
						<?php foreach ( mxt_child_airline_names() as $name ) : ?>
							<li><?php echo esc_html( $name ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<nav aria-labelledby="mxt-ftr-support">
					<h2 id="mxt-ftr-support"><?php esc_html_e( 'Hỗ trợ', 'mxt' ); ?></h2>
					<ul>
						<?php foreach ( $support as $item ) : ?>
							<li><a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>
				<div>
					<h2><?php esc_html_e( 'Liên hệ', 'mxt' ); ?></h2>
					<ul>
						<li><a href="<?php echo esc_url( 'tel:' . $biz['phone_tel'], array( 'tel' ) ); ?>"><?php echo mxt_child_icon( 'phone', 'mxt-ic-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php /* translators: %s: hotline. */ echo esc_html( sprintf( __( 'Hotline: %s', 'mxt' ), $biz['phone'] ) ); ?></a></li>
						<li><a href="<?php echo esc_url( 'mailto:' . $biz['email'], array( 'mailto' ) ); ?>"><?php echo mxt_child_icon( 'mail', 'mxt-ic-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( $biz['email'] ); ?></a></li>
					</ul>
					<p><?php /* translators: %s: giờ làm việc. */ echo esc_html( sprintf( __( 'Giờ làm việc: %s.', 'mxt' ), $biz['hours'] ) ); ?></p>
				</div>
			</div>
			<div class="mxt-ftr-bottom">
				<span>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php echo esc_html( $biz['name'] ); ?></span>
				<strong><?php esc_html_e( 'Website demo — vé không có giá trị sử dụng', 'mxt' ); ?></strong>
			</div>
		</div>
	</footer>
	<button class="mxt-btt" type="button" aria-label="<?php esc_attr_e( 'Lên đầu trang', 'mxt' ); ?>"><?php echo mxt_child_icon( 'chevron-up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></button>
	<?php
}

/**
 * Breadcrumb đơn giản (Trang chủ / [Cẩm nang bay] / trang hiện tại).
 *
 * @param array<int, array{0: string, 1: string}> $trail Các cấp giữa [tiêu đề, url].
 * @param string                                  $current Tiêu đề trang hiện tại.
 * @return string
 */
function mxt_child_crumbs( array $trail, $current ) {
	$html = '<nav class="mxt-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'mxt' ) . '"><ol><li><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Trang chủ', 'mxt' ) . '</a></li>';
	foreach ( $trail as $step ) {
		$html .= '<li><a href="' . esc_url( $step[1] ) . '">' . esc_html( $step[0] ) . '</a></li>';
	}
	return $html . '<li aria-current="page">' . esc_html( $current ) . '</li></ol></nav>';
}

/**
 * Chuyên mục đầu tiên của bài (nhãn eyebrow).
 *
 * @param int $post_id Bài.
 * @return string
 */
function mxt_child_post_label( $post_id ) {
	$cats = get_the_category( $post_id );
	return $cats ? $cats[0]->name : '';
}

/**
 * Thẻ bài Cẩm nang (lưới index và bài liên quan).
 *
 * @param WP_Post $post    Bài.
 * @param string  $heading h2 | h3.
 * @return string
 */
function mxt_child_post_card( WP_Post $post, $heading = 'h2' ) {
	$heading = 'h3' === $heading ? 'h3' : 'h2';
	$html    = '<article class="mxt-card mxt-lift mxt-post-card mxt-reveal">';
	if ( has_post_thumbnail( $post ) ) {
		$html .= '<div class="mxt-zoom">' . get_the_post_thumbnail(
			$post,
			'mxt-card',
			array(
				'loading'  => 'lazy',
				'decoding' => 'async',
				'sizes'    => '(min-width: 1024px) 600px, 100vw',
			)
		) . '</div>';
	}
	$label = mxt_child_post_label( $post->ID );
	$html .= '<div class="mxt-card-body">';
	if ( '' !== $label ) {
		$html .= '<span class="mxt-eyebrow-sm">' . esc_html( $label ) . '</span>';
	}
	$html .= '<' . $heading . ' class="mxt-post-card-t"><a class="mxt-stretch" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></' . $heading . '>';
	$html .= '<p>' . esc_html( get_the_excerpt( $post ) ) . '</p>';
	$html .= '<div class="mxt-post-card-m"><span>' . mxt_child_icon( 'user', 'mxt-ic-sm' ) . esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) ) . '</span><span>' . mxt_child_icon( 'calendar', 'mxt-ic-sm' ) . '<time datetime="' . esc_attr( get_the_date( 'c', $post ) ) . '">' . esc_html( get_the_date( 'd/m/Y', $post ) ) . '</time></span></div>';
	return $html . '</div></article>';
}

/**
 * Số phút đọc ước tính (200 từ/phút).
 *
 * @param WP_Post $post Bài.
 * @return int
 */
function mxt_child_reading_minutes( WP_Post $post ) {
	$words = count( preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $post->post_content ) ), -1, PREG_SPLIT_NO_EMPTY ) );
	return max( 1, (int) ceil( $words / 200 ) );
}
