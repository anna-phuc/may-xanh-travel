<?php
/**
 * Form liên hệ + bản tin (T23) – phần dùng chung: trường ẩn, kiểm bảo vệ, PRG, trạng thái, email quản trị.
 *
 * Thứ tự bắt buộc trong mọi handler (bài học RV-201/202, QC-LK-005):
 *   kiểm kiểu input → nonce → honeypot → token thời gian → rate limit → validate → mới ghi transient/bản ghi.
 *
 * Token thời gian (QC-LK-005): HTML chỉ in ô `mxt_tt` RỖNG (trang có thể nằm trong cache của WP Super Cache, giá trị in
 * sẵn sẽ bị "đóng băng"). assets/js/form-stamp.js lấy token ký HMAC từ `GET /wp-json/mxt/v1/form-token` (không cache,
 * `Cache-Control: no-store`, `DONOTCACHEPAGE`) rồi điền vào. Server kiểm chữ ký, tuổi ≥ 3 s và ≤ 2 giờ.
 * Token rỗng (tắt JS): vẫn nhận nếu honeypot rỗng, không có link nào và chưa vượt rate limit, bản ghi gắn cờ `no_js`.
 * Thiếu hẳn ô token, token giả, gửi < 3 s, honeypot, link/ký tự lạ → chặn im lặng (trả như gửi thành công), chỉ ghi
 * vào nhật ký chặn (includes/form-bot-guard.php, audit chống bot 2026-12-07).
 * Bản tĩnh (`wpp_is_static_export()`): không in URL endpoint, không nạp form-stamp.js; form là form DEMO – kiểm dữ liệu
 * và hiện thông báo thành công như bản thật nhưng không gửi, không lưu gì (includes/static-demo.php).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số lượt gửi được NHẬN tối đa mỗi form, mỗi IP băm, trong MXT_RATE_WINDOW. */
const MXT_FORM_MAX_SUBMITS = 5;

/** Số lượt lỗi nhập liệu tối đa mỗi form, mỗi IP băm, trong MXT_RATE_WINDOW (BOT-06: cao hơn để không khóa người gõ sai). */
const MXT_FORM_MAX_FAILS = 20;

/** Form công khai có token thời gian. */
const MXT_PUBLIC_FORMS = array( 'contact', 'newsletter' );

/**
 * Trang đang được xuất tĩnh (header X-Static-Export: 1, chỉ ở môi trường local; hàm của mu-plugin dùng chung).
 *
 * @return bool
 */
function mxt_is_static_export() {
	return function_exists( 'wpp_is_static_export' ) && wpp_is_static_export();
}

/**
 * URL endpoint token thời gian của một form; rỗng khi xuất tĩnh (bản tĩnh không có REST).
 *
 * @param string $form Tên form trong MXT_TOKEN_FORMS.
 * @return string
 */
function mxt_form_token_url( $form ) {
	if ( mxt_is_static_export() ) {
		return '';
	}
	return add_query_arg( 'form', rawurlencode( $form ), rest_url( 'mxt/v1/form-token' ) );
}

/**
 * URL trang hiện tại (không tham số) để quay lại sau khi gửi.
 *
 * @return string
 */
function mxt_form_current_url() {
	if ( is_front_page() ) {
		return home_url( '/' );
	}
	if ( is_singular() ) {
		return (string) get_permalink();
	}
	global $wp;
	return home_url( user_trailingslashit( isset( $wp->request ) ? (string) $wp->request : '' ) );
}

/**
 * Trường ẩn của form: action, nonce riêng từng form, URL quay lại, token thời gian (rỗng), honeypot.
 *
 * @param string $form contact|newsletter.
 * @return string HTML.
 */
