<?php
/**
 * Email tiếng Việt báo khách khi đặt chỗ được HOÀN TIỀN (một phần / toàn phần) hoặc bị HUỶ (QC r1 BUG-008).
 *
 * Quyết định (ghi trong BUILD-LOG):
 * - Email gốc của WooCommerce cho khách (hoàn tiền, huỷ, hoàn tất…) vẫn TẮT (woo-config.php); plugin tự gửi email
 *   tiếng Việt cùng bố cục với email xác nhận, nên không có email trùng.
 * - Hoàn tiền (`woocommerce_order_refunded`): luôn gửi – thao tác chỉ do quản trị/cổng thanh toán tạo. Hoàn toàn phần
 *   làm đặt chỗ bị huỷ (lý do `refunded`): email hoàn tiền nói luôn việc huỷ, không gửi thêm email huỷ.
 * - Huỷ (`mxt_booking_cancelled`): chỉ gửi khi đặt chỗ ĐÃ XÁC NHẬN trước đó (khách đã nhận email xác nhận), hoặc khi
 *   quản trị huỷ trong trang quản trị. Đặt chỗ chưa thanh toán hết hạn / bị thay / khách tự huỷ đơn chờ thanh toán:
 *   không gửi – để form công khai không thể dùng để gửi mail tới địa chỉ tùy ý (bài học CR-01).
 * - Đơn "hoàn tất" (completed): không gửi email riêng – khách đã nhận email xác nhận + vé PDF khi đặt chỗ `confirmed`.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bố cục HTML chung cho email trạng thái (cùng phong cách email xác nhận).
 *
 * @param array $d     Dữ liệu mxt_email_data().
 * @param array $email {title, badge, badge_color, badge_bg, intro[], rows[label => value], note}.
 * @return string
 */
function mxt_email_status_html( array $d, array $email ) {
	$c  = 'font-family:Arial,Helvetica,sans-serif;color:#0B2545;';
	$h  = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>' . esc_html( $email['title'] ) . '</title></head><body style="margin:0;background:#F5F9FE;' . $c . '">';
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F9FE"><tr><td align="center" style="padding:24px 12px">';
	$h .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border:1px solid #D5E2F0;border-radius:12px">';
	$h .= '<tr><td style="padding:20px 24px;border-bottom:3px solid #0B66C3;font-size:22px;font-weight:bold">Mây Xanh <span style="color:#0B66C3">Travel</span></td></tr>';
	$h .= '<tr><td style="padding:10px 24px;background:#FFF3E0;color:#7A4100;font-weight:bold;text-align:center">' . esc_html__( 'Website demo — vé không có giá trị sử dụng', 'mxt' ) . '</td></tr>';
	$h .= '<tr><td style="padding:24px">';
	/* translators: %s: tên người liên hệ. */
	$h .= '<p style="margin:0 0 12px;font-size:16px">' . esc_html( sprintf( __( 'Chào %s,', 'mxt' ), $d['name'] ) ) . '</p>';
	foreach ( $email['intro'] as $line ) {
		$h .= '<p style="margin:0 0 12px;font-size:16px">' . esc_html( $line ) . '</p>';
	}
	$h .= '<p style="margin:8px 0 0;font-size:13px;color:#4A5D73;text-transform:uppercase">' . esc_html__( 'Mã đặt chỗ', 'mxt' ) . '</p>';
	$h .= '<p style="margin:4px 0 8px;font-size:32px;font-weight:bold;letter-spacing:6px">' . esc_html( $d['ref'] ) . '</p>';
	$h .= '<p style="margin:0 0 20px"><span style="display:inline-block;padding:4px 12px;border-radius:999px;background:' . esc_attr( $email['badge_bg'] ) . ';color:' . esc_attr( $email['badge_color'] ) . ';font-weight:bold">' . esc_html( $email['badge'] ) . '</span></p>';
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:16px;margin:0 0 16px">';
	foreach ( $email['rows'] as $label => $value ) {
		$h .= '<tr><td style="padding:6px 12px 6px 0;color:#4A5D73;vertical-align:top;border-bottom:1px solid #E3EAF3">' . esc_html( $label ) . '</td><td style="padding:6px 0;text-align:right;font-weight:bold;border-bottom:1px solid #E3EAF3">' . esc_html( $value ) . '</td></tr>';
	}
	$h .= '</table>';
	if ( '' !== $email['note'] ) {
		$h .= '<p style="margin:0 0 16px;font-size:15px;color:#4A5D73">' . esc_html( $email['note'] ) . '</p>';
	}
	if ( '' !== $d['view'] ) {
		$h .= '<p style="margin:8px 0"><a href="' . esc_url( $d['view'] ) . '" style="display:inline-block;padding:12px 20px;background:#0B66C3;color:#FFFFFF;font-weight:bold;text-decoration:none;border-radius:8px">' . esc_html__( 'Xem đặt chỗ', 'mxt' ) . '</a></p>';
	}
	$h .= '<p style="margin:0 0 16px;font-size:15px"><a href="' . esc_url( $d['lookup'] ) . '" style="color:#0B66C3">' . esc_html__( 'Tra cứu đặt chỗ bằng mã và email', 'mxt' ) . '</a></p>';
	$h .= '<p style="margin:0;font-size:14px;color:#4A5D73">' . esc_html( sprintf( /* translators: 1: hotline, 2: giờ làm việc. */ __( 'Cần hỗ trợ? Gọi %1$s, %2$s.', 'mxt' ), mxt_site_setting( 'phone' ), mxt_site_setting( 'hours' ) ) ) . '</p>';
	$h .= '</td></tr><tr><td style="padding:16px 24px;background:#0B2545;color:#E3EDF9;font-size:13px">© Mây Xanh Travel · ' . esc_html__( 'Website demo — vé không có giá trị sử dụng', 'mxt' ) . '</td></tr></table></td></tr></table></body></html>';
	return $h;
}

