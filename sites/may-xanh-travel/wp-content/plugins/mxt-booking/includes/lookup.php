<?php
/**
 * Tra cứu đặt chỗ (T17): shortcode `[mxt_lookup_form]`, REST `POST /mxt/v1/lookup`, REST `GET /mxt/v1/form-token`.
 *
 * Quy tắc bảo mật (PLAN mục 3, bài học RV-201/202, QC-LK-005):
 * - Kiểu input kiểm trước (`is_string`); mảng → 400, không TypeError/warning.
 * - REST cần header `X-WP-Nonce` (`wp_rest`); thiếu/sai → 403.
 * - Honeypot điền, thiếu hẳn ô token, token giả, gửi < 3 s (token HMAC lấy từ endpoint không cache) → trả "không tìm
 *   thấy" như một lượt tra cứu thật, chỉ ghi nhật ký chặn (BOT-04/05). Token rỗng (tắt JS) → vẫn nhận, dựa vào
 *   honeypot + rate limit.
 * - Rate limit 5 lần / 10 phút / IP băm, đếm MỌI lần tra cứu đã qua các bước trên (kể cả sai, kể cả sai định dạng),
 *   kiểm TRƯỚC khi tìm mã → không dò được mã.
 * - Sai mã và sai email trả CÙNG mã HTTP, cùng nội dung, cùng số truy vấn (so khớp HMAC email bằng `hash_equals`).
 * - Kết quả chỉ có: mã, trạng thái, hành trình, số khách, tên hành khách đã che ("N** V** A"). Không giá, không
 *   SĐT/email, không liên kết xem đầy đủ.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số lần tra cứu tối đa trong cửa sổ MXT_RATE_WINDOW. */
const MXT_LOOKUP_MAX = 5;

/** Form được phép xin token thời gian. */
const MXT_TOKEN_FORMS = array( 'lookup', 'contact', 'newsletter', 'pax' );

/**
 * Che tên hành khách: "NGUYỄN VĂN AN" → "N** V** A" (chữ đầu mỗi từ; từ cuối chỉ giữ chữ đầu).
 *
 * @param string $name Họ tên.
 * @return string
 */
function mxt_mask_name( $name ) {
	$words = preg_split( '/\s+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $words ) {
		return '';
	}
	$out  = array();
	$last = count( $words ) - 1;
	foreach ( $words as $i => $word ) {
		$first = mb_strtoupper( mb_substr( $word, 0, 1 ) );
		$out[] = $i === $last ? $first : $first . '**';
	}
	return implode( ' ', $out );
}

/**
 * Câu thông báo của tra cứu.
 *
 * @param string $code not_found|rate|nonce|ref|email|error.
 * @return string
 */
function mxt_lookup_message( $code ) {
	$messages = array(
		'not_found' => __( 'Không tìm thấy đặt chỗ phù hợp. Vui lòng kiểm tra lại mã đặt chỗ và email.', 'mxt' ),
		'rate'      => __( 'Bạn đã tra cứu quá nhiều lần. Vui lòng thử lại sau 10 phút.', 'mxt' ),
		'nonce'     => __( 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang rồi tra cứu lại.', 'mxt' ),
		'ref'       => __( 'Mã đặt chỗ gồm 6 ký tự chữ và số, ví dụ K7M3PX.', 'mxt' ),
		'email'     => __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' ),
		'type'      => __( 'Dữ liệu gửi lên không hợp lệ.', 'mxt' ),
	);
	return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Đã có lỗi xảy ra, vui lòng thử lại.', 'mxt' );
}

/**
 * Dữ liệu công khai (đã che) của một đặt chỗ cho trang tra cứu.
 *
 * @param array $booking Bản ghi đặt chỗ (đã xác thực mã + email).
 * @return array
 */
function mxt_lookup_public_data( array $booking ) {
	$cabins = mxt_cabins();
	$types  = mxt_pax_type_meta();
	$legs   = array();
	foreach ( mxt_booking_legs( $booking ) as $leg ) {
		$day     = $leg['day'];
		$airline = mxt_airline_by_id( $day['airline_id'] );
		$legs[]  = array(
			'type'  => 'out' === $leg['type'] ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ),
			'route' => $day['dep_time'] . ' ' . $day['origin'] . ' → ' . $day['arr_time'] . ' ' . $day['destination'],
			'meta'  => mxt_format_date_long( $day['flight_date'] ) . ' · ' . ( $airline ? $airline['name'] . ' ' : '' ) . $day['flight_no'] . ' · ' . ( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : '' ),
		);
	}
	$pax = array();
	foreach ( mxt_booking_passengers( $booking ) as $p ) {
		$pax[] = array(
			'name' => mxt_mask_name( $p['name'] ),
			'type' => isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ][0] : '',
		);
	}
	$status = (string) $booking['status'];
	if ( 'confirmed' === $status ) {
		$note = __( 'Vé điện tử đã được gửi tới email đặt vé. Mang theo giấy tờ tùy thân khi ra sân bay.', 'mxt' );
	} elseif ( 'pending' === $status ) {
		/* translators: %s: hạn giữ chỗ (giờ, ngày). */
		$note = sprintf( __( 'Đang giữ chỗ đến %s. Vé được gửi qua email ngay khi thanh toán được xác nhận.', 'mxt' ), mxt_format_utc_local( (string) $booking['hold_expires_at'] ) );
	} else {
		$note = mxt_booking_cancel_reason( (string) $booking['note'] );
	}
	return array(
		'ref'          => (string) $booking['ref'],
		'status'       => $status,
		'status_label' => mxt_booking_status_label( $status ),
		'route'        => mxt_booking_route_label( mxt_booking_legs( $booking ) ),
		'pax_label'    => mxt_booking_pax_label( $booking ),
		'legs'         => $legs,
		'passengers'   => $pax,
		'note'         => $note,
	);
}

