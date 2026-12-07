<?php
/**
 * Plugin Name:       Mây Xanh Booking
 * Description:       Nghiệp vụ đặt vé máy bay cho Mây Xanh Travel: chuyến bay giả lập, tìm chuyến, giữ chỗ, tính giá, đặt chỗ, email, vé PDF, trang quản trị. Lõi không phụ thuộc WooCommerce. Website demo – vé không có giá trị sử dụng.
 * Version:           0.2.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Mây Xanh Travel (portfolio demo)
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mxt
 * Domain Path:       /languages
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

define( 'MXT_BOOKING_VERSION', '0.2.0' );
define( 'MXT_BOOKING_FILE', __FILE__ );
define( 'MXT_BOOKING_DIR', plugin_dir_path( __FILE__ ) );
define( 'MXT_BOOKING_URL', plugin_dir_url( __FILE__ ) );

// WooCommerce chỉ là lớp giỏ + thanh toán; cấu hình an toàn cho SQLite (vô hại khi WooCommerce không bật).
require_once MXT_BOOKING_DIR . 'includes/woo-safe-config.php';

// Tầng dữ liệu (T03): tiện ích, lược đồ bảng tùy chỉnh, repository $wpdb.
require_once MXT_BOOKING_DIR . 'includes/helpers.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-db.php';
require_once MXT_BOOKING_DIR . 'includes/interface-mxt-seat-repository.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-repository.php';

// Nghiệp vụ thuần PHP (T05, T06): tính giá, giữ/trả ghế.
require_once MXT_BOOKING_DIR . 'includes/class-mxt-pricing.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-seat-service.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-hold-limits.php';

// Lịch bay (T07): bộ sinh lịch theo ngày + cron kéo dài; lệnh WP-CLI `wp mxt …`.
require_once MXT_BOOKING_DIR . 'includes/schedule-generator.php';
require_once MXT_BOOKING_DIR . 'includes/cli.php';

// Tìm chuyến + REST API mxt/v1 (T08).
require_once MXT_BOOKING_DIR . 'includes/class-mxt-search.php';
require_once MXT_BOOKING_DIR . 'includes/rest.php';

// Giao diện luồng đặt vé (T09–T11): bảo mật form dùng chung, tiện ích UI, form tìm chuyến, trang kết quả,
// form hành khách + dịch vụ tạo đặt chỗ.
require_once MXT_BOOKING_DIR . 'includes/form-security.php';
require_once MXT_BOOKING_DIR . 'includes/form-bot-guard.php'; // Chống bot + nhật ký chặn (audit 2026-12-07).
require_once MXT_BOOKING_DIR . 'includes/ui.php';
require_once MXT_BOOKING_DIR . 'includes/shortcodes.php';
require_once MXT_BOOKING_DIR . 'includes/results-page.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-booking-service.php';
require_once MXT_BOOKING_DIR . 'includes/hold-limits.php';
require_once MXT_BOOKING_DIR . 'includes/passenger-form.php';

// Hoàn tất đặt chỗ (T15–T16): mã đặt chỗ, xác nhận/huỷ, cron giữ chỗ, trang xác nhận, email, vé PDF.
require_once MXT_BOOKING_DIR . 'includes/class-mxt-booking-ref.php';
require_once MXT_BOOKING_DIR . 'includes/booking-finalize.php';
require_once MXT_BOOKING_DIR . 'includes/cron.php';
require_once MXT_BOOKING_DIR . 'includes/class-mxt-ticket-pdf.php';
require_once MXT_BOOKING_DIR . 'includes/confirmation.php';
require_once MXT_BOOKING_DIR . 'includes/emails.php';
require_once MXT_BOOKING_DIR . 'includes/emails-status.php';

// Tra cứu đặt chỗ + token thời gian cho form trên trang cache (T17).
require_once MXT_BOOKING_DIR . 'includes/lookup.php';

// Đường bay phổ biến (T19).
require_once MXT_BOOKING_DIR . 'includes/popular-routes.php';

// Form liên hệ + bản tin một hàng (T23), SEO/JSON-LD + không cache trang luồng đặt vé (T22, T25).
require_once MXT_BOOKING_DIR . 'includes/forms.php';
require_once MXT_BOOKING_DIR . 'includes/form-contact.php';
require_once MXT_BOOKING_DIR . 'includes/form-newsletter.php';
require_once MXT_BOOKING_DIR . 'includes/static-demo.php';
require_once MXT_BOOKING_DIR . 'includes/seo.php';
require_once MXT_BOOKING_DIR . 'includes/seo-fields.php';
require_once MXT_BOOKING_DIR . 'includes/assets.php';

// QC-BACKEND: thông tin kinh doanh một nguồn (Mây Xanh → Cài đặt website + shortcode) (BE-MXT-01), mã khuyến mãi
// đọc từ coupon WooCommerce (BE-MXT-03), giá & chính sách cấu hình được (BE-MXT-04), khối "Mây Xanh" (BE-MXT-08).
require_once MXT_BOOKING_DIR . 'includes/site-settings.php';
require_once MXT_BOOKING_DIR . 'includes/rules.php';
require_once MXT_BOOKING_DIR . 'includes/promos.php';
// Ô giá trị động trong chữ (định dạng RichText mxt/setting-token) – BE-MXT-R3-01.
require_once MXT_BOOKING_DIR . 'includes/setting-tokens.php';
require_once MXT_BOOKING_DIR . 'includes/patterns.php';
require_once MXT_BOOKING_DIR . 'includes/blocks.php';
require_once MXT_BOOKING_DIR . 'includes/blocks-content.php';

// Riêng tư trang tác giả: ?author=N và tác giả không có bài công khai → 404 (QC r1 BUG-004).
require_once MXT_BOOKING_DIR . 'includes/author-privacy.php';

// Gia cố: tắt XML-RPC (SEC-MXT-08).
require_once MXT_BOOKING_DIR . 'includes/hardening.php';

// Chuỗi tiếng Anh của plugin bên thứ ba → tiếng Việt; thông báo đăng nhập/quên mật khẩu chung chung (BUG-009, BUG-015).
require_once MXT_BOOKING_DIR . 'includes/i18n-overrides.php';

// Trang quản trị "Mây Xanh" (T18): đặt chỗ, lịch bay, xuất CSV. Chỉ nạp trong admin / admin-post.
if ( is_admin() ) {
	require_once MXT_BOOKING_DIR . 'includes/admin-bookings.php';
	require_once MXT_BOOKING_DIR . 'includes/admin-flights.php';
	require_once MXT_BOOKING_DIR . 'includes/admin-airports.php';
	require_once MXT_BOOKING_DIR . 'includes/csv-export.php';
}

// Lớp thanh toán WooCommerce (T12–T14, nhánh A): cấu hình checkout, cầu nối giỏ/đơn, cổng sandbox.
require_once MXT_BOOKING_DIR . 'includes/class-mxt-woo-bridge.php';
require_once MXT_BOOKING_DIR . 'includes/woo-config.php';
require_once MXT_BOOKING_DIR . 'includes/woo-account.php';

// Dữ liệu (T04): chuyến bay mẫu, hãng bay, meta box, bản ghi liên hệ/bản tin.
require_once MXT_BOOKING_DIR . 'includes/post-types.php';
require_once MXT_BOOKING_DIR . 'includes/meta-boxes.php';
require_once MXT_BOOKING_DIR . 'includes/inquiries.php';

Mxt_DB::init();
register_activation_hook( MXT_BOOKING_FILE, array( 'Mxt_DB', 'activate' ) );

/**
 * Tắt plugin: gỡ lịch cron của plugin (không xóa dữ liệu).
 *
 * @return void
 */
