<?php
/**
 * Repository giả trong bộ nhớ cho test Mxt_Seat_Service (giữ đúng hợp đồng Mxt_Seat_Repository).
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

/**
 * Lưu ghế + giữ chỗ trong mảng.
 */
final class Mxt_Memory_Seat_Repository implements Mxt_Seat_Repository {

	/**
	 * Ghế: [flight_day_id][cabin] => số ghế.
	 *
	 * @var array<int, array<string, int>>
	 */
	public array $seats = array();

	/**
	 * Giữ chỗ: id => bản ghi.
	 *
	 * @var array<int, array>
	 */
	public array $holds = array();

	/**
	 * Giả lập lỗi ghi bản ghi giữ chỗ.
	 *
	 * @var bool
	 */
	public bool $fail_insert = false;

	/**
	 * Đếm số lần cộng ghế (kiểm idempotent).
	 *
	 * @var int
	 */
	public int $increments = 0;

	/**
	 * Thêm một dòng lịch bay.
	 *
	 * @param int $id   Id.
	 * @param int $eco  Ghế Phổ thông.
	 * @param int $prem Ghế Phổ thông đặc biệt.
	 * @param int $biz  Ghế Thương gia.
	 * @return void
	 */
	public function add_day( int $id, int $eco, int $prem = 0, int $biz = 0 ): void {
		$this->seats[ $id ] = array(
			'eco'  => $eco,
			'prem' => $prem,
			'biz'  => $biz,
		);
	}

	public function get_seats( int $flight_day_id, string $cabin ): ?int {
		return $this->seats[ $flight_day_id ][ $cabin ] ?? null;
	}

	public function decrement_seats( int $flight_day_id, string $cabin, int $seats ): bool {
		if ( $seats <= 0 || ! isset( $this->seats[ $flight_day_id ][ $cabin ] ) || $this->seats[ $flight_day_id ][ $cabin ] < $seats ) {
			return false;
		}
		$this->seats[ $flight_day_id ][ $cabin ] -= $seats;
		return true;
	}

	public function increment_seats( int $flight_day_id, string $cabin, int $seats ): bool {
		if ( $seats <= 0 || ! isset( $this->seats[ $flight_day_id ][ $cabin ] ) ) {
			return false;
		}
		$this->seats[ $flight_day_id ][ $cabin ] += $seats;
		++$this->increments;
		return true;
	}

	public function insert_hold( array $hold ): int {
		if ( $this->fail_insert ) {
			return 0;
		}
		$id                 = count( $this->holds ) + 1;
		$hold['id']         = $id;
		$this->holds[ $id ] = $hold;
		return $id;
	}

	public function get_hold( int $hold_id ): ?array {
		return $this->holds[ $hold_id ] ?? null;
	}

	public function transition_hold( int $hold_id, string $from, string $to, string $now ): bool {
		if ( ! isset( $this->holds[ $hold_id ] ) || $this->holds[ $hold_id ]['status'] !== $from ) {
			return false;
		}
		$this->holds[ $hold_id ]['status']     = $to;
		$this->holds[ $hold_id ]['updated_at'] = $now;
		return true;
	}

	public function expired_active_hold_ids( string $now, int $limit ): array {
		$ids = array();
		foreach ( $this->holds as $id => $hold ) {
			if ( 'active' === $hold['status'] && $hold['expires_at'] <= $now ) {
				$ids[] = $id;
			}
		}
		return array_slice( $ids, 0, $limit );
	}
}