/**
 * Băm email để so khớp thời gian hằng (độ dài cố định, không phân biệt hoa thường).
 *
 * @param string $email Email.
 * @return string
 */
function mxt_lookup_email_hash( $email ) {
	return hash_hmac( 'sha256', 'lookup|' . strtolower( trim( (string) $email ) ), wp_salt( 'auth' ) );
}

/**
 * Lõi tra cứu dùng chung cho REST và bản không JS. Đầu vào là CHUỖI đã kiểm kiểu; nonce đã kiểm ở tầng gọi.
 *
 * @param string      $ref_raw   Mã người dùng nhập.
 * @param string      $email_raw Email người dùng nhập.
 * @param string      $honeypot  Ô bẫy (phải rỗng).
 * @param string|null $token     Token thời gian (rỗng nếu không có JS; null nếu yêu cầu thiếu hẳn ô `mxt_tt`).
 * @return array{http: int, code: string, message: string, fields?: array, booking?: array}
 */
function mxt_lookup_run( $ref_raw, $email_raw, $honeypot, $token ) {
	// Câu trả lời chung cho bot (BOT-04/05): giống hệt "không tìm thấy" của một lượt tra cứu thật, không lộ lý do.
	$silent = static function ( $reason ) {
		mxt_form_log_block( 'lookup', $reason );
		return array(
			'http'    => 404,
			'code'    => 'mxt_lookup_not_found',
			'message' => mxt_lookup_message( 'not_found' ),
		);
	};
	// 1) Honeypot.
	if ( '' !== trim( (string) $honeypot ) ) {
		return $silent( 'honeypot' );
	}
	// 2) Bẫy thời gian: ô token luôn có trong form (JS và không JS) → thiếu hẳn = yêu cầu tự dựng. Token rỗng (tắt JS)
	// vẫn được nhận, chỉ dựa vào honeypot + rate limit (tra cứu chỉ đọc, không tạo dữ liệu).
	if ( null === $token ) {
		return $silent( 'stamp-missing' );
	}
	if ( '' !== (string) $token ) {
		$tt = mxt_time_token_check( 'lookup', (string) $token );
		if ( 'expired' === $tt ) {
			mxt_form_log_block( 'lookup', 'expired' );
			return array(
				'http'    => 403,
				'code'    => 'mxt_invalid_token',
				'message' => mxt_lookup_message( 'nonce' ),
			);
		}
		if ( '' !== $tt ) {
			return $silent( 'fast' === $tt ? 'too-fast' : 'stamp' );
		}
	}
	// 3) Rate limit TRƯỚC mọi kiểm định dạng / tìm mã; đếm cả lần sai.
	if ( mxt_rate_count( 'lookup' ) >= MXT_LOOKUP_MAX ) {
		mxt_form_log_block( 'lookup', 'rate' );
		return array(
			'http'    => 429,
			'code'    => 'mxt_rate_limited',
			'message' => mxt_lookup_message( 'rate' ),
		);
	}
	mxt_rate_hit( 'lookup' );

	// 4) Định dạng (bảng chữ của mã và định dạng email là công khai – báo lỗi cạnh trường không lộ gì).
	$ref    = Mxt_Booking_Ref::normalize( mb_substr( (string) $ref_raw, 0, 12 ) );
	$email  = sanitize_email( mb_substr( (string) $email_raw, 0, 100 ) );
	$fields = array();
	if ( '' === $ref ) {
		$fields['ref'] = mxt_lookup_message( 'ref' );
	}
	if ( '' === $email || ! is_email( $email ) ) {
		$fields['email'] = mxt_lookup_message( 'email' );
	}
	if ( $fields ) {
		return array(
			'http'    => 400,
			'code'    => 'mxt_invalid_lookup',
			'message' => __( 'Vui lòng kiểm tra lại thông tin tra cứu.', 'mxt' ),
			'fields'  => $fields,
		);
	}

	// 5) Tìm theo mã rồi so email: mọi nhánh sai đều 1 truy vấn + 1 hash_equals, cùng câu trả lời.
	$booking  = mxt_repository()->find_booking_by_ref( $ref );
	$expected = $booking ? mxt_lookup_email_hash( (string) $booking['contact_email'] ) : mxt_lookup_email_hash( 'khong-co@invalid.invalid' );
	$match    = hash_equals( $expected, mxt_lookup_email_hash( $email ) );
	if ( ! $booking || ! $match ) {
		return array(
			'http'    => 404,
			'code'    => 'mxt_lookup_not_found',
			'message' => mxt_lookup_message( 'not_found' ),
		);
	}
	return array(
		'http'    => 200,
		'code'    => 'ok',
		'message' => '',
		'booking' => mxt_lookup_public_data( $booking ),
	);
}

