<?php
/**
 * Dịch vụ giữ/trả ghế (T06) – PHP thuần, KHÔNG gọi hàm WordPress.
 *
 * Vòng đời giữ chỗ: `active` (đã trừ ghế, hạn mặc định 15 phút – cấu hình ở Mây Xanh → Cài đặt website) → `confirmed` (thanh toán xong, ghế giữ luôn)
 * hoặc `released` (huỷ/thất bại, cộng trả ghế) hoặc `expired` (quá hạn, cộng trả ghế).
 * Đơn đã `confirmed` mà bị huỷ sau đó → `released` (cộng trả ghế).
 *
 * Bất biến:
 * - Không bán quá số ghế: trừ ghế bằng thao tác nguyên tử "trừ nếu còn đủ" của repository.
 * - Trả ghế idempotent: chỉ lời gọi chuyển trạng thái thành công (compare-and-set) mới cộng ghế,
 *   nên gọi release()/expire() hai lần (hoặc cron + kiểm lười cùng lúc) chỉ cộng một lần.
 * - Thứ tự "đổi trạng thái rồi mới cộng ghế": nếu tiến trình chết giữa chừng thì mất ghế (an toàn),
 *   không bao giờ cộng thừa.
 *
 * Kết quả trả về dạng mảng: ok (bool), changed (bool), code (mã lỗi, rỗng nếu ok), hold_id,
 * expires_at, seats_left (nếu biết). Tầng WordPress đổi `code` thành câu tiếng Việt (mxt_error_message()).
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

// Lớp thuần PHP: nạp trong WordPress hoặc trong test CLI (bootstrap định nghĩa MXT_TESTING); gọi thẳng qua web thì thoát.
defined( 'ABSPATH' ) || defined( 'MXT_TESTING' ) || exit;

/**
 * Giữ/xác nhận/trả ghế.
 */
final class Mxt_Seat_Service {

	/** Thời gian giữ chỗ mặc định (giây). Giá trị đang dùng: thuộc tính $hold_ttl (tầng WP truyền từ cài đặt). */
	const HOLD_TTL = 900;

	/** Khoảng hợp lệ của thời gian giữ chỗ (giây): 5–60 phút. */
	const HOLD_TTL_MIN = 300;
	const HOLD_TTL_MAX = 3600;

	/** Hạng ghế hợp lệ. */
	const CABINS = array( 'eco', 'prem', 'biz' );

	/** Tối đa ghế một lượt giữ (9 khách, em bé không chiếm ghế nên thực tế ≤ 9). */
	const MAX_SEATS = 9;

	/**
	 * Lưu trữ.
	 *
	 * @var Mxt_Seat_Repository
	 */
	private Mxt_Seat_Repository $repo;

	/**
	 * Đồng hồ (trả unix timestamp) – tiêm vào để test thời gian hết hạn.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Thời gian giữ chỗ (giây) của dịch vụ này.
	 *
	 * @var int
	 */
	private int $hold_ttl;

	/**
	 * Khởi tạo.
	 *
	 * @param Mxt_Seat_Repository $repo     Lưu trữ.
	 * @param callable|null       $clock    Hàm trả thời điểm hiện tại (unix); null = time().
	 * @param int                 $hold_ttl Thời gian giữ chỗ (giây, 300–3600); ngoài khoảng → HOLD_TTL.
	 */
	public function __construct( Mxt_Seat_Repository $repo, ?callable $clock = null, int $hold_ttl = self::HOLD_TTL ) {
		$this->repo     = $repo;
		$this->clock    = $clock ?? 'time';
		$this->hold_ttl = ( $hold_ttl >= self::HOLD_TTL_MIN && $hold_ttl <= self::HOLD_TTL_MAX ) ? $hold_ttl : self::HOLD_TTL;
	}

	/**
	 * Thời gian giữ chỗ đang dùng (giây).
	 *
	 * @return int
	 */
	public function hold_ttl(): int {
		return $this->hold_ttl;
	}

