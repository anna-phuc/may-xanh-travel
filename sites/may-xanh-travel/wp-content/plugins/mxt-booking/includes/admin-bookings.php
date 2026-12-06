<?php
/**
 * Trang quản trị "Mây Xanh" (T18): menu, danh sách + chi tiết đặt chỗ, xác nhận thanh toán chuyển khoản, huỷ.
 *
 * - Mọi trang và hành động cần `manage_options` (bảng `mxt_bookings` chứa dữ liệu cá nhân – PLAN mục 3 quy tắc 5).
 * - Hành động (xác nhận / huỷ) qua `admin-post.php` với nonce riêng theo hành động + id; sai nonce → 403.
 * - Đặt chỗ có đơn WooCommerce: đổi trạng thái ĐƠN (on-hold → processing, → cancelled); cầu nối (class-mxt-woo-bridge.php)
 *   chuyển tiếp sang đặt chỗ (xác nhận + email + PDF, hoặc huỷ + trả ghế đúng một lần). Không có đơn: gọi lõi trực tiếp.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Capability cho mọi trang/hành động của Mây Xanh. */
const MXT_ADMIN_CAP = 'manage_options';

/**
 * Đăng ký menu.
 *
 * @return void
 */
function mxt_admin_menu() {
	add_menu_page( __( 'Mây Xanh – Đặt chỗ', 'mxt' ), __( 'Mây Xanh', 'mxt' ), MXT_ADMIN_CAP, 'mxt-bookings', 'mxt_admin_bookings_page', 'dashicons-tickets-alt', 24 );
	add_submenu_page( 'mxt-bookings', __( 'Đặt chỗ', 'mxt' ), __( 'Đặt chỗ', 'mxt' ), MXT_ADMIN_CAP, 'mxt-bookings', 'mxt_admin_bookings_page' );
	add_submenu_page( 'mxt-bookings', __( 'Lịch bay theo ngày', 'mxt' ), __( 'Lịch bay', 'mxt' ), MXT_ADMIN_CAP, 'mxt-flight-days', 'mxt_admin_flight_days_page' );
	add_submenu_page( 'mxt-bookings', __( 'Xuất CSV đặt chỗ', 'mxt' ), __( 'Xuất CSV', 'mxt' ), MXT_ADMIN_CAP, 'mxt-export', 'mxt_admin_export_page' );
}
add_action( 'admin_menu', 'mxt_admin_menu' );

/**
 * CSS/JS nhỏ cho các trang Mây Xanh.
 *
 * @param string $hook Hook trang.
 * @return void
 */
function mxt_admin_assets( $hook ) {
	if ( false === strpos( (string) $hook, 'mxt-' ) ) {
		return;
	}
	$dir = MXT_BOOKING_DIR . 'assets/';
	wp_enqueue_style( 'mxt-admin', MXT_BOOKING_URL . 'assets/css/admin.css', array(), MXT_BOOKING_VERSION . '.' . filemtime( $dir . 'css/admin.css' ) );
	wp_enqueue_script( 'mxt-admin', MXT_BOOKING_URL . 'assets/js/admin.js', array(), MXT_BOOKING_VERSION . '.' . filemtime( $dir . 'js/admin.js' ), true );
}
add_action( 'admin_enqueue_scripts', 'mxt_admin_assets' );

/**
 * Dừng với 403 nếu người dùng hiện tại không có quyền.
 *
 * @return void
 */
function mxt_admin_require_cap() {
	if ( ! current_user_can( MXT_ADMIN_CAP ) ) {
		wp_die( esc_html__( 'Bạn không có quyền truy cập trang này.', 'mxt' ), esc_html__( 'Không có quyền', 'mxt' ), array( 'response' => 403 ) );
	}
}

/**
 * Hành động có làm được với đặt chỗ này không.
 *
 * - confirm: đặt chỗ `pending`, còn giữ ghế, đơn chuyển khoản (`bacs`) đang `on-hold`.
 * - cancel: đặt chỗ `pending` hoặc `confirmed`.
 *
 * @param array  $booking Bản ghi.
 * @param string $action  confirm|cancel.
 * @return bool
 */
