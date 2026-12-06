<?php
/**
 * Áp giới hạn chống giữ ghế hàng loạt (SEC-MXT-02) bằng số liệu từ DB; quy tắc thuần nằm ở Mxt_Hold_Limits.
 *
 * Filter:
 * - `mxt_max_pending_per_ip` (mặc định 2), `mxt_max_pending_per_email` (2): đặt chỗ chưa thanh toán còn hạn.
 * - `mxt_max_transfer_per_contact` (0): đặt chỗ chuyển khoản KHÁC đang chờ của cùng email/IP được phép.
 * - `mxt_transfer_cap_ratio` (0.2): phần sức chứa mỗi hạng của một chuyến-ngày được giữ cho chuyển khoản.
 * - `mxt_transfer_hold_seconds` (14400 = 4 giờ): thời gian giữ chỗ khi chọn chuyển khoản (booking-finalize.php).
 * - `mxt_max_holds_per_hour` (3): lượt giữ chỗ thành công mỗi giờ cho một IP (passenger-form.php).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Giá trị giới hạn sau filter.
 *
 * @param string $key pending_ip|pending_email|transfer_contact|transfer_ratio|holds_hour.
 * @return int|float
 */
function mxt_hold_limit( $key ) {
	switch ( $key ) {
		case 'pending_ip':
			return max( 1, (int) apply_filters( 'mxt_max_pending_per_ip', Mxt_Hold_Limits::MAX_PENDING_PER_IP ) );
		case 'pending_email':
			return max( 1, (int) apply_filters( 'mxt_max_pending_per_email', Mxt_Hold_Limits::MAX_PENDING_PER_EMAIL ) );
		case 'transfer_contact':
			return max( 0, (int) apply_filters( 'mxt_max_transfer_per_contact', Mxt_Hold_Limits::MAX_TRANSFER_PER_CONTACT ) );
		case 'transfer_ratio':
			return min( 1.0, max( 0.0, (float) apply_filters( 'mxt_transfer_cap_ratio', Mxt_Hold_Limits::TRANSFER_CAP_RATIO ) ) );
		case 'holds_hour':
			return max( 1, (int) apply_filters( 'mxt_max_holds_per_hour', Mxt_Hold_Limits::MAX_HOLDS_PER_HOUR ) );
	}
	return 0;
}

/**
 * Có được tạo thêm đặt chỗ chưa thanh toán cho email + IP hiện tại không.
 *
 * @param string $email   Email liên hệ đã kiểm.
 * @param string $ip_hash IP đã băm.
 * @return string '' nếu được; mã lỗi `pending_ip` | `pending_email`.
 */
function mxt_booking_pending_block( $email, $ip_hash ) {
	$repo = mxt_repository();
	$now  = mxt_now_utc();
	return Mxt_Hold_Limits::pending_check(
		$repo->count_pending_by( 'ip_hash', (string) $ip_hash, $now ),
		$repo->count_pending_by( 'contact_email', strtolower( (string) $email ), $now ),
		(int) mxt_hold_limit( 'pending_ip' ),
		(int) mxt_hold_limit( 'pending_email' )
	);
}

/**
 * Có được gia hạn giữ chỗ cho chuyển khoản không (theo email/IP và trần ghế mỗi chuyến-ngày).
 *
 * @param array $booking Đặt chỗ `pending`.
 * @return string '' nếu được; mã `transfer_contact` | `transfer_cap`.
 */
function mxt_booking_transfer_block( array $booking ) {
	$repo  = mxt_repository();
	$now   = mxt_now_utc();
	$id    = (int) $booking['id'];
	$other = max(
		$repo->count_pending_by( 'contact_email', strtolower( (string) $booking['contact_email'] ), $now, true, $id ),
		$repo->count_pending_by( 'ip_hash', isset( $booking['ip_hash'] ) ? (string) $booking['ip_hash'] : '', $now, true, $id )
	);
	$code  = '';
	foreach ( $repo->holds_for_booking( $id ) as $hold ) {
		if ( 'active' !== $hold['status'] ) {
			continue;
		}
		$sum      = $repo->held_seats_summary( (int) $hold['flight_day_id'], (string) $hold['cabin'], $now, $id );
		$left     = (int) $repo->get_seats( (int) $hold['flight_day_id'], (string) $hold['cabin'] );
		$capacity = $left + $sum['active'] + $sum['confirmed'];
		$code     = Mxt_Hold_Limits::transfer_check(
			$other,
			$sum['transfer'],
			(int) $hold['seats'],
			$capacity,
			(int) mxt_hold_limit( 'transfer_contact' ),
			(float) mxt_hold_limit( 'transfer_ratio' )
		);
		if ( '' !== $code ) {
			break;
		}
	}
	return $code;
}
