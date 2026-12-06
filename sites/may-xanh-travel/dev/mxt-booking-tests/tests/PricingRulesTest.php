<?php
/**
 * Test quy tắc giá cấu hình được (QC-BACKEND BE-MXT-04): Mxt_Pricing::configure()/reset()/rule() và thời gian giữ chỗ
 * của Mxt_Seat_Service. Mặc định (chưa cấu hình) phải giữ nguyên ba ví dụ chuẩn của PLAN mục 3.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * Bộ test quy tắc giá.
 */
final class PricingRulesTest extends TestCase {

	protected function tearDown(): void {
		Mxt_Pricing::reset();
	}

	/** Chưa cấu hình: giá trị = hằng đã duyệt. */
	public function test_defaults_equal_constants(): void {
		$this->assertSame( 450000, Mxt_Pricing::rule( 'tax_per_pax' ) );
		$this->assertSame( 75, Mxt_Pricing::rule( 'child_percent' ) );
		$this->assertSame( 10, Mxt_Pricing::rule( 'infant_percent' ) );
		$this->assertSame( 9, Mxt_Pricing::rule( 'max_pax' ) );
		$this->assertSame( 0, Mxt_Pricing::rule( 'khong-co' ) );
	}

	/** Cấu hình đúng bằng mặc định (như tầng WP làm mỗi request): ba ví dụ chuẩn không đổi. */
	public function test_configured_defaults_keep_three_examples(): void {
		Mxt_Pricing::configure(
			array(
				'tax_per_pax'    => 450000,
				'child_percent'  => 75,
				'infant_percent' => 10,
				'max_pax'        => 9,
			)
		);
		$this->assertSame( 6075000, Mxt_Pricing::quote( array( 1500000 ), 2, 1, 1 )['grand_total'] );
		$this->assertSame( 13005000, Mxt_Pricing::quote( array( 1500000, 1800000 ), 2, 1, 1 )['grand_total'] );
		$this->assertSame( 12955000, Mxt_Pricing::quote( array( 1500000, 1800000 ), 2, 1, 1, 'BAYDI50K' )['grand_total'] );
	}

	/** Đổi thuế phí: thuế và giá hiển thị 1 người lớn đổi theo. */
	public function test_tax_change(): void {
		Mxt_Pricing::configure( array( 'tax_per_pax' => 500000 ) );
		$q = Mxt_Pricing::quote( array( 1500000 ), 2, 1, 1 );
		$this->assertSame( 2000000, $q['tax_total'] );
		$this->assertSame( 500000, $q['legs'][0]['tax_unit'] );
		$this->assertSame( 6275000, $q['grand_total'] );
		$this->assertSame( 2000000, Mxt_Pricing::adult_display_price( 1500000 ) );
		// Các quy tắc khác giữ mặc định.
		$this->assertSame( 75, Mxt_Pricing::rule( 'child_percent' ) );
	}

	/** Đổi % trẻ em / em bé: làm tròn lên nghìn vẫn đúng. */
	public function test_percent_change(): void {
		Mxt_Pricing::configure(
			array(
				'child_percent'  => 50,
				'infant_percent' => 0,
			)
		);
		$this->assertSame( 667000, Mxt_Pricing::child_fare( 1333000 ) );
		$this->assertSame( 0, Mxt_Pricing::infant_fare( 1333000 ) );
		$leg = Mxt_Pricing::quote_leg( 1500000, 2, 1, 1 );
		$this->assertSame( 750000, $leg['child_total'] );
		$this->assertSame( 0, $leg['infant_total'] );
		$this->assertSame( 3750000 + 1800000, $leg['total'] );
	}

	/** Hạ số khách tối đa: 5 khách bị từ chối khi trần là 4. */
	public function test_max_pax_change(): void {
		Mxt_Pricing::configure( array( 'max_pax' => 4 ) );
		$this->assertSame( array(), Mxt_Pricing::validate_passengers( 2, 1, 1 ) );
		$this->assertSame( array( 'pax_max' ), Mxt_Pricing::validate_passengers( 3, 1, 1 ) );
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'pax_max' );
		Mxt_Pricing::quote( array( 1500000 ), 4, 1, 0 );
	}

	/** Giá trị sai kiểu / ngoài khoảng / khóa lạ bị bỏ qua (giữ mặc định). */
	public function test_invalid_rules_ignored(): void {
		Mxt_Pricing::configure(
			array(
				'tax_per_pax'    => '500000',
				'child_percent'  => 120,
				'infant_percent' => -1,
				'max_pax'        => 10,
				'other'          => 5,
			)
		);
		$this->assertSame( 450000, Mxt_Pricing::rule( 'tax_per_pax' ) );
		$this->assertSame( 75, Mxt_Pricing::rule( 'child_percent' ) );
		$this->assertSame( 10, Mxt_Pricing::rule( 'infant_percent' ) );
		$this->assertSame( 9, Mxt_Pricing::rule( 'max_pax' ) );
		$this->assertSame( 6075000, Mxt_Pricing::quote( array( 1500000 ), 2, 1, 1 )['grand_total'] );
	}

	/** Khoảng hợp lệ công bố cho trang cài đặt. */
	public function test_rule_ranges(): void {
		$ranges = Mxt_Pricing::rule_ranges();
		$this->assertSame( array( 450000, 0, 5000000 ), $ranges['tax_per_pax'] );
		$this->assertSame( array( 9, 1, 9 ), $ranges['max_pax'] );
	}

	/** reset() trả về mặc định. */
	public function test_reset(): void {
		Mxt_Pricing::configure( array( 'tax_per_pax' => 0 ) );
		$this->assertSame( 0, Mxt_Pricing::rule( 'tax_per_pax' ) );
		Mxt_Pricing::reset();
		$this->assertSame( 450000, Mxt_Pricing::rule( 'tax_per_pax' ) );
	}

	/** Thời gian giữ chỗ cấu hình được (5–60 phút); ngoài khoảng → 15 phút. */
	public function test_seat_service_hold_ttl(): void {
		$time = 1_800_000_000;
		$repo = new Mxt_Memory_Seat_Repository();
		$repo->add_day( 1, 10, 4, 2 );
		$service = new Mxt_Seat_Service( $repo, fn() => $time, 1200 );
		$this->assertSame( 1200, $service->hold_ttl() );
		$r = $service->hold( 1, 'eco', 2 );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $time + 1200 ), $r['expires_at'] );

		$this->assertSame( 900, ( new Mxt_Seat_Service( $repo, fn() => $time, 100 ) )->hold_ttl() );
		$this->assertSame( 900, ( new Mxt_Seat_Service( $repo, fn() => $time, 7200 ) )->hold_ttl() );
		$this->assertSame( 900, ( new Mxt_Seat_Service( $repo ) )->hold_ttl() );
	}
}