function mxt_admin_booking_can( array $booking, $action ) {
	$status = (string) $booking['status'];
	if ( 'cancel' === $action ) {
		return in_array( $status, array( 'pending', 'confirmed' ), true );
	}
	if ( 'confirm' !== $action || 'pending' !== $status || empty( $booking['order_id'] ) ) {
		return false;
	}
	$order_id = (int) $booking['order_id'];
	return 'bacs' === get_post_meta( $order_id, '_payment_method', true ) && 'wc-on-hold' === get_post_status( $order_id ) && mxt_booking_hold_valid( $booking );
}

/**
 * URL hành động (admin-post, có nonce theo hành động + id).
 *
 * @param int    $booking_id Id.
 * @param string $action     confirm|cancel.
 * @return string
 */
function mxt_admin_booking_action_url( $booking_id, $action ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action'  => 'mxt_booking_action',
				'do'      => $action,
				'booking' => (int) $booking_id,
			),
			admin_url( 'admin-post.php' )
		),
		'mxt_booking_' . $action . '_' . (int) $booking_id
	);
}

/**
 * Thực hiện xác nhận thanh toán (chuyển khoản) – dùng chung cho handler và kiểm thử.
 *
 * @param int $booking_id Id.
 * @return bool true nếu đặt chỗ đã ở trạng thái `confirmed` sau thao tác.
 */
function mxt_admin_confirm_booking( $booking_id ) {
	$booking = mxt_repository()->find_booking( (int) $booking_id );
	if ( ! $booking || ! mxt_admin_booking_can( $booking, 'confirm' ) ) {
		return false;
	}
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $booking['order_id'] ) : false;
	if ( $order instanceof WC_Order ) {
		$order->update_status( 'processing', __( 'Quản trị xác nhận đã nhận chuyển khoản (website demo, không có tiền thật).', 'mxt' ) );
	} else {
		mxt_booking_confirm( (int) $booking_id, 'admin' );
	}
	$after = mxt_repository()->find_booking( (int) $booking_id );
	return $after && 'confirmed' === $after['status'];
}

/**
 * Thực hiện huỷ đặt chỗ (trả ghế đúng một lần).
 *
 * @param int $booking_id Id.
 * @return bool true nếu đặt chỗ đã ở trạng thái `cancelled` sau thao tác.
 */
function mxt_admin_cancel_booking( $booking_id ) {
	$booking = mxt_repository()->find_booking( (int) $booking_id );
	if ( ! $booking || ! mxt_admin_booking_can( $booking, 'cancel' ) ) {
		return false;
	}
	$order = ( ! empty( $booking['order_id'] ) && function_exists( 'wc_get_order' ) ) ? wc_get_order( (int) $booking['order_id'] ) : false;
	if ( $order instanceof WC_Order && ! $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) {
		$order->update_status( 'cancelled', __( 'Quản trị huỷ đặt chỗ – ghế đã trả lại.', 'mxt' ) );
	}
	$after = mxt_repository()->find_booking( (int) $booking_id );
	if ( $after && 'cancelled' !== $after['status'] ) {
		mxt_booking_cancel( (int) $booking_id, 'cancelled' );
		$after = mxt_repository()->find_booking( (int) $booking_id );
	}
	return $after && 'cancelled' === $after['status'];
}

/**
 * Handler `admin-post.php?action=mxt_booking_action` (GET từ row action hoặc POST từ trang chi tiết).
 *
 * @return void
 */
function mxt_admin_handle_booking_action() {
	mxt_admin_require_cap();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce kiểm bằng check_admin_referer ngay dưới, sau khi biết hành động + id.
	$action = mxt_input_string( $_REQUEST, 'do', 10 );
	$id     = absint( mxt_input_string( $_REQUEST, 'booking', 12 ) );
	$back   = mxt_input_string( $_REQUEST, 'back', 10 );
	// phpcs:enable
	if ( ! in_array( $action, array( 'confirm', 'cancel' ), true ) || ! $id ) {
		wp_die( esc_html__( 'Yêu cầu không hợp lệ.', 'mxt' ), esc_html__( 'Lỗi', 'mxt' ), array( 'response' => 400 ) );
	}
	check_admin_referer( 'mxt_booking_' . $action . '_' . $id );
	$ok  = 'confirm' === $action ? mxt_admin_confirm_booking( $id ) : mxt_admin_cancel_booking( $id );
	$msg = $ok ? ( 'confirm' === $action ? 'confirmed' : 'cancelled' ) : 'failed';
	$url = admin_url( 'admin.php?page=mxt-bookings' );
	if ( 'view' === $back ) {
		$url = add_query_arg( 'view', $id, $url );
	}
	wp_safe_redirect( add_query_arg( 'mxt_msg', $msg, $url ) );
	exit;
}
add_action( 'admin_post_mxt_booking_action', 'mxt_admin_handle_booking_action' );

