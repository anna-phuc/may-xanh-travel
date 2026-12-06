<?php
/**
 * REST API `mxt/v1` (T08).
 *
 * - `GET /mxt/v1/search`: tìm chuyến. Dữ liệu chuyến bay là công khai, chỉ đọc → không cần đăng nhập
 *   hay nonce (permission_callback trả true có chủ đích). Mọi tham số khai báo trong `args` với
 *   validate_callback KIỂM KIỂU TRƯỚC (bài học RV-201: mảng/đối tượng ở chỗ cần chuỗi → 400, không
 *   TypeError/warning) rồi sanitize_callback. Lỗi trả 400 tiếng Việt có `code` rõ ràng.
 *   Phản hồi `Cache-Control: no-store` (ghế thay đổi liên tục).
 * - `POST /mxt/v1/lookup`, `GET /mxt/v1/form-token`: includes/lookup.php (T17 – nonce, rate limit, che dữ liệu).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số ngày tối đa tính từ hôm nay được phép tìm. */
const MXT_SEARCH_MAX_DAYS_AHEAD = 365;

/**
 * Lỗi tham số 400.
 *
 * @param string $message Câu tiếng Việt.
 * @return WP_Error
 */
function mxt_rest_param_error( $message ) {
	return new WP_Error( 'mxt_invalid_param', $message, array( 'status' => 400 ) );
}

/**
 * Giá trị vô hướng dạng chuỗi (chuỗi hoặc số nguyên), null nếu là mảng/đối tượng/kiểu khác.
 *
 * @param mixed $value Giá trị thô từ request.
 * @return string|null
 */
function mxt_rest_scalar( $value ) {
	if ( is_string( $value ) ) {
		return trim( $value );
	}
	if ( is_int( $value ) ) {
		return (string) $value;
	}
	return null;
}

/**
 * Kiểm mã sân bay.
 *
 * @param mixed $value Giá trị.
 * @return true|WP_Error
 */
function mxt_rest_validate_airport( $value ) {
	$str = mxt_rest_scalar( $value );
	if ( null === $str ) {
		return mxt_rest_param_error( __( 'Mã sân bay phải là một chuỗi 3 chữ cái (vd HAN).', 'mxt' ) );
	}
	if ( null === mxt_airport( strtoupper( $str ) ) ) {
		/* translators: %s: danh sách mã sân bay. */
		return mxt_rest_param_error( sprintf( __( 'Mã sân bay không hợp lệ. Chọn một trong: %s.', 'mxt' ), implode( ', ', array_keys( mxt_airports() ) ) ) );
	}
	return true;
}

/**
 * Chuẩn hóa mã sân bay (chữ in hoa).
 *
 * @param mixed $value Giá trị đã kiểm.
 * @return string
 */
function mxt_rest_sanitize_airport( $value ) {
	$str = mxt_rest_scalar( $value );
	return null === $str ? '' : strtoupper( $str );
}

/**
 * Kiểm ngày bay: `Y-m-d` có thật, không trong quá khứ, không quá 365 ngày tới.
 *
 * @param mixed $value Giá trị.
 * @return true|WP_Error
 */
function mxt_rest_validate_date( $value ) {
	$str = mxt_rest_scalar( $value );
	if ( null === $str || ! mxt_is_ymd( $str ) ) {
		return mxt_rest_param_error( __( 'Ngày phải có dạng YYYY-MM-DD và là ngày có thật.', 'mxt' ) );
	}
	if ( $str < mxt_today() ) {
		return mxt_rest_param_error( __( 'Không thể chọn ngày bay trong quá khứ.', 'mxt' ) );
	}
	if ( $str > mxt_add_days( mxt_today(), MXT_SEARCH_MAX_DAYS_AHEAD ) ) {
		return mxt_rest_param_error( __( 'Chỉ tìm được chuyến bay trong vòng 365 ngày tới.', 'mxt' ) );
	}
	return true;
}

/**
 * Chuẩn hóa ngày.
 *
 * @param mixed $value Giá trị đã kiểm.
 * @return string
 */
function mxt_rest_sanitize_date( $value ) {
	$str = mxt_rest_scalar( $value );
	return ( null !== $str && mxt_is_ymd( $str ) ) ? $str : '';
}

/**
 * Tạo validate_callback cho số nguyên trong khoảng [min, max].
 *
 * @param int    $min   Nhỏ nhất.
 * @param int    $max   Lớn nhất.
 * @param string $label Tên trường tiếng Việt.
 * @return Closure
 */
