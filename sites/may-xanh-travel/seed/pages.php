<?php
/**
 * Seed trang của luồng đặt vé (T09–T11, T15, T17) – chạy bằng: bash scripts/wp.sh may-xanh-travel eval-file sites/may-xanh-travel/seed/pages.php
 *
 * Idempotent theo meta `mxt_seed_key`; nội dung chỉ được đồng bộ khi chưa bị sửa tay (xem seed/lib.php).
 * Trang do tác giả hư cấu "Quang Minh" (vai trò author) đứng tên, không phải tài khoản quản trị. Không bật bình luận.
 * Trang chủ: hero (H1 + form tìm chuyến) và "Đường bay phổ biến" do front-page.php của mxt-child in (T20);
 * nội dung trang chủ dành cho các section T22 → hiện để trống.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/lib.php';

$mxt_author = mxt_seed_author();

// Nội dung trang chủ của bản seed trước T20 (H1 + form) – được phép thay vì H1 nay nằm trong front-page.php.
$mxt_home_legacy = "<!-- wp:group {\"className\":\"mxt-ui mxt-wrap mxt-home-hero\"} -->\n<div class=\"wp-block-group mxt-ui mxt-wrap mxt-home-hero\"><!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">Săn vé máy bay giá tốt, bay nhẹ nhàng cùng Mây Xanh</h1>\n<!-- /wp:heading -->\n\n<!-- wp:shortcode -->\n[mxt_search_form]\n<!-- /wp:shortcode --></div>\n<!-- /wp:group -->";

// T22: nội dung trang chủ (khuyến mãi, lý do, đánh giá, FAQ) do seed/content.php đồng bộ từ content/pages/home.html
// (cần bộ dựng placeholder ảnh/icon ở đó) → bước này chỉ tạo trang khi chưa có, không đồng bộ nội dung.
$mxt_home = mxt_seed_page(
	'page-home',
	'trang-chu',
	'Trang chủ',
	'',
	$mxt_author,
	array(
		'legacy' => array( $mxt_home_legacy ),
		'sync'   => false,
	)
);
mxt_seed_page( 'page-search', 'tim-chuyen', 'Tìm chuyến bay', "<!-- wp:shortcode -->\n[mxt_search_results]\n<!-- /wp:shortcode -->", $mxt_author );
mxt_seed_page( 'page-passengers', 'hanh-khach', 'Thông tin hành khách', "<!-- wp:shortcode -->\n[mxt_passenger_form]\n<!-- /wp:shortcode -->", $mxt_author );
// T15: trang xác nhận đặt chỗ (mở bằng mã + chữ ký HMAC; không có tham số hợp lệ → 404 + thông báo chung).
mxt_seed_page( 'page-confirmation', 'xac-nhan', 'Xác nhận đặt chỗ', "<!-- wp:shortcode -->\n[mxt_confirmation]\n<!-- /wp:shortcode -->", $mxt_author );
// T17: tra cứu đặt chỗ bằng mã + email (REST POST /mxt/v1/lookup; không JS thì POST về chính trang).
mxt_seed_page( 'page-lookup', 'tra-cuu-dat-cho', 'Tra cứu đặt chỗ', "<!-- wp:shortcode -->\n[mxt_lookup_form]\n<!-- /wp:shortcode -->", $mxt_author );

if ( 'page' !== get_option( 'show_on_front' ) ) {
	update_option( 'show_on_front', 'page' );
}
if ( (int) get_option( 'page_on_front' ) !== $mxt_home ) {
	update_option( 'page_on_front', $mxt_home );
	WP_CLI::log( '• trang chủ tĩnh = #' . $mxt_home );
}
WP_CLI::success( 'Trang luồng đặt vé sẵn sàng.' );
