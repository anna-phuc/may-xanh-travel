<?php
/**
 * Trang xác nhận `/xac-nhan/` – shortcode `[mxt_confirmation]` (T15) + tải vé PDF (T16).
 *
 * Truy cập bằng `?ma=<mã 6 ký tự>&t=<HMAC của mã>`; thiếu/sai chữ ký (kể cả đổi một ký tự) → HTTP 404 với thông báo
 * chung, không cho biết mã có tồn tại hay không (không dò được đặt chỗ của người khác). `&tai=pdf` tải vé PDF khi
 * đặt chỗ đã xác nhận. Trang chứa dữ liệu cá nhân: no-cache, noindex, Referrer-Policy same-origin.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trang đang xem là trang xác nhận (chứa shortcode)?
 *
 * @return bool
 */
function mxt_is_confirmation_page() {
	if ( ! is_page() ) {
		return false;
	}
	$post = get_post();
	return $post instanceof WP_Post && has_shortcode( (string) $post->post_content, 'mxt_confirmation' );
}

/**
 * Đặt chỗ theo tham số URL (mã + chữ ký HMAC). Kết quả nhớ trong request.
 *
 * @return array|null
 */
function mxt_confirmation_booking() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- liên kết dùng chữ ký HMAC của mã thay nonce.
	$ref = Mxt_Booking_Ref::normalize( mxt_input_string( $_GET, 'ma', 12 ) );
	$sig = mxt_input_string( $_GET, 't', 64 );
	// phpcs:enable
	$cache = null;
	if ( '' !== $ref && mxt_sign_ok( 'ref', $ref, $sig ) ) {
		$cache = mxt_repository()->find_booking_by_ref( $ref );
		// Liên kết hết hạn N ngày sau chuyến bay cuối (SEC-MXT-05): xử lý như liên kết sai (404, thông báo chung).
		if ( $cache && time() > mxt_confirmation_link_expires( $cache ) ) {
			$cache = null;
		}
	}
	return $cache;
}

/**
 * Hạn của liên kết `/xac-nhan/` (unix): cuối ngày của chuyến bay cuối + N ngày (filter `mxt_confirmation_link_days`,
 * mặc định 30). Hạn tính từ dữ liệu đặt chỗ nên áp cả cho liên kết đã gửi trước đây.
 *
 * @param array $booking Đặt chỗ.
 * @return int
 */
function mxt_confirmation_link_expires( array $booking ) {
	$last = '';
	foreach ( mxt_booking_legs( $booking ) as $leg ) {
		$date = isset( $leg['day']['flight_date'] ) ? (string) $leg['day']['flight_date'] : '';
		if ( mxt_is_ymd( $date ) && $date > $last ) {
			$last = $date;
		}
	}
	$days = max( 1, (int) apply_filters( 'mxt_confirmation_link_days', 30 ) );
	if ( '' === $last ) {
		$created = strtotime( (string) $booking['created_at'] . ' UTC' );
		return ( false === $created ? 0 : $created ) + $days * DAY_IN_SECONDS;
	}
	$end = date_create_immutable( $last . ' 23:59:59', mxt_timezone() );
	return ( $end ? $end->getTimestamp() : 0 ) + $days * DAY_IN_SECONDS;
}

/**
 * Hiện đủ dữ liệu cá nhân (ngày sinh, email) trên trang xác nhận chỉ trong N giờ đầu sau khi đặt
 * (filter `mxt_confirmation_full_hours`, mặc định 24); sau đó che bớt. Vé PDF vẫn đầy đủ (SEC-MXT-05).
 *
 * @param array $booking Đặt chỗ.
 * @return bool
 */
function mxt_confirmation_show_full( array $booking ) {
	$created = strtotime( (string) $booking['created_at'] . ' UTC' );
	$hours   = max( 0, (int) apply_filters( 'mxt_confirmation_full_hours', 24 ) );
	return false !== $created && time() <= $created + $hours * HOUR_IN_SECONDS;
}