/**
 * Bản text của email trạng thái.
 *
 * @param array $d     Dữ liệu mxt_email_data().
 * @param array $email Như mxt_email_status_html().
 * @return string
 */
function mxt_email_status_text( array $d, array $email ) {
	/* translators: %s: tên người liên hệ. */
	$lines   = array( sprintf( __( 'Chào %s,', 'mxt' ), $d['name'] ), '' );
	$lines   = array_merge( $lines, $email['intro'] );
	$lines[] = '';
	$lines[] = __( 'Mã đặt chỗ', 'mxt' ) . ': ' . $d['ref'];
	$lines[] = __( 'Trạng thái', 'mxt' ) . ': ' . $email['badge'];
	foreach ( $email['rows'] as $label => $value ) {
		$lines[] = $label . ': ' . $value;
	}
	if ( '' !== $email['note'] ) {
		$lines[] = '';
		$lines[] = $email['note'];
	}
	$lines[] = '';
	if ( '' !== $d['view'] ) {
		$lines[] = __( 'Xem đặt chỗ', 'mxt' ) . ': ' . $d['view'];
	}
	$lines[] = __( 'Tra cứu đặt chỗ (mã + email)', 'mxt' ) . ': ' . $d['lookup'];
	$lines[] = '';
	$lines[] = __( 'Website demo — vé không có giá trị sử dụng.', 'mxt' );
	$lines[] = 'Mây Xanh Travel';
	return implode( "\n", $lines );
}

/**
 * Gửi một email trạng thái (HTML + text) tới email liên hệ của đặt chỗ.
 *
 * @param array  $booking Đặt chỗ.
 * @param string $subject Tiêu đề.
 * @param array  $email   Nội dung (xem mxt_email_status_html()).
 * @return bool
 */
function mxt_send_status_email( array $booking, $subject, array $email ) {
	if ( ! is_email( (string) $booking['contact_email'] ) || ! Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
		return false;
	}
	$data = mxt_email_data( $booking );
	$text = mxt_email_status_text( $data, $email );
	$hook = static function ( $phpmailer ) use ( $text ) {
		$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- thuộc tính của PHPMailer.
	};
	add_action( 'phpmailer_init', $hook );
	$ok = wp_mail(
		(string) $booking['contact_email'],
		$subject,
		mxt_email_status_html( $data, $email ),
		array( 'Content-Type: text/html; charset=UTF-8', mxt_mail_from_header() )
	);
	remove_action( 'phpmailer_init', $hook );
	return (bool) $ok;
}

