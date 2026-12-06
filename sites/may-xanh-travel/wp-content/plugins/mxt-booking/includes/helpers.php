<?php
/**
 * Hàm tiện ích dùng chung: tiền VND, ngày giờ theo múi giờ site, thời lượng bay, sân bay.
 *
 * Quy ước: ngày lưu chuỗi `Y-m-d`, giờ `H:i` (giờ địa phương +7 của sân bay), mốc thời gian
 * kỹ thuật (hết hạn giữ chỗ…) lưu `Y-m-d H:i:s` theo UTC.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Định dạng số tiền VND: `1.250.000 ₫`, `0 ₫`, số âm dùng dấu trừ U+2212 (`−50.000 ₫`).
 *
 * Dấu cách giữa số và ký hiệu là dấu cách thường; phần tử giá đặt `white-space: nowrap` ở CSS.
 *
 * @param int|float|string $amount Số tiền (đồng, không thập phân).
 * @return string
 */
function mxt_format_vnd( $amount ) {
	$amount = is_numeric( $amount ) ? (int) round( (float) $amount ) : 0;
	$sign   = $amount < 0 ? "\u{2212}" : '';
	return $sign . number_format( abs( $amount ), 0, ',', '.' ) . ' ₫';
}

/**
 * Múi giờ của site (Asia/Ho_Chi_Minh). Mọi sân bay trong dữ liệu đều +7.
 *
 * @return DateTimeZone
 */
function mxt_timezone() {
	return wp_timezone();
}

/**
 * Ngày hôm nay theo múi giờ site, dạng `Y-m-d`.
 *
 * @return string
 */
function mxt_today() {
	return current_datetime()->format( 'Y-m-d' );
}

/**
 * Thời điểm hiện tại UTC dạng `Y-m-d H:i:s` (để lưu/so sánh cột datetime).
 *
 * @param int $offset_seconds Cộng thêm số giây (vd 900 = 15 phút).
 * @return string
 */
function mxt_now_utc( $offset_seconds = 0 ) {
	return gmdate( 'Y-m-d H:i:s', time() + (int) $offset_seconds );
}

/**
 * Kiểm tra chuỗi là ngày `Y-m-d` có thật (vd 2026-02-30 là sai).
 *
 * @param mixed $value Giá trị cần kiểm.
 * @return bool
 */
function mxt_is_ymd( $value ) {
	if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		return false;
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/**
 * Cộng số ngày vào một ngày `Y-m-d`.
 *
 * @param string $ymd  Ngày gốc.
 * @param int    $days Số ngày (có thể âm).
 * @return string
 */
function mxt_add_days( $ymd, $days ) {
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, mxt_timezone() );
	if ( false === $date ) {
		return $ymd;
	}
	return $date->modify( sprintf( '%+d days', (int) $days ) )->format( 'Y-m-d' );
}

/**
 * Ngày `Y-m-d` sang dạng hiển thị `dd/mm/yyyy`.
 *
 * @param string $ymd Ngày.
 * @return string Chuỗi rỗng nếu ngày không hợp lệ.
 */
function mxt_format_date( $ymd ) {
	if ( ! mxt_is_ymd( $ymd ) ) {
		return '';
	}
	return substr( $ymd, 8, 2 ) . '/' . substr( $ymd, 5, 2 ) . '/' . substr( $ymd, 0, 4 );
}

/**
 * Thứ trong tuần theo ISO-8601 (1 = thứ Hai … 7 = Chủ nhật) của ngày `Y-m-d`.
 *
 * @param string $ymd Ngày.
 * @return int 0 nếu ngày không hợp lệ.
 */
function mxt_iso_weekday( $ymd ) {
	if ( ! mxt_is_ymd( $ymd ) ) {
		return 0;
	}
	return (int) DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, mxt_timezone() )->format( 'N' );
}

/**
 * Kiểm tra chuỗi giờ `H:i` (00:00–23:59).
 *
 * @param mixed $value Giá trị.
 * @return bool
 */
function mxt_is_hm( $value ) {
	return is_string( $value ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value );
}

/**
 * Giờ `H:i` sang số phút từ 00:00.
 *
 * @param string $hm Giờ.
 * @return int
 */
function mxt_hm_to_minutes( $hm ) {
	if ( ! mxt_is_hm( $hm ) ) {
		return 0;
	}
	return (int) substr( $hm, 0, 2 ) * 60 + (int) substr( $hm, 3, 2 );
}

/**
 * Giờ hạ cánh = giờ cất cánh + thời lượng (quay vòng qua nửa đêm).
 *
 * @param string $dep_hm       Giờ cất cánh `H:i`.
 * @param int    $duration_min Thời lượng bay (phút).
 * @return string `H:i`
 */
function mxt_arrival_time( $dep_hm, $duration_min ) {
	$total = ( mxt_hm_to_minutes( $dep_hm ) + max( 0, (int) $duration_min ) ) % 1440;
	return sprintf( '%02d:%02d', intdiv( $total, 60 ), $total % 60 );
}

