<?php
/**
 * Plugin Name: Static Export Helper (local only)
 * Description: Khi scripts/static-export.sh gửi header "X-Static-Export: 1" tới site LOCAL, bỏ tham số ?ver= khỏi CSS/JS
 *              để file tĩnh có tên gọn và chạy được trên Vercel. Không làm gì ở môi trường khác hoặc request thường.
 *
 * @package wp-portfolio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request hiện tại có phải từ script xuất tĩnh trên môi trường local không.
 *
 * @return bool
 */
function wpp_is_static_export() {
	if ( 'local' !== wp_get_environment_type() ) {
		return false;
	}
	return isset( $_SERVER['HTTP_X_STATIC_EXPORT'] ) && '1' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_STATIC_EXPORT'] ) );
}

/**
 * Bỏ ?ver= khỏi URL CSS/JS.
 *
 * @param string $src URL tài nguyên.
 * @return string
 */
function wpp_static_export_strip_ver( $src ) {
	return $src ? remove_query_arg( 'ver', $src ) : $src;
}

if ( wpp_is_static_export() ) {
	add_filter( 'style_loader_src', 'wpp_static_export_strip_ver', 99 );
	add_filter( 'script_loader_src', 'wpp_static_export_strip_ver', 99 );
	// Bản tĩnh không có REST API / oEmbed / RSD: bỏ link khai báo để không sinh link chết.
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
}
