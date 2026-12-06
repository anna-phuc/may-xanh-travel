<?php
/**
 * Hoàn tất đặt chỗ (T15): mã đặt chỗ, trạng thái, xác nhận / huỷ / chờ chuyển khoản, URL trang xác nhận.
 *
 * Lõi này KHÔNG phụ thuộc WooCommerce: lớp cầu nối (class-mxt-woo-bridge.php) chỉ gọi các hàm ở đây khi trạng thái
 * đơn thay đổi. Mọi chuyển trạng thái đi qua compare-and-set (`update_booking( …, $from_status )`) nên chỉ thắng
 * đúng một lần – email xác nhận không gửi hai lần, ghế không trả hai lần.
 *
 * Trạng thái: `pending` (Chờ thanh toán) → `confirmed` (Đã xác nhận) | `cancelled` (Đã huỷ, lý do trong `note`).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Thời gian giữ chỗ khi khách chọn chuyển khoản (giây) – lọc được qua `mxt_transfer_hold_seconds`. */
const MXT_TRANSFER_HOLD_SECONDS = Mxt_Hold_Limits::TRANSFER_HOLD_SECONDS;

/**
 * Nhãn trạng thái tiếng Việt.
 *
 * @param string $status pending|confirmed|cancelled.
 * @return string
 */
