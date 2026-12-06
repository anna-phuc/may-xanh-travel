<?php
/**
 * Test mã khuyến mãi đọc từ coupon WooCommerce (QC-BACKEND BE-MXT-03): includes/promos.php với bản giả WP/Woo.
 *
 * Mỗi ca dùng một mã riêng vì mxt_promo_amount() nhớ kết quả trong request (biến static).
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/wp-promo-stubs.php';
require_once dirname( __DIR__, 3 ) . '/wp-content/plugins/mxt-booking/includes/promos.php';

/**
 * Bộ test coupon → bảng mã của Mxt_Pricing.
 */
final class PromoCouponTest extends TestCase {

	/** Bật lại WooCommerce giả trước mỗi ca. */
	protected function setUp(): void {
		Mxt_Test_Coupons::$woo_active = true;
	}

	/** Coupon như baydi50k #109: 50.000 ₫, nhập thường/hoa/khoảng trắng đều nhận; ví dụ (3) PLAN vẫn 12.955.000 ₫. */
	public function test_baydi50k_coupon_keeps_50k(): void {
		Mxt_Test_Coupons::add( 'baydi50k' );
		$this->assertSame( 50000, mxt_promo_amount( 'BAYDI50K' ) );
		$this->assertSame( 50000, mxt_promo_amount( ' baydi50k ', false ) );
		$this->assertSame( array( 'BAYDI50K' => 50000 ), mxt_promo_table( 'BayDi 50K' ) );
		$q = Mxt_Pricing::quote( array( 1500000, 1800000 ), 2, 1, 1, 'baydi50k', mxt_promo_table( 'baydi50k' ) );
		$this->assertTrue( $q['promo_valid'] );
		$this->assertSame( 'BAYDI50K', $q['promo'] );
		$this->assertSame( 50000, $q['discount_total'] );
		$this->assertSame( 12955000, $q['grand_total'] );
	}

	/** Mã mới tạo trong wp-admin (không có trong hằng PROMOS) được áp đúng số tiền của coupon. */
	public function test_admin_coupon_amount_is_used(): void {
		Mxt_Test_Coupons::add( 'tet60k', array( 'amount' => '60000' ) );
		$q = Mxt_Pricing::quote( array( 1500000 ), 1, 0, 0, 'TET60K', mxt_promo_table( 'TET60K' ) );
		$this->assertSame( 60000, $q['discount_total'] );
		$this->assertSame( 1890000, $q['grand_total'] );
		$this->assertSame( 0, Mxt_Pricing::discount_for( 'TET60K' ), 'hằng dự phòng không biết mã này' );
	}

	/** Coupon không áp được cho vé: loại %, số lẻ, giới hạn sản phẩm khác, loại trừ #108, số tiền 0. */
	public function test_unsupported_coupons_give_zero(): void {
		Mxt_Test_Coupons::add( 'pct10', array( 'discount_type' => 'percent', 'amount' => '10' ) );
		Mxt_Test_Coupons::add( 'odd5', array( 'amount' => '50000.5' ) );
		Mxt_Test_Coupons::add( 'shoponly', array( 'product_ids' => array( 999 ) ) );
		Mxt_Test_Coupons::add( 'excl108', array( 'product_ids' => array(), 'excluded_product_ids' => array( 108 ) ) );
		Mxt_Test_Coupons::add( 'zero0', array( 'amount' => '0' ) );
		foreach ( array( 'PCT10', 'ODD5', 'SHOPONLY', 'EXCL108', 'ZERO0' ) as $code ) {
			$this->assertSame( 0, mxt_promo_amount( $code ), $code );
			$this->assertSame( array(), mxt_promo_table( $code ), $code );
		}
	}

	/** Coupon không giới hạn sản phẩm vẫn áp cho vé. */
	public function test_coupon_without_product_restriction(): void {
		Mxt_Test_Coupons::add( 'allitems', array( 'product_ids' => array(), 'amount' => '70000' ) );
		$this->assertSame( 70000, mxt_promo_amount( 'ALLITEMS' ) );
	}

	/** Hết hạn: bị từ chối khi kiểm hạn mức; mã đã nằm trong giỏ/đơn (Woo đã kiểm) vẫn đọc được số tiền. */
	public function test_expired_coupon(): void {
		Mxt_Test_Coupons::add( 'old50k', array( 'date_expires' => new DateTimeImmutable( '-1 day' ) ) );
		Mxt_Test_Coupons::add( 'next50k', array( 'date_expires' => new DateTimeImmutable( '+1 day' ) ) );
		$this->assertSame( 0, mxt_promo_amount( 'OLD50K' ) );
		$this->assertSame( 50000, mxt_promo_amount( 'OLD50K', false ) );
		$this->assertSame( 50000, mxt_promo_amount( 'NEXT50K' ) );
	}

	/** Hết lượt: usage_count >= usage_limit → 0 khi kiểm hạn mức; còn lượt → nhận. */
	public function test_usage_limit(): void {
		Mxt_Test_Coupons::add( 'used3', array( 'usage_limit' => 3, 'usage_count' => 3 ) );
		Mxt_Test_Coupons::add( 'left1', array( 'usage_limit' => 3, 'usage_count' => 2 ) );
		$this->assertSame( 0, mxt_promo_amount( 'USED3' ) );
		$this->assertSame( 50000, mxt_promo_amount( 'USED3', false ) );
		$this->assertSame( 50000, mxt_promo_amount( 'LEFT1' ) );
	}

	/** Mã không có coupon (kể cả BAYDI100K) hoặc sai định dạng: không giảm, báo giá promo_valid false. */
	public function test_unknown_or_invalid_code(): void {
		$this->assertSame( 0, mxt_promo_amount( 'BAYDI100K' ) );
		$this->assertSame( 0, mxt_promo_amount( 'x-y' ) );
		$this->assertSame( array(), mxt_promo_table( '' ) );
		$q = Mxt_Pricing::quote( array( 1500000 ), 1, 0, 0, 'BAYDI100K', mxt_promo_table( 'BAYDI100K' ) );
		$this->assertFalse( $q['promo_valid'] );
		$this->assertSame( 1950000, $q['grand_total'] );
	}

	/** WooCommerce tắt: dùng hằng dự phòng Mxt_Pricing::PROMOS (BAYDI50K = 50.000 ₫), mã khác = 0. */
	public function test_fallback_when_woocommerce_inactive(): void {
		Mxt_Test_Coupons::$woo_active = false;
		$this->assertSame( 50000, mxt_promo_amount( 'BAYDI50K' ) );
		$this->assertSame( 0, mxt_promo_amount( 'TET60K' ) );
	}

	/** Shortcode [mxt_promo_amount]: số tiền giảm, hoặc số còn phải trả khi có from; mã không dùng được → rỗng. */
	public function test_promo_amount_shortcode(): void {
		Mxt_Test_Coupons::add( 'show50k' );
		$this->assertSame( '50.000 ₫', mxt_core_promo_amount_shortcode( array( 'code' => 'show50k' ) ) );
		$this->assertSame(
			'1.600.000 ₫',
			mxt_core_promo_amount_shortcode(
				array(
					'code' => 'show50k',
					'from' => '1650000',
				)
			)
		);
		$this->assertSame( '', mxt_core_promo_amount_shortcode( array( 'code' => 'nope99' ) ) );
	}
}