function mxt_rest_int_validator( $min, $max, $label ) {
	return static function ( $value ) use ( $min, $max, $label ) {
		$str = mxt_rest_scalar( $value );
		if ( null === $str || 1 !== preg_match( '/^\d{1,9}$/', $str ) || (int) $str < $min || (int) $str > $max ) {
			/* translators: 1: tên trường, 2: nhỏ nhất, 3: lớn nhất. */
			return mxt_rest_param_error( sprintf( __( '%1$s phải là số nguyên từ %2$s đến %3$s.', 'mxt' ), $label, number_format( $min, 0, ',', '.' ), number_format( $max, 0, ',', '.' ) ) );
		}
		return true;
	};
}

/**
 * Chuẩn hóa số nguyên không âm.
 *
 * @param mixed $value Giá trị đã kiểm.
 * @return int
 */
function mxt_rest_sanitize_int( $value ) {
	$str = mxt_rest_scalar( $value );
	return ( null !== $str && 1 === preg_match( '/^\d{1,9}$/', $str ) ) ? (int) $str : 0;
}

/**
 * Tạo validate_callback cho giá trị thuộc danh sách.
 *
 * @param string[] $allowed Giá trị hợp lệ.
 * @param string   $label   Tên trường.
 * @return Closure
 */
function mxt_rest_enum_validator( array $allowed, $label ) {
	return static function ( $value ) use ( $allowed, $label ) {
		$str = mxt_rest_scalar( $value );
		if ( null === $str || ! in_array( $str, $allowed, true ) ) {
			/* translators: 1: tên trường, 2: danh sách giá trị. */
			return mxt_rest_param_error( sprintf( __( '%1$s không hợp lệ. Giá trị cho phép: %2$s.', 'mxt' ), $label, implode( ', ', $allowed ) ) );
		}
		return true;
	};
}

/**
 * Chuẩn hóa giá trị chuỗi đã kiểm.
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function mxt_rest_sanitize_key( $value ) {
	$str = mxt_rest_scalar( $value );
	return null === $str ? '' : $str;
}

/**
 * Tạo validate_callback cho danh sách phân cách dấu phẩy (vd `SM,LS`), mỗi phần tử thuộc danh sách.
 *
 * @param callable $allowed_fn Hàm trả danh sách giá trị hợp lệ (gọi lúc kiểm, sau init).
 * @param string   $label      Tên trường.
 * @return Closure
 */
function mxt_rest_csv_validator( $allowed_fn, $label ) {
	return static function ( $value ) use ( $allowed_fn, $label ) {
		$allowed = (array) call_user_func( $allowed_fn );
		$str     = mxt_rest_scalar( $value );
		if ( null === $str || strlen( $str ) > 60 ) {
			/* translators: %s: tên trường. */
			return mxt_rest_param_error( sprintf( __( '%s phải là chuỗi, nhiều giá trị cách nhau bằng dấu phẩy.', 'mxt' ), $label ) );
		}
		foreach ( array_filter( array_map( 'trim', explode( ',', $str ) ), 'strlen' ) as $item ) {
			if ( ! in_array( $item, $allowed, true ) ) {
				/* translators: 1: tên trường, 2: danh sách giá trị. */
				return mxt_rest_param_error( sprintf( __( '%1$s không hợp lệ. Giá trị cho phép: %2$s.', 'mxt' ), $label, implode( ', ', $allowed ) ) );
			}
		}
		return true;
	};
}

/**
 * Chuẩn hóa danh sách phân cách dấu phẩy thành mảng duy nhất.
 *
 * @param mixed $value Giá trị đã kiểm.
 * @return string[]
 */
function mxt_rest_sanitize_csv( $value ) {
	$str = mxt_rest_scalar( $value );
	if ( null === $str ) {
		return array();
	}
	return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $str ) ), 'strlen' ) ) );
}

/**
 * Khai báo tham số của `GET /mxt/v1/search`.
 *
 * @return array
 */
