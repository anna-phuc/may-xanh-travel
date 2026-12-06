<?php
/**
 * Test Mxt_Seat_Service với repository trong bộ nhớ (T06, S5-AC2, S5-AC5). Không cần WordPress.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * Bộ test giữ/trả ghế.
 */
final class SeatServiceTest extends TestCase {

	/**
	 * Repository giả.
	 *
	 * @var Mxt_Memory_Seat_Repository
	 */
	private Mxt_Memory_Seat_Repository $repo;

	/**
	 * Thời điểm giả (unix), đổi được trong test.
	 *
	 * @var int
	 */
	private int $time = 1796000000;

	/**
	 * Dịch vụ cần test.
	 *
	 * @var Mxt_Seat_Service
	 */
	private Mxt_Seat_Service $service;

	protected function setUp(): void {
		$this->repo = new Mxt_Memory_Seat_Repository();
		$this->repo->add_day( 1, 10, 4, 2 );
		$this->repo->add_day( 2, 0, 0, 0 );
		$this->service = new Mxt_Seat_Service( $this->repo, fn() => $this->time );
	}

	/** Giữ đủ ghế: trừ đúng số, bản ghi active hạn 15 phút. */
	public function test_hold_with_enough_seats(): void {
		$r = $this->service->hold( 1, 'eco', 3, 42 );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 7, $this->repo->get_seats( 1, 'eco' ) );
		$this->assertSame( 7, $r['seats_left'] );
		$hold = $this->repo->get_hold( $r['hold_id'] );
		$this->assertSame( 'active', $hold['status'] );
		$this->assertSame( 42, $hold['booking_id'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $this->time + 900 ), $r['expires_at'] );
		$this->assertSame( 4, $this->repo->get_seats( 1, 'prem' ) );
	}

	/** Giữ vượt số ghế còn lại: từ chối "sold_out", số ghế không đổi, không tạo bản ghi. */
	public function test_hold_more_than_available_is_rejected(): void {
		$r = $this->service->hold( 1, 'biz', 3 );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'sold_out', $r['code'] );
		$this->assertSame( 2, $r['seats_left'] );
		$this->assertSame( 2, $this->repo->get_seats( 1, 'biz' ) );
		$this->assertCount( 0, $this->repo->holds );
	}

	/** Hai lượt giữ liên tiếp dùng hết ghế; lượt thứ ba bị từ chối. */
	public function test_consecutive_holds_until_sold_out(): void {
		$this->assertTrue( $this->service->hold( 1, 'prem', 3 )['ok'] );
		$this->assertTrue( $this->service->hold( 1, 'prem', 1 )['ok'] );
		$this->assertSame( 0, $this->repo->get_seats( 1, 'prem' ) );
		$r = $this->service->hold( 1, 'prem', 1 );
		$this->assertSame( 'sold_out', $r['code'] );
		$this->assertSame( 0, $this->repo->get_seats( 1, 'prem' ) );
	}

	/** Chuyến 0 ghế: "Hết chỗ" rõ ràng. */
	public function test_zero_seats_reports_sold_out(): void {
		$r = $this->service->hold( 2, 'eco', 1 );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'sold_out', $r['code'] );
		$this->assertSame( 0, $r['seats_left'] );
	}

	/** Tham số sai: hạng lạ, 0 ghế, 10 ghế, chuyến không tồn tại. */
	public function test_invalid_arguments(): void {
		$this->assertSame( 'cabin_invalid', $this->service->hold( 1, 'first', 1 )['code'] );
		$this->assertSame( 'seats_invalid', $this->service->hold( 1, 'eco', 0 )['code'] );
		$this->assertSame( 'seats_invalid', $this->service->hold( 1, 'eco', 10 )['code'] );
		$this->assertSame( 'flight_not_found', $this->service->hold( 99, 'eco', 1 )['code'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
	}

	/** release() hai lần chỉ cộng trả một lần. */
	public function test_release_twice_returns_seats_once(): void {
		$id = $this->service->hold( 1, 'eco', 4 )['hold_id'];
		$this->assertSame( 6, $this->repo->get_seats( 1, 'eco' ) );
		$first  = $this->service->release( $id );
		$second = $this->service->release( $id );
		$this->assertTrue( $first['changed'] );
		$this->assertFalse( $second['changed'] );
		$this->assertTrue( $second['ok'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
		$this->assertSame( 1, $this->repo->increments );
		$this->assertSame( 'released', $this->repo->get_hold( $id )['status'] );
	}

	/** expire(): chưa tới hạn thì không làm gì; quá hạn thì trả ghế; gọi lại không cộng lần hai. */
	public function test_expire_is_time_based_and_idempotent(): void {
		$id = $this->service->hold( 1, 'eco', 2 )['hold_id'];
		$this->time += 899;
		$this->assertFalse( $this->service->expire( $id )['changed'] );
		$this->assertSame( 8, $this->repo->get_seats( 1, 'eco' ) );
		$this->time += 1;
		$this->assertTrue( $this->service->expire( $id )['changed'] );
		$this->assertFalse( $this->service->expire( $id )['changed'] );
		$this->assertFalse( $this->service->release( $id )['changed'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
		$this->assertSame( 1, $this->repo->increments );
		$this->assertSame( 'expired', $this->repo->get_hold( $id )['status'] );
	}

	/** confirm() không cộng lại ghế, gọi lại vẫn ok; expire sau confirm không trả ghế. */
	public function test_confirm_keeps_seats(): void {
		$id = $this->service->hold( 1, 'biz', 2 )['hold_id'];
		$c1 = $this->service->confirm( $id );
		$c2 = $this->service->confirm( $id );
		$this->assertTrue( $c1['ok'] );
		$this->assertTrue( $c1['changed'] );
		$this->assertTrue( $c2['ok'] );
		$this->assertFalse( $c2['changed'] );
		$this->time += 3600;
		$this->assertFalse( $this->service->expire( $id )['changed'] );
		$this->assertSame( 0, $this->service->release_expired() );
		$this->assertSame( 0, $this->repo->get_seats( 1, 'biz' ) );
		$this->assertSame( 0, $this->repo->increments );
	}

	/** Huỷ đơn đã xác nhận: trả ghế đúng một lần. */
	public function test_release_after_confirm_returns_once(): void {
		$id = $this->service->hold( 1, 'eco', 3 )['hold_id'];
		$this->service->confirm( $id );
		$this->assertTrue( $this->service->release( $id )['changed'] );
		$this->assertFalse( $this->service->release( $id )['changed'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
	}

	/** Xác nhận khi đã quá 15 phút (cron chưa chạy): từ chối "hold_expired" và trả ghế. */
	public function test_confirm_after_deadline_expires_hold(): void {
		$id          = $this->service->hold( 1, 'eco', 5 )['hold_id'];
		$this->time += 901;
		$r           = $this->service->confirm( $id );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'hold_expired', $r['code'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
		$this->assertSame( 'hold_not_active', $this->service->confirm( $id )['code'] );
	}

	/** release_expired(): chỉ xử lý lượt quá hạn; chạy lại = 0 (cron + kiểm lười không cộng đôi). */
	public function test_release_expired_batch(): void {
		$old         = $this->service->hold( 1, 'eco', 2 )['hold_id'];
		$this->time += 600;
		$young       = $this->service->hold( 1, 'eco', 3 )['hold_id'];
		$this->time += 400; // Lượt đầu đã 1000 s, lượt sau 400 s.
		$this->assertSame( 1, $this->service->release_expired() );
		$this->assertSame( 0, $this->service->release_expired() );
		$this->assertSame( 'expired', $this->repo->get_hold( $old )['status'] );
		$this->assertSame( 'active', $this->repo->get_hold( $young )['status'] );
		$this->assertSame( 7, $this->repo->get_seats( 1, 'eco' ) );
	}

	/** Không ghi được bản ghi giữ chỗ: ghế được cộng trả ngay, không mất ghế. */
	public function test_storage_failure_rolls_back_seats(): void {
		$this->repo->fail_insert = true;
		$r                       = $this->service->hold( 1, 'eco', 4 );
		$this->assertSame( 'storage_error', $r['code'] );
		$this->assertSame( 10, $this->repo->get_seats( 1, 'eco' ) );
	}

	/** Nhiều lượt giữ xen kẽ trên cùng dòng (2 dịch vụ chung repository): không bao giờ âm ghế. */
	public function test_interleaved_holds_never_oversell(): void {
		$other = new Mxt_Seat_Service( $this->repo, fn() => $this->time );
		$ok    = 0;
		for ( $i = 0; $i < 12; $i++ ) {
			$svc = 0 === $i % 2 ? $this->service : $other;
			if ( $svc->hold( 1, 'eco', 1 )['ok'] ) {
				++$ok;
			}
		}
		$this->assertSame( 10, $ok );
		$this->assertSame( 0, $this->repo->get_seats( 1, 'eco' ) );
	}

	/** Lượt giữ không tồn tại. */
	public function test_unknown_hold(): void {
		$this->assertSame( 'hold_not_found', $this->service->release( 123 )['code'] );
		$this->assertSame( 'hold_not_found', $this->service->confirm( 123 )['code'] );
		$this->assertSame( 'hold_not_found', $this->service->expire( 123 )['code'] );
	}
}
