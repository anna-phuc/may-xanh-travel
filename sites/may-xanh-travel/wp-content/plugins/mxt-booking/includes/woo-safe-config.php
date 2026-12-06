<?php
/**
 * Cấu hình an toàn cho WooCommerce khi chạy trên SQLite (T02).
 *
 * WooCommerce chỉ là lớp giỏ + thanh toán. Ở đây tắt các phần nặng / gọi dịch vụ ngoài
 * (WooCommerce Admin, Analytics, gợi ý marketplace, tracking, order attribution) và giữ đơn hàng
 * ở dạng `shop_order` trong `wp_posts` (HPOS tắt). Không có tác dụng khi WooCommerce không bật.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

// WooCommerce Admin (React: Home, Analytics, Marketing, onboarding, inbox) – tắt toàn bộ.
add_filter( 'woocommerce_admin_disabled', '__return_true' );

// Không gợi ý marketplace / WooPayments, không tracking người dùng.
add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' );
add_filter( 'woocommerce_apply_user_tracking', '__return_false' );
add_filter( 'woocommerce_apply_tracking', '__return_false' );
add_filter( 'woocommerce_marketplace_suppress_promotions', '__return_true' );

// Cài mới: không tự bật HPOS (bảng wc_orders); đơn hàng ở wp_posts.
add_filter( 'woocommerce_enable_hpos_by_default_for_new_shops', '__return_false' );

/**
 * Các option WooCommerce bị ép giá trị cố định (đọc qua `pre_option_*`, không ghi DB).
 *
 * - HPOS tắt: đơn hàng lưu là `shop_order` trong `wp_posts`, không đồng bộ sang bảng `wc_orders`.
 * - Order attribution, analytics: tắt.
 * - Tracking, gợi ý marketplace: tắt.
 *
 * @return array<string, string> Tên option => giá trị.
 */
function mxt_core_woo_forced_options() {
	return array(
		'woocommerce_custom_orders_table_enabled'       => 'no',
		'woocommerce_custom_orders_table_data_sync_enabled' => 'no',
		'woocommerce_feature_order_attribution_enabled' => 'no',
		'woocommerce_analytics_enabled'                 => 'no',
		'woocommerce_allow_tracking'                    => 'no',
		'woocommerce_show_marketplace_suggestions'      => 'no',
	);
}

/**
 * Gắn filter `pre_option_<tên>` cho từng option bị ép.
 *
 * @return void
 */
function mxt_core_woo_force_options() {
	foreach ( array_keys( mxt_core_woo_forced_options() ) as $mxt_option ) {
		add_filter( 'pre_option_' . $mxt_option, 'mxt_core_woo_forced_option_value', 10, 2 );
	}
}
mxt_core_woo_force_options();

/**
 * Trả giá trị cố định cho option bị ép.
 *
 * @param mixed  $pre    Giá trị trước (false = đọc DB như thường).
 * @param string $option Tên option.
 * @return mixed
 */
function mxt_core_woo_forced_option_value( $pre, $option ) {
	$forced = mxt_core_woo_forced_options();
	return $forced[ $option ] ?? $pre;
}

/**
 * Khai báo tương thích tính năng WooCommerce của plugin này (chỉ dùng API đơn hàng của Woo,
 * không truy vấn bảng trực tiếp) để Woo không hiện cảnh báo "plugin không tương thích".
 *
 * @return void
 */
function mxt_core_woo_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MXT_BOOKING_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MXT_BOOKING_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'mxt_core_woo_declare_compatibility' );

/**
 * Trạng thái HPOS thực tế theo WooCommerce (dùng cho kiểm tra spike / trang admin).
 *
 * @return bool|null true = HPOS bật, false = tắt, null = WooCommerce chưa nạp.
 */
function mxt_core_woo_hpos_enabled() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
		return null;
	}
	return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
}
