<?php
/**
 * Form liên hệ `[mxt_contact_form]` (T23, cross-site #1): lưu `mxt_inquiry` loại `contact` (riêng tư, chỉ quản trị
 * xem), gửi email báo quản trị, PRG kèm số tham chiếu có chữ ký HMAC. Bảo vệ: xem includes/forms.php.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Độ dài tên. */
const MXT_CONTACT_NAME_MIN = 2;
const MXT_CONTACT_NAME_MAX = 80;

/** Độ dài nội dung. */
const MXT_CONTACT_MSG_MIN = 20;
const MXT_CONTACT_MSG_MAX = 2000;

/**
 * Chủ đề (khóa => nhãn): danh sách "mỗi dòng một mục" ở Mây Xanh → Cài đặt website (QC-BACKEND BE-MXT-10). Chủ đề mặc định
 * giữ khóa cũ (`dat-ve`, `doi-hoan`…); chủ đề admin thêm có khóa tự sinh từ nhãn. Bản ghi liên hệ lưu NHÃN nên đổi danh
 * sách không ảnh hưởng tin nhắn cũ.
 *
 * @return array<string, string>
 */
function mxt_contact_topics() {
	$legacy = array(
		__( 'Hỗ trợ đặt vé mới', 'mxt' )        => 'dat-ve',
		__( 'Đổi chuyến, hoàn vé', 'mxt' )      => 'doi-hoan',
		__( 'Thanh toán, chuyển khoản', 'mxt' ) => 'thanh-toan',
		__( 'Hành lý, giấy tờ', 'mxt' )         => 'hanh-ly',
		__( 'Góp ý cho website', 'mxt' )        => 'gop-y',
		__( 'Chủ đề khác', 'mxt' )              => 'khac',
	);
	$topics = array();
	foreach ( mxt_site_settings_lines( mxt_site_setting( 'contact_topics' ) ) as $label ) {
		$key = isset( $legacy[ $label ] ) ? $legacy[ $label ] : substr( sanitize_title( $label ), 0, 16 );
		if ( '' === $key ) {
			$key = 'chu-de';
		}
		$base = $key;
		for ( $i = 2; isset( $topics[ $key ] ); $i++ ) {
			$key = substr( $base, 0, 16 ) . '-' . $i;
		}
		$topics[ $key ] = $label;
	}
	return $topics ? $topics : array_flip( $legacy );
}

/**
 * Chuẩn hóa số điện thoại Việt Nam: `0xxxxxxxxx` (10 số, đầu 0) hoặc `+84xxxxxxxxx`. Rỗng nếu không hợp lệ.
 *
 * @param string $raw Chuỗi đã kiểm kiểu.
 * @return string Dạng 0xxxxxxxxx.
 */
function mxt_contact_normalize_phone( $raw ) {
	$digits = (string) preg_replace( '/[\s.\-()]/', '', (string) $raw );
	if ( 1 === preg_match( '/^\+84(\d{9})$/', $digits, $m ) ) {
		$digits = '0' . $m[1];
	}
	return 1 === preg_match( '/^0[35789]\d{8}$/', $digits ) ? $digits : '';
}

/**
 * Kiểm dữ liệu form liên hệ (đầu vào đã kiểm kiểu chuỗi).
 *
 * @param array $src $_POST.
 * @return array{values: array, errors: array}
 */
