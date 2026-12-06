<?php
/**
 * Seed nội dung (T21) – chạy bằng: bash scripts/wp.sh may-xanh-travel eval-file sites/may-xanh-travel/seed/content.php
 * (seed/seed.sh bước 6, sau pages.php và woo.php).
 *
 * - Tác giả hư cấu `thu.ha` (Thu Hà) + `quang.minh` (Quang Minh), vai trò author, email @example.com.
 * - Ảnh từ seed/images/ (nguồn: README.md) → thư viện Media, idempotent theo meta `mxt_seed_key`.
 * - Trang nội dung (seed/content/pages/*.html): Giới thiệu, Liên hệ, Khuyến mãi, Điều kiện vé & hoàn huỷ,
 *   Chính sách bảo mật (nhận trang nháp mặc định #privacy của WordPress, đổi tác giả), Cẩm nang bay (trang bài viết).
 * - 4 bài Cẩm nang (seed/content/posts/*.html): chuyên mục, ≥ 2 thẻ, excerpt, ảnh đại diện, không bình luận.
 * - Menu chính + menu footer (chỉ thêm mục khi menu còn trống → không ghi đè chỉnh tay).
 * - QC-BACKEND: option `mxt_site_settings` (chỉ thêm khi chưa có, không ghi đè bản admin đã sửa); trang chủ, Khuyến mãi,
 *   Liên hệ ghép từ khối "Mây Xanh" ({{block:…}}, BE-MXT-08) – dải bản tin là khối dùng chung đọc Cài đặt website;
 *   ảnh hero seed/images/hero-wing-sunset.webp → Media; ô Mô tả SEO của trang chủ + trang luồng đặt vé (BE-MXT-09).
 * Không xóa gì. Chạy lại không nhân đôi.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/lib.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$mxt_minh = mxt_seed_author();
$mxt_ha   = mxt_seed_user( 'thu.ha', 'Thu Hà', 'Biên tập viên Cẩm nang bay, chuyên viết hướng dẫn hành lý, giấy tờ và check-in cho người đi máy bay lần đầu. Nhân vật hư cấu của trang web demo.' );

/**
 * Ảnh trong thư viện Media từ seed/images/<name>.<ext> (tạo một lần).
 *
 * @param string $name Tên file (không đuôi).
 * @param string $alt  Alt.
 * @param string $ext  Đuôi tệp (jpg | webp).
 * @return int Attachment id.
 */
function mxt_seed_image( $name, $alt, $ext = 'jpg' ) {
	$key   = 'img-' . $name;
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'meta_key'       => 'mxt_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- seed chạy tay.
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- seed chạy tay.
			'fields'         => 'ids',
			'posts_per_page' => 1,
		)
	);
	if ( $found ) {
		$id = (int) $found[0];
	} else {
		$src = __DIR__ . '/images/' . $name . '.' . $ext;
		if ( ! is_readable( $src ) ) {
			WP_CLI::warning( 'Thiếu ảnh seed/images/' . $name . '.' . $ext );
			return 0;
		}
		$tmp = wp_tempnam( $name . '.' . $ext );
		copy( $src, $tmp );
		$id = media_handle_sideload(
			array(
				'name'     => $name . '.' . $ext,
				'tmp_name' => $tmp,
			),
			0,
			$alt
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::warning( 'Không nhập được ảnh ' . $name . ': ' . $id->get_error_message() );
			return 0;
		}
		update_post_meta( $id, 'mxt_seed_key', $key );
		WP_CLI::log( '• ảnh ' . $name . ' (#' . $id . ') đã nhập' );
	}
	if ( get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $alt ) {
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	}
	return (int) $id;
}

/**
 * Đường dẫn tương đối gốc (chạy được cả bản WordPress lẫn bản tĩnh).
 *
 * @param string $slug Slug trang hoặc `home`.
 * @return string
 */
function mxt_seed_rel_url( $slug ) {
	return 'home' === $slug ? '/' : '/' . trim( $slug, '/' ) . '/';
}

