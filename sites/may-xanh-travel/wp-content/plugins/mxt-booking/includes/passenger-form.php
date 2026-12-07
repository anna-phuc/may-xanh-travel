<?php
/**
 * Form hành khách `[mxt_passenger_form]` ở `/hanh-khach/` (T11).
 *
 * GET `?mxt_sel=<id>.<hạng>[,<id>.<hạng>]&adults=&children=&infants=`: nạp chuyến + giá từ DB (không tin client),
 * dựng khối liên hệ + một khối cho mỗi hành khách (loại khách theo thứ tự NL → TE → EB, không lấy từ client).
 * POST `admin-post.php?action=mxt_passengers`: kiểm kiểu → nonce → honeypot → bẫy thời gian 3 s → rate limit theo IP
 * băm → validate (tuổi khớp loại khách tại ngày bay chiều về nếu khứ hồi) → giữ ghế 15 phút + bản ghi `pending` → PRG.
 * Giá trị nhập sai giữ tạm ≤ 10 phút (transient đọc một lần) chỉ sau khi nonce/honeypot/bẫy thời gian đã qua (RV-202).
 * Dữ liệu cá nhân chỉ nằm trong bảng `mxt_bookings` (không REST công khai, không post type công khai – RV-203).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số lần lỗi KHÔNG phải nhập liệu (chuyến hết chỗ/không hợp lệ, đang có đặt chỗ chưa thanh toán) tối đa / 10 phút / IP. */
const MXT_PAX_MAX_FAILS = 5;

/** Số lần lỗi nhập liệu (họ tên, ngày sinh…) tối đa / 10 phút / IP – cao hơn để người gõ sai vài lần không bị khóa (BOT-06). */
const MXT_PAX_MAX_INVALID = 20;

/** Cửa sổ đếm lượt giữ chỗ thành công (giây) – tối đa mxt_hold_limit( 'holds_hour' ) lượt / giờ / IP (SEC-MXT-02). */
const MXT_PAX_HOLD_WINDOW = HOUR_IN_SECONDS;

/**
 * Nhãn loại khách.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function mxt_pax_type_meta() {
	return array(
		'adult'  => array( __( 'Người lớn', 'mxt' ), __( 'Từ 12 tuổi', 'mxt' ) ),
		'child'  => array( __( 'Trẻ em', 'mxt' ), __( 'Từ 2 đến dưới 12 tuổi', 'mxt' ) ),
		'infant' => array( __( 'Em bé', 'mxt' ), __( 'Dưới 2 tuổi', 'mxt' ) ),
	);
}

/**
 * Đọc số khách từ input (GET/POST): thiếu hoặc sai kiểu → mặc định (1 NL, 0 TE, 0 EB); mỗi loại bị ép ≤ 9.
 * Tổng > 9 hoặc EB > NL vẫn do Mxt_Pricing::validate_passengers() từ chối.
 *
 * @param array $src Mảng input.
 * @return array{adults: int, children: int, infants: int}
 */
function mxt_pax_from_input( array $src ) {
	$pax = array();
	foreach ( array( 'adults', 'children', 'infants' ) as $key ) {
		$raw         = mxt_input_string( $src, $key, 3 );
		$pax[ $key ] = 1 === preg_match( '/^\d{1,3}$/', $raw ) ? min( Mxt_Pricing::rule( 'max_pax' ), (int) $raw ) : ( 'adults' === $key ? 1 : 0 );
	}
	return $pax;
}

/**
 * Loại khách theo thứ tự hiển thị (1-based).
 *
 * @param array $pax adults, children, infants.
 * @return array<int, string>
 */
function mxt_pax_types( array $pax ) {
	$types = array();
	$n     = 0;
	foreach ( array(
		'adults'   => 'adult',
		'children' => 'child',
		'infants'  => 'infant',
	) as $key => $type ) {
		for ( $i = 0; $i < (int) $pax[ $key ]; $i++ ) {
			$types[ ++$n ] = $type;
		}
	}
	return $types;
}

/**
 * URL form hành khách.
 *
 * @param string $sel   Lựa chọn (đã đúng định dạng) hoặc rỗng.
 * @param array  $pax   adults, children, infants (số nguyên).
 * @param array  $extra Tham số thêm.
 * @return string
 */
function mxt_pax_form_url( $sel, array $pax, array $extra = array() ) {
	$args = array_merge(
		array(
			'mxt_sel'  => $sel,
			'adults'   => (int) ( $pax['adults'] ?? 1 ),
			'children' => (int) ( $pax['children'] ?? 0 ),
			'infants'  => (int) ( $pax['infants'] ?? 0 ),
		),
		$extra
	);
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), mxt_page_url( 'hanh-khach' ) );
}

/**
 * URL quay lại tìm chuyến với tham số cũ ("Đổi số khách").
 *
 * @param array $resolved Kết quả resolve().
 * @return string
 */
function mxt_pax_search_back_url( array $resolved ) {
	if ( empty( $resolved['legs'] ) ) {
		return mxt_page_url( 'tim-chuyen' );
	}
	$out = $resolved['legs'][0];
	return mxt_search_url(
		array(
			'from'        => $out['day']['origin'],
			'to'          => $out['day']['destination'],
			'date'        => $out['day']['flight_date'],
			'return_date' => isset( $resolved['legs'][1] ) ? $resolved['legs'][1]['day']['flight_date'] : '',
			'adults'      => $resolved['pax']['adults'],
			'children'    => $resolved['pax']['children'],
			'infants'     => $resolved['pax']['infants'],
			'cabin'       => $out['cabin'],
		)
	);
}

/**
 * Khoảng ngày sinh hợp lệ (Y-m-d) – dùng chung cho kiểm tra server (mxt_pax_validate()) và giới hạn của lịch
 * ngày sinh (data-mxt-dob-min / -max trên ô, đọc bởi assets/js/datepicker.js).
 *
 * @return array{min: string, max: string}
 */
function mxt_pax_dob_bounds() {
	return array(
		'min' => '1900-01-01',
		'max' => mxt_today(),
	);
}

/**
 * Tháng mở lịch ngày sinh gợi ý theo loại khách (chỉ để mở lịch gần năm sinh thường gặp, không phải giới hạn):
 * người lớn ≈ 30 tuổi, trẻ em ≈ 6 tuổi, em bé ≈ 1 tuổi tính tới ngày tính tuổi; luôn nằm trong mxt_pax_dob_bounds().
 *
 * @param string $type adult|child|infant.
 * @param string $ref  Ngày tính tuổi Y-m-d.
 * @return string Y-m-d.
 */
