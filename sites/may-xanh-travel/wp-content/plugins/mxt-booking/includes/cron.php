<?php
/**
 * Cron giữ chỗ (T15): `mxt_release_expired_holds` mỗi phút (WP-Cron).
 *
 * 1. Lượt giữ `active` đã quá hạn → `expired`, cộng trả ghế (Mxt_Seat_Service::release_expired, idempotent).
 * 2. Đặt chỗ `pending` đã quá hạn giữ chỗ → `cancelled` (lý do `expired`); đơn WooCommerce đi kèm (nếu có, đang
 *    chờ thanh toán / tạm giữ) được chuyển "Đã huỷ" qua action `mxt_booking_cancelled` mà lớp cầu nối lắng nghe.
 * Kiểm "lười" mỗi lần tìm chuyến (class-mxt-search.php) đảm bảo ghế đúng ngay cả khi cron chưa chạy.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lịch "mỗi phút".
 *
 * @param array $schedules Lịch hiện có.
 * @return array
 */
function mxt_core_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['mxt_every_minute'] ) ) {
		$schedules['mxt_every_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Mỗi phút (Mây Xanh)', 'mxt' ),
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'mxt_core_cron_schedules' ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- giữ chỗ 15 phút cần trả ghế đúng hạn.

/**
 * Đặt lịch cron nếu chưa có.
 *
 * @return void
 */
function mxt_core_schedule_hold_cron() {
	if ( ! wp_next_scheduled( 'mxt_release_expired_holds' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'mxt_every_minute', 'mxt_release_expired_holds' );
	}
}
add_action( 'init', 'mxt_core_schedule_hold_cron' );

/**
 * Trả ghế của lượt giữ quá hạn và huỷ đặt chỗ quá hạn.
 *
 * @param int $limit Số tối đa mỗi loại trong một lượt.
 * @return array{holds: int, bookings: int}
 */
function mxt_release_expired_holds( $limit = 200 ) {
	$limit    = max( 1, (int) $limit );
	$holds    = mxt_seat_service()->release_expired( $limit );
	$bookings = 0;
	foreach ( mxt_repository()->expired_pending_booking_ids( mxt_now_utc(), $limit ) as $booking_id ) {
		if ( mxt_booking_cancel( $booking_id, 'expired' ) ) {
			++$bookings;
		}
	}
	return array(
		'holds'    => $holds,
		'bookings' => $bookings,
	);
}

/**
 * Callback cron (không tham số).
 *
 * @return void
 */
function mxt_core_run_hold_cron() {
	mxt_release_expired_holds();
}
add_action( 'mxt_release_expired_holds', 'mxt_core_run_hold_cron' );