function mxt_booking_status_label( $status ) {
	$labels = array(
		'pending'   => __( 'Chờ thanh toán', 'mxt' ),
		'confirmed' => __( 'Đã xác nhận', 'mxt' ),
		'cancelled' => __( 'Đã huỷ', 'mxt' ),
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
}

/**
 * Lý do huỷ (cột `note`) → câu tiếng Việt.
 *
 * @param string $note Mã lý do.
 * @return string
 */
function mxt_booking_cancel_reason( $note ) {
	$reasons = array(
		'expired'   => __( 'Hết thời gian giữ chỗ, ghế đã được trả lại.', 'mxt' ),
		'replaced'  => __( 'Bạn đã bắt đầu một đặt chỗ mới thay cho đặt chỗ này.', 'mxt' ),
		'removed'   => __( 'Đặt chỗ đã được bỏ khỏi giỏ.', 'mxt' ),
		'cancelled' => __( 'Đơn đã được huỷ.', 'mxt' ),
		'failed'    => __( 'Thanh toán không thành công.', 'mxt' ),
		'refunded'  => __( 'Đơn đã được hoàn tiền.', 'mxt' ),
	);
	return isset( $reasons[ $note ] ) ? $reasons[ $note ] : __( 'Đặt chỗ đã được huỷ.', 'mxt' );
}

/**
 * Cấp mã 6 ký tự cho đặt chỗ chưa có mã (thử lại khi trùng).
 *
 * @param int $booking_id Id đặt chỗ.
 * @return string Mã, rỗng nếu không cấp được.
 */
function mxt_booking_assign_ref( $booking_id ) {
	$repo    = mxt_repository();
	$booking = $repo->find_booking( (int) $booking_id );
	if ( ! $booking ) {
		return '';
	}
	if ( Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
		return (string) $booking['ref'];
	}
	$ref = Mxt_Booking_Ref::assign(
		static function ( $ref ) use ( $repo, $booking_id ) {
			return $repo->set_ref_if_unique( (int) $booking_id, $ref );
		}
	);
	return null === $ref ? '' : $ref;
}

/**
 * Các chiều bay của một đặt chỗ (từ lượt giữ chỗ: chiều đi trước, chiều về sau).
 *
 * @param array $booking Bản ghi đặt chỗ.
 * @return array[] Mỗi phần tử: day, cabin, base, type (out|ret), hold.
 */
function mxt_booking_legs( array $booking ) {
	$legs = array();
	foreach ( mxt_repository()->holds_for_booking( (int) $booking['id'] ) as $i => $hold ) {
		$day = mxt_repository()->find_day( $hold['flight_day_id'] );
		if ( ! $day ) {
			continue;
		}
		$legs[] = array(
			'day'   => $day,
			'cabin' => $hold['cabin'],
			'base'  => (int) $day[ 'price_' . $hold['cabin'] ],
			'type'  => 0 === $i ? 'out' : 'ret',
			'hold'  => $hold,
		);
	}
	return $legs;
}

/**
 * Báo giá lại một đặt chỗ ở server bằng Mxt_Pricing (giá nền lấy từ DB theo chuyến-ngày đã giữ, không từ client).
 *
 * @param array  $booking Bản ghi đặt chỗ.
 * @param string $promo   Mã giảm giá (rỗng = không). Số tiền lấy từ coupon WooCommerce (mxt_promo_table()).
 * @return array|null {legs, pax, quote} như kết quả Mxt_Booking_Service::resolve(); null nếu dữ liệu chuyến lỗi.
 */
function mxt_booking_resolved( array $booking, $promo = '' ) {
	$legs = mxt_booking_legs( $booking );
	if ( ! $legs || count( $legs ) > 2 ) {
		return null;
	}
	$pax = array(
		'adults'   => (int) $booking['adults'],
		'children' => (int) $booking['children'],
		'infants'  => (int) $booking['infants'],
	);
	try {
		$quote = Mxt_Pricing::quote( array_column( $legs, 'base' ), $pax['adults'], $pax['children'], $pax['infants'], (string) $promo, mxt_promo_table( (string) $promo ) );
	} catch ( InvalidArgumentException $e ) {
		return null;
	}
	return array(
		'legs'  => $legs,
		'pax'   => $pax,
		'quote' => $quote,
	);
}

/**
 * Đặt chỗ còn giữ ghế hợp lệ để thanh toán: `pending`, mọi lượt giữ `active`, chưa quá hạn.
 *
 * @param array $booking Bản ghi đặt chỗ.
 * @return bool
 */
function mxt_booking_hold_valid( array $booking ) {
	if ( 'pending' !== $booking['status'] || empty( $booking['hold_expires_at'] ) || (string) $booking['hold_expires_at'] <= mxt_now_utc() ) {
		return false;
	}
	$holds = mxt_repository()->holds_for_booking( (int) $booking['id'] );
	if ( ! $holds ) {
		return false;
	}
	foreach ( $holds as $hold ) {
		if ( 'active' !== $hold['status'] || (string) $hold['expires_at'] <= mxt_now_utc() ) {
			return false;
		}
	}
	return true;
}

/**
 * Hành khách (đã lưu JSON) của đặt chỗ.
 *
 * @param array $booking Bản ghi.
 * @return array[] Mỗi phần tử: type, name, dob, gender.
 */
function mxt_booking_passengers( array $booking ) {
	$list = json_decode( (string) $booking['passengers'], true );
	$out  = array();
	foreach ( is_array( $list ) ? $list : array() as $p ) {
		if ( is_array( $p ) ) {
			$out[] = array(
				'type'   => isset( $p['type'] ) && is_string( $p['type'] ) ? $p['type'] : '',
				'name'   => isset( $p['name'] ) && is_string( $p['name'] ) ? $p['name'] : '',
				'dob'    => isset( $p['dob'] ) && is_string( $p['dob'] ) ? $p['dob'] : '',
				'gender' => isset( $p['gender'] ) && is_string( $p['gender'] ) ? $p['gender'] : '',
			);
		}
	}
	return $out;
}

/**
 * Nhãn số khách: "2 người lớn, 1 trẻ em, 1 em bé".
 *
 * @param array $booking Bản ghi (adults, children, infants).
 * @return string
 */
function mxt_booking_pax_label( array $booking ) {
	/* translators: %d: số người lớn. */
	$parts = array( sprintf( __( '%d người lớn', 'mxt' ), (int) $booking['adults'] ) );
	if ( (int) $booking['children'] > 0 ) {
		/* translators: %d: số trẻ em. */
		$parts[] = sprintf( __( '%d trẻ em', 'mxt' ), (int) $booking['children'] );
	}
	if ( (int) $booking['infants'] > 0 ) {
		/* translators: %d: số em bé. */
		$parts[] = sprintf( __( '%d em bé', 'mxt' ), (int) $booking['infants'] );
	}
	return implode( ', ', $parts );
}

/**
 * Tên thành phố (kèm mã) của sân bay: "Hà Nội (HAN)".
 *
 * @param string $code Mã sân bay.
 * @return string
 */
function mxt_airport_label( $code ) {
	$airport = mxt_airport( $code, true );
	return $airport ? $airport['city'] . ' (' . $code . ')' : (string) $code;
}

/**
 * Tên hành trình: "Hà Nội → TP. Hồ Chí Minh" (khứ hồi dùng ⇄).
 *
 * @param array $legs Kết quả mxt_booking_legs().
 * @return string
 */
function mxt_booking_route_label( array $legs ) {
	if ( ! $legs ) {
		return '';
	}
	$out  = $legs[0]['day'];
	$from = mxt_airport( $out['origin'] );
	$to   = mxt_airport( $out['destination'] );
	$sep  = count( $legs ) > 1 ? ' ⇄ ' : ' → ';
	return ( $from ? $from['city'] : $out['origin'] ) . $sep . ( $to ? $to['city'] : $out['destination'] );
}

/**
 * Mô tả một chiều: "15/12/2026 · SM101 · 06:15 HAN → 08:20 SGN · Phổ thông".
 *
 * @param array $leg Phần tử của mxt_booking_legs().
 * @return string
 */
function mxt_booking_leg_label( array $leg ) {
	$cabins = mxt_cabins();
	$day    = $leg['day'];
	return mxt_format_date( $day['flight_date'] ) . ' · ' . $day['flight_no'] . ' · ' . $day['dep_time'] . ' ' . $day['origin'] . ' → ' . $day['arr_time'] . ' ' . $day['destination'] . ' · ' . ( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : $leg['cabin'] );
}

/**
 * URL trang xác nhận của một đặt chỗ (mã + chữ ký HMAC của mã; không dò được mã khác).
 *
 * @param array $booking Bản ghi (cần `ref`).
 * @param array $extra   Tham số thêm (vd `tai` => `pdf`).
 * @return string Rỗng nếu chưa có mã.
 */
function mxt_booking_view_url( array $booking, array $extra = array() ) {
	if ( ! Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
		return '';
	}
	return add_query_arg(
		array_merge(
			array(
				'ma' => $booking['ref'],
				't'  => mxt_sign( 'ref', $booking['ref'] ),
			),
			$extra
		),
		mxt_page_url( 'xac-nhan' )
	);
}

/**
 * Xác nhận đặt chỗ sau khi thanh toán xong: lượt giữ → `confirmed`, đặt chỗ → `confirmed` + `paid_at`.
 * Lượt giữ đã hết hạn thì trả ghế và huỷ đặt chỗ (`expired`). Gọi lại nhiều lần an toàn.
 *
 * @param int    $booking_id Id đặt chỗ.
 * @param string $source     Nguồn (vd `order:123`) – ghi vào action để log.
 * @return array{ok: bool, code: string, changed: bool}
 */
function mxt_booking_confirm( $booking_id, $source = '' ) {
	$repo    = mxt_repository();
	$booking = $repo->find_booking( (int) $booking_id );
	if ( ! $booking ) {
		return array(
			'ok'      => false,
			'code'    => 'not_found',
			'changed' => false,
		);
	}
	if ( 'confirmed' === $booking['status'] ) {
		return array(
			'ok'      => true,
			'code'    => '',
			'changed' => false,
		);
	}
	if ( 'pending' !== $booking['status'] ) {
		return array(
			'ok'      => false,
			'code'    => 'not_pending',
			'changed' => false,
		);
	}
	$holds = $repo->holds_for_booking( (int) $booking_id );
	$fail  = '' === (string) $booking['ref'] && '' === mxt_booking_assign_ref( (int) $booking_id ) ? 'storage_error' : '';
	if ( ! $holds ) {
		$fail = 'hold_not_found';
	}
	foreach ( $holds as $hold ) {
		if ( '' !== $fail ) {
			break;
		}
		$res = mxt_seat_service()->confirm( (int) $hold['id'] );
		if ( ! $res['ok'] ) {
			$fail = $res['code'];
		}
	}
	if ( '' !== $fail ) {
		mxt_booking_cancel( (int) $booking_id, 'expired' );
		return array(
			'ok'      => false,
			'code'    => $fail,
			'changed' => false,
		);
	}
	$changed = $repo->update_booking(
		(int) $booking_id,
		array(
			'status'  => 'confirmed',
			'paid_at' => mxt_now_utc(),
			'note'    => '',
		),
		'pending'
	);
	if ( $changed ) {
		/**
		 * Đặt chỗ vừa chuyển `confirmed` (đúng một lần): gửi email xác nhận + vé PDF (T16).
		 *
		 * @param int    $booking_id Id đặt chỗ.
		 * @param string $source     Nguồn.
		 */
		do_action( 'mxt_booking_confirmed', (int) $booking_id, (string) $source );
	}
	return array(
		'ok'      => true,
		'code'    => '',
		'changed' => $changed,
	);
}

/**
 * Huỷ đặt chỗ và trả ghế (đúng một lần). Lượt giữ `active` đã quá hạn → `expired`, còn lại → `released`.
 *
 * @param int    $booking_id Id đặt chỗ.
 * @param string $reason     expired|replaced|removed|cancelled|failed|refunded.
 * @return bool true nếu lời gọi này đã chuyển đặt chỗ sang `cancelled`.
 */
function mxt_booking_cancel( $booking_id, $reason ) {
	$repo    = mxt_repository();
	$booking = $repo->find_booking( (int) $booking_id );
	if ( ! $booking || 'cancelled' === $booking['status'] ) {
		return false;
	}
	$now = mxt_now_utc();
	foreach ( $repo->holds_for_booking( (int) $booking_id ) as $hold ) {
		if ( 'active' === $hold['status'] && (string) $hold['expires_at'] <= $now ) {
			mxt_seat_service()->expire( (int) $hold['id'] );
		} else {
			mxt_seat_service()->release( (int) $hold['id'] );
		}
	}
	$changed = $repo->update_booking(
		(int) $booking_id,
		array(
			'status' => 'cancelled',
			'note'   => sanitize_key( $reason ),
		),
		(string) $booking['status']
	);
	if ( $changed ) {
		/**
		 * Đặt chỗ vừa bị huỷ (ghế đã trả).
		 *
		 * @param int    $booking_id Id đặt chỗ.
		 * @param string $reason     Lý do.
		 * @param string $from       Trạng thái trước khi huỷ (pending|confirmed).
		 */
		do_action( 'mxt_booking_cancelled', (int) $booking_id, (string) $reason, (string) $booking['status'] );
	}
	return $changed;
}

/**
 * Khách chọn chuyển khoản: giữ ghế thêm (mặc định 4 giờ, SEC-MXT-02) để kịp chuyển tiền và chờ quản trị xác nhận.
 * Chỉ gia hạn khi email/IP chưa có đặt chỗ chuyển khoản khác đang chờ và ghế giữ cho chuyển khoản trên mỗi
 * chuyến-ngày không vượt trần (mxt_booking_transfer_block()); không đạt thì giữ nguyên hạn 15 phút.
 *
 * @param int         $booking_id Id đặt chỗ.
 * @param string|null $reason     Ra: mã lý do khi không gia hạn (`invalid` | `transfer_contact` | `transfer_cap`).
 * @return string Hạn mới UTC, rỗng nếu không gia hạn.
 */
function mxt_booking_await_transfer( $booking_id, &$reason = null ) {
	$repo    = mxt_repository();
	$booking = $repo->find_booking( (int) $booking_id );
	$reason  = '';
	if ( ! $booking || ! mxt_booking_hold_valid( $booking ) ) {
		$reason = 'invalid';
		return '';
	}
	if ( 'await_transfer' === (string) $booking['note'] ) {
		return (string) $booking['hold_expires_at'];
	}
	$reason = mxt_booking_transfer_block( $booking );
	if ( '' !== $reason ) {
		return '';
	}
	/**
	 * Thời gian giữ chỗ (giây) khi chọn chuyển khoản.
	 *
	 * @param int $seconds Mặc định 14400 (4 giờ).
	 */
	$seconds = max( 900, (int) apply_filters( 'mxt_transfer_hold_seconds', MXT_TRANSFER_HOLD_SECONDS ) );
	$expires = mxt_now_utc( $seconds );
	$repo->extend_active_holds( (int) $booking_id, $expires );
	$repo->update_booking(
		(int) $booking_id,
		array(
			'hold_expires_at' => $expires,
			'note'            => 'await_transfer',
		),
		'pending'
	);
	return $expires;
}

/**
 * Giờ Việt Nam từ chuỗi UTC: "14:50, 04/12/2026".
 *
 * @param string $utc `Y-m-d H:i:s` UTC.
 * @return string
 */
function mxt_format_utc_local( $utc ) {
	if ( ! is_string( $utc ) || '' === $utc ) {
		return '';
	}
	try {
		$dt = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return '';
	}
	return $dt->setTimezone( mxt_timezone() )->format( 'H:i, d/m/Y' );
}
