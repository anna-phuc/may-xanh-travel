<?php
/**
 * Test Mxt_Pricing (T05, S5-AC1, S5-AC5). PHP thuần, không gọi hàm WordPress.
 *
 * Ba ví dụ chuẩn lấy từ PLAN mục 3 (giá nền HAN–SGN Phổ thông 1.500.000 ₫, chiều về 1.800.000 ₫,
 * 2 người lớn + 1 trẻ em + 1 em bé): 6.075.000 / 13.005.000 / 12.955.000 ₫.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Bộ test tính giá.
 */
final class PricingTest extends TestCase {

	/** Ví dụ (1): một chiều 2 NL + 1 TE + 1 EB, P = 1.500.000 → 6.075.000 ₫. */
	public function test_example_one_way_family(): void {
		$q   = Mxt_Pricing::quote( array( 1500000 ), 2, 1, 1 );
		$leg = $q['legs'][0];
		$this->assertSame( 3000000, $leg['adult_total'] );
		$this->assertSame( 1125000, $leg['child_total'] );
		$this->assertSame( 150000, $leg['infant_total'] );
		$this->assertSame( 4275000, $q['fare_total'] );
		$this->assertSame( 1800000, $q['tax_total'] );
		$this->assertSame( 6075000, $q['grand_total'] );
		$this->assertSame( 'VND', $q['currency'] );
	}

	/** Ví dụ (2): khứ hồi, chiều về P = 1.800.000 → 6.075.000 + 6.930.000 = 13.005.000 ₫. */
	public function test_example_round_trip(): void {
		$q = Mxt_Pricing::quote( array( 1500000, 1800000 ), 2, 1, 1 );
		$this->assertCount( 2, $q['legs'] );
		$this->assertSame( 5130000, $q['legs'][1]['fare'] );
		$this->assertSame( 1800000, $q['legs'][1]['tax'] );
		$this->assertSame( 6930000, $q['legs'][1]['total'] );
		$this->assertSame( 13005000, $q['grand_total'] );
		$this->assertSame( 0, $q['discount_total'] );
	}

	/** Ví dụ (3): như (2) + BAYDI50K → 12.955.000 ₫; mã nhập thường/có khoảng trắng vẫn nhận. */
	public function test_example_round_trip_with_promo(): void {
		foreach ( array( 'BAYDI50K', ' baydi50k ', 'BayDi 50K' ) as $code ) {
			$q = Mxt_Pricing::quote( array( 1500000, 1800000 ), 2, 1, 1, $code );
			$this->assertTrue( $q['promo_valid'] );
			$this->assertSame( 'BAYDI50K', $q['promo'] );
			$this->assertSame( 50000, $q['discount_total'] );
			$this->assertSame( 13005000, $q['subtotal'] );
			$this->assertSame( 12955000, $q['grand_total'] );
		}
	}

	/** Mã sai/không tồn tại: không giảm, báo promo_valid = false. */
	public function test_unknown_promo_gives_no_discount(): void {
		foreach ( array( 'BAYDI100K', 'x-y', '' ) as $code ) {
			$q = Mxt_Pricing::quote( array( 1500000 ), 1, 0, 0, $code );
			$this->assertFalse( $q['promo_valid'] );
			$this->assertSame( 0, $q['discount_total'] );
			$this->assertSame( 1950000, $q['grand_total'] );
		}
	}

	/**
	 * BE-MXT-03: bảng mã truyền vào (từ coupon WooCommerce) là nguồn chính; null mới dùng hằng PROMOS dự phòng.
	 */
	public function test_explicit_promo_table_overrides_fallback(): void {
		// Mã do coupon cung cấp, không có trong PROMOS.
		$q = Mxt_Pricing::quote( array( 1500000 ), 1, 0, 0, 'tet60k', array( 'TET60K' => 60000 ) );
		$this->assertTrue( $q['promo_valid'] );
		$this->assertSame( 'TET60K', $q['promo'] );
		$this->assertSame( 1890000, $q['grand_total'] );
		// Coupon BAYDI50K bị xóa/hết hạn → bảng rỗng → không giảm (không rơi về hằng).
		$q = Mxt_Pricing::quote( array( 1500000 ), 1, 0, 0, 'BAYDI50K', array() );
		$this->assertFalse( $q['promo_valid'] );
		$this->assertSame( 1950000, $q['grand_total'] );
		// Admin đổi số tiền coupon BAYDI50K → báo giá theo coupon.
		$this->assertSame( 60000, Mxt_Pricing::discount_for( 'BAYDI50K', array( 'BAYDI50K' => 60000 ) ) );
		// Giá trị không phải số nguyên hoặc âm → 0.
		$this->assertSame( 0, Mxt_Pricing::discount_for( 'X1', array( 'X1' => '50000' ) ) );
		$this->assertSame( 0, Mxt_Pricing::discount_for( 'X2', array( 'X2' => -5 ) ) );
		// Không truyền bảng: hằng dự phòng.
		$this->assertSame( 50000, Mxt_Pricing::discount_for( 'baydi50k' ) );
	}