/**
 * Che email: `n***@example.com`.
 *
 * @param string $email Email.
 * @return string
 */
function mxt_mask_email( $email ) {
	$email = (string) $email;
	$at    = strpos( $email, '@' );
	if ( false === $at || $at < 1 ) {
		return '***';
	}
	return mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
}

/**
 * Header bảo mật + 404 khi liên kết sai; stream vé PDF khi `tai=pdf`.
 *
 * @return void
 */
function mxt_core_confirmation_redirect() {
	if ( ! mxt_is_confirmation_page() ) {
		return;
	}
	nocache_headers();
	header( 'Referrer-Policy: same-origin' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
	$booking = mxt_confirmation_booking();
	if ( ! $booking ) {
		status_header( 404 );
		return;
	}
	// Đơn đã đặt xong: WooCommerce không còn "đơn chờ thanh toán" trong phiên.
	if ( function_exists( 'WC' ) && WC()->session && (int) WC()->session->get( 'order_awaiting_payment' ) === (int) $booking['order_id'] ) {
		WC()->session->set( 'order_awaiting_payment', null );
	}
	if ( 'pdf' === mxt_input_string( $_GET, 'tai', 5 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc, đã kiểm chữ ký.
		if ( 'confirmed' !== $booking['status'] ) {
			status_header( 404 );
			return;
		}
		$pdf = Mxt_Ticket_Pdf::render( $booking );
		if ( '' === $pdf ) {
			status_header( 500 );
			return;
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . Mxt_Ticket_Pdf::filename( $booking ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dữ liệu nhị phân PDF.
		exit;
	}
}
add_action( 'template_redirect', 'mxt_core_confirmation_redirect', 9 );

/**
 * Thông tin thanh toán từ đơn WooCommerce (nếu có): tên phương thức, mã cổng.
 *
 * @param array $booking Đặt chỗ.
 * @return array{method: string, gateway: string}
 */
function mxt_booking_payment_info( array $booking ) {
	$info = array(
		'method'  => '',
		'gateway' => '',
	);
	if ( ! empty( $booking['order_id'] ) && function_exists( 'wc_get_order' ) ) {
		$order = wc_get_order( (int) $booking['order_id'] );
		if ( $order instanceof WC_Order ) {
			$info['method']  = (string) $order->get_payment_method_title();
			$info['gateway'] = (string) $order->get_payment_method();
		}
	}
	return $info;
}

/**
 * Tài khoản nhận chuyển khoản MẪU (từ cài đặt BACS; không phải tài khoản thật).
 *
 * @return array{bank: string, number: string, name: string}
 */
function mxt_transfer_account() {
	$account  = array(
		'bank'   => __( 'Ngân hàng Mẫu (demo)', 'mxt' ),
		'number' => '0123 456 789',
		'name'   => 'MAY XANH TRAVEL (DEMO)',
	);
	$accounts = get_option( 'woocommerce_bacs_accounts' );
	if ( is_array( $accounts ) && isset( $accounts[0] ) && is_array( $accounts[0] ) ) {
		foreach ( array(
			'bank'   => 'bank_name',
			'number' => 'account_number',
			'name'   => 'account_name',
		) as $key => $src ) {
			if ( ! empty( $accounts[0][ $src ] ) && is_string( $accounts[0][ $src ] ) ) {
				$account[ $key ] = $accounts[0][ $src ];
			}
		}
	}
	return $account;
}

/**
 * Nội dung chuyển khoản = "MXT <mã đặt chỗ>".
 *
 * @param array $booking Đặt chỗ.
 * @return string
 */
function mxt_transfer_memo( array $booking ) {
	return 'MXT ' . (string) $booking['ref'];
}

/**
 * Khối hướng dẫn chuyển khoản + VietQR MẪU.
 *
 * @param array $booking Đặt chỗ `pending`.
 * @return string
 */
function mxt_render_transfer_box( array $booking ) {
	$acc   = mxt_transfer_account();
	$html  = '<section class="mxt-card mxt-transfer" aria-labelledby="mxt-tr-h"><div class="mxt-card-h"><h2 id="mxt-tr-h">' . mxt_icon( 'qr-code' ) . esc_html__( 'Hướng dẫn chuyển khoản', 'mxt' ) . '</h2><span class="mxt-badge mxt-badge-warn">' . mxt_icon( 'clock' ) . esc_html__( 'Chờ thanh toán', 'mxt' ) . '</span></div>';
	$html .= '<div class="mxt-qr"><figure><img src="' . esc_url( MXT_BOOKING_URL . 'assets/img/vietqr-sample.svg' ) . '" width="160" height="160" alt="' . esc_attr__( 'Mã QR minh họa – mẫu, không quét được', 'mxt' ) . '"><figcaption>' . esc_html__( 'QR minh họa', 'mxt' ) . '</figcaption></figure><dl class="mxt-dl">';
	$html .= '<div class="r"><dt>' . esc_html__( 'Số tiền', 'mxt' ) . '</dt><dd class="mxt-price">' . esc_html( mxt_format_vnd( $booking['grand_total'] ) ) . '</dd></div>';
	$html .= '<div class="r"><dt>' . esc_html__( 'Nội dung', 'mxt' ) . '</dt><dd><strong data-mxt-memo>' . esc_html( mxt_transfer_memo( $booking ) ) . '</strong></dd></div>';
	/* translators: 1: số tài khoản mẫu, 2: tên ngân hàng mẫu. */
	$html .= '<div class="r"><dt>' . esc_html__( 'Tài khoản', 'mxt' ) . '</dt><dd>' . esc_html( sprintf( __( '%1$s (mẫu) · %2$s', 'mxt' ), $acc['number'], $acc['bank'] ) ) . '</dd></div>';
	$html .= '<div class="r"><dt>' . esc_html__( 'Chủ tài khoản', 'mxt' ) . '</dt><dd>' . esc_html( $acc['name'] ) . '</dd></div></dl></div>';
	/* translators: %s: hạn giữ chỗ. */
	$html .= '<p class="mxt-hint">' . esc_html( sprintf( __( 'Đây là mã QR và tài khoản MẪU của website demo: không quét được, không chuyển khoản thật. Chỗ được giữ đến %s.', 'mxt' ), mxt_format_utc_local( (string) $booking['hold_expires_at'] ) ) ) . '</p>';
	return $html . '</section>';
}

/**
 * Shortcode `[mxt_confirmation]`.
 *
 * @return string
 */
function mxt_core_confirmation_shortcode() {
	$booking = mxt_confirmation_booking();
	$html    = '<div class="mxt-ui mxt-wrap mxt-conf">';
	if ( ! $booking ) {
		return $html . mxt_render_steps( 4 ) . '<section class="mxt-card mxt-conf-status"><h1>' . esc_html__( 'Không tìm thấy đặt chỗ', 'mxt' ) . '</h1><p>' . esc_html__( 'Liên kết không hợp lệ hoặc đã hết hạn. Bạn có thể tra cứu bằng mã đặt chỗ và email.', 'mxt' ) . '</p><p class="mxt-conf-actions"><a class="mxt-btn mxt-btn-outline" href="' . esc_url( mxt_page_url( 'tra-cuu-dat-cho' ) ) . '">' . esc_html__( 'Tra cứu đặt chỗ', 'mxt' ) . '</a></p></section></div>';
	}
	$status  = (string) $booking['status'];
	$legs    = mxt_booking_legs( $booking );
	$payment = mxt_booking_payment_info( $booking );
	$cabins  = mxt_cabins();
	$types   = mxt_pax_type_meta();
	$titles  = array(
		'confirmed' => __( 'Đặt vé thành công', 'mxt' ),
		'pending'   => __( 'Đã giữ chỗ – chờ thanh toán', 'mxt' ),
		'cancelled' => __( 'Đặt chỗ đã huỷ', 'mxt' ),
	);
	$icons   = array(
		'confirmed' => 'check',
		'pending'   => 'clock',
		'cancelled' => 'close',
	);
	$badge   = array(
		'confirmed' => 'mxt-badge-ok',
		'pending'   => 'mxt-badge-warn',
		'cancelled' => 'mxt-badge-err',
	);
	// Đặt chỗ đã huỷ: luồng đặt vé đã dừng nên không hiện thanh 4 bước (QC r1 BUG-017).
	$html .= 'cancelled' === $status ? '' : mxt_render_steps( 4 );
	$full  = mxt_confirmation_show_full( $booking );
	$html .= '<section class="mxt-card mxt-conf-status is-' . esc_attr( $status ) . '"><span class="mxt-conf-ic">' . mxt_icon( isset( $icons[ $status ] ) ? $icons[ $status ] : 'info' ) . '</span>';
	$html .= '<h1>' . esc_html( isset( $titles[ $status ] ) ? $titles[ $status ] : '' ) . '</h1>';
	$html .= '<p class="mxt-muted">' . esc_html__( 'Mã đặt chỗ của bạn', 'mxt' ) . '</p><p class="mxt-ref" data-mxt-ref>' . esc_html( (string) $booking['ref'] ) . '</p>';
	$html .= '<p><span class="mxt-badge ' . esc_attr( isset( $badge[ $status ] ) ? $badge[ $status ] : '' ) . '" data-mxt-status="' . esc_attr( $status ) . '">' . esc_html( mxt_booking_status_label( $status ) ) . '</span></p>';
	if ( 'confirmed' === $status ) {
		/* translators: %s: email người liên hệ. */
		$html .= '<p class="mxt-conf-text">' . esc_html( sprintf( __( 'Vé điện tử đã được gửi tới %s. Hãy lưu mã đặt chỗ để tra cứu khi cần.', 'mxt' ), $full ? $booking['contact_email'] : mxt_mask_email( $booking['contact_email'] ) ) ) . '</p>';
		$html .= '<p class="mxt-conf-actions"><a class="mxt-btn mxt-btn-cta" href="' . esc_url( mxt_booking_view_url( $booking, array( 'tai' => 'pdf' ) ) ) . '" data-mxt-pdf>' . mxt_icon( 'download' ) . esc_html__( 'Tải vé PDF', 'mxt' ) . '</a> <a class="mxt-btn mxt-btn-outline" href="' . esc_url( mxt_page_url( 'tra-cuu-dat-cho' ) ) . '">' . esc_html__( 'Tra cứu đặt chỗ', 'mxt' ) . '</a></p>';
	} elseif ( 'pending' === $status ) {
		/* translators: %s: hạn giữ chỗ. */
		$html .= '<p class="mxt-conf-text">' . esc_html( sprintf( __( 'Mây Xanh đang giữ chỗ cho bạn đến %s. Vé điện tử được gửi qua email ngay khi thanh toán được xác nhận.', 'mxt' ), mxt_format_utc_local( (string) $booking['hold_expires_at'] ) ) ) . '</p>';
		$html .= '<p class="mxt-conf-actions"><a class="mxt-btn mxt-btn-outline" href="' . esc_url( mxt_page_url( 'tra-cuu-dat-cho' ) ) . '">' . esc_html__( 'Tra cứu đặt chỗ', 'mxt' ) . '</a></p>';
	} else {
		$html .= '<p class="mxt-conf-text">' . esc_html( mxt_booking_cancel_reason( (string) $booking['note'] ) ) . '</p>';
		$html .= '<p class="mxt-conf-actions"><a class="mxt-btn mxt-btn-cta" href="' . esc_url( mxt_page_url( 'tim-chuyen' ) ) . '">' . esc_html__( 'Tìm chuyến bay', 'mxt' ) . '</a></p>';
	}
	$html .= '</section><div class="mxt-layout"><div>';

	// Hành trình.
	$html .= '<section class="mxt-card" aria-labelledby="mxt-it-h"><h2 id="mxt-it-h">' . mxt_icon( 'plane' ) . esc_html__( 'Hành trình', 'mxt' ) . '</h2><ol class="mxt-timeline">';
	foreach ( $legs as $leg ) {
		$day     = $leg['day'];
		$airline = mxt_airline_by_id( $day['airline_id'] );
		$html   .= '<li><strong>' . esc_html( $day['dep_time'] . ' · ' . $day['origin'] . ' → ' . $day['arr_time'] . ' · ' . $day['destination'] ) . '</strong><span>' . esc_html( ( 'out' === $leg['type'] ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ) ) . ' · ' . mxt_format_date_long( $day['flight_date'] ) . ' · ' . ( $airline ? $airline['name'] . ' ' : '' ) . $day['flight_no'] . ' · ' . ( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : '' ) ) . '</span></li>';
	}
	$html .= '</ol></section>';

	// Hành khách.
	$html .= '<section class="mxt-card" aria-labelledby="mxt-px-h"><h2 id="mxt-px-h">' . mxt_icon( 'users' ) . esc_html__( 'Hành khách', 'mxt' ) . '</h2><table class="mxt-tbl mxt-tbl--stack"><thead><tr><th scope="col">' . esc_html__( 'Họ và tên', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Loại', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Ngày sinh', 'mxt' ) . '</th></tr></thead><tbody>';
	foreach ( mxt_booking_passengers( $booking ) as $p ) {
		$dob   = mxt_is_ymd( $p['dob'] ) ? mxt_format_date( $p['dob'] ) : '';
		$dob   = ( $full || '' === $dob ) ? $dob : substr( $dob, 0, 6 ) . '****';
		$html .= '<tr><td data-label="' . esc_attr__( 'Họ và tên', 'mxt' ) . '">' . esc_html( $p['name'] ) . '</td><td data-label="' . esc_attr__( 'Loại', 'mxt' ) . '">' . esc_html( isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ][0] : '' ) . '</td><td data-label="' . esc_attr__( 'Ngày sinh', 'mxt' ) . '">' . esc_html( $dob ) . '</td></tr>';
	}
	$html .= '</tbody></table></section>';

	if ( 'pending' === $status && 'bacs' === $payment['gateway'] ) {
		$html .= mxt_render_transfer_box( $booking );
	}
	$html .= '</div><div>';

	// Thanh toán.
	$html .= '<section class="mxt-card mxt-pay" aria-labelledby="mxt-pay-h"><h2 id="mxt-pay-h">' . esc_html__( 'Thanh toán', 'mxt' ) . '</h2><dl class="mxt-dl">';
	$html .= '<div class="r"><dt>' . esc_html__( 'Vé và thuế phí', 'mxt' ) . '</dt><dd>' . esc_html( mxt_format_vnd( (int) $booking['fare_total'] + (int) $booking['tax_total'] ) ) . '</dd></div>';
	if ( (int) $booking['discount_total'] > 0 ) {
		$html .= '<div class="r mxt-disc-r"><dt>' . esc_html( mxt_booking_promo_label( $booking ) ) . '</dt><dd>' . esc_html( mxt_format_vnd( -1 * (int) $booking['discount_total'] ) ) . '</dd></div>';
	}
	$html .= '</dl><div class="mxt-total"><span>' . esc_html__( 'Tổng cộng', 'mxt' ) . '<small>' . esc_html__( 'Đã gồm thuế phí', 'mxt' ) . '</small></span><strong class="mxt-price" data-mxt-total>' . esc_html( mxt_format_vnd( $booking['grand_total'] ) ) . '</strong></div>';
	if ( '' !== $payment['method'] ) {
		$when  = 'confirmed' === $status && ! empty( $booking['paid_at'] ) ? ', ' . __( 'lúc', 'mxt' ) . ' ' . mxt_format_utc_local( (string) $booking['paid_at'] ) : '';
		$html .= '<p class="mxt-hint">' . esc_html( $payment['method'] . $when . '.' ) . '</p>';
	}
	$html .= '</section></div></div></div>';
	return $html;
}
add_shortcode( 'mxt_confirmation', 'mxt_core_confirmation_shortcode' );