/**
 * Thời lượng bay dạng chữ: `2 giờ 5 phút`, `55 phút`, `2 giờ`.
 *
 * @param int $minutes Số phút.
 * @return string
 */
function mxt_format_duration( $minutes ) {
	$minutes = max( 0, (int) $minutes );
	$hours   = intdiv( $minutes, 60 );
	$rest    = $minutes % 60;

	if ( 0 === $hours ) {
		/* translators: %d: số phút. */
		return sprintf( __( '%d phút', 'mxt' ), $rest );
	}
	if ( 0 === $rest ) {
		/* translators: %d: số giờ. */
		return sprintf( __( '%d giờ', 'mxt' ), $hours );
	}
	/* translators: 1: số giờ, 2: số phút. */
	return sprintf( __( '%1$d giờ %2$d phút', 'mxt' ), $hours, $rest );
}

/**
 * Khung giờ cất cánh dùng cho bộ lọc kết quả.
 *
 * @return array<string, array{label: string, from: int, to: int}> Mã => nhãn + phút bắt đầu/kết thúc (kết thúc không tính).
 */
function mxt_time_slots() {
	return array(
		'early'     => array(
			'label' => __( 'Sáng sớm (trước 09:00)', 'mxt' ),
			'from'  => 0,
			'to'    => 9 * 60,
		),
		'morning'   => array(
			'label' => __( 'Buổi sáng (09:00–11:59)', 'mxt' ),
			'from'  => 9 * 60,
			'to'    => 12 * 60,
		),
		'afternoon' => array(
			'label' => __( 'Buổi chiều (12:00–17:59)', 'mxt' ),
			'from'  => 12 * 60,
			'to'    => 18 * 60,
		),
		'evening'   => array(
			'label' => __( 'Buổi tối (từ 18:00)', 'mxt' ),
			'from'  => 18 * 60,
			'to'    => 24 * 60,
		),
	);
}

/**
 * Khung giờ của một giờ cất cánh.
 *
 * @param string $dep_hm Giờ `H:i`.
 * @return string Mã khung giờ (early|morning|afternoon|evening).
 */
function mxt_time_slot_of( $dep_hm ) {
	$minute = mxt_hm_to_minutes( $dep_hm );
	foreach ( mxt_time_slots() as $key => $slot ) {
		if ( $minute >= $slot['from'] && $minute < $slot['to'] ) {
			return $key;
		}
	}
	return 'evening';
}

/**
 * Hạng ghế và nhãn hiển thị.
 *
 * @return array<string, string> Mã (eco|prem|biz) => nhãn.
 */
function mxt_cabins() {
	return array(
		'eco'  => __( 'Phổ thông', 'mxt' ),
		'prem' => __( 'Phổ thông đặc biệt', 'mxt' ),
		'biz'  => __( 'Thương gia', 'mxt' ),
	);
}

/**
 * 8 sân bay mặc định (tệp `data/airports.php`), dùng khi chưa ai lưu màn hình Mây Xanh → Sân bay.
 *
 * @return array<string, array{code: string, city: string, name: string, tz: string}>
 */
function mxt_airports_defaults() {
	static $defaults = null;
	if ( null === $defaults ) {
		$defaults = require MXT_BOOKING_DIR . 'data/airports.php';
	}
	return $defaults;
}

/**
 * Mọi sân bay (kể cả đã tắt) – option `mxt_airports` (QC-BACKEND BE-MXT-05), chưa có thì 8 sân bay mặc định.
 *
 * @return array<string, array{code: string, city: string, name: string, tz: string, active: bool}>
 */
function mxt_airports_all() {
	$saved = get_option( 'mxt_airports', array() );
	$list  = array();
	if ( is_array( $saved ) && $saved ) {
		foreach ( $saved as $code => $row ) {
			if ( ! is_string( $code ) || 1 !== preg_match( '/^[A-Z]{3}$/', $code ) || ! is_array( $row ) || empty( $row['city'] ) ) {
				continue;
			}
			$list[ $code ] = array(
				'code'   => $code,
				'city'   => (string) $row['city'],
				'name'   => isset( $row['name'] ) ? (string) $row['name'] : '',
				'tz'     => 'Asia/Ho_Chi_Minh',
				'active' => ! empty( $row['active'] ),
			);
		}
	}
	if ( ! $list ) {
		foreach ( mxt_airports_defaults() as $code => $row ) {
			$list[ $code ] = $row + array( 'active' => true );
		}
	}
	return $list;
}

/**
 * Sân bay đang mở bán (tìm chuyến, REST, bộ sinh lịch, đường bay phổ biến). Lọc được qua filter `mxt_airports`.
 *
 * @param bool $include_inactive true = kể cả sân bay đã tắt (hiển thị đặt chỗ cũ, trang quản trị).
 * @return array<string, array{code: string, city: string, name: string, tz: string}>
 */
