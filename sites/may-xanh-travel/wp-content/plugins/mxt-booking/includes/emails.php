<?php
/**
 * Email tiếng Việt (T16) qua wp_mail – ở local mọi email bị mail-catcher ghi ra runtime/mail/<slug>/, không gửi đi.
 *
 * - Email xác nhận cho khách: CHỈ gửi khi đặt chỗ chuyển `confirmed` (action `mxt_booking_confirmed`, đúng một lần),
 *   HTML + bản text (multipart/alternative), kèm vé PDF. Chuyển khoản (`pending`) không gửi cho tới khi quản trị
 *   xác nhận thanh toán – tránh dùng form để gửi mail tới địa chỉ bất kỳ (bài học CR-01).
 * - Email báo quản trị "[Mây Xanh Travel] Đặt chỗ mới <mã>" khi khách đặt xong (cross-site #5).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Header From của email plugin (địa chỉ gửi của cửa hàng, tên "Mây Xanh Travel").
 *
 * @return string
 */
function mxt_mail_from_header() {
	$from = sanitize_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
	if ( '' === $from || ! is_email( $from ) ) {
		$from = sanitize_email( (string) get_option( 'admin_email' ) );
	}
	return 'From: Mây Xanh Travel <' . $from . '>';
}

/**
 * Dữ liệu chung cho email xác nhận.
 *
 * @param array $booking Đặt chỗ.
 * @return array
 */
function mxt_email_data( array $booking ) {
	$legs   = mxt_booking_legs( $booking );
	$cabins = mxt_cabins();
	$types  = mxt_pax_type_meta();
	$rows   = array();
	foreach ( $legs as $leg ) {
		$day     = $leg['day'];
		$airline = mxt_airline_by_id( $day['airline_id'] );
		$rows[]  = array(
			'title' => ( 'out' === $leg['type'] ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ) ) . ' · ' . mxt_format_date_long( $day['flight_date'] ),
			'route' => $day['dep_time'] . ' ' . mxt_airport_label( $day['origin'] ) . ' → ' . $day['arr_time'] . ' ' . mxt_airport_label( $day['destination'] ),
			'meta'  => ( $airline ? $airline['name'] . ' ' : '' ) . $day['flight_no'] . ' · ' . ( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : '' ) . ' · ' . mxt_format_duration( $day['duration_min'] ),
		);
	}
	$pax = array();
	foreach ( mxt_booking_passengers( $booking ) as $p ) {
		$pax[] = $p['name'] . ' – ' . ( isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ][0] : '' ) . ( mxt_is_ymd( $p['dob'] ) ? ' – ' . mxt_format_date( $p['dob'] ) : '' );
	}
	return array(
		'ref'      => (string) $booking['ref'],
		'name'     => (string) $booking['contact_name'],
		'status'   => mxt_booking_status_label( (string) $booking['status'] ),
		'route'    => mxt_booking_route_label( $legs ),
		'legs'     => $rows,
		'pax'      => $pax,
		'subtotal' => mxt_format_vnd( (int) $booking['fare_total'] + (int) $booking['tax_total'] ),
		'discount' => (int) $booking['discount_total'] > 0 ? mxt_format_vnd( -1 * (int) $booking['discount_total'] ) : '',
		'promo'    => (int) $booking['discount_total'] > 0 ? mxt_booking_promo_label( $booking ) : '',
		'total'    => mxt_format_vnd( $booking['grand_total'] ),
		'view'     => mxt_booking_view_url( $booking ),
		'lookup'   => mxt_page_url( 'tra-cuu-dat-cho' ),
	);
}

/**
 * Bản text của email xác nhận.
 *
 * @param array $d Dữ liệu mxt_email_data().
 * @return string
 */
function mxt_email_confirmation_text( array $d ) {
	$lines   = array();
	$lines[] = sprintf( 'Chào %s,', $d['name'] );
	$lines[] = '';
	$lines[] = 'Đặt chỗ của bạn tại Mây Xanh Travel đã được xác nhận. Vé điện tử (PDF) đính kèm email này.';
	$lines[] = '';
	$lines[] = 'Mã đặt chỗ: ' . $d['ref'];
	$lines[] = 'Trạng thái: ' . $d['status'];
	$lines[] = 'Hành trình: ' . $d['route'];
	foreach ( $d['legs'] as $leg ) {
		$lines[] = '';
		$lines[] = $leg['title'];
		$lines[] = '  ' . $leg['route'];
		$lines[] = '  ' . $leg['meta'];
	}
	$lines[] = '';
	$lines[] = 'Hành khách:';
	foreach ( $d['pax'] as $i => $p ) {
		$lines[] = '  ' . ( $i + 1 ) . '. ' . $p;
	}
	$lines[] = '';
	$lines[] = 'Vé và thuế phí: ' . $d['subtotal'];
	if ( '' !== $d['discount'] ) {
		$lines[] = $d['promo'] . ': ' . $d['discount'];
	}
	$lines[] = 'Tổng thanh toán: ' . $d['total'] . ' (đã gồm thuế phí)';
	$lines[] = '';
	$lines[] = 'Xem đặt chỗ: ' . $d['view'];
	$lines[] = 'Tra cứu đặt chỗ (mã + email): ' . $d['lookup'];
	$lines[] = '';
	$lines[] = 'Có mặt tại sân bay trước giờ khởi hành 90 phút, mang theo CCCD/hộ chiếu.';
	$lines[] = 'Website demo — vé không có giá trị sử dụng.';
	$lines[] = 'Mây Xanh Travel';
	return implode( "\n", $lines );
}

