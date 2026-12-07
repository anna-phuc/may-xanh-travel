<?php
/**
 * Hiệu năng front-end (T25): chỉ nạp script/style của WooCommerce ở trang giỏ, thanh toán, tài khoản; bỏ script
 * emoji của core (site dùng emoji hệ thống). CSS/JS của mxt-booking vốn chỉ nạp ở trang có shortcode (includes/ui.php,
 * includes/forms.php).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trang cần asset WooCommerce (giỏ, thanh toán, tài khoản).
 *
 * @return bool
 */
function mxt_core_needs_woo_assets() {
	if ( ! function_exists( 'is_cart' ) ) {
		return false;
	}
	return is_cart() || is_checkout() || is_account_page();
}

/**
 * Gỡ script/style WooCommerce (và style WooCommerce của Kadence) ở trang khác.
 *
 * @return void
 */
function mxt_core_trim_woo_assets() {
	if ( is_admin() || ! function_exists( 'WC' ) || mxt_core_needs_woo_assets() ) {
		return;
	}
	foreach ( array( 'woocommerce', 'wc-jquery-blockui', 'jquery-blockui', 'wc-js-cookie', 'js-cookie', 'wc-cart-fragments', 'wc-add-to-cart', 'sourcebuster-js', 'wc-order-attribution' ) as $handle ) {
		wp_dequeue_script( $handle );
	}
	foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline', 'wc-blocks-style', 'kadence-woocommerce' ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'mxt_core_trim_woo_assets', 99 );

/**
 * CSS nhỏ của plugin được core in thẳng vào <head> (wp_maybe_inline_styles() đọc dữ liệu `path`) thay vì một
 * request chặn hiển thị riêng. Chỉ áp cho style đã enqueue ở trang hiện tại; tổng bị chặn bởi
 * mxt_core_inline_styles_limit().
 *
 * @return void
 */
function mxt_core_inline_small_styles() {
	if ( is_admin() ) {
		return;
	}
	$files = array(
		'mxt-forms'         => 'forms.css',
		'mxt-form-controls' => 'form-controls.css',
		'mxt-search-form'   => 'search-form.css',
		'mxt-routes'        => 'routes.css',
	);
	foreach ( $files as $handle => $file ) {
		if ( wp_style_is( $handle, 'enqueued' ) || wp_style_is( $handle, 'registered' ) ) {
			wp_style_add_data( $handle, 'path', MXT_BOOKING_DIR . 'assets/css/' . $file );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'mxt_core_inline_small_styles', 100 );

/**
 * Giới hạn tổng số byte CSS được in thẳng (mặc định core 20 000) → đủ cho CSS form + dropdown/lịch + tìm chuyến
 * + đường bay phổ biến + font (khoảng 48 KB chưa nén); main.css của theme vẫn là tệp riêng để trình duyệt cache.
 *
 * @return int
 */
function mxt_core_inline_styles_limit() {
	return 52000;
}
add_filter( 'styles_inline_size_limit', 'mxt_core_inline_styles_limit' );

/**
 * Bỏ script + style phát hiện emoji của core ở front-end (giảm một script chặn hiển thị).
 *
 * @return void
 */
function mxt_core_disable_emoji() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
}
add_action( 'init', 'mxt_core_disable_emoji' );