function mxt_airports( $include_inactive = false ) {
	$airports = array();
	foreach ( mxt_airports_all() as $code => $row ) {
		if ( $include_inactive || $row['active'] ) {
			unset( $row['active'] );
			$airports[ $code ] = $row;
		}
	}
	/**
	 * Lọc danh sách sân bay.
	 *
	 * @param array $airports         Mã IATA => thông tin.
	 * @param bool  $include_inactive Có gồm sân bay đã tắt.
	 */
	$filtered = apply_filters( 'mxt_airports', $airports, (bool) $include_inactive );
	return is_array( $filtered ) ? $filtered : $airports;
}

/**
 * Một sân bay theo mã IATA.
 *
 * @param string $code Mã (vd `HAN`).
 * @param bool   $any  true = kể cả sân bay đã tắt (hiển thị); false = chỉ sân bay đang mở bán (kiểm dữ liệu vào).
 * @return array|null
 */
function mxt_airport( $code, $any = false ) {
	$airports = mxt_airports( $any );
	return ( is_string( $code ) && isset( $airports[ $code ] ) ) ? $airports[ $code ] : null;
}

/**
 * Đọc một giá trị CHUỖI từ mảng input ($_POST/$_GET) có kiểm kiểu (bài học RV-201).
 *
 * Mảng/đối tượng hoặc thiếu khóa → chuỗi rỗng; không gọi sanitize trên giá trị chưa kiểm kiểu.
 * Kết quả đã wp_unslash + sanitize_text_field + cắt theo $max ký tự.
 *
 * @param array  $source Mảng input.
 * @param string $key    Khóa.
 * @param int    $max    Độ dài tối đa (ký tự).
 * @return string
 */
function mxt_input_string( array $source, $key, $max = 200 ) {
	if ( ! isset( $source[ $key ] ) || ! is_string( $source[ $key ] ) ) {
		return '';
	}
	$value = sanitize_text_field( wp_unslash( $source[ $key ] ) );
	return mb_substr( $value, 0, max( 1, (int) $max ) );
}

/**
 * Đọc danh sách chuỗi từ input, chỉ giữ giá trị nằm trong danh sách trắng.
 *
 * @param array    $source  Mảng input.
 * @param string   $key     Khóa.
 * @param string[] $allowed Giá trị hợp lệ.
 * @return string[]
 */
function mxt_input_list( array $source, $key, array $allowed ) {
	if ( ! isset( $source[ $key ] ) || ! is_array( $source[ $key ] ) ) {
		return array();
	}
	$out = array();
	foreach ( $source[ $key ] as $item ) {
		if ( is_string( $item ) && in_array( $item, $allowed, true ) ) {
			$out[] = $item;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Câu thông báo tiếng Việt cho mã lỗi nghiệp vụ (Mxt_Pricing, Mxt_Seat_Service, tìm chuyến).
 *
 * @param string $code Mã lỗi.
 * @return string
 */
function mxt_error_message( $code ) {
	$messages = array(
		'pax_negative'          => __( 'Số hành khách không hợp lệ.', 'mxt' ),
		'adults_min'            => __( 'Cần ít nhất 1 người lớn trong mỗi đặt chỗ.', 'mxt' ),
		'pax_max'               => __( 'Mỗi đặt chỗ tối đa 9 hành khách (tính cả em bé).', 'mxt' ),
		'infants_exceed_adults' => __( 'Số em bé không được nhiều hơn số người lớn (mỗi em bé ngồi cùng một người lớn).', 'mxt' ),
		'base_invalid'          => __( 'Giá vé của chuyến bay không hợp lệ.', 'mxt' ),
		'legs_invalid'          => __( 'Hành trình không hợp lệ.', 'mxt' ),
		'sold_out'              => __( 'Hết chỗ: chuyến bay không còn đủ ghế ở hạng này.', 'mxt' ),
		'flight_not_found'      => __( 'Không tìm thấy chuyến bay.', 'mxt' ),
		'cabin_invalid'         => __( 'Hạng ghế không hợp lệ.', 'mxt' ),
		'seats_invalid'         => __( 'Số ghế cần giữ không hợp lệ.', 'mxt' ),
		'hold_not_found'        => __( 'Không tìm thấy lượt giữ chỗ.', 'mxt' ),
		'hold_not_active'       => __( 'Lượt giữ chỗ đã kết thúc.', 'mxt' ),
		/* translators: %s: thời gian giữ chỗ, vd 15 phút. */
		'hold_expired'          => sprintf( __( 'Đã hết %s giữ chỗ, ghế đã được trả lại. Vui lòng tìm chuyến lại.', 'mxt' ), mxt_rule_hold_text() ),
		'storage_error'         => __( 'Không lưu được dữ liệu, vui lòng thử lại.', 'mxt' ),
	);
	return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Đã có lỗi xảy ra, vui lòng thử lại.', 'mxt' );
}
