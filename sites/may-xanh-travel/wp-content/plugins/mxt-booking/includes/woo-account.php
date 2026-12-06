<?php
/**
 * Trang Tài khoản WooCommerce `/tai-khoan/` (sửa theo QC r2 BUG-020, BUG-021).
 *
 * - Menu tài khoản: bỏ mục "Tệp tải xuống" (site vé máy bay không bán tệp); endpoint `downloads` chuyển về trang tài khoản.
 * - Dòng tên khách ở đầu menu (thay khối ảnh đại diện của Kadence – child theme tắt khối đó), không thụt lề.
 * - Nhãn trạng thái đơn phía khách dùng cùng nhãn với đặt chỗ (`mxt_booking_status_label()`), khớp `/xac-nhan/`,
 *   tra cứu và email: đơn chuyển khoản chưa thanh toán (`on-hold`) và `pending` → "Chờ thanh toán";
 *   `processing`/`completed` → "Đã xác nhận"; `cancelled` → "Đã huỷ". Màn quản trị giữ nhãn gốc của WooCommerce.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bỏ mục "Tệp tải xuống" khỏi menu tài khoản.
 *
 * @param array<string, string> $items Mục menu (endpoint => nhãn).
 * @return array<string, string>
 */
function mxt_core_account_menu_items( $items ) {
	if ( is_array( $items ) ) {
		unset( $items['downloads'] );
	}
	return $items;
}
add_filter( 'woocommerce_account_menu_items', 'mxt_core_account_menu_items', 20 );

/**
 * Mở thẳng `/tai-khoan/downloads/` → về trang tài khoản (không còn trang trống có nút tới cửa hàng).
 *
 * @return void
 */
function mxt_core_account_downloads_redirect() {
	if ( ! mxt_woo_active() || ! is_account_page() || ! is_wc_endpoint_url( 'downloads' ) ) {
		return;
	}
	wp_safe_redirect( wc_get_page_permalink( 'myaccount' ), 302 );
	exit;
}
add_action( 'template_redirect', 'mxt_core_account_downloads_redirect', 9 );

/**
 * Dòng tên khách ở đầu menu tài khoản (trong khung `.account-navigation-wrap` của Kadence, sau khi khung mở).
 *
 * @return void
 */
function mxt_core_account_nav_user() {
	$user = wp_get_current_user();
	if ( ! $user->exists() ) {
		return;
	}
	echo '<p class="mxt-acc-user">' . mxt_icon( 'user' ) . '<span><span class="mxt-acc-hi">' . esc_html__( 'Xin chào,', 'mxt' ) . '</span> <strong>' . esc_html( $user->display_name ) . '</strong></span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh, phần còn lại đã escape.
}
add_action( 'woocommerce_before_account_navigation', 'mxt_core_account_nav_user', 20 );

/**
 * Nhãn trạng thái đơn phía khách = nhãn trạng thái đặt chỗ (một nhãn cho cùng một tình trạng ở mọi màn).
 *
 * @param array<string, string> $statuses Trạng thái (wc-xxx => nhãn).
 * @return array<string, string>
 */
function mxt_core_order_status_labels( $statuses ) {
	if ( is_admin() || ! is_array( $statuses ) || ! function_exists( 'mxt_booking_status_label' ) ) {
		return $statuses;
	}
	$map = array(
		'wc-pending'    => 'pending',
		'wc-on-hold'    => 'pending',
		'wc-processing' => 'confirmed',
		'wc-completed'  => 'confirmed',
		'wc-cancelled'  => 'cancelled',
	);
	foreach ( $map as $wc_status => $booking_status ) {
		if ( isset( $statuses[ $wc_status ] ) ) {
			$statuses[ $wc_status ] = mxt_booking_status_label( $booking_status );
		}
	}
	return $statuses;
}
add_filter( 'wc_order_statuses', 'mxt_core_order_status_labels', 20 );