function mxt_form_hidden_fields( $form ) {
	$html  = '<input type="hidden" name="action" value="' . esc_attr( 'mxt_' . $form ) . '">';
	$html .= wp_nonce_field( 'mxt_form_' . $form, '_mxt_nonce', false, false );
	$html .= '<input type="hidden" name="_mxt_return" value="' . esc_url( mxt_form_current_url() ) . '">';
	// Cố ý để trống: form-stamp.js điền token lấy từ endpoint không cache (QC-LK-005).
	$html .= '<input type="hidden" name="mxt_tt" value="" data-mxt-tt>';
	$html .= '<div class="mxt-hp" aria-hidden="true"><label for="mxt-' . esc_attr( $form ) . '-website">' . esc_html__( 'Để trống ô này', 'mxt' ) . '</label><input type="text" id="mxt-' . esc_attr( $form ) . '-website" name="mxt_website" value="" tabindex="-1" autocomplete="off"></div>';
	if ( mxt_is_static_export() ) {
		mxt_static_demo_mark( $form ); // Template form demo in ở footer (includes/static-demo.php).
	}
	return $html;
}

/**
 * Thuộc tính mở thẻ `<form>` dùng chung (action admin-post, novalidate, URL token cho JS).
 *
 * @param string $form  Tên form.
 * @param string $css_class Class.
 * @return string
 */