function mxt_contact_validate( array $src ) {
	$values = array(
		'name'    => trim( mxt_input_string( $src, 'name', MXT_CONTACT_NAME_MAX + 20 ) ),
		'email'   => trim( mxt_input_string( $src, 'email', 120 ) ),
		'phone'   => trim( mxt_input_string( $src, 'phone', 20 ) ),
		'topic'   => mxt_input_string( $src, 'topic', 20 ),
		'message' => trim( mxt_input_textarea( $src, 'message', MXT_CONTACT_MSG_MAX + 200 ) ),
		'consent' => '1' === mxt_input_string( $src, 'consent', 1 ) ? '1' : '',
	);
	// Ký tự xuống dòng (thật hoặc %0D/%0A) trong tên/email → lỗi cạnh trường, không làm sạch rồi nhận (BOT-03).
	$line_breaks = mxt_form_header_fields( 'contact', $src, array( 'name', 'email' ) );
	$errors      = array();
	$len         = mb_strlen( $values['name'] );
	if ( 0 === $len ) {
		$errors['name'] = __( 'Vui lòng nhập họ và tên.', 'mxt' );
	} elseif ( in_array( 'name', $line_breaks, true ) ) {
		$errors['name'] = __( 'Họ và tên cần nằm trên một dòng.', 'mxt' );
	} elseif ( $len < MXT_CONTACT_NAME_MIN || $len > MXT_CONTACT_NAME_MAX ) {
		$errors['name'] = __( 'Họ và tên dài từ 2 đến 80 ký tự.', 'mxt' );
	}
	if ( '' === $values['email'] ) {
		$errors['email'] = __( 'Vui lòng nhập email.', 'mxt' );
	} elseif ( mb_strlen( $values['email'] ) > 100 || ! is_email( $values['email'] ) || ! mxt_form_email_ok( mxt_input_raw( $src, 'email' ) ) ) {
		$errors['email'] = __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' );
	}
	if ( '' !== $values['phone'] && '' === mxt_contact_normalize_phone( $values['phone'] ) ) {
		$errors['phone'] = __( 'Số điện thoại cần 10 số, bắt đầu bằng 0 (ví dụ 0912 345 678), hoặc để trống.', 'mxt' );
	}
	if ( ! isset( mxt_contact_topics()[ $values['topic'] ] ) ) {
		$values['topic'] = '';
		$errors['topic'] = __( 'Vui lòng chọn chủ đề.', 'mxt' );
	}
	$len = mb_strlen( $values['message'] );
	if ( 0 === $len ) {
		$errors['message'] = __( 'Vui lòng nhập nội dung tin nhắn.', 'mxt' );
	} elseif ( $len < MXT_CONTACT_MSG_MIN ) {
		$errors['message'] = __( 'Nội dung cần ít nhất 20 ký tự để chúng tôi hiểu rõ yêu cầu.', 'mxt' );
	} elseif ( $len > MXT_CONTACT_MSG_MAX ) {
		$errors['message'] = __( 'Nội dung tối đa 2000 ký tự.', 'mxt' );
	}
	if ( '1' !== $values['consent'] ) {
		$errors['consent'] = __( 'Vui lòng đồng ý với Chính sách bảo mật để gửi tin nhắn.', 'mxt' );
	}
	// Giá trị giữ lại khi lỗi: cắt theo maxlength của từng ô.
	$values['name']    = mb_substr( $values['name'], 0, MXT_CONTACT_NAME_MAX );
	$values['email']   = mb_substr( $values['email'], 0, 100 );
	$values['message'] = mb_substr( $values['message'], 0, MXT_CONTACT_MSG_MAX );
	return array(
		'values' => $values,
		'errors' => $errors,
	);
}

/**
 * Xử lý gửi form liên hệ (admin-post, cả khách và người đã đăng nhập).
 *
 * @return void
 */