/**
 * Thông báo sau hành động (mã cố định trên URL, không chứa dữ liệu).
 *
 * @return void
 */
function mxt_admin_print_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc mã thông báo trong danh sách trắng.
	$code     = mxt_input_string( $_GET, 'mxt_msg', 20 );
	$messages = array(
		'confirmed' => array( 'success', __( 'Đã xác nhận thanh toán. Khách nhận email xác nhận kèm vé PDF.', 'mxt' ) ),
		'cancelled' => array( 'success', __( 'Đã huỷ đặt chỗ và trả ghế.', 'mxt' ) ),
		'failed'    => array( 'error', __( 'Không thực hiện được: đặt chỗ đã đổi trạng thái hoặc đã hết hạn giữ chỗ.', 'mxt' ) ),
		'saved'     => array( 'success', __( 'Đã lưu giá và số ghế của chuyến bay.', 'mxt' ) ),
		'invalid'   => array( 'error', __( 'Chưa lưu: giá phải là số nguyên dương, số ghế là số nguyên không âm (0–999).', 'mxt' ) ),
	);
	if ( isset( $messages[ $code ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $messages[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ][1] ) . '</p></div>';
	}
}

/**
 * Trang "Đặt chỗ": danh sách hoặc chi tiết (`&view=<id>`).
 *
 * @return void
 */
function mxt_admin_bookings_page() {
	mxt_admin_require_cap();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc id để hiển thị.
	$view = absint( mxt_input_string( $_GET, 'view', 12 ) );
	if ( $view ) {
		mxt_admin_booking_detail( $view );
		return;
	}
	require_once MXT_BOOKING_DIR . 'includes/class-mxt-bookings-table.php';
	$table = new Mxt_Bookings_Table();
	$table->prepare_items();
	echo '<div class="wrap mxt-adm"><h1 class="wp-heading-inline">' . esc_html__( 'Đặt chỗ', 'mxt' ) . '</h1>';
	echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=mxt-export' ) ) . '">' . esc_html__( 'Xuất CSV', 'mxt' ) . '</a><hr class="wp-header-end">';
	mxt_admin_print_notice();
	echo '<p class="mxt-adm-demo">' . esc_html__( 'Website demo — vé không có giá trị sử dụng. "Xác nhận thanh toán" chỉ dành cho đơn chuyển khoản đang chờ; dữ liệu khách là dữ liệu thử.', 'mxt' ) . '</p>';
	$table->views();
	echo '<form method="get"><input type="hidden" name="page" value="mxt-bookings">';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- giữ bộ lọc trạng thái khi tìm.
	$status = mxt_input_string( $_GET, 'status', 12 );
	if ( in_array( $status, array( 'pending', 'confirmed', 'cancelled' ), true ) ) {
		echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
	}
	$table->search_box( __( 'Tìm mã / email / tên', 'mxt' ), 'mxt-booking' );
	$table->display();
	echo '</form></div>';
}

/**
 * Nút hành động dạng form POST (trang chi tiết).
 *
 * @param int    $id     Id.
 * @param string $action confirm|cancel.
 * @param string $label  Nhãn.
 * @param string $css_class  Class nút.
 * @param string $ask    Câu hỏi xác nhận.
 * @return string
 */