	/**
	 * Thời điểm hiện tại UTC `Y-m-d H:i:s` (cộng thêm giây nếu cần).
	 *
	 * @param int $offset Giây.
	 * @return string
	 */
	private function now( int $offset = 0 ): string {
		return gmdate( 'Y-m-d H:i:s', (int) call_user_func( $this->clock ) + $offset );
	}

	/**
	 * Mẫu kết quả.
	 *
	 * @param bool   $ok      Thành công.
	 * @param string $code    Mã lỗi/trạng thái.
	 * @param array  $extra   Trường thêm.
	 * @return array
	 */
	private function result( bool $ok, string $code = '', array $extra = array() ): array {
		return array_merge(
			array(
				'ok'      => $ok,
				'changed' => false,
				'code'    => $code,
				'hold_id' => 0,
			),
			$extra
		);
	}

	/**
	 * Giữ ghế: trừ nguyên tử rồi ghi bản ghi `active` hạn $hold_ttl giây.
	 *
	 * @param int    $flight_day_id Id dòng lịch bay.
	 * @param string $cabin         eco|prem|biz.
	 * @param int    $seats         Số ghế (NL + TE), 1–9.
	 * @param int    $booking_id    Id đặt chỗ (0 nếu chưa có).
	 * @return array ok + hold_id + expires_at; lỗi: cabin_invalid | seats_invalid | flight_not_found | sold_out | storage_error.
	 */
	public function hold( int $flight_day_id, string $cabin, int $seats, int $booking_id = 0 ): array {
		if ( ! in_array( $cabin, self::CABINS, true ) ) {
			return $this->result( false, 'cabin_invalid' );
		}
		if ( $seats < 1 || $seats > self::MAX_SEATS ) {
			return $this->result( false, 'seats_invalid' );
		}
		if ( $flight_day_id <= 0 || null === $this->repo->get_seats( $flight_day_id, $cabin ) ) {
			return $this->result( false, 'flight_not_found' );
		}
		if ( ! $this->repo->decrement_seats( $flight_day_id, $cabin, $seats ) ) {
			return $this->result( false, 'sold_out', array( 'seats_left' => $this->repo->get_seats( $flight_day_id, $cabin ) ) );
		}

		$now     = $this->now();
		$expires = $this->now( $this->hold_ttl );
		$hold_id = $this->repo->insert_hold(
			array(
				'booking_id'    => max( 0, $booking_id ),
				'flight_day_id' => $flight_day_id,
				'cabin'         => $cabin,
				'seats'         => $seats,
				'status'        => 'active',
				'expires_at'    => $expires,
				'created_at'    => $now,
			)
		);
		if ( $hold_id <= 0 ) {
			// Không ghi được bản ghi giữ chỗ: cộng trả ngay để không mất ghế.
			$this->repo->increment_seats( $flight_day_id, $cabin, $seats );
			return $this->result( false, 'storage_error' );
		}

		return $this->result(
			true,
			'',
			array(
				'changed'    => true,
				'hold_id'    => $hold_id,
				'expires_at' => $expires,
				'seats_left' => $this->repo->get_seats( $flight_day_id, $cabin ),
			)
		);
	}