/**
 * Validate_callback REST: chuỗi (hoặc thiếu). Mảng/đối tượng → 400 tiếng Việt.
 *
 * @param mixed $value Giá trị.
 * @return true|WP_Error
 */
function mxt_rest_validate_string( $value ) {
	if ( is_string( $value ) || is_int( $value ) ) {
		return true;
	}
	return mxt_rest_param_error( mxt_lookup_message( 'type' ) );
}

/**
 * Sanitize_callback REST: chuỗi đã kiểm, cắt 200 ký tự.
 *
 * @param mixed $value Giá trị đã kiểm.
 * @return string
 */
function mxt_rest_sanitize_string( $value ) {
	$str = mxt_rest_scalar( $value );
	return null === $str ? '' : mb_substr( sanitize_text_field( $str ), 0, 200 );
}

/**
 * Quyền `POST /lookup`: phải có nonce `wp_rest` hợp lệ trong header `X-WP-Nonce`.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function mxt_rest_lookup_permission( WP_REST_Request $request ) {
	$nonce = $request->get_header( 'X-WP-Nonce' );
	if ( ! is_string( $nonce ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		return new WP_Error( 'mxt_invalid_nonce', mxt_lookup_message( 'nonce' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * `POST /mxt/v1/lookup`.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mxt_rest_lookup( WP_REST_Request $request ) {
	// Ô `mxt_tt` có thật sự được gửi không (tham số mặc định '' của route không tính) – thiếu hẳn = bot (BOT-04).
	$sent = (array) $request->get_json_params() + (array) $request->get_body_params() + (array) $request->get_query_params();
	$res  = mxt_lookup_run(
		(string) $request->get_param( 'ref' ),
		(string) $request->get_param( 'email' ),
		(string) $request->get_param( 'website' ),
		array_key_exists( 'mxt_tt', $sent ) ? (string) $request->get_param( 'mxt_tt' ) : null
	);
	// QC r1 BUG-014: "không tìm thấy" là kết quả tra cứu hợp lệ, không phải lỗi giao thức → 200 + found:false
	// (mã 4xx khiến trình duyệt ghi "Failed to load resource" vào console). Cùng một câu trả lời cho mã sai,
	// email sai và honeypot – không lộ mã nào tồn tại. Lỗi định dạng/nonce/rate limit vẫn giữ 400/403/429.
	if ( 'mxt_lookup_not_found' === $res['code'] ) {
		return new WP_REST_Response(
			array(
				'found'   => false,
				'code'    => $res['code'],
				'message' => $res['message'],
			),
			200
		);
	}
	if ( 200 !== $res['http'] ) {
		$data = array( 'status' => $res['http'] );
		if ( ! empty( $res['fields'] ) ) {
			$data['params'] = $res['fields'];
		}
		return new WP_Error( $res['code'], $res['message'], $data );
	}
	return new WP_REST_Response(
		array(
			'found'   => true,
			'booking' => $res['booking'],
		),
		200
	);
}

/**
 * `GET /mxt/v1/form-token?form=<tên>`: token thời gian có chữ ký HMAC (không cache) cho bẫy thời gian của form
 * nằm trên trang có thể được cache (QC-LK-005). Không chứa dữ liệu người dùng, không ghi gì.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mxt_rest_form_token( WP_REST_Request $request ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng dùng chung của plugin cache.
	}
	$response = new WP_REST_Response( array( 'token' => mxt_time_token( (string) $request->get_param( 'form' ) ) ), 200 );
	$response->header( 'Cache-Control', 'no-store, max-age=0' );
	return $response;
}

/**
 * Đăng ký route tra cứu + token.
 *
 * @return void
 */
