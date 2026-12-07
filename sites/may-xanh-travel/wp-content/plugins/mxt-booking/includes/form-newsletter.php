<?php
/**
 * Form đăng ký bản tin MỘT HÀNG `[mxt_newsletter_form]` (T23, cross-site #1, #2): ô email + nút cùng hàng, cùng
 * chiều cao. Lưu `mxt_inquiry` loại `newsletter`; email đã có thì không tạo bản ghi thứ hai, không gửi mail và trả
 * cùng trạng thái `sent` như email mới (SEC-MXT-04: không dò được ai đã đăng ký).
 * Email báo quản trị khi có người đăng ký mới. Bảo vệ: xem includes/forms.php.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Id bản ghi bản tin đã có của một email (so sánh chữ thường), 0 nếu chưa có.
 *
 * @param string $email Email đã sanitize.
 * @return int
 */
function mxt_newsletter_find( $email ) {
	$ids = get_posts(
		array(
			'post_type'        => 'mxt_inquiry',
			'post_status'      => 'private',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- danh sách nhỏ, chỉ chạy khi có người gửi form.
			'meta_query'       => array(
				'relation' => 'AND',
				array(
					'key'   => 'mxt_inquiry_type',
					'value' => 'newsletter',
				),
				array(
					'key'   => 'mxt_inquiry_email',
					'value' => strtolower( $email ),
				),
			),
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Xử lý đăng ký bản tin (admin-post).
 *
 * @return void
 */
function mxt_core_handle_newsletter() {
	$no_js = mxt_form_guard( 'newsletter' );
	// Rate limit TRƯỚC nhánh "đã có" → không dò được email nào đã đăng ký.
	mxt_form_rate_gate( 'newsletter' );

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce đã kiểm trong mxt_form_guard().
	$raw     = trim( mxt_input_string( $_POST, 'email', 120 ) );
	$as_sent = mxt_input_raw( $_POST, 'email' );
	// phpcs:enable
	$email = strtolower( sanitize_email( $raw ) );
	if ( '' === $raw ) {
		mxt_form_fail( 'newsletter', array( 'email' => '' ), array( 'email' => __( 'Vui lòng nhập email để nhận ưu đãi.', 'mxt' ) ) );
	}
	// BOT-03: email phải hợp lệ ĐÚNG như đã gõ – có xuống dòng (CR/LF, %0D%0A) hoặc bị sanitize_email() làm đổi thì báo
	// lỗi như email sai, không làm sạch rồi nhận.
	if ( mxt_has_line_break( $as_sent ) ) {
		mxt_form_log_block( 'newsletter', 'header' );
	}
	if ( mb_strlen( $raw ) > 100 || '' === $email || ! is_email( $email ) || ! mxt_form_email_ok( $as_sent ) ) {
		mxt_form_fail( 'newsletter', array( 'email' => mb_substr( $raw, 0, 100 ) ), array( 'email' => __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' ) ) );
	}
	// Email đã có: cùng thông điệp như email mới (không tạo bản ghi thứ hai, không gửi mail) – không dò được ai đã đăng ký
	// (SEC-MXT-04). Vẫn đếm như một lượt được nhận để giới hạn việc dò.
	if ( mxt_newsletter_find( $email ) ) {
		mxt_form_rate_count_sent( 'newsletter' );
		mxt_form_redirect( 'newsletter', 'sent' );
	}
	$source = wp_parse_url( mxt_form_return_url(), PHP_URL_PATH );
	$id     = mxt_create_inquiry(
		'newsletter',
		/* translators: %s: email. */
		sprintf( __( 'Đăng ký nhận tin: %s', 'mxt' ), $email ),
		array(
			'email'   => $email,
			'consent' => time(),
			'source'  => is_string( $source ) ? $source : '/',
			'no_js'   => $no_js ? '1' : '',
		)
	);
	if ( ! $id ) {
		mxt_form_fail( 'newsletter', array( 'email' => $email ), array( 'email' => __( 'Không lưu được đăng ký, vui lòng thử lại.', 'mxt' ) ) );
	}
	mxt_form_rate_count_sent( 'newsletter' );
	mxt_form_send_admin_mail(
		'newsletter',
		__( 'Đăng ký nhận tin mới', 'mxt' ),
		array(
			__( 'Email', 'mxt' )        => $email,
			__( 'Gửi từ trang', 'mxt' ) => is_string( $source ) ? $source : '/',
			__( 'Ghi chú', 'mxt' )      => $no_js ? __( 'Gửi khi trình duyệt tắt JavaScript (không có token thời gian).', 'mxt' ) : '',
		)
	);
	mxt_form_redirect( 'newsletter', 'sent' );
}
add_action( 'admin_post_nopriv_mxt_newsletter', 'mxt_core_handle_newsletter' );
add_action( 'admin_post_mxt_newsletter', 'mxt_core_handle_newsletter' );

/**
 * Shortcode `[mxt_newsletter_form]`: form một hàng (nhãn ẩn, ghi chú demo bên dưới).
 *
 * @return string
 */
function mxt_core_newsletter_shortcode() {
	mxt_form_enqueue();
	$form  = 'newsletter';
	$state = mxt_form_state( $form );
	$value = isset( $state['values']['email'] ) && is_string( $state['values']['email'] ) ? $state['values']['email'] : '';
	$error = isset( $state['errors']['email'] ) ? ' has-error' : '';

	$html = '<div class="mxt-ui mxt-nl-form">';
	// Lỗi của ô email hiện ngay dưới hàng nhập; hộp trạng thái chỉ cho kết quả chung (cảm ơn, hết phiên, quá nhanh…).
	if ( 'error' !== $state['status'] || ! $state['errors'] ) {
		$html .= mxt_form_status_html( $form, $state );
	}
	$html .= mxt_form_open( $form, 'mxt-nl-f' );
	$html .= '<fieldset class="mxt-fieldset">';
	$html .= '<legend class="mxt-sr-only">' . esc_html__( 'Đăng ký nhận ưu đãi qua email', 'mxt' ) . '</legend>';
	$html .= mxt_form_hidden_fields( $form );
	$html .= '<div class="mxt-row-form' . $error . '">';
	$html .= '<label class="mxt-sr-only" for="mxt-newsletter-email">' . esc_html__( 'Email của bạn', 'mxt' ) . '</label>';
	$html .= '<input class="mxt-input" id="mxt-newsletter-email" name="email" type="email" inputmode="email" autocomplete="email" spellcheck="false" maxlength="100" required placeholder="' . esc_attr__( 'Email của bạn', 'mxt' ) . '" value="' . esc_attr( $value ) . '"' . mxt_form_field_attr( $form, 'email', $state, 'mxt-newsletter-note' ) . '>';
	$html .= '<button class="mxt-btn mxt-btn-cta" type="submit">' . esc_html__( 'Đăng ký', 'mxt' ) . '</button>';
	$html .= '</div>';
	$html .= mxt_form_field_error( $form, 'email', $state );
	$html .= '<p class="mxt-nl-note" id="mxt-newsletter-note">' . ( mxt_is_static_export()
		? esc_html__( 'Bản demo: trên bản xem này email không được gửi hay lưu lại.', 'mxt' )
		: esc_html__( 'Bản demo: email chỉ được lưu trong trang quản trị, không có bản tin nào được gửi đi.', 'mxt' ) ) . '</p>';
	$html .= '</fieldset></form></div>';
	return $html;
}
add_shortcode( 'mxt_newsletter_form', 'mxt_core_newsletter_shortcode' );
