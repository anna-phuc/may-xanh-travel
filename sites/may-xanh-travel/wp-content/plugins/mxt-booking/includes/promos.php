<?php
/**
 * Mã khuyến mãi (QC-BACKEND BE-MXT-03): nguồn chính là **mã ưu đãi WooCommerce** (Marketing → Mã ưu đãi).
 *
 * Một mã dùng được cho vé khi:
 * - coupon đã đăng (publish), mã chỉ gồm chữ/số, tối đa 20 ký tự (khớp Mxt_Pricing::normalize_code);
 * - loại "Giảm giá cố định cho giỏ hàng" (`fixed_cart`), số tiền là số nguyên đồng > 0;
 * - không loại trừ sản phẩm đặt chỗ ẩn (`mxt_woo_product_id`, #108); nếu coupon giới hạn sản phẩm thì phải gồm #108;
 * - (khi kiểm hạn mức) chưa hết hạn, chưa dùng hết số lượt.
 * Hạn dùng, số lượt, email được phép, chi tiêu tối thiểu… WooCommerce tự kiểm khi khách áp mã và khi đặt đơn.
 * Số tiền giảm của báo giá Mxt_Pricing lấy từ chính coupon nên tổng WooCommerce luôn khớp báo giá.
 *
 * Dự phòng: khi WooCommerce không bật (bản lõi chạy riêng, PHPUnit) thì dùng hằng Mxt_Pricing::PROMOS (BAYDI50K = 50.000 ₫).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Số tiền giảm (đồng) của một mã, đọc từ coupon WooCommerce.
 *
 * @param string $code         Mã khách nhập hoặc mã đã áp trong giỏ/đơn.
 * @param bool   $check_limits true = kiểm thêm ngày hết hạn và số lượt (hiển thị, kiểm trước); false = mã WooCommerce
 *                             đã chấp nhận trong giỏ/đơn (Woo đã kiểm hạn mức; đơn vừa đặt có thể vừa dùng lượt cuối).
 * @return int 0 nếu mã không dùng được cho vé.
 */
function mxt_promo_amount( $code, $check_limits = true ) {
	$code = Mxt_Pricing::normalize_code( is_string( $code ) ? $code : '' );
	if ( '' === $code ) {
		return 0;
	}
	if ( ! mxt_woo_active() || ! class_exists( 'WC_Coupon' ) ) {
		return Mxt_Pricing::discount_for( $code );
	}
	static $cache = array();
	$key          = $code . ( $check_limits ? ':1' : ':0' );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$amount = 0;
	$id     = (int) wc_get_coupon_id_by_code( $code );
	if ( $id > 0 ) {
		$coupon = new WC_Coupon( $id );
		$raw    = (float) $coupon->get_amount( 'edit' );
		$value  = (int) round( $raw );
		$ok     = 'fixed_cart' === $coupon->get_discount_type( 'edit' ) && $value > 0 && abs( $raw - $value ) < 0.001
			&& Mxt_Pricing::normalize_code( (string) $coupon->get_code( 'edit' ) ) === $code;
		$pid    = class_exists( 'Mxt_Woo_Bridge' ) ? Mxt_Woo_Bridge::product_id() : 0;
		if ( $ok && $pid > 0 ) {
			$only = array_map( 'intval', (array) $coupon->get_product_ids( 'edit' ) );
			$ok   = ( ! $only || in_array( $pid, $only, true ) ) && ! in_array( $pid, array_map( 'intval', (array) $coupon->get_excluded_product_ids( 'edit' ) ), true );
		}
		if ( $ok && $check_limits ) {
			$expires = $coupon->get_date_expires( 'edit' );
			$limit   = (int) $coupon->get_usage_limit( 'edit' );
			$ok      = ( ! $expires || $expires->getTimestamp() > time() ) && ( $limit <= 0 || (int) $coupon->get_usage_count( 'edit' ) < $limit );
		}
		$amount = $ok ? $value : 0;
	}
	/**
	 * Lọc số tiền giảm của một mã cho vé máy bay.
	 *
	 * @param int    $amount       Số tiền (đồng), 0 = không dùng được.
	 * @param string $code         Mã đã chuẩn hóa.
	 * @param bool   $check_limits Có kiểm hạn dùng/số lượt.
	 */
	$cache[ $key ] = max( 0, (int) apply_filters( 'mxt_promo_amount', $amount, $code, $check_limits ) );
	return $cache[ $key ];
}

/**
 * Bảng mã => số tiền cho Mxt_Pricing::quote() (chỉ chứa mã đang xét).
 *
 * @param string $code         Mã.
 * @param bool   $check_limits Xem mxt_promo_amount().
 * @return array<string, int>
 */
function mxt_promo_table( $code, $check_limits = false ) {
	$norm   = Mxt_Pricing::normalize_code( is_string( $code ) ? $code : '' );
	$amount = '' === $norm ? 0 : mxt_promo_amount( $norm, $check_limits );
	return $amount > 0 ? array( $norm => $amount ) : array();
}

/**
 * Mã giảm giá (đã chuẩn hóa) của một đặt chỗ, lấy từ đơn WooCommerce đã gắn. Rỗng nếu không có.
 *
 * @param array $booking Bản ghi đặt chỗ.
 * @return string
 */
function mxt_booking_promo_code( array $booking ) {
	if ( empty( $booking['order_id'] ) || ! mxt_woo_active() ) {
		return '';
	}
	$order = wc_get_order( (int) $booking['order_id'] );
	if ( ! $order ) {
		return '';
	}
	foreach ( $order->get_coupon_codes() as $code ) {
		$norm = Mxt_Pricing::normalize_code( (string) $code );
		if ( '' !== $norm ) {
			return $norm;
		}
	}
	return '';
}

/**
 * Nhãn dòng giảm giá: "Mã BAYDI50K" (hoặc "Mã giảm giá" nếu không đọc được mã).
 *
 * @param array $booking Bản ghi đặt chỗ.
 * @return string
 */
function mxt_booking_promo_label( array $booking ) {
	$code = mxt_booking_promo_code( $booking );
	/* translators: %s: mã giảm giá. */
	return '' !== $code ? sprintf( __( 'Mã %s', 'mxt' ), $code ) : __( 'Mã giảm giá', 'mxt' );
}

/**
 * [mxt_promo_amount code="baydi50k" from="1650000"]: số tiền giảm của mã (vd "50.000 ₫"); có `from` thì in số tiền còn
 * phải trả sau khi giảm (ví dụ minh hoạ). Mã không dùng được → chuỗi rỗng.
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_promo_amount_shortcode( $atts ) {
	$atts   = shortcode_atts(
		array(
			'code' => '',
			'from' => '',
		),
		$atts,
		'mxt_promo_amount'
	);
	$amount = mxt_promo_amount( (string) $atts['code'] );
	if ( $amount <= 0 ) {
		return '';
	}
	if ( '' !== (string) $atts['from'] ) {
		return esc_html( mxt_format_vnd( max( 0, absint( $atts['from'] ) - $amount ) ) );
	}
	return esc_html( mxt_format_vnd( $amount ) );
}
add_shortcode( 'mxt_promo_amount', 'mxt_core_promo_amount_shortcode' );