function mxt_rest_search_args() {
	return array(
		'from'        => array(
			'description'       => __( 'Mã sân bay đi (IATA, vd HAN).', 'mxt' ),
			'required'          => true,
			'validate_callback' => 'mxt_rest_validate_airport',
			'sanitize_callback' => 'mxt_rest_sanitize_airport',
		),
		'to'          => array(
			'description'       => __( 'Mã sân bay đến.', 'mxt' ),
			'required'          => true,
			'validate_callback' => 'mxt_rest_validate_airport',
			'sanitize_callback' => 'mxt_rest_sanitize_airport',
		),
		'date'        => array(
			'description'       => __( 'Ngày đi YYYY-MM-DD.', 'mxt' ),
			'required'          => true,
			'validate_callback' => 'mxt_rest_validate_date',
			'sanitize_callback' => 'mxt_rest_sanitize_date',
		),
		'return_date' => array(
			'description'       => __( 'Ngày về YYYY-MM-DD (khứ hồi, tùy chọn).', 'mxt' ),
			'validate_callback' => 'mxt_rest_validate_date',
			'sanitize_callback' => 'mxt_rest_sanitize_date',
		),
		'adults'      => array(
			'description'       => __( 'Số người lớn (từ 12 tuổi).', 'mxt' ),
			'default'           => 1,
			'validate_callback' => mxt_rest_int_validator( 1, 9, __( 'Số người lớn', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_int',
		),
		'children'    => array(
			'description'       => __( 'Số trẻ em (2 đến dưới 12 tuổi).', 'mxt' ),
			'default'           => 0,
			'validate_callback' => mxt_rest_int_validator( 0, 8, __( 'Số trẻ em', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_int',
		),
		'infants'     => array(
			'description'       => __( 'Số em bé (dưới 2 tuổi).', 'mxt' ),
			'default'           => 0,
			'validate_callback' => mxt_rest_int_validator( 0, 8, __( 'Số em bé', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_int',
		),
		'cabin'       => array(
			'description'       => __( 'Hạng ghế: eco, prem, biz.', 'mxt' ),
			'default'           => 'eco',
			'validate_callback' => mxt_rest_enum_validator( array_keys( mxt_cabins() ), __( 'Hạng ghế', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_key',
		),
		'airline'     => array(
			'description'       => __( 'Lọc hãng: mã hãng, nhiều mã cách nhau bằng dấu phẩy (vd SM,LS).', 'mxt' ),
			'validate_callback' => mxt_rest_csv_validator(
				static function () {
					return array_keys( mxt_airlines() );
				},
				__( 'Hãng bay', 'mxt' )
			),
			'sanitize_callback' => 'mxt_rest_sanitize_csv',
		),
		'time_slot'   => array(
			'description'       => __( 'Lọc khung giờ: early, morning, afternoon, evening (cách nhau bằng dấu phẩy).', 'mxt' ),
			'validate_callback' => mxt_rest_csv_validator(
				static function () {
					return array_keys( mxt_time_slots() );
				},
				__( 'Khung giờ', 'mxt' )
			),
			'sanitize_callback' => 'mxt_rest_sanitize_csv',
		),
		'max_price'   => array(
			'description'       => __( 'Giá tối đa cho 1 người lớn (đã gồm thuế phí), đồng.', 'mxt' ),
			'validate_callback' => mxt_rest_int_validator( 0, 100000000, __( 'Giá tối đa', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_int',
		),
		'sort'        => array(
			'description'       => __( 'Sắp xếp: price_asc (giá thấp nhất), time_asc (giờ bay sớm nhất).', 'mxt' ),
			'default'           => 'price_asc',
			'validate_callback' => mxt_rest_enum_validator( array( 'price_asc', 'time_asc' ), __( 'Kiểu sắp xếp', 'mxt' ) ),
			'sanitize_callback' => 'mxt_rest_sanitize_key',
		),
	);
}

/**
 * Đăng ký route.
 *
 * @return void
 */
function mxt_rest_register_routes() {
	register_rest_route(
		'mxt/v1',
		'/search',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'mxt_rest_search',
			'permission_callback' => 'mxt_rest_search_permission',
			'args'                => mxt_rest_search_args(),
		)
	);
	$search_args = mxt_rest_search_args();
	register_rest_route(
		'mxt/v1',
		'/fares',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'mxt_rest_fares',
			'permission_callback' => 'mxt_rest_search_permission',
			'args'                => array(
				'from'     => $search_args['from'],
				'to'       => $search_args['to'],
				'date'     => $search_args['date'],
				'min_date' => array(
					'description'       => __( 'Ngày nhỏ nhất được chọn (vd ngày đi khi xem dải ngày chiều về), YYYY-MM-DD.', 'mxt' ),
					'validate_callback' => 'mxt_rest_validate_date',
					'sanitize_callback' => 'mxt_rest_sanitize_date',
				),
				'cabin'    => $search_args['cabin'],
				'adults'   => $search_args['adults'],
				'children' => $search_args['children'],
			),
		)
	);
	// `POST /lookup` và `GET /form-token`: includes/lookup.php (T17).
}
add_action( 'rest_api_init', 'mxt_rest_register_routes' );

/**
 * Quyền gọi `GET /search`: công khai có chủ đích – chỉ đọc dữ liệu chuyến bay giả lập, không có
 * dữ liệu cá nhân, không ghi gì theo yêu cầu của client (chỉ dọn giữ chỗ hết hạn).
 *
 * @return true
 */
function mxt_rest_search_permission() {
	return true;
}

/**
 * Xử lý `GET /mxt/v1/search`.
 *
 * @param WP_REST_Request $request Request (tham số đã qua validate + sanitize).
 * @return WP_REST_Response|WP_Error
 */
function mxt_rest_search( WP_REST_Request $request ) {
	$q = array(
		'from'        => (string) $request->get_param( 'from' ),
		'to'          => (string) $request->get_param( 'to' ),
		'date'        => (string) $request->get_param( 'date' ),
		'return_date' => (string) $request->get_param( 'return_date' ),
		'adults'      => (int) $request->get_param( 'adults' ),
		'children'    => (int) $request->get_param( 'children' ),
		'infants'     => (int) $request->get_param( 'infants' ),
		'cabin'       => (string) $request->get_param( 'cabin' ),
		'airlines'    => (array) $request->get_param( 'airline' ),
		'time_slots'  => (array) $request->get_param( 'time_slot' ),
		'max_price'   => (int) $request->get_param( 'max_price' ),
		'sort'        => (string) $request->get_param( 'sort' ),
	);

	// Kiểm chéo giữa các tham số.
	if ( $q['from'] === $q['to'] ) {
		return mxt_rest_search_error( 'to', __( 'Điểm đến phải khác điểm đi.', 'mxt' ) );
	}
	if ( '' !== $q['return_date'] && $q['return_date'] < $q['date'] ) {
		return mxt_rest_search_error( 'return_date', __( 'Ngày về không được trước ngày đi.', 'mxt' ) );
	}
	$pax_errors = Mxt_Pricing::validate_passengers( $q['adults'], $q['children'], $q['infants'] );
	if ( $pax_errors ) {
		$field = 'infants_exceed_adults' === $pax_errors[0] ? 'infants' : 'adults';
		return mxt_rest_search_error( $field, mxt_error_message( $pax_errors[0] ) );
	}

	$search = new Mxt_Search( mxt_repository(), mxt_seat_service() );
	return new WP_REST_Response( $search->search( $q ), 200 );
}

/**
 * GET /mxt/v1/fares – giá thấp nhất (1 người lớn, đã gồm thuế phí) mỗi ngày trong dải 7 ngày quanh `date`.
 * Dữ liệu công khai, chỉ đọc (như /search).
 *
 * @param WP_REST_Request $request Yêu cầu đã kiểm tham số.
 * @return WP_REST_Response|WP_Error
 */
function mxt_rest_fares( WP_REST_Request $request ) {
	$from = (string) $request->get_param( 'from' );
	$to   = (string) $request->get_param( 'to' );
	if ( $from === $to ) {
		return mxt_rest_search_error( 'to', __( 'Điểm đến phải khác điểm đi.', 'mxt' ) );
	}
	$min    = (string) $request->get_param( 'min_date' );
	$min    = '' !== $min ? $min : mxt_today();
	$needed = Mxt_Pricing::seats_needed( (int) $request->get_param( 'adults' ), (int) $request->get_param( 'children' ) );
	$search = new Mxt_Search( mxt_repository(), mxt_seat_service() );
	$days   = $search->fares( $from, $to, (string) $request->get_param( 'date' ), (string) $request->get_param( 'cabin' ), max( 1, $needed ), $min );
	return new WP_REST_Response(
		array(
			'from'     => $from,
			'to'       => $to,
			'cabin'    => (string) $request->get_param( 'cabin' ),
			'currency' => Mxt_Pricing::CURRENCY,
			'days'     => $days,
		),
		200
	);
}

/**
 * Lỗi 400 khi các tham số mâu thuẫn nhau.
 *
 * @param string $param   Tham số gây lỗi.
 * @param string $message Câu tiếng Việt.
 * @return WP_Error
 */
function mxt_rest_search_error( $param, $message ) {
	return new WP_Error(
		'mxt_invalid_search',
		$message,
		array(
			'status' => 400,
			'params' => array( $param => $message ),
		)
	);
}

/**
 * `Cache-Control: no-store` cho mọi phản hồi `mxt/v1` (kể cả lỗi tham số).
 *
 * @param WP_HTTP_Response $response Phản hồi.
 * @param WP_REST_Server   $server   Server.
 * @param WP_REST_Request  $request  Request.
 * @return WP_HTTP_Response
 */
function mxt_rest_no_store( $response, $server, $request ) {
	if ( $response instanceof WP_HTTP_Response && 0 === strpos( (string) $request->get_route(), '/mxt/v1/' ) ) {
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
	}
	return $response;
}
add_filter( 'rest_post_dispatch', 'mxt_rest_no_store', 10, 3 );
