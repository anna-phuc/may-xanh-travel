<?php
/**
 * Giới hạn chống giữ ghế hàng loạt (SEC-MXT-02) – logic thuần PHP, test bằng PHPUnit.
 *
 * - Đặt chỗ chưa thanh toán (`pending`, còn hạn): tối đa N theo IP đã băm và N theo email liên hệ.
 * - Gia hạn giữ chỗ cho chuyển khoản chỉ khi: email/IP chưa có quá M đặt chỗ chuyển khoản đang chờ, và tổng ghế
 *   đang giữ cho chuyển khoản trên chuyến-ngày (cùng hạng) sau khi cộng lượt này ≤ tỷ lệ trần × sức chứa.
 *
 * Số liệu (đếm từ DB) do tầng WordPress truyền vào; giá trị mặc định lọc được qua filter (xem includes/hold-limits.php).
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

// Lớp thuần PHP: nạp trong WordPress hoặc trong test CLI (bootstrap định nghĩa MXT_TESTING); gọi thẳng qua web thì thoát.
defined( 'ABSPATH' ) || defined( 'MXT_TESTING' ) || exit;

/**
 * Quy tắc giới hạn giữ chỗ.
 */
final class Mxt_Hold_Limits {

	/** Đặt chỗ chưa thanh toán tối đa cho một IP đã băm. */
	const MAX_PENDING_PER_IP = 2;

	/** Đặt chỗ chưa thanh toán tối đa cho một email liên hệ. */
	const MAX_PENDING_PER_EMAIL = 2;

	/** Đặt chỗ chuyển khoản đang chờ tối đa (khác lượt đang xét) cho cùng email hoặc IP. */
	const MAX_TRANSFER_PER_CONTACT = 0;

	/** Tỷ lệ sức chứa tối đa của một chuyến-ngày (mỗi hạng) được giữ cho chuyển khoản. */
	const TRANSFER_CAP_RATIO = 0.2;

	/** Thời gian giữ chỗ khi chọn chuyển khoản (giây): 4 giờ. */
	const TRANSFER_HOLD_SECONDS = 14400;

	/** Lượt giữ chỗ thành công tối đa cho một IP trong một giờ. */
	const MAX_HOLDS_PER_HOUR = 3;

	/**
	 * Được tạo thêm đặt chỗ chưa thanh toán không.
	 *
	 * @param int $pending_by_ip    Số đặt chỗ `pending` còn hạn của IP này.
	 * @param int $pending_by_email Số đặt chỗ `pending` còn hạn của email này.
	 * @param int $max_ip           Trần theo IP (≥ 1).
	 * @param int $max_email        Trần theo email (≥ 1).
	 * @return string '' nếu được; `pending_ip` hoặc `pending_email` nếu vượt trần.
	 */
	public static function pending_check( int $pending_by_ip, int $pending_by_email, int $max_ip = self::MAX_PENDING_PER_IP, int $max_email = self::MAX_PENDING_PER_EMAIL ): string {
		if ( max( 0, $pending_by_ip ) >= max( 1, $max_ip ) ) {
			return 'pending_ip';
		}
		if ( max( 0, $pending_by_email ) >= max( 1, $max_email ) ) {
			return 'pending_email';
		}
		return '';
	}

	/**
	 * Số ghế tối đa được giữ cho chuyển khoản trên một chuyến-ngày (một hạng).
	 *
	 * @param int   $capacity Sức chứa hạng (ghế còn lại + ghế đang giữ/đã chốt).
	 * @param float $ratio    Tỷ lệ 0–1.
	 * @return int
	 */
	public static function transfer_cap( int $capacity, float $ratio = self::TRANSFER_CAP_RATIO ): int {
		$ratio = min( 1.0, max( 0.0, $ratio ) );
		return (int) floor( max( 0, $capacity ) * $ratio + 1e-9 );
	}

	/**
	 * Được gia hạn giữ chỗ cho chuyển khoản không.
	 *
	 * @param int   $other_transfers   Số đặt chỗ chuyển khoản khác đang chờ của cùng email hoặc IP.
	 * @param int   $held_for_transfer Ghế đang giữ cho chuyển khoản trên chuyến-ngày (không gồm lượt này).
	 * @param int   $requested         Ghế của lượt này.
	 * @param int   $capacity          Sức chứa hạng.
	 * @param int   $max_per_contact   Trần đặt chỗ chuyển khoản khác cho một email/IP.
	 * @param float $ratio             Tỷ lệ trần ghế.
	 * @return string '' nếu được; `transfer_contact` hoặc `transfer_cap` nếu không.
	 */
	public static function transfer_check( int $other_transfers, int $held_for_transfer, int $requested, int $capacity, int $max_per_contact = self::MAX_TRANSFER_PER_CONTACT, float $ratio = self::TRANSFER_CAP_RATIO ): string {
		if ( max( 0, $other_transfers ) > max( 0, $max_per_contact ) ) {
			return 'transfer_contact';
		}
		if ( $requested < 1 || max( 0, $held_for_transfer ) + $requested > self::transfer_cap( $capacity, $ratio ) ) {
			return 'transfer_cap';
		}
		return '';
	}
}
