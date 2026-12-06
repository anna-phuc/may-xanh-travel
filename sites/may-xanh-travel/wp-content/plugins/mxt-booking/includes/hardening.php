<?php
/**
 * Gia cố nhỏ cho toàn site (SEC-MXT-08): tắt XML-RPC (site không dùng app/pingback), tránh thử nhiều mật khẩu
 * trong một request qua `system.multicall`. Trên hosting nên chặn thêm `xmlrpc.php` ở web server (RELEASE.md).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'xmlrpc_enabled', '__return_false' );

/**
 * Không đăng ký phương thức XML-RPC nào.
 *
 * @return array
 */
function mxt_core_xmlrpc_methods() {
	return array();
}
add_filter( 'xmlrpc_methods', 'mxt_core_xmlrpc_methods' );

/**
 * Bỏ header/link quảng bá XML-RPC (X-Pingback, RSD).
 *
 * @param array $headers Header HTTP.
 * @return array
 */
function mxt_core_remove_pingback_header( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
}
add_filter( 'wp_headers', 'mxt_core_remove_pingback_header' );
remove_action( 'wp_head', 'rsd_link' );

/**
 * Bỏ thẻ "generator" lộ phiên bản WordPress / WooCommerce (trong wp_head và feed).
 * WooCommerce gắn phiên bản qua `get_the_generator_*` nên gỡ sau khi plugin đã nạp.
 *
 * @return void
 */
function mxt_core_remove_generator() {
	remove_action( 'wp_head', 'wp_generator' );
	if ( function_exists( 'wc_generator_tag' ) ) {
		remove_filter( 'get_the_generator_html', 'wc_generator_tag', 10 );
		remove_filter( 'get_the_generator_xhtml', 'wc_generator_tag', 10 );
	}
}
add_action( 'init', 'mxt_core_remove_generator' );
add_filter( 'the_generator', '__return_empty_string', 99 );