/**
 * Thay placeholder trong file nội dung: {{url:slug}}, {{search:HAN-SGN}}, {{img:name|alt}}, {{icon:name}},
 * {{block:khóa}} (khối "Mây Xanh" với nội dung mặc định – includes/blocks-content.php của plugin: hero, popular-routes,
 * promos, promos-page, why, reviews, faq, newsletter, contact), {{imgblock:name|alt|size|class}} (block Image có
 * attachment ID).
 *
 * BE-MXT-08 (A5): bỏ {{pattern:…}}, {{synced:…}}, {{promocard:…}} – pattern không còn đăng ký; synced pattern #189 cũ
 * KHÔNG bị xóa (chờ chủ dự án duyệt), chỉ không còn được dùng trong nội dung.
 *
 * BE-MXT-R3-01: {{token:khóa|mã|tổng}} = ô giá trị từ Cài đặt website (hold, tax, child_pct, infant_pct, max_pax,
 * promo_amount|baydi50k[|1650000]) – thay cho mã [mxt_hold]… để trình soạn thảo hiện giá trị, không hiện mã thô.
 *
 * @param string $html HTML nguồn.
 * @return string
 */
function mxt_seed_render( $html ) {
	return (string) preg_replace_callback(
		'/\{\{(url|search|img|icon|block|imgblock|token):([^}]+)\}\}/u',
		static function ( $m ) {
			switch ( $m[1] ) {
				case 'token':
					list( $key, $code, $from ) = array_pad( explode( '|', $m[2], 3 ), 3, '' );
					if ( ! function_exists( 'mxt_token_span' ) || ! isset( mxt_token_types()[ $key ] ) ) {
						WP_CLI::error( 'Ô giá trị "' . $m[2] . '" không hợp lệ (plugin mxt-booking đang bật?)' );
					}
					return mxt_token_span( $key, $code, $from );
				case 'block':
					$markup = mxt_block_seed_markup( sanitize_key( $m[2] ) );
					if ( '' === $markup ) {
						WP_CLI::error( 'Khối mẫu "' . $m[2] . '" không có (plugin mxt-booking đang bật?)' );
					}
					return $markup;
				case 'imgblock':
					list( $name, $alt, $size, $class ) = array_pad( explode( '|', $m[2], 4 ), 4, '' );
					mxt_seed_image( $name, $alt );
					return mxt_pattern_image_block( $name, $alt, '' !== $size ? $size : 'medium_large', '' !== $class ? $class : 'mxt-card-img' );
				case 'url':
					return esc_url( mxt_seed_rel_url( $m[2] ) );
				case 'search':
					list( $from, $to ) = explode( '-', $m[2] );
					return esc_url( mxt_seed_rel_url( 'tim-chuyen' ) . '?from=' . rawurlencode( $from ) . '&to=' . rawurlencode( $to ) );
				case 'img':
					list( $name, $alt ) = array_pad( explode( '|', $m[2], 2 ), 2, '' );
					$id                 = mxt_seed_image( $name, $alt );
					if ( ! $id ) {
						return '';
					}
					$img = wp_get_attachment_image(
						$id,
						'medium_large',
						false,
						array(
							'alt'      => $alt,
							'loading'  => 'lazy',
							'decoding' => 'async',
							'sizes'    => '(min-width: 1024px) 300px, (min-width: 768px) 50vw, 100vw',
						)
					);
					// Đường dẫn ảnh tương đối gốc (bản tĩnh).
					return str_replace( untrailingslashit( home_url() ), '', $img );
				case 'icon':
					$file = WP_PLUGIN_DIR . '/mxt-booking/assets/icons/' . sanitize_file_name( $m[2] ) . '.svg';
					$svg  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file cục bộ.
					return str_replace( '<svg ', '<svg class="mxt-ic" focusable="false" ', trim( $svg ) );
			}
			return '';
		},
		$html
	);
}

/**
 * Đọc file nội dung trong seed/content/.
 *
 * @param string $rel Đường dẫn tương đối, vd `pages/gioi-thieu.html`.
 * @return string
 */
