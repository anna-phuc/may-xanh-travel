<?php
/**
 * Chuỗi tiếng Anh còn sót từ plugin bên thứ ba (QC r1 BUG-009, BUG-015) → tiếng Việt, và thông báo đăng nhập /
 * quên mật khẩu chung chung (không cho biết tài khoản có tồn tại hay không).
 *
 * - Limit Login Attempts Reloaded không có bản dịch tiếng Việt: lỗi đăng nhập, khóa tạm thời, "còn N lần thử".
 * - WooCommerce chưa dịch email quản trị "Payment gateway … enabled".
 * - Kadence chưa có bản dịch tiếng Việt: tiêu đề và thông báo trang tìm kiếm, phân trang.
 * Chỉ đổi chuỗi qua filter gettext; không sửa plugin bên thứ ba.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bảng chuỗi số ít theo text domain.
 *
 * @return array<string, array<string, string>>
 */
function mxt_core_i18n_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$login_error = __( '<strong>Lỗi:</strong> Tên đăng nhập, email hoặc mật khẩu không đúng.', 'mxt' );
	$map         = array(
		'limit-login-attempts-reloaded' => array(
			'<strong>ERROR</strong>: Incorrect username or password.' => $login_error,
			'<strong>ERROR</strong>: Incorrect email address or password.' => $login_error,
			'<strong>ERROR</strong>: Too many failed login attempts.' => __( '<strong>Lỗi:</strong> Bạn đã đăng nhập sai quá nhiều lần.', 'mxt' ),
			'Please try again later.' => __( 'Vui lòng thử lại sau.', 'mxt' ),
		),
		'woocommerce'                   => array(
			'[{site_title}] Payment gateway "{gateway_title}" enabled' => __( '[{site_title}] Đã bật cổng thanh toán "{gateway_title}"', 'mxt' ),
			'Payment gateway "{gateway_title}" enabled' => __( 'Đã bật cổng thanh toán "{gateway_title}"', 'mxt' ),
			'Payment gateway enabled'                   => __( 'Đã bật cổng thanh toán', 'mxt' ),
			/* translators: %s: tên người nhận. */
			'Howdy %s,'                                 => __( 'Chào %s,', 'mxt' ),
			/* translators: 1: tên cổng thanh toán, 2: địa chỉ website. */
			'The payment gateway "%1$s" was just enabled on this site: %2$s' => __( 'Cổng thanh toán "%1$s" vừa được bật trên website %2$s', 'mxt' ),
			'If you did not enable this payment gateway, please log in to your site and consider disabling it here:' => __( 'Nếu không phải bạn bật cổng này, hãy đăng nhập quản trị và cân nhắc tắt nó tại đây:', 'mxt' ),
			/* translators: %s: email quản trị. */
			'This email has been sent to %s'            => __( 'Email này được gửi tới %s', 'mxt' ),
			'If this was intentional, you can safely ignore and delete this email.' => __( 'Nếu bạn chủ động bật cổng này, có thể bỏ qua email.', 'mxt' ),
			// Form "Tài khoản" (/tai-khoan/edit-account/) – gói vi chưa dịch câu này (QC r2 BUG-018).
			'This will be how your name will be displayed in the account section' => __( 'Tên này sẽ hiển thị trong trang Tài khoản của bạn.', 'mxt' ),
		),
		// Kadence chưa có bản dịch tiếng Việt: trang tìm kiếm (/?s=) và phân trang lưu trữ.
		'kadence'                       => array(
			/* translators: %s: từ khóa tìm kiếm. */
			'Search Results for: %s' => __( 'Kết quả tìm kiếm cho: %s', 'mxt' ),
			'Sorry, but nothing matched your search terms. Please try again with some different keywords.' => __( 'Không tìm thấy nội dung phù hợp. Vui lòng thử từ khóa khác.', 'mxt' ),
			'Read More'              => __( 'Đọc tiếp', 'mxt' ),
			'Next Page'              => __( 'Trang sau', 'mxt' ),
			'Previous Page'          => __( 'Trang trước', 'mxt' ),
			'Page navigation'        => __( 'Phân trang', 'mxt' ),
		),
	);
	return $map;
}

/**
 * Filter `gettext`.
 *
 * @param string $translation Bản dịch hiện có.
 * @param string $text        Chuỗi gốc.
 * @param string $domain      Text domain.
 * @return string
 */
function mxt_core_i18n_gettext( $translation, $text, $domain ) {
	if ( 'limit-login-attempts-reloaded' !== $domain && 'woocommerce' !== $domain && 'kadence' !== $domain ) {
		return $translation;
	}
	$map = mxt_core_i18n_map();
	return isset( $map[ $domain ][ $text ] ) ? $map[ $domain ][ $text ] : $translation;
}
add_filter( 'gettext', 'mxt_core_i18n_gettext', 20, 3 );

/**
 * Filter `ngettext` (Limit Login Attempts Reloaded: số lần thử, thời gian khóa).
 *
 * @param string $translation Bản dịch hiện có.
 * @param string $single      Chuỗi số ít.
 * @param string $plural      Chuỗi số nhiều.
 * @param int    $number      Số.
 * @param string $domain      Text domain.
 * @return string
 */
function mxt_core_i18n_ngettext( $translation, $single, $plural, $number, $domain ) {
	unset( $plural, $number );
	if ( 'limit-login-attempts-reloaded' !== $domain ) {
		return $translation;
	}
	$map = array(
		/* translators: %d: số lần thử còn lại. */
		'<strong>%d</strong> attempt remaining.' => __( 'Còn <strong>%d</strong> lần thử.', 'mxt' ),
		/* translators: %d: số giờ. */
		'Please try again in %d hour.'           => __( 'Vui lòng thử lại sau %d giờ.', 'mxt' ),
		/* translators: %d: số phút. */
		'Please try again in %d minute.'         => __( 'Vui lòng thử lại sau %d phút.', 'mxt' ),
		/* translators: %d: số giờ. */
		'%d hour'                                => __( '%d giờ', 'mxt' ),
		/* translators: %d: số phút. */
		'%d minute'                              => __( '%d phút', 'mxt' ),
	);
	return isset( $map[ $single ] ) ? $map[ $single ] : $translation;
}
add_filter( 'ngettext', 'mxt_core_i18n_ngettext', 20, 5 );

/**
 * Quên mật khẩu (form WooCommerce) với tài khoản không tồn tại: chuyển tới cùng màn "đã gửi email" như tài khoản có
 * thật, không báo "Tên người dùng hoặc e-mail không hợp lệ" (không dò được ai có tài khoản). Nonce của form đã được
 * WooCommerce kiểm trước khi gọi hook này.
 *
 * @param WP_Error      $errors    Lỗi.
 * @param WP_User|false $user_data Người dùng tìm được.
 * @return void
 */
function mxt_core_lostpassword_generic( $errors, $user_data ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- chỉ kiểm có phải form WooCommerce; nonce do WooCommerce kiểm.
	if ( $user_data || ! isset( $_POST['wc_reset_password'] ) || ! function_exists( 'wc_get_account_endpoint_url' ) ) {
		return;
	}
	if ( $errors instanceof WP_Error && $errors->has_errors() ) {
		return;
	}
	wp_safe_redirect( add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) ) );
	exit;
}
add_action( 'lostpassword_post', 'mxt_core_lostpassword_generic', 99, 2 );
