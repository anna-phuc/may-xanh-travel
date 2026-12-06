<?php
/**
 * Add-on của WP Super Cache (T25): không phục vụ và không lưu trang cache cho lượt xuất bản tĩnh ở local.
 *
 * Plugin mxt-booking KHÔNG tự nạp tệp này. seed/plugins-config.php đăng ký nó vào cấu hình WP Super Cache (`$wpsc_plugins`),
 * nên WP Super Cache nạp ở pha 1 (trước khi WordPress tải, trước khi trả tệp cache). scripts/static-export.sh gửi
 * header `X-Static-Export: 1`; mu-plugin dùng chung bỏ `?ver=`, còn plugin ẩn URL endpoint của form. Không có tệp này,
 * lượt xuất tĩnh sẽ nhận trang cache bình thường (còn URL REST), và trang dựng cho bản tĩnh có thể bị cache rồi
 * phục vụ cho khách thường.
 *
 * Chỉ định nghĩa hai hằng, và chỉ khi WP_ENVIRONMENT_TYPE là `local` → vô hại trên mọi server.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

// Chỉ ở bản cài local (WP_ENVIRONMENT_TYPE = local): trên hosting thật không ai bỏ qua được cache bằng header này.
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- chạy trước khi WordPress tải; chỉ so sánh với hằng chuỗi.
if ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE && isset( $_SERVER['HTTP_X_STATIC_EXPORT'] ) && '1' === $_SERVER['HTTP_X_STATIC_EXPORT'] ) {
	if ( ! defined( 'WPSC_SERVE_DISABLED' ) ) {
		define( 'WPSC_SERVE_DISABLED', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng của WP Super Cache.
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng dùng chung của plugin cache.
	}
}