	/**
	 * Xác nhận giữ chỗ (thanh toán xong). Không đổi số ghế. Gọi lại khi đã confirmed → ok, changed=false.
	 * Đã quá hạn (dù cron chưa chạy) → chuyển `expired`, trả ghế, báo `hold_expired`.
	 *
	 * @param int $hold_id Id giữ chỗ.
	 * @return array
	 */
	public function confirm( int $hold_id ): array {
		$hold = $this->repo->get_hold( $hold_id );
		if ( null === $hold ) {
			return $this->result( false, 'hold_not_found' );
		}
		if ( 'confirmed' === $hold['status'] ) {
			return $this->result( true, '', array( 'hold_id' => $hold_id ) );
		}
		if ( 'active' !== $hold['status'] ) {
			return $this->result( false, 'hold_not_active', array( 'hold_id' => $hold_id ) );
		}
		if ( (string) $hold['expires_at'] <= $this->now() ) {
			$this->expire( $hold_id );
			return $this->result( false, 'hold_expired', array( 'hold_id' => $hold_id ) );
		}
		if ( $this->repo->transition_hold( $hold_id, 'active', 'confirmed', $this->now() ) ) {
			return $this->result(
				true,
				'',
				array(
					'hold_id' => $hold_id,
					'changed' => true,
				)
			);
		}
		// Có tiến trình khác đổi trạng thái cùng lúc: đọc lại để trả kết quả đúng.
		$hold = $this->repo->get_hold( $hold_id );
		$ok   = null !== $hold && 'confirmed' === $hold['status'];
		return $this->result( $ok, $ok ? '' : 'hold_not_active', array( 'hold_id' => $hold_id ) );
	}

	/**
	 * Trả ghế (huỷ đơn / thanh toán thất bại / khách bỏ). Từ `active` hoặc `confirmed` → `released`.
	 * Idempotent: lần gọi sau trả ok, changed=false, không cộng ghế lần nữa.
	 *
	 * @param int $hold_id Id giữ chỗ.
	 * @return array
	 */
	public function release( int $hold_id ): array {
		$hold = $this->repo->get_hold( $hold_id );
		if ( null === $hold ) {
			return $this->result( false, 'hold_not_found' );
		}
		foreach ( array( 'active', 'confirmed' ) as $from ) {
			if ( $from === $hold['status'] && $this->repo->transition_hold( $hold_id, $from, 'released', $this->now() ) ) {
				$this->repo->increment_seats( (int) $hold['flight_day_id'], (string) $hold['cabin'], (int) $hold['seats'] );
				return $this->result(
					true,
					'',
					array(
						'hold_id' => $hold_id,
						'changed' => true,
					)
				);
			}
		}
		// Đã released/expired (hoặc vừa bị tiến trình khác trả): không cộng thêm.
		return $this->result( true, '', array( 'hold_id' => $hold_id ) );
	}

	/**
	 * Hết hạn một giữ chỗ `active` đã quá thời gian: → `expired`, cộng trả ghế. Idempotent.
	 *
	 * @param int $hold_id Id giữ chỗ.
	 * @return array changed=true nếu lời gọi này đã trả ghế.
	 */
	public function expire( int $hold_id ): array {
		$hold = $this->repo->get_hold( $hold_id );
		if ( null === $hold ) {
			return $this->result( false, 'hold_not_found' );
		}
		if ( 'active' !== $hold['status'] || (string) $hold['expires_at'] > $this->now() ) {
			return $this->result( true, '', array( 'hold_id' => $hold_id ) );
		}
		if ( $this->repo->transition_hold( $hold_id, 'active', 'expired', $this->now() ) ) {
			$this->repo->increment_seats( (int) $hold['flight_day_id'], (string) $hold['cabin'], (int) $hold['seats'] );
			return $this->result(
				true,
				'',
				array(
					'hold_id' => $hold_id,
					'changed' => true,
				)
			);
		}
		return $this->result( true, '', array( 'hold_id' => $hold_id ) );
	}

	/**
	 * Hết hạn hàng loạt (cron mỗi phút + kiểm lười khi tìm chuyến).
	 *
	 * @param int $limit Tối đa số giữ chỗ xử lý.
	 * @return int Số giữ chỗ đã trả ghế.
	 */
	public function release_expired( int $limit = 100 ): int {
		$count = 0;
		foreach ( $this->repo->expired_active_hold_ids( $this->now(), max( 1, $limit ) ) as $hold_id ) {
			if ( $this->expire( (int) $hold_id )['changed'] ) {
				++$count;
			}
		}
		return $count;
	}
}