	/** Tổng không âm khi số giảm lớn hơn tổng. */
	public function test_discount_never_makes_total_negative(): void {
		$q = Mxt_Pricing::quote( array( 1000 ), 1, 0, 0, 'BIG', array( 'BIG' => 10000000 ) );
		$this->assertSame( 451000, $q['subtotal'] );
		$this->assertSame( 451000, $q['discount_total'] );
		$this->assertSame( 0, $q['grand_total'] );
	}

	/**
	 * Làm tròn lên bội số 1.000 ₫ cho trẻ em/em bé; kết quả là số nguyên (VND không thập phân).
	 *
	 * @param int $base   Giá nền.
	 * @param int $child  Giá trẻ em kỳ vọng.
	 * @param int $infant Giá em bé kỳ vọng.
	 */
	#[DataProvider( 'rounding_cases' )]
	public function test_child_infant_rounding( int $base, int $child, int $infant ): void {
		$this->assertSame( $child, Mxt_Pricing::child_fare( $base ) );
		$this->assertSame( $infant, Mxt_Pricing::infant_fare( $base ) );
		$this->assertSame( 0, Mxt_Pricing::child_fare( $base ) % 1000 );
		$this->assertSame( 0, Mxt_Pricing::infant_fare( $base ) % 1000 );
	}

	/**
	 * Ca làm tròn: chia hết, lẻ đồng, lẻ nghìn.
	 *
	 * @return array<string, array{int, int, int}>
	 */
	public static function rounding_cases(): array {
		return array(
			'1.500.000 chẵn'       => array( 1500000, 1125000, 150000 ),
			'1.000.000 chẵn'       => array( 1000000, 750000, 100000 ),
			'1.234.567 lẻ đồng'    => array( 1234567, 926000, 124000 ),
			'1.001.000 lẻ nghìn'   => array( 1001000, 751000, 101000 ),
			'1.333.000 75% lẻ 750' => array( 1333000, 1000000, 134000 ),
			'999 đồng'             => array( 999, 1000, 1000 ),
		);
	}

	/** ceil_thousand: 0 giữ 0, đúng bội số giữ nguyên, lẻ 1 đồng làm tròn lên. */
	public function test_ceil_thousand(): void {
		$this->assertSame( 0, Mxt_Pricing::ceil_thousand( 0 ) );
		$this->assertSame( 1000, Mxt_Pricing::ceil_thousand( 1 ) );
		$this->assertSame( 125000, Mxt_Pricing::ceil_thousand( 125000 ) );
		$this->assertSame( 126000, Mxt_Pricing::ceil_thousand( 125001 ) );
	}

	/** Phổ thông đặc biệt P = 2.100.000, 2 NL + 1 TE + 1 EB: 5.985.000 + 1.800.000 = 7.785.000 ₫. */
	public function test_premium_economy_family(): void {
		$q = Mxt_Pricing::quote( array( 2100000 ), 2, 1, 1 );
		$this->assertSame( 1575000, $q['legs'][0]['child_unit'] );
		$this->assertSame( 210000, $q['legs'][0]['infant_unit'] );
		$this->assertSame( 5985000, $q['fare_total'] );
		$this->assertSame( 7785000, $q['grand_total'] );
	}

	/** Thương gia P = 3.900.000 khứ hồi (về 4.100.000), 1 NL + 1 TE + BAYDI50K. */
	public function test_business_round_trip_with_promo(): void {
		// Đi: 3.900.000 + 2.925.000 + 900.000 = 7.725.000; về: 4.100.000 + 3.075.000 + 900.000 = 8.075.000.
		$q = Mxt_Pricing::quote( array( 3900000, 4100000 ), 1, 1, 0, 'BAYDI50K' );
		$this->assertSame( 7725000, $q['legs'][0]['total'] );
		$this->assertSame( 8075000, $q['legs'][1]['total'] );
		$this->assertSame( 15800000, $q['subtotal'] );
		$this->assertSame( 15750000, $q['grand_total'] );
	}

	/** Biên 9 khách hợp lệ (5 NL + 2 TE + 2 EB); thuế tính cả em bé. */
	public function test_nine_passengers_allowed(): void {
		$this->assertSame( array(), Mxt_Pricing::validate_passengers( 5, 2, 2 ) );
		$q = Mxt_Pricing::quote( array( 1000000 ), 5, 2, 2 );
		$this->assertSame( 9, $q['legs'][0]['pax'] );
		$this->assertSame( 4050000, $q['tax_total'] );
		// 5.000.000 + 2 × 750.000 + 2 × 100.000 = 6.700.000.
		$this->assertSame( 6700000, $q['fare_total'] );
		$this->assertSame( 10750000, $q['grand_total'] );
		$this->assertSame( array(), Mxt_Pricing::validate_passengers( 9, 0, 0 ) );
	}