/**
 * Bản HTML của email xác nhận (bảng + style nội tuyến cho trình đọc email).
 *
 * @param array $d Dữ liệu mxt_email_data().
 * @return string
 */
function mxt_email_confirmation_html( array $d ) {
	$c  = 'font-family:Arial,Helvetica,sans-serif;color:#0B2545;';
	$h  = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>' . esc_html( 'Xác nhận đặt chỗ ' . $d['ref'] ) . '</title></head><body style="margin:0;background:#F5F9FE;' . $c . '">';
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F9FE"><tr><td align="center" style="padding:24px 12px">';
	$h .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border:1px solid #D5E2F0;border-radius:12px">';
	$h .= '<tr><td style="padding:20px 24px;border-bottom:3px solid #0B66C3;font-size:22px;font-weight:bold">Mây Xanh <span style="color:#0B66C3">Travel</span></td></tr>';
	$h .= '<tr><td style="padding:10px 24px;background:#FFF3E0;color:#7A4100;font-weight:bold;text-align:center">' . esc_html__( 'Website demo — vé không có giá trị sử dụng', 'mxt' ) . '</td></tr>';
	$h .= '<tr><td style="padding:24px">';
	/* translators: %s: tên người liên hệ. */
	$h .= '<p style="margin:0 0 12px;font-size:16px">' . esc_html( sprintf( __( 'Chào %s,', 'mxt' ), $d['name'] ) ) . '</p>';
	$h .= '<p style="margin:0 0 16px;font-size:16px">' . esc_html__( 'Đặt chỗ của bạn đã được xác nhận. Vé điện tử (PDF) đính kèm email này.', 'mxt' ) . '</p>';
	$h .= '<p style="margin:0;font-size:13px;color:#4A5D73;text-transform:uppercase">' . esc_html__( 'Mã đặt chỗ', 'mxt' ) . '</p>';
	$h .= '<p style="margin:4px 0 8px;font-size:32px;font-weight:bold;letter-spacing:6px">' . esc_html( $d['ref'] ) . '</p>';
	$h .= '<p style="margin:0 0 20px"><span style="display:inline-block;padding:4px 12px;border-radius:999px;background:#E6F4EA;color:#176B36;font-weight:bold">' . esc_html( $d['status'] ) . '</span></p>';
	foreach ( $d['legs'] as $leg ) {
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;border:1px solid #D5E2F0">';
		$h .= '<tr><td style="padding:8px 12px;background:#E8F2FC;font-weight:bold">' . esc_html( $leg['title'] ) . '</td></tr>';
		$h .= '<tr><td style="padding:10px 12px;font-size:16px"><strong>' . esc_html( $leg['route'] ) . '</strong><br><span style="color:#4A5D73">' . esc_html( $leg['meta'] ) . '</span></td></tr></table>';
	}
	$h .= '<p style="margin:20px 0 6px;font-weight:bold;font-size:16px">' . esc_html__( 'Hành khách', 'mxt' ) . '</p><ol style="margin:0 0 20px;padding-left:20px">';
	foreach ( $d['pax'] as $p ) {
		$h .= '<li style="margin:2px 0">' . esc_html( $p ) . '</li>';
	}
	$h .= '</ol><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:16px">';
	$h .= '<tr><td style="padding:4px 0;color:#4A5D73">' . esc_html__( 'Vé và thuế phí', 'mxt' ) . '</td><td style="padding:4px 0;text-align:right">' . esc_html( $d['subtotal'] ) . '</td></tr>';
	if ( '' !== $d['discount'] ) {
		$h .= '<tr><td style="padding:4px 0;color:#176B36">' . esc_html( $d['promo'] ) . '</td><td style="padding:4px 0;text-align:right;color:#176B36">' . esc_html( $d['discount'] ) . '</td></tr>';
	}
	$h .= '<tr><td style="padding:10px 0 4px;border-top:2px solid #0B2545;font-weight:bold">' . esc_html__( 'Tổng thanh toán (đã gồm thuế phí)', 'mxt' ) . '</td><td style="padding:10px 0 4px;border-top:2px solid #0B2545;text-align:right;font-size:22px;font-weight:bold">' . esc_html( $d['total'] ) . '</td></tr></table>';
	$h .= '<p style="margin:24px 0 8px"><a href="' . esc_url( $d['view'] ) . '" style="display:inline-block;padding:12px 20px;background:#FF8A00;color:#0B2545;font-weight:bold;text-decoration:none;border-radius:8px">' . esc_html__( 'Xem đặt chỗ và tải vé', 'mxt' ) . '</a></p>';
	$h .= '<p style="margin:0 0 16px;font-size:15px"><a href="' . esc_url( $d['lookup'] ) . '" style="color:#0B66C3">' . esc_html__( 'Tra cứu đặt chỗ bằng mã và email', 'mxt' ) . '</a></p>';
	$h .= '<p style="margin:0;font-size:14px;color:#4A5D73">' . esc_html__( 'Có mặt tại sân bay trước giờ khởi hành 90 phút, mang theo CCCD/hộ chiếu (trẻ em: giấy khai sinh).', 'mxt' ) . '</p>';
	$h .= '</td></tr><tr><td style="padding:16px 24px;background:#0B2545;color:#E3EDF9;font-size:13px">© Mây Xanh Travel · ' . esc_html__( 'Website demo — vé không có giá trị sử dụng', 'mxt' ) . '</td></tr></table></td></tr></table></body></html>';
	return $h;
}

