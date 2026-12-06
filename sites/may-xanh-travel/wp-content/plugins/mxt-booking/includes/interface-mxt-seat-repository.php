<?php
/**
 * Giao diện lưu trữ ghế + giữ chỗ cho Mxt_Seat_Service (thuần PHP, không phụ thuộc WordPress).
 *
 * Bản thật: Mxt_Repository ($wpdb, MySQL/SQLite). Bản test: Mxt_Memory_Seat_Repository (tests/support).
 *
 * Hợp đồng quan trọng (bản cài đặt phải giữ):
 * - decrement_seats() là thao tác nguyên tử "trừ nếu còn đủ": không bao giờ làm số ghế âm.
 * - transition_hold() là compare-and-set: chỉ đổi khi trạng thái hiện tại đúng bằng $from,
 *   trả true cho ĐÚNG MỘT lời gọi thành công (nền tảng của tính idempotent khi trả ghế).
 *
 * @package Mxt_Booking
 */

// File thuần PHP: được nạp cả trong WordPress lẫn trong test CLI (bootstrap định nghĩa MXT_TESTING); gọi thẳng qua web thì thoát.
defined( 'ABSPATH' ) || defined( 'MXT_TESTING' ) || exit;

/**
 * Lưu trữ ghế còn lại theo dòng lịch bay + bản ghi giữ chỗ.
 */
interface Mxt_Seat_Repository {

	/**
	 * Số ghế còn lại của một hạng.
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @return int|null null nếu không có dòng/hạng.
	 */
	public function get_seats( int $flight_day_id, string $cabin ): ?int;

	/**
	 * Trừ ghế nguyên tử khi còn đủ.
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @param int    $seats         Số ghế (> 0).
	 * @return bool true nếu đã trừ; false nếu không đủ ghế / không có dòng.
	 */
	public function decrement_seats( int $flight_day_id, string $cabin, int $seats ): bool;

	/**
	 * Cộng trả ghế.
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @param int    $seats         Số ghế (> 0).
	 * @return bool
	 */
	public function increment_seats( int $flight_day_id, string $cabin, int $seats ): bool;

	/**
	 * Lưu bản ghi giữ chỗ.
	 *
	 * @param array $hold booking_id, flight_day_id, cabin, seats, status, expires_at, created_at.
	 * @return int Id mới, 0 nếu lỗi.
	 */
	public function insert_hold( array $hold ): int;

	/**
	 * Đọc một bản ghi giữ chỗ.
	 *
	 * @param int $hold_id Id.
	 * @return array|null Cột => giá trị (id, booking_id, flight_day_id, cabin, seats, status, expires_at…).
	 */
	public function get_hold( int $hold_id ): ?array;

	/**
	 * Đổi trạng thái giữ chỗ nếu trạng thái hiện tại là $from (compare-and-set).
	 *
	 * @param int    $hold_id Id.
	 * @param string $from    Trạng thái hiện tại bắt buộc.
	 * @param string $to      Trạng thái mới.
	 * @param string $now     Thời điểm UTC `Y-m-d H:i:s`.
	 * @return bool true nếu lời gọi này đã đổi trạng thái.
	 */
	public function transition_hold( int $hold_id, string $from, string $to, string $now ): bool;

	/**
	 * Id các giữ chỗ `active` đã quá hạn.
	 *
	 * @param string $now   Thời điểm UTC `Y-m-d H:i:s`.
	 * @param int    $limit Số tối đa.
	 * @return int[]
	 */
	public function expired_active_hold_ids( string $now, int $limit ): array;
}