function mxt_admin_action_form( $id, $action, $label, $css_class, $ask ) {
	$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxt-adm-inline" data-mxt-confirm="' . esc_attr( $ask ) . '">';
	$html .= '<input type="hidden" name="action" value="mxt_booking_action"><input type="hidden" name="do" value="' . esc_attr( $action ) . '"><input type="hidden" name="booking" value="' . esc_attr( (string) (int) $id ) . '"><input type="hidden" name="back" value="view">';
	$html .= wp_nonce_field( 'mxt_booking_' . $action . '_' . (int) $id, '_wpnonce', true, false );
	return $html . '<button type="submit" class="button ' . esc_attr( $css_class ) . '">' . esc_html( $label ) . '</button></form>';
}

/**
 * Chi tiết một đặt chỗ.
 *
 * @param int $id Id.
 * @return void
 */
function mxt_admin_booking_detail( $id ) {
	$booking = mxt_repository()->find_booking( (int) $id );
	$list    = admin_url( 'admin.php?page=mxt-bookings' );
	echo '<div class="wrap mxt-adm">';
	if ( ! $booking ) {
		echo '<h1>' . esc_html__( 'Không tìm thấy đặt chỗ', 'mxt' ) . '</h1><p><a href="' . esc_url( $list ) . '">' . esc_html__( '← Danh sách đặt chỗ', 'mxt' ) . '</a></p></div>';
		return;
	}
	$status  = (string) $booking['status'];
	$payment = mxt_booking_payment_info( $booking );
	$cabins  = mxt_cabins();
	$types   = mxt_pax_type_meta();
	$genders = array(
		'M' => __( 'Nam', 'mxt' ),
		'F' => __( 'Nữ', 'mxt' ),
	);
	/* translators: %s: mã đặt chỗ. */
	echo '<h1 class="wp-heading-inline">' . esc_html( sprintf( __( 'Đặt chỗ %s', 'mxt' ), '' !== (string) $booking['ref'] ? $booking['ref'] : '#' . (int) $booking['id'] ) ) . '</h1> <span class="mxt-adm-badge is-' . esc_attr( $status ) . '">' . esc_html( mxt_booking_status_label( $status ) ) . '</span><hr class="wp-header-end">';
	mxt_admin_print_notice();
	echo '<p><a href="' . esc_url( $list ) . '">' . esc_html__( '← Danh sách đặt chỗ', 'mxt' ) . '</a></p>';

	echo '<div class="mxt-adm-actions">';
	if ( mxt_admin_booking_can( $booking, 'confirm' ) ) {
		echo mxt_admin_action_form( (int) $id, 'confirm', __( 'Xác nhận thanh toán', 'mxt' ), 'button-primary', __( 'Xác nhận đã nhận đủ tiền chuyển khoản? Khách sẽ nhận email xác nhận và vé PDF.', 'mxt' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_* trong hàm.
	}
	if ( mxt_admin_booking_can( $booking, 'cancel' ) ) {
		echo mxt_admin_action_form( (int) $id, 'cancel', __( 'Huỷ đặt chỗ', 'mxt' ), 'mxt-adm-danger', __( 'Huỷ đặt chỗ này và trả ghế? Thao tác không hoàn tác được.', 'mxt' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_* trong hàm.
	}
	echo '</div><div class="mxt-adm-grid"><div>';

	// Hành trình + lượt giữ chỗ.
	echo '<div class="postbox"><h2 class="hndle">' . esc_html__( 'Hành trình', 'mxt' ) . '</h2><div class="inside"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Chiều', 'mxt' ) . '</th><th>' . esc_html__( 'Chuyến bay', 'mxt' ) . '</th><th>' . esc_html__( 'Hạng', 'mxt' ) . '</th><th>' . esc_html__( 'Giữ chỗ', 'mxt' ) . '</th></tr></thead><tbody>';
	$hold_labels = array(
		'active'    => __( 'Đang giữ', 'mxt' ),
		'confirmed' => __( 'Đã chốt', 'mxt' ),
		'released'  => __( 'Đã trả ghế', 'mxt' ),
		'expired'   => __( 'Hết hạn (đã trả ghế)', 'mxt' ),
	);
	foreach ( mxt_booking_legs( $booking ) as $leg ) {
		$hold = $leg['hold'];
		echo '<tr><td>' . esc_html( 'out' === $leg['type'] ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ) ) . '</td><td>' . esc_html( mxt_booking_leg_label( $leg ) ) . '</td><td>' . esc_html( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : $leg['cabin'] ) . '</td><td>' . esc_html( ( isset( $hold_labels[ $hold['status'] ] ) ? $hold_labels[ $hold['status'] ] : $hold['status'] ) . ' · ' . (int) $hold['seats'] . ' ' . __( 'ghế', 'mxt' ) ) . '</td></tr>';
	}
	echo '</tbody></table></div></div>';

	// Hành khách.
	echo '<div class="postbox"><h2 class="hndle">' . esc_html__( 'Hành khách', 'mxt' ) . ' (' . esc_html( mxt_booking_pax_label( $booking ) ) . ')</h2><div class="inside"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Họ và tên', 'mxt' ) . '</th><th>' . esc_html__( 'Loại', 'mxt' ) . '</th><th>' . esc_html__( 'Ngày sinh', 'mxt' ) . '</th><th>' . esc_html__( 'Giới tính', 'mxt' ) . '</th></tr></thead><tbody>';
	foreach ( mxt_booking_passengers( $booking ) as $p ) {
		echo '<tr><td>' . esc_html( $p['name'] ) . '</td><td>' . esc_html( isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ][0] : $p['type'] ) . '</td><td>' . esc_html( mxt_is_ymd( $p['dob'] ) ? mxt_format_date( $p['dob'] ) : '' ) . '</td><td>' . esc_html( isset( $genders[ $p['gender'] ] ) ? $genders[ $p['gender'] ] : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div></div></div><div>';

	// Thông tin chung + tiền.
	$rows = array(
		__( 'Người liên hệ', 'mxt' )   => (string) $booking['contact_name'],
		__( 'Điện thoại', 'mxt' )      => (string) $booking['contact_phone'],
		__( 'Email', 'mxt' )           => (string) $booking['contact_email'],
		__( 'Tạo lúc', 'mxt' )         => mxt_format_utc_local( (string) $booking['created_at'] ),
		__( 'Giữ chỗ đến', 'mxt' )     => 'pending' === $status ? mxt_format_utc_local( (string) $booking['hold_expires_at'] ) : '—',
		__( 'Thanh toán lúc', 'mxt' )  => ! empty( $booking['paid_at'] ) ? mxt_format_utc_local( (string) $booking['paid_at'] ) : '—',
		__( 'Phương thức', 'mxt' )     => '' !== $payment['method'] ? $payment['method'] : '—',
		__( 'Ghi chú huỷ', 'mxt' )     => 'cancelled' === $status ? mxt_booking_cancel_reason( (string) $booking['note'] ) : '—',
		__( 'Vé', 'mxt' )              => mxt_format_vnd( (int) $booking['fare_total'] ),
		__( 'Thuế phí', 'mxt' )        => mxt_format_vnd( (int) $booking['tax_total'] ),
		__( 'Giảm giá', 'mxt' )        => (int) $booking['discount_total'] > 0 ? mxt_format_vnd( -1 * (int) $booking['discount_total'] ) : '—',
		__( 'Tổng thanh toán', 'mxt' ) => mxt_format_vnd( (int) $booking['grand_total'] ),
	);
	echo '<div class="postbox"><h2 class="hndle">' . esc_html__( 'Thông tin', 'mxt' ) . '</h2><div class="inside"><table class="mxt-adm-kv">';
	foreach ( $rows as $label => $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}
	if ( ! empty( $booking['order_id'] ) ) {
		echo '<tr><th scope="row">' . esc_html__( 'Đơn WooCommerce', 'mxt' ) . '</th><td><a href="' . esc_url( admin_url( 'post.php?post=' . (int) $booking['order_id'] . '&action=edit' ) ) . '">#' . esc_html( (string) (int) $booking['order_id'] ) . '</a></td></tr>';
	}
	$view_url = mxt_booking_view_url( $booking );
	if ( '' !== $view_url ) {
		echo '<tr><th scope="row">' . esc_html__( 'Trang xác nhận', 'mxt' ) . '</th><td><a href="' . esc_url( $view_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Mở trang của khách', 'mxt' ) . '</a></td></tr>';
	}
	echo '</table></div></div></div></div></div>';
}