function mxt_core_handle_contact() {
	$no_js = mxt_form_guard( 'contact' );
	mxt_form_check_content( 'contact', array( 'name' ), array( 'message' ), $no_js );
	mxt_form_rate_gate( 'contact' );

	$checked = mxt_contact_validate( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce đã kiểm trong mxt_form_guard().
	if ( $checked['errors'] ) {
		mxt_form_fail( 'contact', $checked['values'], $checked['errors'] );
	}
	$v      = $checked['values'];
	$topics = mxt_contact_topics();
	$ref    = mxt_form_ref( 'LH' );
	$phone  = '' !== $v['phone'] ? mxt_contact_normalize_phone( $v['phone'] ) : '';
	$email  = sanitize_email( $v['email'] );
	$source = wp_parse_url( mxt_form_return_url(), PHP_URL_PATH );
	$title  = $v['name'] . ' – ' . $topics[ $v['topic'] ];
	$id     = mxt_create_inquiry(
		'contact',
		$title,
		array(
			'ref'     => $ref,
			'name'    => $v['name'],
			'email'   => $email,
			'phone'   => $phone,
			'topic'   => $topics[ $v['topic'] ],
			'message' => $v['message'],
			'consent' => time(),
			'source'  => is_string( $source ) ? $source : '/',
			'no_js'   => $no_js ? '1' : '',
		)
	);
	if ( ! $id ) {
		mxt_form_fail( 'contact', $v, array( '_form' => __( 'Không lưu được tin nhắn, vui lòng thử lại.', 'mxt' ) ) );
	}
	mxt_form_rate_count_sent( 'contact' );
	mxt_form_send_admin_mail(
		'contact',
		/* translators: %s: họ tên người gửi. */
		sprintf( __( 'Tin nhắn liên hệ mới từ %s', 'mxt' ), $v['name'] ),
		array(
			__( 'Số tham chiếu', 'mxt' ) => $ref,
			__( 'Họ tên', 'mxt' )        => $v['name'],
			__( 'Email', 'mxt' )         => $email,
			__( 'Số điện thoại', 'mxt' ) => $phone,
			__( 'Chủ đề', 'mxt' )        => $topics[ $v['topic'] ],
			__( 'Nội dung', 'mxt' )      => $v['message'],
			__( 'Ghi chú', 'mxt' )       => $no_js ? __( 'Gửi khi trình duyệt tắt JavaScript (không có token thời gian).', 'mxt' ) : '',
		),
		$email
	);
	mxt_form_redirect(
		'contact',
		'sent',
		array(
			'mxt_ref' => $ref,
			'mxt_sig' => mxt_sign( 'inquiry', $ref ),
		)
	);
}
add_action( 'admin_post_nopriv_mxt_contact', 'mxt_core_handle_contact' );
add_action( 'admin_post_mxt_contact', 'mxt_core_handle_contact' );

/**
 * Shortcode `[mxt_contact_form]`.
 *
 * @return string
 */
function mxt_core_contact_shortcode() {
	mxt_form_enqueue();
	mxt_core_form_controls_enqueue(); // Ô "Chủ đề": dropdown theo giao diện.
	$form  = 'contact';
	$state = mxt_form_state( $form );
	$val   = static function ( $key ) use ( $state ) {
		return isset( $state['values'][ $key ] ) && is_scalar( $state['values'][ $key ] ) ? (string) $state['values'][ $key ] : '';
	};
	$cls   = static function ( $key ) use ( $state ) {
		return isset( $state['errors'][ $key ] ) ? ' has-error' : '';
	};
	$req   = ' <span class="mxt-req" aria-hidden="true">*</span>';

	$html  = '<div class="mxt-ui mxt-contact" id="mxt-contact">';
	$html .= mxt_form_status_html( $form, $state );
	$html .= mxt_form_open( $form, 'mxt-contact-f' );
	$html .= '<fieldset class="mxt-fieldset">';
	$html .= '<legend class="mxt-sr-only">' . esc_html__( 'Gửi tin nhắn cho Mây Xanh Travel', 'mxt' ) . '</legend>';
	$html .= mxt_form_hidden_fields( $form );

	$html .= '<div class="mxt-grid-2">';
	$html .= '<div class="mxt-field' . $cls( 'name' ) . '"><label for="mxt-contact-name">' . esc_html__( 'Họ và tên', 'mxt' ) . $req . '</label>';
	$html .= '<input class="mxt-input" id="mxt-contact-name" name="name" type="text" autocomplete="name" autocapitalize="words" minlength="2" maxlength="80" required value="' . esc_attr( $val( 'name' ) ) . '"' . mxt_form_field_attr( $form, 'name', $state ) . '>';
	$html .= mxt_form_field_error( $form, 'name', $state ) . '</div>';
	$html .= '<div class="mxt-field' . $cls( 'email' ) . '"><label for="mxt-contact-email">' . esc_html__( 'Email', 'mxt' ) . $req . '</label>';
	$html .= '<input class="mxt-input" id="mxt-contact-email" name="email" type="email" inputmode="email" autocomplete="email" spellcheck="false" maxlength="100" required placeholder="ten@example.com" value="' . esc_attr( $val( 'email' ) ) . '"' . mxt_form_field_attr( $form, 'email', $state ) . '>';
	$html .= mxt_form_field_error( $form, 'email', $state ) . '</div>';
	$html .= '</div><div class="mxt-grid-2">';
	$html .= '<div class="mxt-field' . $cls( 'phone' ) . '"><label for="mxt-contact-phone">' . esc_html__( 'Số điện thoại (không bắt buộc)', 'mxt' ) . '</label>';
	$html .= '<input class="mxt-input" id="mxt-contact-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="0912 345 678" value="' . esc_attr( $val( 'phone' ) ) . '"' . mxt_form_field_attr( $form, 'phone', $state ) . '>';
	$html .= mxt_form_field_error( $form, 'phone', $state ) . '</div>';
	$html .= '<div class="mxt-field' . $cls( 'topic' ) . '"><label for="mxt-contact-topic">' . esc_html__( 'Chủ đề', 'mxt' ) . $req . '</label>';
	$html .= '<select class="mxt-input" id="mxt-contact-topic" name="topic" required' . mxt_form_field_attr( $form, 'topic', $state ) . '><option value="">' . esc_html__( 'Chọn chủ đề', 'mxt' ) . '</option>';
	foreach ( mxt_contact_topics() as $key => $label ) {
		$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $val( 'topic' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$html .= '</select>' . mxt_form_field_error( $form, 'topic', $state ) . '</div>';
	$html .= '</div>';

	$html .= '<div class="mxt-field' . $cls( 'message' ) . '"><label for="mxt-contact-message">' . esc_html__( 'Nội dung', 'mxt' ) . $req . '</label>';
	$html .= '<textarea class="mxt-input mxt-textarea" id="mxt-contact-message" name="message" rows="6" minlength="20" maxlength="2000" required' . mxt_form_field_attr( $form, 'message', $state, 'mxt-contact-message-hint' ) . '>' . esc_textarea( $val( 'message' ) ) . '</textarea>';
	$html .= '<p class="mxt-hint" id="mxt-contact-message-hint">' . esc_html__( 'Từ 20 đến 2000 ký tự. Nếu đã đặt vé, hãy ghi kèm mã đặt chỗ 6 ký tự.', 'mxt' ) . '</p>';
	$html .= mxt_form_field_error( $form, 'message', $state ) . '</div>';

	$html .= '<div class="mxt-field' . $cls( 'consent' ) . '"><div class="mxt-check"><input id="mxt-contact-consent" name="consent" type="checkbox" value="1" required' . checked( $val( 'consent' ), '1', false ) . mxt_form_field_attr( $form, 'consent', $state ) . '>';
	$html .= '<label for="mxt-contact-consent">' . sprintf(
		/* translators: %s: liên kết "Chính sách bảo mật". */
		esc_html__( 'Tôi đồng ý để Mây Xanh Travel lưu thông tin trên nhằm trả lời tin nhắn, theo %s.', 'mxt' ),
		'<a href="' . esc_url( mxt_page_url( 'chinh-sach-bao-mat' ) ) . '">' . esc_html__( 'Chính sách bảo mật', 'mxt' ) . '</a>'
	) . '</label></div>' . mxt_form_field_error( $form, 'consent', $state ) . '</div>';

	$html .= '<button class="mxt-btn mxt-btn-cta mxt-btn-block-m" type="submit">' . mxt_icon( 'mail' ) . '<span>' . esc_html__( 'Gửi tin nhắn', 'mxt' ) . '</span></button>';
	$html .= '<p class="mxt-hint">' . ( mxt_is_static_export()
		? esc_html__( 'Bản demo: trên bản xem này tin nhắn không được gửi hay lưu lại.', 'mxt' )
		: esc_html__( 'Bản demo: tin nhắn được lưu trong trang quản trị và báo về email quản trị của website; không có email nào gửi tới bạn.', 'mxt' ) ) . '</p>';
	$html .= '</fieldset></form></div>';
	return $html;
}
add_shortcode( 'mxt_contact_form', 'mxt_core_contact_shortcode' );