function mxt_seed_content_file( $rel ) {
	$file = __DIR__ . '/content/' . $rel;
	if ( ! is_readable( $file ) ) {
		WP_CLI::error( 'Thiếu seed/content/' . $rel );
	}
	return mxt_seed_render( rtrim( (string) file_get_contents( $file ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file cục bộ.
}

/**
 * Term (chuyên mục / thẻ) theo slug.
 *
 * @param string $taxonomy category | post_tag.
 * @param string $name     Tên.
 * @param string $slug     Slug.
 * @return int
 */
function mxt_seed_term( $taxonomy, $name, $slug ) {
	$term = get_term_by( 'slug', $slug, $taxonomy );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$res = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
	if ( is_wp_error( $res ) ) {
		WP_CLI::error( 'Không tạo được term ' . $name . ': ' . $res->get_error_message() );
	}
	return (int) $res['term_id'];
}

/**
 * Tạo/đồng bộ bài Cẩm nang.
 *
 * @param array $p key, slug, title, file, author, excerpt, date, cat [name, slug], tags [name => slug], image [name, alt].
 * @return int
 */
function mxt_seed_post( array $p ) {
	$content = mxt_seed_content_file( 'posts/' . $p['file'] );
	$id      = mxt_seed_find( 'post', $p['key'], $p['slug'] );
	$cat     = mxt_seed_term( 'category', $p['cat'][0], $p['cat'][1] );
	if ( ! $id ) {
		$id = wp_insert_post(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'post_name'      => $p['slug'],
				'post_title'     => $p['title'],
				'post_content'   => wp_slash( $content ),
				'post_excerpt'   => $p['excerpt'],
				'post_author'    => $p['author'],
				'post_date'      => $p['date'],
				'post_category'  => array( $cat ),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( 'Không tạo được bài ' . $p['slug'] . ': ' . $id->get_error_message() );
		}
		mxt_seed_mark( $id, $content );
		WP_CLI::log( '• bài /' . $p['slug'] . '/ (#' . $id . ') đã tạo' );
	} else {
		WP_CLI::log( '• bài /' . $p['slug'] . '/ (#' . $id . ') đã có' );
		mxt_seed_sync( $id, $content );
		$post = get_post( $id );
		if ( 'closed' !== $post->comment_status || ( (int) $post->post_author !== (int) $p['author'] && user_can( (int) $post->post_author, 'manage_options' ) ) ) {
			wp_update_post(
				array(
					'ID'             => $id,
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'post_author'    => user_can( (int) $post->post_author, 'manage_options' ) ? $p['author'] : (int) $post->post_author,
				)
			);
		}
	}
	update_post_meta( $id, 'mxt_seed_key', $p['key'] );
	if ( ! has_term( $cat, 'category', $id ) ) {
		wp_set_post_terms( $id, array( $cat ), 'category', true );
	}
	$tags = array();
	foreach ( $p['tags'] as $name => $slug ) {
		$tags[] = mxt_seed_term( 'post_tag', $name, $slug );
	}
	$have = wp_get_post_terms( $id, 'post_tag', array( 'fields' => 'ids' ) );
	if ( array_diff( $tags, is_array( $have ) ? $have : array() ) ) {
		wp_set_post_terms( $id, $tags, 'post_tag', true );
	}
	if ( ! has_post_thumbnail( $id ) ) {
		$thumb = mxt_seed_image( $p['image'][0], $p['image'][1] );
		if ( $thumb ) {
			set_post_thumbnail( $id, $thumb );
		}
	}
	return (int) $id;
}

// 0) QC-BACKEND: thông tin kinh doanh mặc định (chỉ thêm khi chưa có option – không ghi đè dữ liệu admin đã sửa) và
//    ảnh dùng trong khối "Mây Xanh" (phải có trong Media trước khi ghép nội dung trang chủ).
if ( false === get_option( 'mxt_site_settings', false ) ) {
	add_option( 'mxt_site_settings', mxt_site_settings_defaults() );
	WP_CLI::log( '• option mxt_site_settings: ghi giá trị mặc định' );
} else {
	WP_CLI::log( '• option mxt_site_settings đã có (giữ nguyên)' );
}
// BE-MXT-04: câu giới thiệu ở footer do seed cũ ghi có "15 phút" cứng → chuyển sang mã [mxt_hold] (đọc thời gian giữ chỗ
// ở Cài đặt website). Chỉ đổi khi giá trị lưu đúng bằng chuỗi seed cũ (không đụng bản admin đã sửa).
$mxt_settings = get_option( 'mxt_site_settings', array() );
if ( is_array( $mxt_settings ) && isset( $mxt_settings['footer_about'] ) && 'Đại lý vé máy bay nội địa: tìm chuyến, giữ chỗ 15 phút, nhận vé điện tử qua email. Giá hiển thị đã gồm thuế phí ngay từ bước chọn chuyến.' === $mxt_settings['footer_about'] ) {
	$mxt_settings['footer_about'] = mxt_site_settings_defaults()['footer_about'];
	update_option( 'mxt_site_settings', $mxt_settings );
	WP_CLI::log( '• footer_about: "15 phút" → [mxt_hold]' );
}
mxt_seed_image( 'hero-wing-sunset', 'Cánh máy bay trên biển mây lúc hoàng hôn', 'webp' );
mxt_seed_image( 'wing-sky-window', 'Cánh máy bay nhìn qua cửa sổ' );
mxt_seed_image( 'ba-na-golden-bridge-hand', 'Cầu Vàng trên núi Bà Nà, Đà Nẵng' );
mxt_seed_image( 'phu-quoc-khem-beach', 'Bãi Khem, đảo Phú Quốc, cát trắng và hàng dừa' );
mxt_seed_image( 'airplane-wing-over-ocean', 'Cánh máy bay nhìn qua cửa sổ, bên dưới là biển' );
mxt_seed_image( 'da-lat-hills-trees', 'Đồi thông Đà Lạt' );

// 1) Trang nội dung (tác giả hư cấu, hiện H1 + breadcrumb của page.php).
$mxt_pages = array(
	array( 'page-about', 'gioi-thieu', 'Giới thiệu', 'Đại lý vé máy bay nội địa với giá rõ ràng từng đồng, giữ chỗ [mxt_hold] và vé điện tử gửi ngay qua email.' ),
	array( 'page-contact', 'lien-he', 'Liên hệ', 'Cần hỗ trợ đặt vé, đổi chuyến hoặc có góp ý? Gửi tin nhắn cho chúng tôi, thường phản hồi trong ngày làm việc.' ),
	array( 'page-promotions', 'khuyen-mai', 'Khuyến mãi', 'Ưu đãi dành cho mọi đặt chỗ trên Mây Xanh Travel. Mã giảm giá nhập ở bước thanh toán.' ),
	array( 'page-terms', 'dieu-kien-ve-hoan-huy', 'Điều kiện vé & hoàn huỷ', 'Giữ chỗ, giá theo loại khách, hành lý và phí đổi, hoàn vé theo từng hạng (dữ liệu giả lập).' ),
	array( 'page-privacy', 'chinh-sach-bao-mat', 'Chính sách bảo mật', 'Dữ liệu nào được lưu khi bạn đặt vé, gửi form hay tra cứu, lưu trong bao lâu và cách yêu cầu xoá.' ),
);
foreach ( $mxt_pages as $mxt_p ) {
	mxt_seed_page(
		$mxt_p[0],
		$mxt_p[1],
		$mxt_p[2],
		mxt_seed_content_file( 'pages/' . $mxt_p[1] . '.html' ),
		$mxt_minh,
		array(
			'app'     => false,
			'excerpt' => $mxt_p[3],
			'adopt'   => 'chinh-sach-bao-mat' === $mxt_p[1],
		)
	);
}
// BE-MXT-04: đoạn tóm tắt "Giới thiệu" do seed cũ ghi có "15 phút" cứng → mã [mxt_hold] (chỉ khi còn đúng chuỗi cũ).
$mxt_about = mxt_seed_find( 'page', 'page-about', 'gioi-thieu' );
if ( $mxt_about && 'Đại lý vé máy bay nội địa với giá rõ ràng từng đồng, giữ chỗ 15 phút và vé điện tử gửi ngay qua email.' === get_post_field( 'post_excerpt', $mxt_about, 'raw' ) ) {
	wp_update_post(
		array(
			'ID'           => $mxt_about,
			'post_excerpt' => $mxt_pages[0][3],
		)
	);
	WP_CLI::log( '  ↳ #' . $mxt_about . ' excerpt: "15 phút" → [mxt_hold]' );
}
// 1b) Trang chủ (BE-MXT-08 / A5): toàn bộ section là khối "Mây Xanh" sửa trực tiếp trên khung soạn thảo (hero, tuyến,
//     khuyến mãi, lý do, đánh giá, FAQ, dải bản tin dùng chung); front-page.php chỉ in nội dung. Trang đã được pages.php
//     tạo; ở đây chỉ đồng bộ nội dung (không đè nếu đã sửa tay).
$mxt_home = mxt_seed_page( 'page-home', 'trang-chu', 'Trang chủ', mxt_seed_content_file( 'pages/home.html' ), $mxt_minh );

// 1c) BE-MXT-09: ô "Mô tả SEO" (meta mxt_meta_description) – thay các mô tả cứng trước đây nằm trong includes/seo.php.
//     Chỉ ghi khi ô đang trống (không đè bản admin đã sửa). Gõ được mã số liệu [mxt_hold]…
$mxt_seo = array(
	'trang-chu'       => 'Đặt vé máy bay nội địa của 3 hãng bay: giá đã gồm thuế phí, giữ chỗ [mxt_hold], vé điện tử PDF qua email. Bản demo, vé không có giá trị sử dụng.',
	'tim-chuyen'      => 'Kết quả tìm chuyến bay nội địa: lọc theo hãng, giờ bay, giá; giá hiển thị đã gồm thuế phí.',
	'hanh-khach'      => 'Nhập thông tin hành khách và người liên hệ để giữ chỗ [mxt_hold] trước khi thanh toán.',
	'thanh-toan'      => 'Thanh toán đặt chỗ máy bay (bản demo, không thu tiền thật).',
	'xac-nhan'        => 'Xác nhận đặt chỗ, mã đặt chỗ 6 ký tự và vé điện tử PDF.',
	'tra-cuu-dat-cho' => 'Tra cứu trạng thái đặt chỗ bằng mã đặt chỗ 6 ký tự và email đặt vé.',
	'gio-hang'        => 'Giỏ đặt chỗ của bạn tại Mây Xanh Travel.',
	'tai-khoan'       => 'Tài khoản khách hàng Mây Xanh Travel.',
);
$mxt_seo_n = 0;
foreach ( $mxt_seo as $mxt_slug => $mxt_desc ) {
	$mxt_page = get_page_by_path( $mxt_slug );
	if ( $mxt_page instanceof WP_Post && '' === (string) get_post_meta( $mxt_page->ID, 'mxt_meta_description', true ) ) {
		update_post_meta( $mxt_page->ID, 'mxt_meta_description', $mxt_desc );
		++$mxt_seo_n;
	}
}
WP_CLI::log( '• ô Mô tả SEO: ghi ' . $mxt_seo_n . ' trang (các trang khác giữ nguyên)' );

$mxt_privacy = mxt_seed_find( 'page', 'page-privacy', 'chinh-sach-bao-mat' );
if ( (int) get_option( 'wp_page_for_privacy_policy' ) !== $mxt_privacy ) {
	update_option( 'wp_page_for_privacy_policy', $mxt_privacy );
}

// 2) Trang bài viết "Cẩm nang bay" (home.php của child theme in hero + lưới bài; nội dung trang để trống).
$mxt_guide = mxt_seed_page(
	'page-guide',
	'cam-nang-bay',
	'Cẩm nang bay',
	'',
	$mxt_ha,
	array(
		'app'     => false,
		'excerpt' => 'Kinh nghiệm thực tế về hành lý, giấy tờ, check-in và săn vé rẻ cho chuyến bay nội địa.',
	)
);
if ( (int) get_option( 'page_for_posts' ) !== $mxt_guide ) {
	update_option( 'page_for_posts', $mxt_guide );
	WP_CLI::log( '• trang bài viết = #' . $mxt_guide );
}

// 3) Bài Cẩm nang.
$mxt_posts = array(
	array(
		'key'     => 'post-baggage',
		'slug'    => 'hanh-ly-xach-tay-va-ky-gui',
		'title'   => 'Hành lý xách tay và ký gửi: mang gì, bao nhiêu kg là đủ?',
		'file'    => 'hanh-ly-xach-tay-va-ky-gui.html',
		'author'  => $mxt_ha,
		'excerpt' => 'Hạn mức xách tay và ký gửi theo hạng vé, món nào phải mang theo người và ba mẹo xếp vali gọn để không bị tính phí quá cước.',
		'date'    => '2026-11-28 08:30:00',
		'cat'     => array( 'Hành lý', 'hanh-ly' ),
		'tags'    => array(
			'Hành lý' => 'hanh-ly',
			'Mẹo bay' => 'meo-bay',
			'Sân bay' => 'san-bay',
		),
		'image'   => array( 'blue-luggage-trio', 'Ba chiếc vali xanh đặt cạnh nhau' ),
	),
	array(
		'key'     => 'post-documents',
		'slug'    => 'giay-to-di-may-bay-noi-dia',
		'title'   => 'Giấy tờ cần có khi đi máy bay nội địa: CCCD, hộ chiếu, giấy khai sinh của bé',
		'file'    => 'giay-to-di-may-bay-noi-dia.html',
		'author'  => $mxt_ha,
		'excerpt' => 'Người lớn, trẻ em và em bé cần mang giấy tờ gì, bản gốc hay bản sao, và phải làm sao nếu lỡ quên ở nhà.',
		'date'    => '2026-11-21 08:30:00',
		'cat'     => array( 'Giấy tờ', 'giay-to' ),
		'tags'    => array(
			'Giấy tờ'  => 'giay-to',
			'Gia đình' => 'gia-dinh',
			'Trẻ em'   => 'tre-em',
		),
		'image'   => array( 'open-suitcase-travel-essentials', 'Vali mở với đồ dùng du lịch và mũ' ),
	),
	array(
		'key'     => 'post-checkin',
		'slug'    => 'check-in-online-cac-buoc-don-gian',
		'title'   => 'Check-in online: làm sao để khỏi xếp hàng ở sân bay?',
		'file'    => 'check-in-online-cac-buoc-don-gian.html',
		'author'  => $mxt_minh,
		'excerpt' => 'Cổng check-in mở lúc nào, bốn bước làm trên điện thoại, có cần in thẻ lên máy bay và khi nào vẫn phải ra quầy.',
		'date'    => '2026-11-14 08:30:00',
		'cat'     => array( 'Check-in', 'check-in' ),
		'tags'    => array(
			'Check-in' => 'check-in',
			'Sân bay'  => 'san-bay',
			'Mẹo bay'  => 'meo-bay',
		),
		'image'   => array( 'airplane-wing-over-ocean', 'Cánh máy bay nhìn qua cửa sổ, bên dưới là biển' ),
	),
	array(
		'key'     => 'post-cheap',
		'slug'    => 'meo-san-ve-may-bay-re',
		'title'   => 'Mẹo săn vé rẻ: đặt sớm bao lâu, bay ngày nào rẻ nhất?',
		'file'    => 'meo-san-ve-may-bay-re.html',
		'author'  => $mxt_minh,
		'excerpt' => 'Năm thói quen giúp vé nội địa rẻ hơn: thời điểm đặt, ngày và giờ bay, dải giá 7 ngày, so sánh tổng tiền và dùng mã giảm giá.',
		'date'    => '2026-11-07 08:30:00',
		'cat'     => array( 'Mẹo vé rẻ', 'meo-ve-re' ),
		'tags'    => array(
			'Săn vé rẻ'       => 'san-ve-re',
			'Khuyến mãi'      => 'khuyen-mai',
			'Du lịch nội địa' => 'du-lich-noi-dia',
		),
		'image'   => array( 'wing-sky-window', 'Cánh máy bay giữa trời xanh nhìn qua cửa sổ' ),
	),
);
foreach ( $mxt_posts as $mxt_post ) {
	mxt_seed_post( $mxt_post );
}

/**
 * Tạo menu nếu chưa có, thêm mục khi menu còn trống, gán vị trí.
 *
 * @param string $name     Tên menu.
 * @param string $location Vị trí theme.
 * @param array  $items    [tiêu đề, slug trang hoặc '' cho trang chủ, class].
 * @return void
 */
function mxt_seed_menu( $name, $location, array $items ) {
	$menu = wp_get_nav_menu_object( $name );
	$id   = $menu ? (int) $menu->term_id : (int) wp_create_nav_menu( $name );
	if ( ! $id ) {
		WP_CLI::error( 'Không tạo được menu ' . $name );
	}
	$existing = wp_get_nav_menu_items( $id );
	if ( ! $existing ) {
		$pos = 0;
		foreach ( $items as $item ) {
			$page = '' === $item[1] ? get_post( (int) get_option( 'page_on_front' ) ) : get_page_by_path( $item[1] );
			if ( ! $page instanceof WP_Post ) {
				WP_CLI::warning( 'Menu ' . $name . ': thiếu trang ' . $item[1] );
				continue;
			}
			wp_update_nav_menu_item(
				$id,
				0,
				array(
					'menu-item-title'     => $item[0],
					'menu-item-object'    => 'page',
					'menu-item-object-id' => $page->ID,
					'menu-item-type'      => 'post_type',
					'menu-item-classes'   => $item[2],
					'menu-item-status'    => 'publish',
					'menu-item-position'  => ++$pos,
				)
			);
		}
		WP_CLI::log( '• menu "' . $name . '" (#' . $id . ') đã tạo ' . $pos . ' mục' );
	} else {
		WP_CLI::log( '• menu "' . $name . '" (#' . $id . ') đã có ' . count( $existing ) . ' mục' );
	}
	$locations = get_theme_mod( 'nav_menu_locations', array() );
	if ( ! is_array( $locations ) ) {
		$locations = array();
	}
	if ( ! isset( $locations[ $location ] ) || (int) $locations[ $location ] !== $id ) {
		$locations[ $location ] = $id;
		set_theme_mod( 'nav_menu_locations', $locations );
	}
}

mxt_seed_menu(
	'Menu chính',
	'primary',
	array(
		array( 'Trang chủ', '', 'mxt-mobile-only' ),
		array( 'Tìm chuyến', 'tim-chuyen', '' ),
		array( 'Khuyến mãi', 'khuyen-mai', '' ),
		array( 'Cẩm nang bay', 'cam-nang-bay', '' ),
		array( 'Giới thiệu', 'gioi-thieu', '' ),
		array( 'Liên hệ', 'lien-he', '' ),
		array( 'Tra cứu đặt chỗ', 'tra-cuu-dat-cho', 'mxt-menu-cta' ),
	)
);
mxt_seed_menu(
	'Menu footer',
	'footer',
	array(
		array( 'Điều kiện vé & hoàn huỷ', 'dieu-kien-ve-hoan-huy', '' ),
		array( 'Chính sách bảo mật', 'chinh-sach-bao-mat', '' ),
		array( 'Liên hệ', 'lien-he', '' ),
		array( 'Tra cứu đặt chỗ', 'tra-cuu-dat-cho', '' ),
	)
);

// Cache trang (WP Super Cache) của plugin: làm mới để trang công khai hiện ngay nội dung vừa đồng bộ.
if ( function_exists( 'mxt_core_flush_page_cache' ) ) {
	mxt_core_flush_page_cache();
}
WP_CLI::success( 'Nội dung T21 sẵn sàng.' );