function mxt_rest_register_lookup_routes() {
	$string_arg = array(
		'type'              => 'string',
		'validate_callback' => 'mxt_rest_validate_string',
		'sanitize_callback' => 'mxt_rest_sanitize_string',
		'default'           => '',
	);
	register_rest_route(
		'mxt/v1',
		'/lookup',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'mxt_rest_lookup',
			'permission_callback' => 'mxt_rest_lookup_permission',
			'args'                => array(
				'ref'     => $string_arg,
				'email'   => $string_arg,
				'website' => $string_arg,
				'mxt_tt'  => $string_arg,
			),
		)
	);
	register_rest_route(
		'mxt/v1',
		'/form-token',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'mxt_rest_form_token',
			// Công khai có chủ đích: chỉ trả token thời gian ký HMAC, không dữ liệu, không ghi gì.
			'permission_callback' => '__return_true',
			'args'                => array(
				'form' => array(
					'required'          => true,
					'validate_callback' => mxt_rest_enum_validator( MXT_TOKEN_FORMS, __( 'Tên form', 'mxt' ) ),
					'sanitize_callback' => 'mxt_rest_sanitize_key',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'mxt_rest_register_lookup_routes' );

/**
 * Trang đang xem có form tra cứu?
 *
 * @return bool
 */
function mxt_is_lookup_page() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_post();
	return $post instanceof WP_Post && has_shortcode( (string) $post->post_content, 'mxt_lookup_form' );
}

/**
 * Trang tra cứu: không cache, noindex; nạp CSS/JS trong <head>.
 *
 * @return void
 */
function mxt_core_lookup_headers() {
	if ( ! mxt_is_lookup_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng dùng chung của plugin cache.
	}
	nocache_headers();
	header( 'Referrer-Policy: same-origin' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
}
add_action( 'template_redirect', 'mxt_core_lookup_headers', 9 );

/**
 * HTML kết quả (bản không JS; bản JS dựng cùng cấu trúc bằng DOM).
 *
 * @param array $b Dữ liệu từ mxt_lookup_public_data().
 * @return string
 */
function mxt_render_lookup_result( array $b ) {
	$badge = array(
		'confirmed' => array( 'mxt-badge-ok', 'check' ),
		'pending'   => array( 'mxt-badge-warn', 'clock' ),
		'cancelled' => array( 'mxt-badge-err', 'close' ),
	);
	$cls   = isset( $badge[ $b['status'] ] ) ? $badge[ $b['status'] ] : array( '', 'info' );
	$html  = '<section class="mxt-card mxt-lookup-result" aria-labelledby="mxt-lr-h" tabindex="-1" data-mxt-lookup-result>';
	$html .= '<div class="mxt-pcard-h"><h2 id="mxt-lr-h">' . esc_html__( 'Đặt chỗ', 'mxt' ) . ' <span class="mxt-mono">' . esc_html( $b['ref'] ) . '</span></h2>';
	$html .= '<span class="mxt-badge ' . esc_attr( $cls[0] ) . '" data-mxt-status="' . esc_attr( $b['status'] ) . '">' . mxt_icon( $cls[1] ) . esc_html( $b['status_label'] ) . '</span></div>';
	$html .= '<p class="mxt-muted">' . esc_html( $b['route'] . ' · ' . $b['pax_label'] ) . '</p><ol class="mxt-timeline">';
	foreach ( $b['legs'] as $leg ) {
		$html .= '<li><strong>' . esc_html( $leg['route'] ) . '</strong><span>' . esc_html( $leg['type'] . ' · ' . $leg['meta'] ) . '</span></li>';
	}
	$html .= '</ol><h3>' . esc_html__( 'Hành khách', 'mxt' ) . '</h3><ul class="mxt-lookup-pax">';
	foreach ( $b['passengers'] as $p ) {
		$html .= '<li><span class="mxt-mono">' . esc_html( $p['name'] ) . '</span> <small>' . esc_html( $p['type'] ) . '</small></li>';
	}
	$html .= '</ul><p class="mxt-hint">' . esc_html( $b['note'] ) . '</p></section>';
	return $html;
}

/**
 * Shortcode `[mxt_lookup_form]`.
 *
 * JS (lookup.js) gửi REST; không có JS thì form gửi POST về chính trang (nonce `mxt_lookup`), kết quả hiển thị ngay
 * (tra cứu chỉ đọc, không tạo dữ liệu nên không cần PRG).
 *
 * @return string
 */
function mxt_core_lookup_shortcode() {
	wp_enqueue_style( 'mxt-forms' );
	if ( ! mxt_is_static_export() ) {
		wp_enqueue_script( 'mxt-lookup' );
	}

	$result = null;
	$ref    = '';
	$email  = '';
	$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce kiểm ngay bên dưới.
	if ( 'POST' === $method && isset( $_POST['mxt_lookup_nojs'] ) ) {
		$ref   = mxt_input_string( $_POST, 'ref', 12 );   // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = mxt_input_string( $_POST, 'email', 100 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce = mxt_input_string( $_POST, '_mxt_nonce', 40 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$typed = isset( $_POST['ref'], $_POST['email'] ) && is_string( $_POST['ref'] ) && is_string( $_POST['email'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $typed ) {
			$result = array(
				'http'    => 400,
				'message' => mxt_lookup_message( 'type' ),
			);
		} elseif ( ! wp_verify_nonce( $nonce, 'mxt_lookup' ) ) {
			$result = array(
				'http'    => 403,
				'message' => mxt_lookup_message( 'nonce' ),
			);
		} else {
			$result = mxt_lookup_run( $ref, $email, mxt_input_string( $_POST, 'website', 100 ), isset( $_POST['mxt_tt'] ) ? mxt_input_string( $_POST, 'mxt_tt', 40 ) : null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	$fields = ( $result && ! empty( $result['fields'] ) ) ? $result['fields'] : array();
	$html   = '<div class="mxt-ui mxt-wrap mxt-lookup">';
	$html  .= '<header class="mxt-page-head"><h1>' . esc_html__( 'Tra cứu đặt chỗ', 'mxt' ) . '</h1><p>' . esc_html__( 'Nhập mã đặt chỗ 6 ký tự và email đã dùng khi đặt vé.', 'mxt' ) . '</p></header>';
	$html  .= '<div class="mxt-narrow">';
	// Bản tĩnh không có REST: không in URL endpoint (tránh lỗi 404 trên console), không nạp lookup.js; form demo của
	// bản tĩnh kiểm mã + email rồi báo bản xem không có dữ liệu đặt chỗ (includes/static-demo.php), không gửi request.
	$static = mxt_is_static_export();
	if ( $static ) {
		mxt_static_demo_mark( 'lookup' );
		$html .= '<form class="mxt-panel mxt-lookup-form" method="post" action="' . esc_url( get_permalink() ) . '" novalidate><fieldset class="mxt-fieldset">';
	} else {
		$html .= '<form class="mxt-panel mxt-lookup-form" method="post" action="' . esc_url( get_permalink() ) . '" novalidate data-mxt-lookup data-endpoint="' . esc_url( rest_url( 'mxt/v1/lookup' ) ) . '" data-token-url="' . esc_url( mxt_form_token_url( 'lookup' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"><fieldset class="mxt-fieldset">';
	}
	$html .= '<input type="hidden" name="mxt_lookup_nojs" value="1"><input type="hidden" name="_mxt_nonce" value="' . esc_attr( wp_create_nonce( 'mxt_lookup' ) ) . '"><input type="hidden" name="mxt_tt" value="">';

	$err_ref = isset( $fields['ref'] ) ? $fields['ref'] : '';
	$html   .= '<div class="mxt-field' . ( '' !== $err_ref ? ' has-error' : '' ) . '" data-field="ref"><label for="mxt-l-ref">' . esc_html__( 'Mã đặt chỗ', 'mxt' ) . ' <span class="mxt-req" aria-hidden="true">*</span></label>';
	$html   .= '<input class="mxt-input mxt-mono mxt-upper" id="mxt-l-ref" name="ref" type="text" maxlength="6" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="' . esc_attr__( 'Ví dụ: K7M3PX', 'mxt' ) . '" value="' . esc_attr( $ref ) . '" aria-describedby="mxt-l-ref-err"' . ( '' !== $err_ref ? ' aria-invalid="true"' : '' ) . '>';
	$html   .= '<p class="mxt-error-msg" id="mxt-l-ref-err"' . ( '' === $err_ref ? ' hidden' : '' ) . '>' . mxt_icon( 'alert' ) . '<span>' . esc_html( $err_ref ) . '</span></p></div>';

	$err_mail = isset( $fields['email'] ) ? $fields['email'] : '';
	$html    .= '<div class="mxt-field' . ( '' !== $err_mail ? ' has-error' : '' ) . '" data-field="email"><label for="mxt-l-mail">' . esc_html__( 'Email đặt vé', 'mxt' ) . ' <span class="mxt-req" aria-hidden="true">*</span></label>';
	$html    .= '<input class="mxt-input" id="mxt-l-mail" name="email" type="email" maxlength="100" required autocomplete="email" inputmode="email" spellcheck="false" placeholder="ten@example.com" value="' . esc_attr( $email ) . '" aria-describedby="mxt-l-mail-err"' . ( '' !== $err_mail ? ' aria-invalid="true"' : '' ) . '>';
	$html    .= '<p class="mxt-error-msg" id="mxt-l-mail-err"' . ( '' === $err_mail ? ' hidden' : '' ) . '>' . mxt_icon( 'alert' ) . '<span>' . esc_html( $err_mail ) . '</span></p></div>';

	$html .= '<div class="mxt-hp" aria-hidden="true"><label for="mxt-l-web">' . esc_html__( 'Để trống ô này', 'mxt' ) . '</label><input id="mxt-l-web" name="website" type="text" tabindex="-1" autocomplete="off" value=""></div>';
	$html .= '<button class="mxt-btn mxt-btn-cta mxt-btn-block" type="submit">' . mxt_icon( 'search' ) . '<span>' . esc_html__( 'Tra cứu', 'mxt' ) . '</span></button>';
	$html .= '<p class="mxt-hint">' . esc_html__( 'Mã đặt chỗ nằm trong email xác nhận và trên vé PDF. Vì lý do bảo mật, kết quả chỉ hiện tên hành khách đã che bớt.', 'mxt' ) . '</p>';
	$html .= '</fieldset></form>';

	$html .= '<div class="mxt-lookup-out" data-mxt-lookup-out aria-live="polite">';
	if ( $result && 200 !== $result['http'] && ! $fields ) {
		$html .= '<div class="mxt-alert mxt-alert-err" role="alert">' . mxt_icon( 'alert' ) . '<p>' . esc_html( $result['message'] ) . '</p></div>';
	} elseif ( $result && 200 === $result['http'] ) {
		$html .= mxt_render_lookup_result( $result['booking'] );
	}
	$html .= '</div>';
	$html .= '<p class="mxt-lookup-help">' . esc_html__( 'Không còn email xác nhận?', 'mxt' ) . ' <a href="' . esc_url( mxt_page_url( 'lien-he' ) ) . '">' . esc_html__( 'Liên hệ Mây Xanh', 'mxt' ) . '</a></p>';
	$html .= '</div></div>';
	return $html;
}
add_shortcode( 'mxt_lookup_form', 'mxt_core_lookup_shortcode' );