/**
 * Gửi email xác nhận + vé PDF cho khách (chỉ khi đặt chỗ đã `confirmed`).
 *
 * @param int $booking_id Id đặt chỗ.
 * @return bool
 */
function mxt_send_booking_confirmation( $booking_id ) {
	$booking = mxt_repository()->find_booking( (int) $booking_id );
	if ( ! $booking || 'confirmed' !== $booking['status'] || ! is_email( (string) $booking['contact_email'] ) || ! Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
		return false;
	}
	$data = mxt_email_data( $booking );
	$text = mxt_email_confirmation_text( $data );
	$pdf  = Mxt_Ticket_Pdf::render( $booking );
	$file = Mxt_Ticket_Pdf::filename( $booking );
	$hook = static function ( $phpmailer ) use ( $text, $pdf, $file ) {
		$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- thuộc tính của PHPMailer.
		if ( '' !== $pdf ) {
			$phpmailer->addStringAttachment( $pdf, $file, 'base64', 'application/pdf' );
		}
	};
	/* translators: 1: mã đặt chỗ, 2: hành trình. */
	$subject = sprintf( __( '[Mây Xanh Travel] Xác nhận đặt chỗ %1$s – %2$s', 'mxt' ), $data['ref'], $data['route'] );
	add_action( 'phpmailer_init', $hook );
	$ok = wp_mail(
		(string) $booking['contact_email'],
		$subject,
		mxt_email_confirmation_html( $data ),
		array( 'Content-Type: text/html; charset=UTF-8', mxt_mail_from_header() )
	);
	remove_action( 'phpmailer_init', $hook );
	return (bool) $ok;
}

/**
 * Action `mxt_booking_confirmed` → email xác nhận.
 *
 * @param int $booking_id Id đặt chỗ.
 * @return void
 */
function mxt_core_on_booking_confirmed( $booking_id ) {
	mxt_send_booking_confirmation( (int) $booking_id );
}
add_action( 'mxt_booking_confirmed', 'mxt_core_on_booking_confirmed' );

/**
 * Báo quản trị có đặt chỗ mới (text): mã, trạng thái, hành trình, số khách, tổng, phương thức.
 *
 * @param int    $booking_id Id đặt chỗ.
 * @param string $method     Phương thức thanh toán.
 * @return bool
 */
function mxt_notify_admin_new_booking( $booking_id, $method = '' ) {
	$booking = mxt_repository()->find_booking( (int) $booking_id );
	if ( ! $booking ) {
		return false;
	}
	/**
	 * Người nhận email báo đặt chỗ mới.
	 *
	 * @param string $email Mặc định admin_email.
	 */
	$to   = sanitize_email( (string) apply_filters( 'mxt_booking_admin_recipient', get_option( 'admin_email' ) ) );
	$legs = mxt_booking_legs( $booking );
	if ( '' === $to ) {
		return false;
	}
	$lines = array(
		'Có đặt chỗ mới trên Mây Xanh Travel (website demo).',
		'',
		'Mã đặt chỗ: ' . $booking['ref'],
		'Trạng thái: ' . mxt_booking_status_label( (string) $booking['status'] ),
		'Hành trình: ' . mxt_booking_route_label( $legs ),
	);
	foreach ( $legs as $leg ) {
		$lines[] = '  ' . mxt_booking_leg_label( $leg );
	}
	$lines[] = 'Hành khách: ' . mxt_booking_pax_label( $booking );
	$lines[] = 'Người liên hệ: ' . $booking['contact_name'];
	$lines[] = 'Tổng: ' . mxt_format_vnd( $booking['grand_total'] );
	if ( '' !== $method ) {
		$lines[] = 'Thanh toán: ' . $method;
	}
	if ( ! empty( $booking['order_id'] ) ) {
		$lines[] = 'Đơn hàng: ' . admin_url( 'post.php?post=' . (int) $booking['order_id'] . '&action=edit' );
	}
	/* translators: %s: mã đặt chỗ. */
	$subject = sprintf( __( '[Mây Xanh Travel] Đặt chỗ mới %s', 'mxt' ), $booking['ref'] );
	return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), array( 'Content-Type: text/plain; charset=UTF-8', mxt_mail_from_header() ) );
}
add_action( 'mxt_booking_placed', 'mxt_notify_admin_new_booking', 10, 2 );