function mxt_form_open( $form, $css_class ) {
	$token = mxt_form_token_url( $form );
	return '<form class="' . esc_attr( $css_class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" novalidate data-mxt-form="' . esc_attr( $form ) . '"' . ( '' !== $token ? ' data-mxt-token-url="' . esc_url( $token ) . '"' : '' ) . '>';
}

/**
 * Nạp CSS + JS token cho form công khai (JS không nạp khi xuất tĩnh).
 *
 * @return void
 */
function mxt_form_enqueue() {
	wp_enqueue_style( 'mxt-forms' );
	if ( ! mxt_is_static_export() ) {
		wp_enqueue_script( 'mxt-form-stamp' );
	}
}

/**
 * Đọc chuỗi nhiều dòng từ input (kiểm kiểu trước – RV-201).
 *
 * @param array  $source Mảng input.
 * @param string $key    Khóa.
 * @param int    $max    Độ dài tối đa (ký tự).
 * @return string
 */
function mxt_input_textarea( array $source, $key, $max = 2000 ) {
	if ( ! isset( $source[ $key ] ) || ! is_string( $source[ $key ] ) ) {
		return '';
	}
	$value = sanitize_textarea_field( wp_unslash( $source[ $key ] ) );
	return mb_substr( $value, 0, max( 1, (int) $max ) );
}

/**
 * URL quay lại hợp lệ từ POST (chỉ cùng site; bỏ tham số trạng thái cũ).
 *
 * @return string
 */
function mxt_form_return_url() {
	$raw = isset( $_POST['_mxt_return'] ) && is_string( $_POST['_mxt_return'] ) ? esc_url_raw( wp_unslash( $_POST['_mxt_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- chỉ đọc URL quay lại; nonce kiểm trong mxt_form_guard().
	$url = wp_validate_redirect( $raw, home_url( '/' ) );
	return remove_query_arg( array( 'mxt_form', 'mxt_status', 'mxt_token', 'mxt_ref', 'mxt_sig' ), $url );
}

/**
 * PRG: chuyển về trang gửi kèm trạng thái rồi dừng.
 *
 * @param string $form   Tên form.
 * @param string $status Mã trạng thái.
 * @param array  $extra  Tham số thêm.
 * @return void
 */
function mxt_form_redirect( $form, $status, array $extra = array() ) {
	$url = add_query_arg(
		array_merge(
			array(
				'mxt_form'   => $form,
				'mxt_status' => $status,
			),
			$extra
		),
		mxt_form_return_url()
	);
	wp_safe_redirect( $url . '#mxt-' . $form, 303 );
	exit;
}

/**
 * Kiểm bảo vệ chung theo thứ tự nonce → honeypot → token thời gian. Không ghi gì ngoài nhật ký chặn (RV-202).
 * Thất bại thì chuyển hướng và dừng; qua thì trả cờ `no_js` (token rỗng).
 *
 * - nonce sai/hết hạn, token quá 2 giờ → "phiên đã hết hạn" (người thật để tab mở lâu);
 * - điền honeypot → chặn im lặng (như gửi thành công);
 * - THIẾU HẲN ô `mxt_tt` (BOT-04) → chặn im lặng: form luôn in ô này (rỗng), trình duyệt tắt JS vẫn gửi nó (rỗng),
 *   nên chỉ yêu cầu tự dựng mới thiếu;
 * - token giả/sai định dạng → chặn im lặng;
 * - gửi < 3 giây sau khi cấp token → chặn im lặng (BOT-05: không báo "gửi hơi nhanh", không lộ ngưỡng);
 * - token RỖNG (tắt JS hoặc lấy token lỗi) → vẫn nhận như bản tham chiếu AKD, gắn cờ `no_js`; honeypot, kiểm nội dung
 *   chặt hơn (không được có link nào) và rate limit vẫn áp dụng.
 *
 * @param string $form Tên form.
 * @return bool true nếu gửi với token rỗng (JS tắt/bị chặn).
 */
function mxt_form_guard( $form ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- đây chính là bước kiểm nonce.
	if ( ! wp_verify_nonce( mxt_input_string( $_POST, '_mxt_nonce', 64 ), 'mxt_form_' . $form ) ) {
		mxt_form_log_block( $form, 'nonce' );
		mxt_form_redirect( $form, 'expired' );
	}
	// Honeypot: bot điền ô ẩn (mảng cũng coi là bot) → giả vờ thành công, không ghi gì.
	if ( isset( $_POST['mxt_website'] ) && ( ! is_string( $_POST['mxt_website'] ) || '' !== trim( wp_unslash( $_POST['mxt_website'] ) ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- chỉ kiểm rỗng.
		mxt_form_block( $form, 'honeypot' );
	}
	if ( ! isset( $_POST['mxt_tt'] ) ) {
		mxt_form_block( $form, 'stamp-missing' );
	}
	if ( ! is_string( $_POST['mxt_tt'] ) ) {
		mxt_form_block( $form, 'stamp' );
	}
	if ( '' === $_POST['mxt_tt'] ) {
		return true;
	}
	$check = mxt_time_token_check( $form, mxt_input_string( $_POST, 'mxt_tt', 40 ) );
	// phpcs:enable
	if ( 'expired' === $check ) {
		mxt_form_log_block( $form, 'expired' );
		mxt_form_redirect( $form, 'expired' );
	}
	if ( 'fast' === $check ) {
		mxt_form_block( $form, 'too-fast' );
	}
	if ( '' !== $check ) {
		mxt_form_block( $form, 'stamp' );
	}
	return false;
}

/**
 * Rate limit (BOT-06): hai bộ đếm riêng theo IP băm, mỗi form, cửa sổ MXT_RATE_WINDOW.
 * - lượt gửi được nhận (tạo bản ghi, hoặc email bản tin đã có): tối đa MXT_FORM_MAX_SUBMITS – đếm bằng
 *   mxt_form_rate_count_sent() SAU khi nhận;
 * - lượt lỗi nhập liệu: tối đa MXT_FORM_MAX_FAILS (cao hơn, để người thật gõ sai vài lần không bị khóa 10 phút) –
 *   đếm trong mxt_form_fail(); vẫn chặn được bot thử dồn dập và giới hạn số giá trị tạm phải lưu.
 * Gọi SAU mxt_form_guard(), TRƯỚC validate và mọi nhánh "đã có/trùng" để không dò được dữ liệu.
 *
 * @param string $form Tên form.
 * @return void
 */
function mxt_form_rate_gate( $form ) {
	if ( mxt_rate_count( 'form_' . $form ) >= MXT_FORM_MAX_SUBMITS || mxt_rate_count( 'form_' . $form . '_fail' ) >= MXT_FORM_MAX_FAILS ) {
		mxt_form_log_block( $form, 'rate' );
		mxt_form_redirect( $form, 'rate' );
	}
}

/**
 * Đếm một lượt gửi được nhận vào rate limit (xem mxt_form_rate_gate()).
 *
 * @param string $form Tên form.
 * @return void
 */
function mxt_form_rate_count_sent( $form ) {
	mxt_rate_hit( 'form_' . $form );
}

/**
 * Lỗi validate: đếm vào bộ đếm lỗi, lưu tạm giá trị + lỗi (≤ 8 KB, 10 phút, đọc một lần) rồi chuyển hướng.
 *
 * @param string $form   Tên form.
 * @param array  $values Giá trị đã cắt theo maxlength.
 * @param array  $errors Khóa trường => câu lỗi.
 * @return void
 */
function mxt_form_fail( $form, array $values, array $errors ) {
	mxt_rate_hit( 'form_' . $form . '_fail' );
	$token = mxt_flash_store(
		$form,
		array(
			'values' => $values,
			'errors' => $errors,
		)
	);
	mxt_form_redirect( $form, 'error', '' !== $token ? array( 'mxt_token' => $token ) : array() );
}

/**
 * Trạng thái hiển thị của form trong request hiện tại (đọc GET một lần, giữ trong request).
 *
 * @param string $form Tên form.
 * @return array{status: string, values: array, errors: array, ref: string}
 */
function mxt_form_state( $form ) {
	static $cache = array();
	if ( isset( $cache[ $form ] ) ) {
		return $cache[ $form ];
	}
	$state = array(
		'status' => '',
		'values' => array(),
		'errors' => array(),
		'ref'    => '',
	);
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chỉ đọc trạng thái hiển thị sau PRG, không ghi gì.
	if ( mxt_input_string( $_GET, 'mxt_form', 20 ) === $form ) {
		$status = mxt_input_string( $_GET, 'mxt_status', 20 );
		if ( isset( mxt_form_messages( $form )[ $status ] ) ) {
			$state['status'] = $status;
		}
		if ( 'error' === $status ) {
			$flash = mxt_flash_take( $form, isset( $_GET['mxt_token'] ) ? wp_unslash( $_GET['mxt_token'] ) : null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- mxt_flash_take() kiểm kiểu + regex.
			if ( $flash ) {
				$state['values'] = isset( $flash['values'] ) && is_array( $flash['values'] ) ? $flash['values'] : array();
				$state['errors'] = isset( $flash['errors'] ) && is_array( $flash['errors'] ) ? $flash['errors'] : array();
			}
		}
		$ref = mxt_input_string( $_GET, 'mxt_ref', 12 );
		if ( 'sent' === $status && '' !== $ref && mxt_sign_ok( 'inquiry', $ref, mxt_input_string( $_GET, 'mxt_sig', 40 ) ) ) {
			$state['ref'] = $ref;
		}
	}
	// phpcs:enable
	$cache[ $form ] = $state;
	return $state;
}

/**
 * Câu thông báo theo trạng thái. Câu cảm ơn (gửi thành công) lấy từ Mây Xanh → Cài đặt website (BE-MXT-10).
 *
 * @param string $form Tên form.
 * @return array<string, array{0: string, 1: string}> Trạng thái => [loại alert ok|err|warn, câu].
 */
function mxt_form_messages( $form ) {
	$common = array(
		'error'   => array( 'err', __( 'Vui lòng kiểm tra lại các ô được đánh dấu bên dưới.', 'mxt' ) ),
		'expired' => array( 'err', __( 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang rồi gửi lại.', 'mxt' ) ),
		'rate'    => array( 'err', __( 'Bạn đã gửi quá nhiều lần. Vui lòng thử lại sau 10 phút.', 'mxt' ) ),
	);
	if ( 'newsletter' === $form ) {
		return $common + array(
			'sent' => array( 'ok', mxt_site_setting( 'newsletter_sent' ) ),
		);
	}
	return $common + array(
		'sent' => array( 'ok', mxt_site_setting( 'contact_sent' ) ),
	);
}

/**
 * Hộp thông báo trạng thái (thành công `role="status"`, lỗi `role="alert"`).
 *
 * @param string $form  Tên form.
 * @param array  $state Từ mxt_form_state().
 * @return string HTML.
 */
function mxt_form_status_html( $form, array $state ) {
	$messages = mxt_form_messages( $form );
	if ( '' === $state['status'] || ! isset( $messages[ $state['status'] ] ) ) {
		return '';
	}
	list( $kind, $text ) = $messages[ $state['status'] ];
	$role                = 'ok' === $kind ? 'status' : 'alert';
	$icon                = 'ok' === $kind ? 'check' : 'alert';
	$html                = '<div class="mxt-alert mxt-alert-' . esc_attr( $kind ) . ' mxt-form-status" role="' . esc_attr( $role ) . '" tabindex="-1" data-mxt-form-status>' . mxt_icon( $icon ) . '<div><p>' . esc_html( $text ) . '</p>';
	if ( '' !== $state['ref'] ) {
		/* translators: %s: số tham chiếu, ví dụ LH-K7M3PX. */
		$html .= '<p>' . sprintf( esc_html__( 'Số tham chiếu: %s', 'mxt' ), '<strong class="mxt-mono">' . esc_html( $state['ref'] ) . '</strong>' ) . '</p>';
	}
	if ( 'error' === $state['status'] && $state['errors'] ) {
		$html .= '<ul>';
		foreach ( $state['errors'] as $key => $msg ) {
			$key   = sanitize_key( (string) $key );
			$html .= '_' === substr( $key, 0, 1 )
				? '<li>' . esc_html( (string) $msg ) . '</li>'
				: '<li><a href="#mxt-' . esc_attr( $form . '-' . $key ) . '">' . esc_html( (string) $msg ) . '</a></li>';
		}
		$html .= '</ul>';
	}
	return $html . '</div></div>';
}

/**
 * Câu lỗi cạnh trường (luôn in để JS và aria-describedby dùng chung, ẩn khi không lỗi).
 *
 * @param string $form  Tên form.
 * @param string $key   Trường.
 * @param array  $state Trạng thái.
 * @return string HTML.
 */
function mxt_form_field_error( $form, $key, array $state ) {
	$text = isset( $state['errors'][ $key ] ) ? (string) $state['errors'][ $key ] : '';
	return '<p class="mxt-error-msg" id="mxt-' . esc_attr( $form . '-' . $key ) . '-err"' . ( '' === $text ? ' hidden' : '' ) . '>' . mxt_icon( 'alert' ) . '<span>' . esc_html( $text ) . '</span></p>';
}

/**
 * Thuộc tính lỗi của ô nhập.
 *
 * @param string $form  Tên form.
 * @param string $key   Trường.
 * @param array  $state Trạng thái.
 * @param string $more  Id mô tả thêm (aria-describedby).
 * @return string
 */
function mxt_form_field_attr( $form, $key, array $state, $more = '' ) {
	$ids  = trim( 'mxt-' . $form . '-' . $key . '-err ' . $more );
	$attr = ' aria-describedby="' . esc_attr( $ids ) . '"';
	if ( isset( $state['errors'][ $key ] ) ) {
		$attr .= ' aria-invalid="true"';
	}
	return $attr;
}

/**
 * Số tham chiếu ngắn cho bản ghi (vd `LH-K7M3PX`), bộ chữ không gây nhầm lẫn (bỏ I, O, 0, 1).
 *
 * @param string $prefix Tiền tố.
 * @return string
 */
function mxt_form_ref( $prefix ) {
	$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	$out      = '';
	for ( $i = 0; $i < 6; $i++ ) {
		$out .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
	}
	return $prefix . '-' . $out;
}

/**
 * Email báo quản trị (local: mail-catcher ghi ra runtime/mail/, không gửi đi). Không gửi email cho khách.
 *
 * @param string $form     Tên form (cho filter người nhận).
 * @param string $subject  Tiêu đề (không gồm tiền tố site).
 * @param array  $lines    Nhãn => giá trị.
 * @param string $reply_to Email khách cho Reply-To (tùy chọn).
 * @return bool
 */
function mxt_form_send_admin_mail( $form, $subject, array $lines, $reply_to = '' ) {
	/**
	 * Người nhận email báo form mới (mặc định email quản trị WordPress).
	 *
	 * @param string $email Email người nhận.
	 * @param string $form  contact|newsletter.
	 */
	$to = sanitize_email( (string) apply_filters( 'mxt_form_recipient', (string) get_option( 'admin_email' ), $form ) );
	if ( '' === $to || ! is_email( $to ) ) {
		return false;
	}
	$body = '';
	foreach ( $lines as $label => $value ) {
		if ( '' === (string) $value ) {
			continue;
		}
		$body .= false !== strpos( (string) $value, "\n" ) ? $label . ":\n" . $value . "\n\n" : $label . ': ' . $value . "\n";
	}
	$body .= "\n" . __( 'Xem trong trang quản trị: Liên hệ & bản tin.', 'mxt' ) . "\n" . admin_url( 'edit.php?post_type=mxt_inquiry' ) . "\n\n" . __( 'Website demo — vé không có giá trị sử dụng.', 'mxt' ) . "\n";
	// From rõ ràng (mặc định wordpress@<host> không hợp lệ ở localhost nên PHPMailer từ chối).
	$headers = array( 'Content-Type: text/plain; charset=UTF-8', mxt_mail_from_header() );
	$reply   = sanitize_email( $reply_to );
	if ( '' !== $reply && is_email( $reply ) ) {
		$headers[] = 'Reply-To: ' . $reply;
	}
	// sanitize_text_field() đã bỏ xuống dòng → không chèn được header qua tiêu đề.
	return wp_mail( $to, '[Mây Xanh Travel] ' . sanitize_text_field( $subject ), $body, $headers );
}

/**
 * Đăng ký JS token (defer, nhỏ). Nạp thật sự khi trang có form công khai.
 *
 * @return void
 */
function mxt_form_register_assets() {
	$file = MXT_BOOKING_DIR . 'assets/js/form-stamp.js';
	wp_register_script(
		'mxt-form-stamp',
		MXT_BOOKING_URL . 'assets/js/form-stamp.js',
		array(),
		MXT_BOOKING_VERSION . '.' . ( is_readable( $file ) ? (string) filemtime( $file ) : '0' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'mxt_form_register_assets', 5 );

/**
 * Nạp CSS form sớm (trong <head>) khi nội dung trang có form liên hệ/bản tin.
 *
 * @return void
 */
function mxt_form_enqueue_for_content() {
	$post = is_singular() ? get_post() : null;
	if ( $post instanceof WP_Post && ( has_shortcode( (string) $post->post_content, 'mxt_contact_form' ) || has_shortcode( (string) $post->post_content, 'mxt_newsletter_form' ) ) ) {
		mxt_form_enqueue();
	}
	// Form liên hệ (shortcode hoặc block) có ô "Chủ đề" → CSS dropdown in sớm trong <head>.
	if ( $post instanceof WP_Post && ( has_shortcode( (string) $post->post_content, 'mxt_contact_form' ) || has_block( 'mxt/contact', $post ) || has_block( 'mxt/contact-form', $post ) ) ) {
		mxt_form_enqueue();
		mxt_core_form_controls_enqueue();
	}
}
add_action( 'wp_enqueue_scripts', 'mxt_form_enqueue_for_content', 20 );