function mxt_pax_dob_start( $type, $ref ) {
	$years  = array(
		'adult'  => 30,
		'child'  => 6,
		'infant' => 1,
	);
	$bounds = mxt_pax_dob_bounds();
	$date   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ref, mxt_timezone() );
	if ( false === $date ) {
		return $bounds['max'];
	}
	$start = $date->modify( sprintf( '-%d years', isset( $years[ $type ] ) ? $years[ $type ] : 30 ) )->format( 'Y-m-d' );
	return min( max( $start, $bounds['min'] ), $bounds['max'] );
}

/**
 * Câu lỗi tuổi không khớp loại khách.
 *
 * @param string $type  Loại khai báo.
 * @param string $dob   Ngày sinh Y-m-d.
 * @param string $ref   Ngày tính tuổi Y-m-d.
 * @param bool   $round Khứ hồi.
 * @return string
 */
function mxt_pax_age_message( $type, $dob, $ref, $round ) {
	$age = Mxt_Pricing::age_on( $dob, $ref );
	/* translators: %d: số tuổi. */
	$age_text = ( null === $age || $age < 1 ) ? __( 'dưới 1 tuổi', 'mxt' ) : sprintf( __( '%d tuổi', 'mxt' ), $age );
	$when     = $round ? __( 'ngày bay về', 'mxt' ) : __( 'ngày bay', 'mxt' );
	switch ( $type ) {
		case 'adult':
			/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
			return sprintf( __( 'Người lớn phải từ 12 tuổi trở lên tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ), $when, mxt_format_date( $ref ), $age_text );
		case 'child':
			/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
			return sprintf( __( 'Trẻ em phải từ 2 đến dưới 12 tuổi tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ), $when, mxt_format_date( $ref ), $age_text );
		default:
			/* translators: 1: "ngày bay"/"ngày bay về", 2: ngày dd/mm/yyyy, 3: tuổi. */
			return sprintf( __( 'Em bé phải dưới 2 tuổi tại %1$s (%2$s). Ngày sinh này là %3$s.', 'mxt' ), $when, mxt_format_date( $ref ), $age_text );
	}
}

/**
 * Kiểm dữ liệu form hành khách (server). Chỉ đọc khóa đã biết, kiểm kiểu trước khi sanitize (RV-201).
 *
 * @param array $src      $_POST.
 * @param array $resolved Lựa chọn hợp lệ.
 * @return array{values: array, errors: array, contact: array, passengers: array}
 */
function mxt_pax_validate( array $src, array $resolved ) {
	$errors = array();
	$values = array(
		'contact_name'  => mxt_input_string( $src, 'contact_name', 80 ),
		'contact_phone' => mxt_input_string( $src, 'contact_phone', 20 ),
		'contact_email' => mxt_input_string( $src, 'contact_email', 100 ),
		'agree'         => '1' === mxt_input_string( $src, 'agree', 1 ) ? '1' : '',
		'pax'           => array(),
	);
	$err    = static function ( $field, $msg, $link = false ) use ( &$errors ) {
		$errors[ $field ] = array(
			'msg'  => $msg,
			'link' => $link,
		);
	};

	// Ký tự xuống dòng (thật hoặc %0D/%0A) trong ô một dòng → lỗi cạnh trường, không làm sạch rồi nhận (BOT-03).
	$header_fields = array( 'contact_name', 'contact_email' );
	foreach ( array_keys( mxt_pax_types( $resolved['pax'] ) ) as $i ) {
		$header_fields[] = 'name_' . $i;
	}
	$line_breaks = mxt_form_header_fields( 'pax', $src, $header_fields );
	$one_line    = __( 'Họ và tên cần nằm trên một dòng.', 'mxt' );

	$name = trim( (string) preg_replace( '/\s+/u', ' ', $values['contact_name'] ) );
	if ( '' === $name ) {
		$err( 'contact_name', __( 'Vui lòng nhập họ và tên', 'mxt' ) );
	} elseif ( in_array( 'contact_name', $line_breaks, true ) ) {
		$err( 'contact_name', $one_line );
	} elseif ( mb_strlen( $name ) < 2 || 1 !== preg_match( "/^\\p{L}[\\p{L}\\s'.-]*$/u", $name ) ) {
		$err( 'contact_name', __( 'Họ và tên chỉ gồm chữ cái và khoảng trắng (2–80 ký tự).', 'mxt' ) );
	}
	$phone = (string) preg_replace( '/[\s.\-()]/', '', $values['contact_phone'] );
	if ( 0 === strpos( $phone, '+84' ) ) {
		$phone = '0' . substr( $phone, 3 );
	}
	if ( 1 !== preg_match( '/^0\d{9}$/', $phone ) ) {
		$err( 'contact_phone', __( 'Số điện thoại cần 10 số, bắt đầu bằng 0', 'mxt' ) );
	}
	$email = sanitize_email( $values['contact_email'] );
	if ( '' === $email || ! is_email( $email ) || $email !== $values['contact_email'] || ! mxt_form_email_ok( mxt_input_raw( $src, 'contact_email' ) ) ) {
		$err( 'contact_email', __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' ) );
	}

	$round      = count( $resolved['legs'] ) > 1;
	$passengers = array();
	foreach ( mxt_pax_types( $resolved['pax'] ) as $i => $type ) {
		$pname  = mxt_input_string( $src, 'name_' . $i, 60 );
		$dobraw = mxt_input_string( $src, 'dob_' . $i, 10 );
		$gender = mxt_input_string( $src, 'gender_' . $i, 1 );
		$gender = in_array( $gender, array( 'M', 'F' ), true ) ? $gender : '';

		$values['pax'][ $i ] = array(
			'name'   => $pname,
			'dob'    => $dobraw,
			'gender' => $gender,
		);

		$upper = mb_strtoupper( trim( (string) preg_replace( '/\s+/u', ' ', $pname ) ) );
		if ( '' === $upper ) {
			$err( 'name_' . $i, __( 'Vui lòng nhập họ và tên', 'mxt' ) );
		} elseif ( in_array( 'name_' . $i, $line_breaks, true ) ) {
			$err( 'name_' . $i, $one_line );
		} elseif ( 1 !== preg_match( '/^\p{L}+( \p{L}+)+$/u', $upper ) ) {
			$err( 'name_' . $i, __( 'Nhập đủ họ và tên (ít nhất 2 từ), chỉ gồm chữ cái.', 'mxt' ) );
		}
		$dob = '';
		if ( '' === $dobraw ) {
			$err( 'dob_' . $i, __( 'Vui lòng nhập ngày sinh', 'mxt' ) );
		} elseif ( 1 !== preg_match( '#^\d{2}/\d{2}/\d{4}$#', $dobraw ) || '' === mxt_parse_user_date( $dobraw ) ) {
			$err( 'dob_' . $i, __( 'Ngày sinh theo dạng dd/mm/yyyy', 'mxt' ) );
		} else {
			$dob    = mxt_parse_user_date( $dobraw );
			$limits = mxt_pax_dob_bounds();
			if ( $dob > $limits['max'] || $dob < $limits['min'] ) {
				$err( 'dob_' . $i, __( 'Ngày sinh không hợp lệ.', 'mxt' ) );
			} elseif ( ! Mxt_Pricing::age_matches( $type, $dob, $resolved['ref_date'] ) ) {
				$err( 'dob_' . $i, mxt_pax_age_message( $type, $dob, $resolved['ref_date'], $round ), true );
			}
		}
		if ( '' === $gender ) {
			$err( 'gender_' . $i, __( 'Vui lòng chọn giới tính', 'mxt' ) );
		}
		$passengers[] = array(
			'type'   => $type,
			'name'   => $upper,
			'dob'    => $dob,
			'gender' => $gender,
		);
	}
	if ( '1' !== $values['agree'] ) {
		$err( 'agree', __( 'Vui lòng đồng ý với Điều kiện vé & hoàn huỷ và Chính sách bảo mật', 'mxt' ) );
	}
	return array(
		'values'     => $values,
		'errors'     => $errors,
		'contact'    => array(
			'name'  => $name,
			'phone' => $phone,
			'email' => $email,
		),
		'passengers' => $passengers,
	);
}

/**
 * Câu thông báo cho mã `mxt_err` trên URL (danh sách trắng).
 *
 * @param string $code Mã.
 * @return string
 */
function mxt_pax_notice( $code ) {
	$map = array(
		'nonce'         => __( 'Phiên làm việc đã hết hạn. Vui lòng kiểm tra lại thông tin và gửi lại.', 'mxt' ),
		'rate'          => __( 'Bạn đã gửi quá nhiều lần. Vui lòng thử lại sau ít phút.', 'mxt' ),
		'pending_ip'    => __( 'Bạn đang có đặt chỗ chưa thanh toán. Hãy hoàn tất thanh toán hoặc chờ hết thời gian giữ chỗ rồi đặt tiếp.', 'mxt' ),
		'pending_email' => __( 'Email này đang có đặt chỗ chưa thanh toán. Hãy hoàn tất thanh toán hoặc chờ hết thời gian giữ chỗ rồi đặt tiếp.', 'mxt' ),
	);
	if ( isset( $map[ $code ] ) ) {
		return $map[ $code ];
	}
	return in_array( $code, array( 'sold_out', 'storage', 'sel_invalid', 'pax_invalid', 'not_found', 'departed', 'route', 'gap', 'base_invalid' ), true ) ? Mxt_Booking_Service::message( $code ) : '';
}

/**
 * Tóm tắt đặt chỗ (từng chiều + bảng giá + tổng).
 *
 * @param array  $resolved Lựa chọn + báo giá.
 * @param string $suffix   Hậu tố id (mob/desk).
 * @param int    $total    Tổng hiển thị (mặc định grand_total của báo giá).
 * @param array  $discount Dòng giảm giá {label, amount} (rỗng = không có).
 * @return string
 */
function mxt_render_booking_summary( array $resolved, $suffix, $total = null, array $discount = array() ) {
	$cabins = mxt_cabins();
	$pax    = $resolved['pax'];
	$n      = $pax['adults'] + $pax['children'] + $pax['infants'];
	$total  = null === $total ? $resolved['quote']['grand_total'] : (int) $total;
	$h      = '<section class="mxt-panel" aria-labelledby="mxt-sum-h-' . esc_attr( $suffix ) . '"><h2 id="mxt-sum-h-' . esc_attr( $suffix ) . '">' . esc_html__( 'Tóm tắt đặt chỗ', 'mxt' ) . '</h2>';
	foreach ( $resolved['legs'] as $i => $leg ) {
		$day     = $leg['day'];
		$q       = $resolved['quote']['legs'][ $i ];
		$airline = mxt_airline_by_id( $day['airline_id'] );
		$is_out  = 'out' === $leg['type'];
		$h      .= '<div class="mxt-leg"><div class="mxt-leg-h"><span>' . mxt_icon( $is_out ? 'plane-takeoff' : 'plane-landing' ) . esc_html( ( $is_out ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ) ) . ' · ' . mxt_format_date_long( $day['flight_date'] ) ) . '</span><span class="mxt-badge">' . esc_html( $cabins[ $leg['cabin'] ] ) . '</span></div>';
		$h      .= '<div class="mxt-leg-r"><strong>' . esc_html( $day['dep_time'] ) . '</strong> ' . esc_html( $day['origin'] ) . ' ' . mxt_icon( 'arrow-right' ) . ' <strong>' . esc_html( $day['arr_time'] ) . '</strong> ' . esc_html( $day['destination'] ) . '</div>';
		$h      .= '<div class="mxt-leg-r">' . esc_html( ( $airline ? $airline['name'] . ' · ' : '' ) . $day['flight_no'] . ' · ' . mxt_format_duration( $day['duration_min'] ) ) . '</div>';
		$h      .= '<dl class="mxt-dl">';
		/* translators: %d: số người lớn. */
		$h .= '<div class="r"><dt>' . esc_html( sprintf( __( 'Người lớn × %d', 'mxt' ), $pax['adults'] ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( $q['adult_total'] ) ) . '</dd></div>';
		if ( $pax['children'] ) {
			/* translators: %d: số trẻ em. */
			$h .= '<div class="r"><dt>' . esc_html( sprintf( /* translators: 1: số trẻ em, 2: phần trăm giá, vd 75%. */ __( 'Trẻ em × %1$d (%2$s)', 'mxt' ), $pax['children'], mxt_rule_percent_text( 'child_percent' ) ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( $q['child_total'] ) ) . '</dd></div>';
		}
		if ( $pax['infants'] ) {
			/* translators: %d: số em bé. */
			$h .= '<div class="r"><dt>' . esc_html( sprintf( /* translators: 1: số em bé, 2: phần trăm giá, vd 10%. */ __( 'Em bé × %1$d (%2$s)', 'mxt' ), $pax['infants'], mxt_rule_percent_text( 'infant_percent' ) ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( $q['infant_total'] ) ) . '</dd></div>';
		}
		/* translators: 1: số khách, 2: thuế phí mỗi khách. */
		$h .= '<div class="r"><dt>' . esc_html( sprintf( __( 'Thuế phí %1$d × %2$s', 'mxt' ), $q['pax'], mxt_format_vnd( $q['tax_unit'] ) ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( $q['tax'] ) ) . '</dd></div>';
		$h .= '<div class="r sub"><dt>' . esc_html( $is_out ? __( 'Tạm tính chiều đi', 'mxt' ) : __( 'Tạm tính chiều về', 'mxt' ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( $q['total'] ) ) . '</dd></div>';
		$h .= '</dl></div>';
	}
	if ( ! empty( $discount['amount'] ) ) {
		$h .= '<dl class="mxt-dl mxt-disc"><div class="r"><dt>' . esc_html( (string) $discount['label'] ) . '</dt><dd>' . esc_html( mxt_format_vnd( -1 * (int) $discount['amount'] ) ) . '</dd></div></dl>';
	}
	/* translators: %d: số khách. */
	$h .= '<div class="mxt-total"><span>' . esc_html__( 'Tổng thanh toán', 'mxt' ) . '<small>' . esc_html( sprintf( __( 'Đã gồm thuế phí · %d khách', 'mxt' ), $n ) ) . '</small></span><strong class="mxt-price">' . esc_html( mxt_format_vnd( $total ) ) . '</strong></div>';
	return $h . '</section>';
}

/**
 * Đọc dữ liệu tạm (giá trị + lỗi) sau redirect, chỉ giữ cấu trúc hợp lệ.
 *
 * @param mixed $token Token URL.
 * @param int   $count Số hành khách.
 * @return array{values: array, errors: array}
 */
function mxt_pax_take_flash( $token, $count ) {
	$data = mxt_flash_take( 'pax', $token );
	$out  = array(
		'values' => array( 'pax' => array() ),
		'errors' => array(),
	);
	if ( ! $data || ! isset( $data['values'], $data['errors'] ) || ! is_array( $data['values'] ) || ! is_array( $data['errors'] ) ) {
		return $out;
	}
	foreach ( array( 'contact_name', 'contact_phone', 'contact_email', 'agree' ) as $key ) {
		if ( isset( $data['values'][ $key ] ) && is_string( $data['values'][ $key ] ) ) {
			$out['values'][ $key ] = $data['values'][ $key ];
		}
	}
	for ( $i = 1; $i <= $count; $i++ ) {
		$row = isset( $data['values']['pax'][ $i ] ) && is_array( $data['values']['pax'][ $i ] ) ? $data['values']['pax'][ $i ] : array();
		foreach ( array( 'name', 'dob', 'gender' ) as $key ) {
			$out['values']['pax'][ $i ][ $key ] = isset( $row[ $key ] ) && is_string( $row[ $key ] ) ? $row[ $key ] : '';
		}
	}
	foreach ( $data['errors'] as $field => $err ) {
		if ( is_string( $field ) && 1 === preg_match( '/^(contact_name|contact_phone|contact_email|agree|(name|dob|gender)_\d{1,2})$/', $field ) && is_array( $err ) && isset( $err['msg'] ) && is_string( $err['msg'] ) ) {
			$out['errors'][ $field ] = array(
				'msg'  => $err['msg'],
				'link' => ! empty( $err['link'] ),
			);
		}
	}
	return $out;
}

/**
 * Shortcode `[mxt_passenger_form]`.
 *
 * @return string
 */
function mxt_core_passenger_form_shortcode() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- trang GET chỉ đọc; mọi giá trị kiểm kiểu qua mxt_input_string().
	mxt_core_enqueue( 'passengers' );
	$booking_raw = mxt_input_string( $_GET, 'mxt_b', 10 );
	if ( '' !== $booking_raw ) {
		return mxt_render_hold_view( $booking_raw, mxt_input_string( $_GET, 'mxt_t', 32 ) );
	}
	$pax      = mxt_pax_from_input( $_GET );
	$resolved = mxt_booking_service()->resolve( mxt_input_string( $_GET, 'mxt_sel', 50 ), $pax['adults'], $pax['children'], $pax['infants'] );
	$notice   = mxt_pax_notice( mxt_input_string( $_GET, 'mxt_err', 20 ) );
	$token    = isset( $_GET['mxt_token'] ) ? $_GET['mxt_token'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- kiểm kiểu + regex trong mxt_flash_take().
	// phpcs:enable

	ob_start();
	echo '<div class="mxt-ui mxt-pax-page mxt-wrap' . ( $resolved['legs'] ? ' has-buybar' : '' ) . '">';
	echo mxt_render_steps( 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
	echo '<div class="mxt-page-head"><h1>' . esc_html__( 'Thông tin hành khách', 'mxt' ) . '</h1></div>';

	if ( ! $resolved['legs'] ) {
		echo '<div class="mxt-alert mxt-alert-err" role="alert">' . mxt_icon( 'alert' ) . '<div><p>' . esc_html( '' !== $notice ? $notice : Mxt_Booking_Service::message( $resolved['code'] ) ) . '</p><p><a href="' . esc_url( mxt_page_url( 'tim-chuyen' ) ) . '">' . esc_html__( 'Tìm chuyến bay', 'mxt' ) . '</a></p></div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
		return (string) ob_get_clean();
	}

	$types = mxt_pax_types( $resolved['pax'] );
	$flash = null !== $token ? mxt_pax_take_flash( $token, count( $types ) ) : array(
		'values' => array( 'pax' => array() ),
		'errors' => array(),
	);
	$vals  = $flash['values'];
	$errs  = $flash['errors'];
	$back  = mxt_pax_search_back_url( $resolved );
	$n     = count( $types );
	$meta  = mxt_pax_type_meta();

	echo '<details class="mxt-mob-sum"><summary><span>' . esc_html( sprintf( /* translators: %d: số khách. */ __( 'Tóm tắt chuyến đi · %d khách', 'mxt' ), $n ) ) . '</span><span class="mxt-price">' . esc_html( mxt_format_vnd( $resolved['quote']['grand_total'] ) ) . '</span></summary>';
	echo mxt_render_booking_summary( $resolved, 'mob' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
	echo '</details>';

	echo '<div class="mxt-layout"><div class="mxt-pax-main">';
	if ( ! $resolved['ok'] ) {
		echo '<div class="mxt-alert mxt-alert-err" role="alert">' . mxt_icon( 'alert' ) . '<div><p>' . esc_html( Mxt_Booking_Service::message( $resolved['code'] ) ) . '</p><p><a href="' . esc_url( $back ) . '">' . esc_html__( 'Chọn chuyến khác', 'mxt' ) . '</a></p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	} elseif ( '' !== $notice ) {
		echo '<div class="mxt-alert mxt-alert-err" role="alert">' . mxt_icon( 'alert' ) . '<p>' . esc_html( $notice ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	}

	// Nhãn từng trường cho hộp tóm tắt lỗi (DR-11).
	$labels = array(
		'contact_name'  => __( 'Họ và tên người liên hệ', 'mxt' ),
		'contact_phone' => __( 'Số điện thoại', 'mxt' ),
		'contact_email' => __( 'Email', 'mxt' ),
		'agree'         => __( 'Đồng ý điều kiện vé và chính sách bảo mật', 'mxt' ),
	);
	foreach ( $types as $i => $type ) {
		$tl = mb_strtolower( $meta[ $type ][0] );
		/* translators: 1: số thứ tự hành khách, 2: loại khách. */
		$labels[ 'name_' . $i ] = sprintf( __( 'Họ tên hành khách %1$d (%2$s)', 'mxt' ), $i, $tl );
		/* translators: 1: số thứ tự hành khách, 2: loại khách. */
		$labels[ 'dob_' . $i ] = sprintf( __( 'Ngày sinh của hành khách %1$d (%2$s)', 'mxt' ), $i, $tl );
		/* translators: 1: số thứ tự hành khách, 2: loại khách. */
		$labels[ 'gender_' . $i ] = sprintf( __( 'Giới tính của hành khách %1$d (%2$s)', 'mxt' ), $i, $tl );
	}
	$ordered = array_intersect_key( $labels, $errs );

	$field = static function ( $key ) use ( $errs ) {
		$has = isset( $errs[ $key ] );
		return array(
			'cls'  => $has ? ' has-error' : '',
			'attr' => $has ? ' aria-invalid="true" aria-describedby="mxt-' . esc_attr( $key ) . '-err"' : '',
		);
	};
	$msg   = static function ( $key ) use ( $errs, $back ) {
		$text = isset( $errs[ $key ] ) ? $errs[ $key ]['msg'] : '';
		$link = ( isset( $errs[ $key ] ) && $errs[ $key ]['link'] ) ? ' <a href="' . esc_url( $back ) . '">' . esc_html__( 'Đổi số khách', 'mxt' ) . '</a>' : '';
		return '<p class="mxt-error-msg" id="mxt-' . esc_attr( $key ) . '-err"' . ( '' === $text ? ' hidden' : '' ) . '>' . mxt_icon( 'alert' ) . '<span>' . esc_html( $text ) . $link . '</span></p>';
	};
	$val   = static function ( $key ) use ( $vals ) {
		return isset( $vals[ $key ] ) ? (string) $vals[ $key ] : '';
	};
	?>
	<form id="mxt-pax-form" class="mxt-pax-form"<?php echo mxt_is_static_export() ? '' : ' data-mxt-token-url="' . esc_url( mxt_form_token_url( 'pax' ) ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?> action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" novalidate data-mxt-pax-form data-ref-date="<?php echo esc_attr( $resolved['ref_date'] ); ?>" data-round="<?php echo count( $resolved['legs'] ) > 1 ? '1' : '0'; ?>" data-back="<?php echo esc_url( $back ); ?>" data-labels="<?php echo esc_attr( (string) wp_json_encode( $labels, JSON_UNESCAPED_UNICODE ) ); ?>">
		<div class="mxt-alert mxt-alert-err mxt-err-summary" role="alert" tabindex="-1" data-mxt-err-summary<?php echo $ordered ? '' : ' hidden'; ?>>
			<?php echo mxt_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
			<div>
				<?php /* translators: %d: số mục lỗi. */ ?>
				<strong data-mxt-err-title><?php echo esc_html( sprintf( __( 'Có %d mục cần sửa', 'mxt' ), count( $ordered ) ) ); ?></strong>
				<ul data-mxt-err-list>
					<?php foreach ( $ordered as $key => $label ) : ?>
						<li><a href="#mxt-<?php echo esc_attr( 'gender_' === substr( $key, 0, 7 ) ? $key . '-m' : $key ); ?>"><?php echo esc_html( $label ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<div class="mxt-alert mxt-alert-info" role="note"><?php echo mxt_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><p><?php echo esc_html( sprintf( /* translators: %s: thời gian giữ chỗ, vd 15 phút. */ __( 'Chỗ chỉ được giữ %s sau khi bạn bấm "Tiếp tục thanh toán". Hãy kiểm tra kỹ họ tên và ngày sinh, vì sẽ khó sửa sau khi xuất vé.', 'mxt' ), mxt_rule_hold_text() ) ); ?></p></div>

		<input type="hidden" name="action" value="mxt_passengers">
		<input type="hidden" name="mxt_sel" value="<?php echo esc_attr( $resolved['sel'] ); ?>">
		<input type="hidden" name="adults" value="<?php echo esc_attr( (string) $resolved['pax']['adults'] ); ?>">
		<input type="hidden" name="children" value="<?php echo esc_attr( (string) $resolved['pax']['children'] ); ?>">
		<input type="hidden" name="infants" value="<?php echo esc_attr( (string) $resolved['pax']['infants'] ); ?>">
		<input type="hidden" name="mxt_ts" value="<?php echo esc_attr( mxt_time_token( 'pax' ) ); ?>" data-mxt-tt>
		<?php wp_nonce_field( 'mxt_passengers', 'mxt_pax_nonce' ); ?>
		<div class="mxt-hp" aria-hidden="true"><label for="mxt-hp-company"><?php esc_html_e( 'Để trống ô này', 'mxt' ); ?></label><input type="text" id="mxt-hp-company" name="mxt_company" value="" tabindex="-1" autocomplete="off"></div>

		<fieldset class="mxt-pcard">
			<legend class="mxt-sr-only"><?php esc_html_e( 'Thông tin liên hệ', 'mxt' ); ?></legend>
			<div class="mxt-pcard-h"><h2><?php echo mxt_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php esc_html_e( 'Thông tin liên hệ', 'mxt' ); ?></h2><p><?php esc_html_e( 'Chúng tôi gửi mã đặt chỗ và vé điện tử tới đây.', 'mxt' ); ?></p></div>
			<?php $f = $field( 'contact_name' ); ?>
			<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
				<label for="mxt-contact_name"><?php esc_html_e( 'Họ và tên người liên hệ', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></label>
				<input class="mxt-input" id="mxt-contact_name" name="contact_name" autocomplete="name" maxlength="80" required value="<?php echo esc_attr( $val( 'contact_name' ) ); ?>"<?php echo $f['attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>>
				<?php echo $msg( 'contact_name' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
			</div>
			<div class="mxt-grid-2">
				<?php $f = $field( 'contact_phone' ); ?>
				<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
					<label for="mxt-contact_phone"><?php esc_html_e( 'Số điện thoại', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></label>
					<input class="mxt-input" id="mxt-contact_phone" name="contact_phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" required value="<?php echo esc_attr( $val( 'contact_phone' ) ); ?>"<?php echo $f['attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>>
					<p class="mxt-hint"><?php esc_html_e( 'Số điện thoại Việt Nam, 10 số.', 'mxt' ); ?></p>
					<?php echo $msg( 'contact_phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
				</div>
				<?php $f = $field( 'contact_email' ); ?>
				<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
					<label for="mxt-contact_email"><?php esc_html_e( 'Email', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></label>
					<input class="mxt-input" id="mxt-contact_email" name="contact_email" type="email" autocomplete="email" maxlength="100" required value="<?php echo esc_attr( $val( 'contact_email' ) ); ?>"<?php echo $f['attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>>
					<?php echo $msg( 'contact_email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
				</div>
			</div>
		</fieldset>

		<?php $dob_bounds = mxt_pax_dob_bounds(); ?>
		<?php foreach ( $types as $i => $type ) : ?>
			<?php
			$pv = isset( $vals['pax'][ $i ] ) ? $vals['pax'][ $i ] : array(
				'name'   => '',
				'dob'    => '',
				'gender' => '',
			);
			?>
			<fieldset class="mxt-pcard" data-mxt-pax="<?php echo esc_attr( $type ); ?>" data-index="<?php echo esc_attr( (string) $i ); ?>">
				<?php /* translators: 1: số thứ tự, 2: loại khách. */ ?>
				<legend class="mxt-sr-only"><?php echo esc_html( sprintf( __( 'Hành khách %1$d: %2$s', 'mxt' ), $i, $meta[ $type ][0] ) ); ?></legend>
				<div class="mxt-pcard-h"><h2><?php echo mxt_icon( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( sprintf( /* translators: 1: số thứ tự, 2: loại khách. */ __( 'Hành khách %1$d · %2$s', 'mxt' ), $i, $meta[ $type ][0] ) ); ?></h2><span class="mxt-badge"><?php echo esc_html( $meta[ $type ][1] ); ?></span></div>
				<?php $f = $field( 'name_' . $i ); ?>
				<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
					<label for="mxt-name_<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Họ và tên', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></label>
					<input class="mxt-input mxt-upper" id="mxt-name_<?php echo esc_attr( (string) $i ); ?>" name="name_<?php echo esc_attr( (string) $i ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="60" required placeholder="<?php esc_attr_e( 'Ví dụ: NGUYỄN VĂN AN', 'mxt' ); ?>" value="<?php echo esc_attr( $pv['name'] ); ?>" aria-describedby="mxt-name_<?php echo esc_attr( (string) $i ); ?>-hint<?php echo isset( $errs[ 'name_' . $i ] ) ? ' mxt-name_' . esc_attr( (string) $i ) . '-err' : ''; ?>"<?php echo isset( $errs[ 'name_' . $i ] ) ? ' aria-invalid="true"' : ''; ?>>
					<p class="mxt-hint" id="mxt-name_<?php echo esc_attr( (string) $i ); ?>-hint"><?php esc_html_e( 'Nhập đúng như trên CCCD, hộ chiếu hoặc giấy khai sinh; có dấu hoặc không dấu đều được.', 'mxt' ); ?></p>
					<?php echo $msg( 'name_' . $i ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
				</div>
				<div class="mxt-grid-2">
					<?php $f = $field( 'dob_' . $i ); ?>
					<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
						<label for="mxt-dob_<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Ngày sinh', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></label>
						<input class="mxt-input" id="mxt-dob_<?php echo esc_attr( (string) $i ); ?>" name="dob_<?php echo esc_attr( (string) $i ); ?>" inputmode="numeric" autocomplete="off" maxlength="10" pattern="\d{2}/\d{2}/\d{4}" placeholder="dd/mm/yyyy" required value="<?php echo esc_attr( $pv['dob'] ); ?>" data-mxt-dob data-mxt-dob-min="<?php echo esc_attr( $dob_bounds['min'] ); ?>" data-mxt-dob-max="<?php echo esc_attr( $dob_bounds['max'] ); ?>" data-mxt-dob-start="<?php echo esc_attr( mxt_pax_dob_start( $type, $resolved['ref_date'] ) ); ?>" aria-describedby="mxt-dob_<?php echo esc_attr( (string) $i ); ?>-hint<?php echo isset( $errs[ 'dob_' . $i ] ) ? ' mxt-dob_' . esc_attr( (string) $i ) . '-err' : ''; ?>"<?php echo isset( $errs[ 'dob_' . $i ] ) ? ' aria-invalid="true"' : ''; ?>>
						<p class="mxt-hint" id="mxt-dob_<?php echo esc_attr( (string) $i ); ?>-hint"><?php esc_html_e( 'Ví dụ: 05/09/2015', 'mxt' ); ?></p>
						<?php echo $msg( 'dob_' . $i ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
					</div>
					<?php $f = $field( 'gender_' . $i ); ?>
					<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
						<span class="mxt-lbl" id="mxt-gender_<?php echo esc_attr( (string) $i ); ?>-l"><?php esc_html_e( 'Giới tính', 'mxt' ); ?> <span class="mxt-req" aria-hidden="true">*</span></span>
						<div class="mxt-seg" role="radiogroup" aria-labelledby="mxt-gender_<?php echo esc_attr( (string) $i ); ?>-l"<?php echo $f['attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>>
							<label><input type="radio" id="mxt-gender_<?php echo esc_attr( (string) $i ); ?>-m" name="gender_<?php echo esc_attr( (string) $i ); ?>" value="M"<?php checked( 'M', $pv['gender'] ); ?>><span><?php esc_html_e( 'Nam', 'mxt' ); ?></span></label>
							<label><input type="radio" id="mxt-gender_<?php echo esc_attr( (string) $i ); ?>-f" name="gender_<?php echo esc_attr( (string) $i ); ?>" value="F"<?php checked( 'F', $pv['gender'] ); ?>><span><?php esc_html_e( 'Nữ', 'mxt' ); ?></span></label>
						</div>
						<?php echo $msg( 'gender_' . $i ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
					</div>
				</div>
			</fieldset>
		<?php endforeach; ?>

		<?php $f = $field( 'agree' ); ?>
		<div class="mxt-field<?php echo esc_attr( $f['cls'] ); ?>">
			<div class="mxt-check">
				<input id="mxt-agree" type="checkbox" name="agree" value="1" required<?php checked( '1', $val( 'agree' ) ); ?><?php echo $f['attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>>
				<label for="mxt-agree">
					<?php
					printf(
						/* translators: 1: link Điều kiện vé, 2: link Chính sách bảo mật. */
						esc_html__( 'Tôi đã đọc và đồng ý với %1$s và %2$s.', 'mxt' ),
						'<a href="' . esc_url( mxt_page_url( 'dieu-kien-ve-hoan-huy' ) ) . '">' . esc_html__( 'Điều kiện vé & hoàn huỷ', 'mxt' ) . '</a>',
						'<a href="' . esc_url( mxt_page_url( 'chinh-sach-bao-mat' ) ) . '">' . esc_html__( 'Chính sách bảo mật', 'mxt' ) . '</a>'
					);
					?>
				</label>
			</div>
			<?php echo $msg( 'agree' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
		</div>
		<button class="mxt-btn mxt-btn-cta mxt-btn-block mxt-only-desk" type="submit"<?php disabled( ! $resolved['ok'] ); ?>><?php esc_html_e( 'Tiếp tục thanh toán', 'mxt' ); ?><?php echo mxt_icon( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></button>
	</form>
	<?php
	echo '</div><div class="mxt-desk-sum">' . mxt_render_booking_summary( $resolved, 'desk' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
	/* translators: %d: số khách. */
	echo '<div class="mxt-buybar" role="region" aria-label="' . esc_attr__( 'Tổng tiền', 'mxt' ) . '"><div class="mxt-buybar-t"><small>' . esc_html( sprintf( __( 'Tổng %d khách', 'mxt' ), $n ) ) . '</small><strong class="mxt-price">' . esc_html( mxt_format_vnd( $resolved['quote']['grand_total'] ) ) . '</strong></div><button class="mxt-btn mxt-btn-cta" type="submit" form="mxt-pax-form"' . disabled( ! $resolved['ok'], true, false ) . '>' . esc_html__( 'Tiếp tục thanh toán', 'mxt' ) . '</button></div>';
	echo '</div>';
	return (string) ob_get_clean();
}
add_shortcode( 'mxt_passenger_form', 'mxt_core_passenger_form_shortcode' );

/**
 * Màn "đã giữ chỗ" sau khi gửi thành công (PRG), truy cập bằng chữ ký HMAC của id + thời điểm tạo.
 *
 * @param string $id_raw  Id (chuỗi số).
 * @param string $sig     Chữ ký.
 * @return string
 */
function mxt_render_hold_view( $id_raw, $sig ) {
	$booking = 1 === preg_match( '/^\d{1,10}$/', $id_raw ) ? mxt_repository()->find_booking( (int) $id_raw ) : null;
	$valid   = $booking && mxt_sign_ok( 'booking', $booking['id'] . '|' . $booking['created_at'], $sig );
	$html    = '<div class="mxt-ui mxt-pax-page mxt-wrap">' . mxt_render_steps( 3 );
	if ( ! $valid ) {
		return $html . '<div class="mxt-page-head"><h1>' . esc_html__( 'Không tìm thấy đặt chỗ', 'mxt' ) . '</h1></div><div class="mxt-alert mxt-alert-err" role="alert">' . mxt_icon( 'alert' ) . '<p>' . esc_html__( 'Liên kết không hợp lệ hoặc đã hết hạn.', 'mxt' ) . ' <a href="' . esc_url( mxt_page_url( 'tim-chuyen' ) ) . '">' . esc_html__( 'Tìm chuyến bay', 'mxt' ) . '</a></p></div></div>';
	}
	$holds  = mxt_repository()->holds_for_booking( $booking['id'] );
	$active = 'pending' === $booking['status'] && $holds && count( $holds ) === count( array_filter( $holds, static fn( $h ) => 'active' === $h['status'] ) ) && $booking['hold_expires_at'] > mxt_now_utc();
	$legs   = array();
	foreach ( $holds as $i => $hold ) {
		$day = mxt_repository()->find_day( $hold['flight_day_id'] );
		if ( $day ) {
			$legs[] = array(
				'day'   => $day,
				'cabin' => $hold['cabin'],
				'base'  => (int) $day[ 'price_' . $hold['cabin'] ],
				'type'  => 0 === $i ? 'out' : 'ret',
			);
		}
	}
	$pax      = array(
		'adults'   => $booking['adults'],
		'children' => $booking['children'],
		'infants'  => $booking['infants'],
	);
	$resolved = array(
		'legs'  => $legs,
		'pax'   => $pax,
		'quote' => Mxt_Pricing::quote( array_column( $legs, 'base' ), $pax['adults'], $pax['children'], $pax['infants'] ),
	);
	$html    .= '<div class="mxt-page-head"><h1>' . esc_html( $active ? __( 'Đã giữ chỗ cho bạn', 'mxt' ) : __( 'Hết thời gian giữ chỗ', 'mxt' ) ) . '</h1></div><div class="mxt-layout"><div>';
	if ( $active ) {
		$expires = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $booking['hold_expires_at'] . ' UTC' ) );
		$left    = max( 0, (int) strtotime( $booking['hold_expires_at'] . ' UTC' ) - time() );
		$html   .= '<div class="mxt-timer" role="timer" aria-live="off" data-mxt-timer data-expires="' . esc_attr( $expires ) . '">' . mxt_icon( 'clock' ) . '<span>' . esc_html__( 'Chỗ của bạn được giữ trong', 'mxt' ) . ' <b data-mxt-timer-v>' . esc_html( sprintf( '%02d:%02d', intdiv( $left, 60 ), $left % 60 ) ) . '</b></span></div>';
		$html   .= '<p class="mxt-alert mxt-alert-err" role="alert" data-mxt-timer-end hidden>' . esc_html( mxt_error_message( 'hold_expired' ) ) . ' <a href="' . esc_url( mxt_pax_search_back_url( $resolved ) ) . '">' . esc_html__( 'Tìm chuyến lại', 'mxt' ) . '</a></p>';
		$html   .= '<div class="mxt-alert mxt-alert-ok">' . mxt_icon( 'check' ) . '<p>' . esc_html__( 'Thông tin hành khách đã được lưu và ghế đã được giữ. Bước tiếp theo: thanh toán.', 'mxt' ) . '</p></div>';
		/**
		 * URL bước thanh toán cho một đặt chỗ đang giữ (T13 nối giỏ WooCommerce).
		 *
		 * @param string $url        Mặc định rỗng.
		 * @param int    $booking_id Id đặt chỗ.
		 */
		$checkout = (string) apply_filters( 'mxt_checkout_url', '', $booking['id'] );
		if ( '' !== $checkout ) {
			$html .= '<a class="mxt-btn mxt-btn-cta mxt-btn-block" href="' . esc_url( $checkout ) . '">' . esc_html__( 'Tiếp tục thanh toán', 'mxt' ) . mxt_icon( 'arrow-right' ) . '</a>';
		} else {
			$html .= '<button class="mxt-btn mxt-btn-block" type="button" disabled aria-disabled="true">' . esc_html__( 'Tiếp tục thanh toán', 'mxt' ) . '</button><p class="mxt-hint">' . esc_html__( 'Cổng thanh toán đang được kết nối. Chỗ của bạn vẫn được giữ tới hết thời gian trên.', 'mxt' ) . '</p>';
		}
	} else {
		$html .= '<div class="mxt-alert mxt-alert-warn" role="alert">' . mxt_icon( 'alert' ) . '<p>' . esc_html( mxt_error_message( 'hold_expired' ) ) . ' <a href="' . esc_url( mxt_pax_search_back_url( $resolved ) ) . '">' . esc_html__( 'Tìm chuyến lại', 'mxt' ) . '</a></p></div>';
	}
	$html .= '</div><div>' . ( $legs ? mxt_render_booking_summary( $resolved, 'hold', $booking['grand_total'] ) : '' ) . '</div></div></div>';
	return $html;
}

/**
 * Xử lý gửi form hành khách (admin-post, khách chưa đăng nhập và đã đăng nhập).
 *
 * @return void
 */
function mxt_core_handle_passengers() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce kiểm ngay bên dưới, trước mọi thao tác ghi.
	$src = $_POST;
	$sel = mxt_input_string( $src, 'mxt_sel', 50 );
	$sel = 1 === preg_match( '/^\d{1,10}\.(eco|prem|biz)(,\d{1,10}\.(eco|prem|biz))?$/', $sel ) ? $sel : '';
	$pax = mxt_pax_from_input( $src );
	// phpcs:enable
	$back = static function ( array $extra ) use ( $sel, $pax ) {
		wp_safe_redirect( wp_validate_redirect( mxt_pax_form_url( $sel, $pax, $extra ), mxt_page_url( 'hanh-khach' ) ), 303 );
		exit;
	};

	// Chặn bot (BOT-05): không thể giả "đã giữ chỗ" vì bước thanh toán cần một đặt chỗ thật, nên bot nhận đúng câu
	// "phiên làm việc đã hết hạn" mà người thật cũng gặp khi nonce hết hạn – không lộ là đã bị phát hiện, không tạo
	// đặt chỗ, không giữ ghế, không ghi transient; chỉ ghi nhật ký chặn (includes/form-bot-guard.php).
	$block = static function ( $reason ) use ( $back ) {
		mxt_form_log_block( 'pax', $reason );
		$back( array( 'mxt_err' => 'nonce' ) );
	};

	// 1) Nonce.
	if ( ! wp_verify_nonce( mxt_input_string( $src, 'mxt_pax_nonce', 64 ), 'mxt_passengers' ) ) {
		$block( 'nonce' );
	}
	// 2) Honeypot (bot điền ô ẩn; giá trị mảng cũng coi là bot).
	if ( isset( $src['mxt_company'] ) && ( ! is_string( $src['mxt_company'] ) || '' !== trim( $src['mxt_company'] ) ) ) {
		$block( 'honeypot' );
	}
	// 3) Bẫy thời gian: token bắt buộc (in sẵn trong HTML trang không cache + form-stamp.js làm mới), thiếu/giả/quá nhanh = bot.
	if ( ! isset( $src['mxt_ts'] ) ) {
		$block( 'stamp-missing' );
	}
	$tt = mxt_time_token_check( 'pax', $src['mxt_ts'] );
	if ( '' !== $tt ) {
		$reasons = array(
			'fast'    => 'too-fast',
			'expired' => 'expired',
		);
		$block( isset( $reasons[ $tt ] ) ? $reasons[ $tt ] : 'stamp' );
	}
	// 3b) Nội dung (BOT-01): link hoặc ký tự lạ trong họ tên người liên hệ / hành khách.
	$name_fields = array( 'contact_name' );
	foreach ( array_keys( $src ) as $key ) {
		if ( is_string( $key ) && 1 === preg_match( '/^name_\d{1,2}$/', $key ) ) {
			$name_fields[] = $key;
		}
	}
	$issue = mxt_form_content_issue( $src, $name_fields );
	if ( '' !== $issue ) {
		$block( $issue );
	}
	// 4) Rate limit theo IP băm (trước mọi nhánh khác). Lỗi nhập liệu đếm riêng ở ngưỡng cao hơn (BOT-06).
	if ( mxt_rate_count( 'pax_fail' ) >= MXT_PAX_MAX_FAILS || mxt_rate_count( 'pax_invalid' ) >= MXT_PAX_MAX_INVALID || mxt_rate_count( 'pax_ok' ) >= (int) mxt_hold_limit( 'holds_hour' ) ) {
		mxt_form_log_block( 'pax', 'rate' );
		$back( array( 'mxt_err' => 'rate' ) );
	}
	// 5) Lựa chọn chuyến + giá từ DB.
	$service  = mxt_booking_service();
	$resolved = $service->resolve( $sel, $pax['adults'], $pax['children'], $pax['infants'] );
	if ( ! $resolved['ok'] ) {
		mxt_rate_hit( 'pax_fail' );
		$back( array( 'mxt_err' => $resolved['code'] ) );
	}
	// 6) Dữ liệu hành khách.
	$checked = mxt_pax_validate( $src, $resolved );
	if ( $checked['errors'] ) {
		mxt_rate_hit( 'pax_invalid' );
		$token = mxt_flash_store(
			'pax',
			array(
				'values' => $checked['values'],
				'errors' => $checked['errors'],
			)
		);
		$back( '' !== $token ? array( 'mxt_token' => $token ) : array( 'mxt_err' => 'storage' ) );
	}
	// 7) Giới hạn đặt chỗ chưa thanh toán theo IP băm + email (SEC-MXT-02).
	$pending_block = mxt_booking_pending_block( $checked['contact']['email'], mxt_ip_hash() );
	if ( '' !== $pending_block ) {
		mxt_rate_hit( 'pax_fail' );
		$back( array( 'mxt_err' => $pending_block ) );
	}
	// 8) Giữ ghế + tạo đặt chỗ.
	$created = $service->create( $resolved, $checked['contact'], $checked['passengers'] );
	if ( ! $created['ok'] ) {
		$back( array( 'mxt_err' => $created['code'] ) );
	}
	mxt_rate_hit( 'pax_ok', MXT_PAX_HOLD_WINDOW );
	delete_transient( mxt_rate_key( 'pax_fail' ) );
	delete_transient( mxt_rate_key( 'pax_invalid' ) );
	$url = add_query_arg(
		array(
			'mxt_b' => $created['booking_id'],
			'mxt_t' => mxt_sign( 'booking', $created['booking_id'] . '|' . $created['created_at'] ),
		),
		mxt_page_url( 'hanh-khach' )
	);
	/**
	 * URL chuyển tới sau khi giữ chỗ thành công (T13: sang /thanh-toan/).
	 *
	 * @param string $url        URL mặc định (màn "đã giữ chỗ").
	 * @param int    $booking_id Id đặt chỗ.
	 */
	$url = (string) apply_filters( 'mxt_after_passengers_redirect', $url, $created['booking_id'] );
	wp_safe_redirect( wp_validate_redirect( $url, mxt_page_url( 'hanh-khach' ) ), 303 );
	exit;
}
add_action( 'admin_post_nopriv_mxt_passengers', 'mxt_core_handle_passengers' );
add_action( 'admin_post_mxt_passengers', 'mxt_core_handle_passengers' );