/**
 * Email hoàn tiền (một phần hoặc toàn phần) cho khách.
 *
 * @param int $order_id  Id đơn WooCommerce.
 * @param int $refund_id Id bản ghi hoàn tiền.
 * @return bool
 */
function mxt_send_refund_email( $order_id, $refund_id ) {
	if ( ! function_exists( 'wc_get_order' ) || ! class_exists( 'Mxt_Woo_Bridge' ) ) {
		return false;
	}
	$order  = wc_get_order( (int) $order_id );
	$refund = wc_get_order( (int) $refund_id );
	if ( ! $order instanceof WC_Order || ! $refund instanceof WC_Order_Refund || (int) $refund->get_parent_id() !== (int) $order->get_id() ) {
		return false;
	}
	if ( $refund->get_meta( '_mxt_refund_mailed' ) ) {
		return false;
	}
	$booking_id = Mxt_Woo_Bridge::order_booking_id( $order );
	$booking    = $booking_id ? mxt_repository()->find_booking( $booking_id ) : null;
	if ( ! $booking || (int) $booking['order_id'] !== (int) $order->get_id() ) {
		return false;
	}
	$amount   = (int) round( (float) $refund->get_amount() );
	$refunded = (int) round( (float) $order->get_total_refunded() );
	$total    = (int) round( (float) $order->get_total() );
	$full     = $refunded >= $total || 'cancelled' === $booking['status'];
	$reason   = sanitize_text_field( (string) $refund->get_reason() );
	$rows     = array(
		__( 'Hành trình', 'mxt' )              => mxt_booking_route_label( mxt_booking_legs( $booking ) ),
		__( 'Số tiền hoàn lần này', 'mxt' )    => mxt_format_vnd( $amount ),
		__( 'Tổng đã hoàn', 'mxt' )            => mxt_format_vnd( $refunded ),
		__( 'Tổng thanh toán của đơn', 'mxt' ) => mxt_format_vnd( $total ),
	);
	if ( '' !== $reason ) {
		$rows[ __( 'Lý do', 'mxt' ) ] = $reason;
	}
	$email   = array(
		'title'       => $full ? __( 'Đã hoàn tiền và huỷ đặt chỗ', 'mxt' ) : __( 'Hoàn tiền một phần', 'mxt' ),
		'badge'       => $full ? __( 'Đã hoàn tiền · Đã huỷ', 'mxt' ) : __( 'Đã hoàn một phần · Vẫn giữ chỗ', 'mxt' ),
		'badge_color' => $full ? '#A32014' : '#7A4100',
		'badge_bg'    => $full ? '#FDECEA' : '#FFF3E0',
		'intro'       => $full
			? array(
				/* translators: 1: số tiền, 2: mã đặt chỗ. */
				sprintf( __( 'Mây Xanh Travel đã hoàn %1$s cho đặt chỗ %2$s. Đặt chỗ đã được huỷ và ghế đã trả lại cho chuyến bay; vé điện tử gửi trước đó không còn hiệu lực.', 'mxt' ), mxt_format_vnd( $amount ), $booking['ref'] ),
			)
			: array(
				/* translators: 1: số tiền, 2: mã đặt chỗ. */
				sprintf( __( 'Mây Xanh Travel đã hoàn %1$s cho đặt chỗ %2$s. Đặt chỗ của bạn vẫn giữ nguyên, vé điện tử đã gửi vẫn dùng như trước.', 'mxt' ), mxt_format_vnd( $amount ), $booking['ref'] ),
			),
		'rows'        => $rows,
		'note'        => __( 'Tiền hoàn về phương thức thanh toán ban đầu, thường trong 5–7 ngày làm việc. Đây là website demo: không có giao dịch thật.', 'mxt' ),
	);
	$subject = $full
		/* translators: 1: mã đặt chỗ, 2: số tiền. */
		? sprintf( __( '[Mây Xanh Travel] Đã hoàn tiền và huỷ đặt chỗ %1$s – %2$s', 'mxt' ), $booking['ref'], mxt_format_vnd( $amount ) )
		/* translators: 1: mã đặt chỗ, 2: số tiền. */
		: sprintf( __( '[Mây Xanh Travel] Hoàn tiền một phần đặt chỗ %1$s – %2$s', 'mxt' ), $booking['ref'], mxt_format_vnd( $amount ) );
	$ok = mxt_send_status_email( $booking, $subject, $email );
	if ( $ok ) {
		$refund->update_meta_data( '_mxt_refund_mailed', 1 );
		$refund->save_meta_data();
		$order->add_order_note( __( 'Đã gửi email hoàn tiền tiếng Việt cho khách.', 'mxt' ) );
	}
	return $ok;
}

