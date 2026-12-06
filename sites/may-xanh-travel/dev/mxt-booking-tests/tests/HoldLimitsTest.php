<?php
/**
 * Test giới hạn chống giữ ghế hàng loạt (SEC-MXT-02): đặt chỗ chưa thanh toán theo IP/email, trần ghế chuyển khoản.
 * PHP thuần, không gọi WordPress.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Bộ test Mxt_Hold_Limits.
 */
final class HoldLimitsTest extends TestCase {

	public function test_defaults_match_audit(): void {
		$this->assertSame( 2, Mxt_Hold_Limits::MAX_PENDING_PER_IP );
		$this->assertSame( 2, Mxt_Hold_Limits::MAX_PENDING_PER_EMAIL );
		$this->assertSame( 0, Mxt_Hold_Limits::MAX_TRANSFER_PER_CONTACT );
		$this->assertSame( 0.2, Mxt_Hold_Limits::TRANSFER_CAP_RATIO );
		$this->assertTrue( Mxt_Hold_Limits::TRANSFER_HOLD_SECONDS >= 2 * 3600 && Mxt_Hold_Limits::TRANSFER_HOLD_SECONDS <= 6 * 3600, 'giữ chỗ chuyển khoản phải trong 2–6 giờ' );
		$this->assertSame( 3, Mxt_Hold_Limits::MAX_HOLDS_PER_HOUR );
	}

	/**
	 * @return array<string, array{0: int, 1: int, 2: string}>
	 */
	public static function pending_cases(): array {
		return array(
			'chưa có gì'              => array( 0, 0, '' ),
			'1 theo IP, 1 theo email' => array( 1, 1, '' ),
			'IP chạm trần'            => array( 2, 0, 'pending_ip' ),
			'email chạm trần'         => array( 0, 2, 'pending_email' ),
			'IP vượt trần ưu tiên'    => array( 5, 5, 'pending_ip' ),
			'số âm coi như 0'         => array( -3, -1, '' ),
		);
	}

	#[DataProvider( 'pending_cases' )]
	public function test_pending_check( int $by_ip, int $by_email, string $expected ): void {
		$this->assertSame( $expected, Mxt_Hold_Limits::pending_check( $by_ip, $by_email ) );
	}

	public function test_pending_check_custom_limits_and_floor_of_one(): void {
		$this->assertSame( '', Mxt_Hold_Limits::pending_check( 4, 0, 5, 5 ) );
		$this->assertSame( 'pending_ip', Mxt_Hold_Limits::pending_check( 5, 0, 5, 5 ) );
		// Trần 0 hoặc âm bị nâng lên 1: vẫn được tạo đặt chỗ đầu tiên.
		$this->assertSame( '', Mxt_Hold_Limits::pending_check( 0, 0, 0, -2 ) );
		$this->assertSame( 'pending_ip', Mxt_Hold_Limits::pending_check( 1, 0, 0, 0 ) );
	}

	/**
	 * @return array<string, array{0: int, 1: float, 2: int}>
	 */
	public static function cap_cases(): array {
		return array(
			'phổ thông 120'      => array( 120, 0.2, 24 ),
			'phổ thông ĐB 24'    => array( 24, 0.2, 4 ),
			'thương gia 12'      => array( 12, 0.2, 2 ),
			'sức chứa 0'         => array( 0, 0.2, 0 ),
			'sức chứa âm'        => array( -5, 0.2, 0 ),
			'tỷ lệ > 1 bị kẹp'   => array( 10, 3.0, 10 ),
			'tỷ lệ âm bị kẹp'    => array( 10, -1.0, 0 ),
			'làm tròn xuống'     => array( 9, 0.5, 4 ),
			'số thực chính xác'  => array( 15, 0.2, 3 ),
		);
	}

	#[DataProvider( 'cap_cases' )]
	public function test_transfer_cap( int $capacity, float $ratio, int $expected ): void {
		$this->assertSame( $expected, Mxt_Hold_Limits::transfer_cap( $capacity, $ratio ) );
	}

	/**
	 * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string}>
	 */
	public static function transfer_cases(): array {
		return array(
			'lượt đầu, còn trần'            => array( 0, 0, 9, 120, '' ),
			'vừa chạm trần 24'              => array( 0, 15, 9, 120, '' ),
			'vượt trần 1 ghế'               => array( 0, 16, 9, 120, 'transfer_cap' ),
			'email/IP đã có 1 đơn chờ'      => array( 1, 0, 1, 120, 'transfer_contact' ),
			'thương gia 3 khách > trần 2'   => array( 0, 0, 3, 12, 'transfer_cap' ),
			'thương gia 2 khách = trần 2'   => array( 0, 0, 2, 12, '' ),
			'yêu cầu 0 ghế không hợp lệ'    => array( 0, 0, 0, 120, 'transfer_cap' ),
			'ghế giữ âm coi như 0'          => array( 0, -10, 24, 120, '' ),
		);
	}

	#[DataProvider( 'transfer_cases' )]
	public function test_transfer_check( int $others, int $held, int $requested, int $capacity, string $expected ): void {
		$this->assertSame( $expected, Mxt_Hold_Limits::transfer_check( $others, $held, $requested, $capacity ) );
	}

	public function test_seat_spinning_scenario_is_bounded(): void {
		// Kịch bản audit: script đặt liên tục 9 ghế/lượt, mỗi lượt một email + IP mới, chọn chuyển khoản.
		// Chỉ tối đa 20% sức chứa (24/120 ghế phổ thông) bị giữ dài hạn; phần còn lại hết hạn sau 15 phút.
		$capacity = 120;
		$held     = 0;
		$extended = 0;
		for ( $i = 0; $i < 20; $i++ ) {
			if ( '' === Mxt_Hold_Limits::transfer_check( 0, $held, 9, $capacity ) ) {
				$held += 9;
				++$extended;
			}
		}
		$this->assertSame( 2, $extended );
		$this->assertTrue( $held <= Mxt_Hold_Limits::transfer_cap( $capacity ) );
	}

	public function test_custom_contact_limit_allows_more_transfers(): void {
		$this->assertSame( '', Mxt_Hold_Limits::transfer_check( 1, 0, 1, 120, 1 ) );
		$this->assertSame( 'transfer_contact', Mxt_Hold_Limits::transfer_check( 2, 0, 1, 120, 1 ) );
	}
}