	/** 10 khách bị từ chối (cả khi em bé chiếm phần thứ 10). */
	public function test_ten_passengers_rejected(): void {
		$this->assertContains( 'pax_max', Mxt_Pricing::validate_passengers( 10, 0, 0 ) );
		$this->assertContains( 'pax_max', Mxt_Pricing::validate_passengers( 5, 3, 2 ) );
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'pax_max' );
		Mxt_Pricing::quote( array( 1500000 ), 5, 3, 2 );
	}

	/** Em bé nhiều hơn người lớn bị từ chối. */
	public function test_infants_more_than_adults_rejected(): void {
		$this->assertSame( array( 'infants_exceed_adults' ), Mxt_Pricing::validate_passengers( 1, 0, 2 ) );
		$this->assertSame( array(), Mxt_Pricing::validate_passengers( 2, 0, 2 ) );
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'infants_exceed_adults' );
		Mxt_Pricing::quote_leg( 1500000, 1, 0, 2 );
	}

	/** Không có người lớn / số âm bị từ chối. */
	public function test_requires_an_adult_and_non_negative(): void {
		$this->assertContains( 'adults_min', Mxt_Pricing::validate_passengers( 0, 2, 0 ) );
		$this->assertSame( array( 'pax_negative' ), Mxt_Pricing::validate_passengers( 1, -1, 0 ) );
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'adults_min' );
		Mxt_Pricing::quote( array( 1500000 ), 0, 1, 0 );
	}

	/** Giá nền không hợp lệ và số chiều sai bị từ chối. */
	public function test_invalid_base_and_legs(): void {
		try {
			Mxt_Pricing::quote_leg( 0, 1, 0, 0 );
			$this->fail( 'Giá nền 0 phải bị từ chối' );
		} catch ( InvalidArgumentException $e ) {
			$this->assertSame( 'base_invalid', $e->getMessage() );
		}
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'legs_invalid' );
		Mxt_Pricing::quote( array( 1, 2, 3 ), 1, 0, 0 );
	}

	/** Trẻ em 11 tuổi 364 ngày vẫn là trẻ em; đúng sinh nhật 12 là người lớn. */
	public function test_child_eleven_years_364_days(): void {
		$this->assertSame( 11, Mxt_Pricing::age_on( '2015-12-06', '2027-12-05' ) );
		$this->assertSame( 'child', Mxt_Pricing::passenger_type( '2015-12-06', '2027-12-05' ) );
		$this->assertTrue( Mxt_Pricing::age_matches( 'child', '2015-12-06', '2027-12-05' ) );
		$this->assertSame( 'adult', Mxt_Pricing::passenger_type( '2015-12-05', '2027-12-05' ) );
	}

	/** Em bé tròn 2 tuổi tại ngày bay không còn là em bé (bị từ chối khi khai là em bé). */
	public function test_infant_turning_two_rejected(): void {
		$this->assertSame( 'child', Mxt_Pricing::passenger_type( '2025-12-05', '2027-12-05' ) );
		$this->assertFalse( Mxt_Pricing::age_matches( 'infant', '2025-12-05', '2027-12-05' ) );
		$this->assertTrue( Mxt_Pricing::age_matches( 'infant', '2025-12-06', '2027-12-05' ) );
		// Sinh 29/02: tuổi tính theo lịch, ngày 28/02 năm không nhuận chưa đủ tuổi.
		$this->assertSame( 1, Mxt_Pricing::age_on( '2024-02-29', '2026-02-28' ) );
	}

	/** Ngày sai / ngày sinh sau ngày bay: không xác định loại khách. */
	public function test_invalid_dates(): void {
		$this->assertNull( Mxt_Pricing::age_on( '2026-02-30', '2027-01-01' ) );
		$this->assertNull( Mxt_Pricing::age_on( '05/12/2020', '2027-01-01' ) );
		$this->assertNull( Mxt_Pricing::passenger_type( '2028-01-01', '2027-01-01' ) );
		$this->assertFalse( Mxt_Pricing::age_matches( 'adult', 'abc', '2027-01-01' ) );
	}

	/** Ghế bị trừ = NL + TE; giá hiển thị 1 người lớn = giá nền + thuế phí. */
	public function test_seats_needed_and_display_price(): void {
		$this->assertSame( 3, Mxt_Pricing::seats_needed( 2, 1 ) );
		$this->assertSame( 1950000, Mxt_Pricing::adult_display_price( 1500000 ) );
		$q = Mxt_Pricing::quote( array( 1500000 ), 2, 1, 1 );
		foreach ( array( 'fare_total', 'tax_total', 'discount_total', 'grand_total' ) as $key ) {
			$this->assertTrue( is_int( $q[ $key ] ), $key . ' phải là số nguyên' );
		}
	}
}