function mxt_core_deactivate() {
	wp_clear_scheduled_hook( 'mxt_extend_schedule' );
	wp_clear_scheduled_hook( 'mxt_release_expired_holds' );
}
register_deactivation_hook( MXT_BOOKING_FILE, 'mxt_core_deactivate' );

/**
 * Nạp bản dịch của plugin.
 *
 * @return void
 */
function mxt_core_load_textdomain() {
	load_plugin_textdomain( 'mxt', false, dirname( plugin_basename( MXT_BOOKING_FILE ) ) . '/languages' );
}
add_action( 'init', 'mxt_core_load_textdomain', 0 );

/**
 * Repository $wpdb dùng chung trong request.
 *
 * @return Mxt_Repository
 */
function mxt_repository() {
	static $repo = null;
	if ( null === $repo ) {
		$repo = new Mxt_Repository();
	}
	return $repo;
}

/**
 * Dịch vụ giữ/trả ghế dùng chung (repository $wpdb, đồng hồ hệ thống).
 *
 * @return Mxt_Seat_Service
 */
function mxt_seat_service() {
	static $service = null;
	if ( null === $service ) {
		$service = new Mxt_Seat_Service( mxt_repository(), null, mxt_rule( 'hold_minutes' ) * MINUTE_IN_SECONDS );
	}
	return $service;
}
