<?php
/**
 * Giá & chính sách cấu hình được (QC-BACKEND BE-MXT-04): thuế phí/khách, % trẻ em, % em bé, số khách tối đa, thời gian
 * giữ chỗ, hạn mức giữ chỗ – đọc từ Mây Xanh → Cài đặt website (option `mxt_site_settings`, includes/site-settings.php).
 *
 * - Mxt_Pricing (PHP thuần) nhận giá trị qua Mxt_Pricing::configure() ở `init` (sau khi nạp bản dịch).
 * - Thời gian giữ chỗ: mxt_seat_service() truyền vào Mxt_Seat_Service.
 * - Hạn mức giữ chỗ: mặc định của các filter `mxt_max_pending_per_ip`, `mxt_max_pending_per_email`,
 *   `mxt_max_holds_per_hour` (includes/hold-limits.php) lấy từ cài đặt; filter vẫn ghi đè được.
 * - Chuỗi hiển thị ("15 phút", "450.000 ₫", "75%", "10%", "9 khách") tính từ các hàm bên dưới; trong nội dung trang dùng
 *   shortcode [mxt_hold], [mxt_tax], [mxt_child_pct], [mxt_infant_pct], [mxt_max_pax].
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Một quy tắc dạng số nguyên (đã kiểm khoảng khi lưu; ngoài khoảng → mặc định).
 *
 * @param string $key tax_per_pax | child_percent | infant_percent | max_pax | hold_minutes | pending_per_ip |
 *                    pending_per_email | holds_per_hour.
 * @return int
 */
function mxt_rule( $key ) {
	$fields = mxt_site_settings_fields();
	if ( ! isset( $fields[ $key ] ) || 'int' !== $fields[ $key ]['type'] ) {
		return 0;
	}
	$defaults = mxt_site_settings_defaults();
	$value    = mxt_site_setting( $key );
	$value    = 1 === preg_match( '/^\d{1,9}$/', $value ) ? (int) $value : (int) $defaults[ $key ];
	return ( $value >= (int) $fields[ $key ]['min'] && $value <= (int) $fields[ $key ]['max'] ) ? $value : (int) $defaults[ $key ];
}

/**
 * Nạp quy tắc giá vào Mxt_Pricing (mỗi request; cài đặt đổi → request sau dùng giá trị mới).
 *
 * @return void
 */
function mxt_core_configure_pricing() {
	Mxt_Pricing::configure(
		array(
			'tax_per_pax'    => mxt_rule( 'tax_per_pax' ),
			'child_percent'  => mxt_rule( 'child_percent' ),
			'infant_percent' => mxt_rule( 'infant_percent' ),
			'max_pax'        => mxt_rule( 'max_pax' ),
		)
	);
}
add_action( 'init', 'mxt_core_configure_pricing', 1 );
add_action( 'update_option_mxt_site_settings', 'mxt_core_configure_pricing', 20 );

/**
 * Mặc định của các filter hạn mức giữ chỗ = cài đặt (ưu tiên 5: filter khác vẫn ghi đè được).
 *
 * @return void
 */
function mxt_core_hold_limit_defaults() {
	add_filter(
		'mxt_max_pending_per_ip',
		static function () {
			return mxt_rule( 'pending_per_ip' );
		},
		5
	);
	add_filter(
		'mxt_max_pending_per_email',
		static function () {
			return mxt_rule( 'pending_per_email' );
		},
		5
	);
	add_filter(
		'mxt_max_holds_per_hour',
		static function () {
			return mxt_rule( 'holds_per_hour' );
		},
		5
	);
}
add_action( 'init', 'mxt_core_hold_limit_defaults', 1 );

/**
 * Chữ "15 phút" của thời gian giữ chỗ.
 *
 * @return string
 */
function mxt_rule_hold_text() {
	/* translators: %d: số phút giữ chỗ. */
	return sprintf( __( '%d phút', 'mxt' ), mxt_rule( 'hold_minutes' ) );
}

/**
 * Chữ "450.000 ₫" của thuế phí mỗi khách.
 *
 * @return string
 */
function mxt_rule_tax_text() {
	return mxt_format_vnd( mxt_rule( 'tax_per_pax' ) );
}

/**
 * Chữ phần trăm, vd "75%".
 *
 * @param string $key child_percent | infant_percent.
 * @return string
 */
function mxt_rule_percent_text( $key ) {
	/* translators: %d: phần trăm. */
	return sprintf( __( '%d%%', 'mxt' ), mxt_rule( $key ) );
}

/**
 * Shortcode số liệu chính sách: [mxt_hold], [mxt_tax], [mxt_child_pct], [mxt_infant_pct], [mxt_max_pax].
 *
 * @param array|string $atts Thuộc tính (không dùng).
 * @param string       $content Nội dung (không dùng).
 * @param string       $tag  Tên shortcode.
 * @return string
 */
function mxt_core_rule_shortcode( $atts, $content = '', $tag = '' ) {
	switch ( $tag ) {
		case 'mxt_hold':
			return esc_html( mxt_rule_hold_text() );
		case 'mxt_tax':
			return esc_html( mxt_rule_tax_text() );
		case 'mxt_child_pct':
			return esc_html( mxt_rule_percent_text( 'child_percent' ) );
		case 'mxt_infant_pct':
			return esc_html( mxt_rule_percent_text( 'infant_percent' ) );
		case 'mxt_max_pax':
			return esc_html( (string) mxt_rule( 'max_pax' ) );
	}
	return '';
}
foreach ( array( 'mxt_hold', 'mxt_tax', 'mxt_child_pct', 'mxt_infant_pct', 'mxt_max_pax' ) as $mxt_rule_tag ) {
	add_shortcode( $mxt_rule_tag, 'mxt_core_rule_shortcode' );
}
unset( $mxt_rule_tag );