/**
 * Hook `woocommerce_order_refunded` → email hoàn tiền.
 *
 * @param int $order_id  Id đơn.
 * @param int $refund_id Id hoàn tiền.
 * @return void
 */
function mxt_core_on_order_refunded( $order_id, $refund_id ) {
	mxt_send_refund_email( (int) $order_id, (int) $refund_id );
}
add_action( 'woocommerce_order_refunded', 'mxt_core_on_order_refunded', 10, 2 );

/**
 * Email báo huỷ đặt chỗ.
 *
 * @param int $booking_id Id đặt chỗ (đã `cancelled`).
 * @return bool
 */
function mxt_send_cancellation_email( $booking_id ) {
	$booking = mxt_repository()->find_booking( (int) $booking_id );
	if ( ! $booking || 'cancelled' !== $booking['status'] ) {
		return false;
	}
	$email = array(
		'title'       => __( 'Đặt chỗ đã huỷ', 'mxt' ),
		'badge'       => mxt_booking_status_label( 'cancelled' ),
		'badge_color' => '#A32014',
		'badge_bg'    => '#FDECEA',
		'intro'       => array(
			/* translators: %s: mã đặt chỗ. */
			sprintf( __( 'Đặt chỗ %s đã được huỷ, ghế đã trả lại cho chuyến bay.', 'mxt' ), $booking['ref'] ),
			mxt_booking_cancel_reason( (string) $booking['note'] ),
		),
		'rows'        => array(
			__( 'Hành trình', 'mxt' )   => mxt_booking_route_label( mxt_booking_legs( $booking ) ),
			__( 'Hành khách', 'mxt' )   => mxt_booking_pax_label( $booking ),
			__( 'Tổng đặt chỗ', 'mxt' ) => mxt_format_vnd( $booking['grand_total'] ),
		),
		'note'        => __( 'Nếu bạn đã thanh toán, Mây Xanh sẽ hoàn tiền và gửi email xác nhận số tiền hoàn. Đây là website demo: không có giao dịch thật.', 'mxt' ),
	);
	/* translators: %s: mã đặt chỗ. */
	return mxt_send_status_email( $booking, sprintf( __( '[Mây Xanh Travel] Đặt chỗ %s đã huỷ', 'mxt' ), $booking['ref'] ), $email );
}

/**
 * Hook `mxt_booking_cancelled` → email huỷ (chỉ đặt chỗ đã xác nhận, hoặc quản trị huỷ; không gửi khi huỷ do hoàn
 * tiền vì email hoàn tiền đã báo).
 *
 * @param int    $booking_id Id đặt chỗ.
 * @param string $reason     Lý do huỷ.
 * @param string $from       Trạng thái trước khi huỷ.
 * @return void
 */
function mxt_core_on_booking_cancelled( $booking_id, $reason = '', $from = '' ) {
	if ( 'refunded' === $reason ) {
		return;
	}
	$by_admin = is_admin() && ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) );
	if ( 'confirmed' !== $from && ! $by_admin ) {
		return;
	}
	mxt_send_cancellation_email( (int) $booking_id );
}
add_action( 'mxt_booking_cancelled', 'mxt_core_on_booking_cancelled', 20, 3 );
