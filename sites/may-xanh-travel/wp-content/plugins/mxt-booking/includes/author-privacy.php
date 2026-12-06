<?php
/**
 * Riêng tư trang tác giả: không có trang lưu trữ cho tài khoản không có nội dung công khai
 * (ví dụ tài khoản quản trị) và không chuyển hướng ?author=N (chuyển hướng đó làm lộ tên đăng nhập).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loại nội dung được tính là "có bài công khai".
 *
 * @return string[]
 */
function mxt_core_author_post_types() {
	return array( 'post', 'page' );
}

/**
 * Trả 404 cho trang tác giả không nên tồn tại.
 *
 * - /?author=N (query string): luôn 404, để redirect_canonical() không chuyển sang /author/<slug>/
 *   và không ai dò được ID người dùng.
 * - /author/<slug>/: 404 khi người dùng không có bài/trang đã xuất bản (ví dụ tài khoản quản trị).
 *
 * Chạy trước redirect_canonical() (ưu tiên 10 cùng hook).
 *
 * @return void
 */
function mxt_core_author_archive_404() {
	if ( is_admin() || ! is_author() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chỉ kiểm sự tồn tại của query var công khai.
	$by_id = isset( $_GET['author'] );

	$author = get_queried_object();
	$hide   = $by_id || ! ( $author instanceof WP_User );

	if ( ! $hide ) {
		$hide = 0 === (int) count_user_posts( $author->ID, mxt_core_author_post_types(), true );
	}

	if ( ! $hide ) {
		return;
	}

	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	remove_action( 'template_redirect', 'redirect_canonical' );
}
add_action( 'template_redirect', 'mxt_core_author_archive_404', 1 );
