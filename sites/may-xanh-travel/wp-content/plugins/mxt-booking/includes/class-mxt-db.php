<?php
/**
 * Lược đồ bảng tùy chỉnh của mxt-booking (T03).
 *
 * Ba bảng (tiền tố $wpdb->prefix): `mxt_flight_days` (lịch bay theo ngày, ghế còn lại),
 * `mxt_holds` (giữ chỗ 15 phút), `mxt_bookings` (đặt chỗ, dữ liệu cá nhân – chỉ admin đọc).
 *
 * Tạo/nâng cấp bằng dbDelta khi kích hoạt plugin và khi option `mxt_db_version` khác MXT_DB::VERSION.
 * Chỉ dùng kiểu cột/cú pháp chạy được trên cả MySQL lẫn SQLite (plugin sqlite-database-integration):
 * không ENGINE=, không ON DUPLICATE KEY, không khóa ngoại.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Quản lý lược đồ.
 */
final class Mxt_DB {

	/**
	 * Phiên bản lược đồ. Đổi số này khi sửa CREATE TABLE để dbDelta chạy lại.
	 */
	const VERSION = '2';

	/**
	 * Option lưu phiên bản lược đồ đã cài.
	 */
	const OPTION = 'mxt_db_version';

	/**
	 * Gắn hook: kiểm tra phiên bản lược đồ mỗi lần nạp plugin (đọc option autoload, rẻ).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 5 );
	}

	/**
	 * Tên đầy đủ (có tiền tố) của một bảng.
	 *
	 * @param string $name flight_days|holds|bookings.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'mxt_' . $name;
	}

	/**
	 * Tên ba bảng.
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array( self::table( 'flight_days' ), self::table( 'holds' ), self::table( 'bookings' ) );
	}

	/**
	 * Câu CREATE TABLE theo định dạng dbDelta (mỗi cột một dòng, `PRIMARY KEY  (id)` hai dấu cách).
	 *
	 * @return string[]
	 */
	public static function schema() {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();
		$days    = self::table( 'flight_days' );
		$holds   = self::table( 'holds' );
		$book    = self::table( 'bookings' );

		return array(
			"CREATE TABLE {$days} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
flight_id bigint(20) unsigned NOT NULL,
flight_no varchar(10) NOT NULL,
airline_id bigint(20) unsigned NOT NULL DEFAULT 0,
origin varchar(3) NOT NULL,
destination varchar(3) NOT NULL,
flight_date date NOT NULL,
dep_time varchar(5) NOT NULL,
arr_time varchar(5) NOT NULL,
duration_min int(11) NOT NULL DEFAULT 0,
price_eco bigint(20) NOT NULL DEFAULT 0,
price_prem bigint(20) NOT NULL DEFAULT 0,
price_biz bigint(20) NOT NULL DEFAULT 0,
seats_eco int(11) NOT NULL DEFAULT 0,
seats_prem int(11) NOT NULL DEFAULT 0,
seats_biz int(11) NOT NULL DEFAULT 0,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY flight_day (flight_id,flight_date),
KEY route_date (origin,destination,flight_date)
) {$collate};",
			"CREATE TABLE {$holds} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
flight_day_id bigint(20) unsigned NOT NULL,
cabin varchar(4) NOT NULL,
seats int(11) NOT NULL,
status varchar(10) NOT NULL DEFAULT 'active',
expires_at datetime NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status_expires (status,expires_at),
KEY booking (booking_id)
) {$collate};",
			"CREATE TABLE {$book} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ref varchar(6) DEFAULT NULL,
status varchar(12) NOT NULL DEFAULT 'pending',
order_id bigint(20) unsigned DEFAULT NULL,
out_day_id bigint(20) unsigned NOT NULL,
ret_day_id bigint(20) unsigned DEFAULT NULL,
cabin varchar(4) NOT NULL,
adults int(11) NOT NULL DEFAULT 1,
children int(11) NOT NULL DEFAULT 0,
infants int(11) NOT NULL DEFAULT 0,
contact_name varchar(100) NOT NULL DEFAULT '',
contact_phone varchar(20) NOT NULL DEFAULT '',
contact_email varchar(100) NOT NULL DEFAULT '',
passengers longtext NOT NULL,
fare_total bigint(20) NOT NULL DEFAULT 0,
tax_total bigint(20) NOT NULL DEFAULT 0,
discount_total bigint(20) NOT NULL DEFAULT 0,
grand_total bigint(20) NOT NULL DEFAULT 0,
currency varchar(3) NOT NULL DEFAULT 'VND',
note varchar(255) NOT NULL DEFAULT '',
ip_hash varchar(24) NOT NULL DEFAULT '',
hold_expires_at datetime DEFAULT NULL,
paid_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY ref (ref),
KEY status (status),
KEY order_id (order_id),
KEY status_email (status,contact_email),
KEY status_ip (status,ip_hash)
) {$collate};",
		);
	}

	/**
	 * Tạo/nâng cấp bảng bằng dbDelta và ghi phiên bản. Gọi lại nhiều lần an toàn.
	 *
	 * @return void
	 */
	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema() );
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * Chạy install() khi phiên bản lược đồ đã lưu khác phiên bản trong code.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::VERSION !== get_option( self::OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Hook kích hoạt plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();
	}
}
