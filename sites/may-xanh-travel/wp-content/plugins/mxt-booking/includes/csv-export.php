<?php
/**
 * Xuất CSV đặt chỗ (T18): `manage_options` + nonce, UTF-8 có BOM (Excel đọc đúng tiếng Việt), chống CSV injection
 * (ô bắt đầu bằng `= + - @`, tab hoặc CR được thêm dấu nháy đơn ở đầu – PLAN mục 3 quy tắc 6).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Làm an toàn một ô CSV trước khi ghi (chống công thức khi mở bằng Excel/Sheets).
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function mxt_csv_cell( $value ) {
	$str = is_scalar( $value ) ? (string) $value : '';
	$str = str_replace( array( "\r\n", "\r", "\n" ), ' ', $str );
	if ( '' !== $str && in_array( $str[0], array( '=', '+', '-', '@', "\t" ), true ) ) {
		$str = "'" . $str;
	}
	return $str;
}

/**
 * Tiêu đề cột CSV.
 *
 * @return string[]
 */
function mxt_csv_columns() {
	return array(
		__( 'Mã đặt chỗ', 'mxt' ),
		__( 'Trạng thái', 'mxt' ),
		__( 'Hành trình', 'mxt' ),
		__( 'Ngày đi', 'mxt' ),
		__( 'Chuyến đi', 'mxt' ),
		__( 'Ngày về', 'mxt' ),
		__( 'Chuyến về', 'mxt' ),
		__( 'Hạng', 'mxt' ),
		__( 'Người lớn', 'mxt' ),
		__( 'Trẻ em', 'mxt' ),
		__( 'Em bé', 'mxt' ),
		__( 'Người liên hệ', 'mxt' ),
		__( 'Điện thoại', 'mxt' ),
		__( 'Email', 'mxt' ),
		__( 'Vé (đồng)', 'mxt' ),
		__( 'Thuế phí (đồng)', 'mxt' ),
		__( 'Giảm giá (đồng)', 'mxt' ),
		__( 'Tổng (đồng)', 'mxt' ),
		__( 'Tổng tiền', 'mxt' ),
		__( 'Tạo lúc', 'mxt' ),
		__( 'Thanh toán lúc', 'mxt' ),
		__( 'Ghi chú', 'mxt' ),
	);
}

/**
 * Các dòng CSV (chưa làm an toàn) cho danh sách đặt chỗ – dùng chung cho handler và kiểm thử.
 *
 * @param string $status Trạng thái lọc ('' = tất cả).
 * @return array[]
 */
function mxt_csv_rows( $status ) {
	$repo     = mxt_repository();
	$bookings = $repo->export_bookings( (string) $status );
	$ids      = array();
	foreach ( $bookings as $b ) {
		$ids[] = (int) $b['out_day_id'];
		$ids[] = (int) $b['ret_day_id'];
	}
	$days   = $repo->find_days_by_ids( $ids );
	$cabins = mxt_cabins();
	$rows   = array();
	foreach ( $bookings as $b ) {
		$out    = isset( $days[ (int) $b['out_day_id'] ] ) ? $days[ (int) $b['out_day_id'] ] : null;
		$ret    = ! empty( $b['ret_day_id'] ) && isset( $days[ (int) $b['ret_day_id'] ] ) ? $days[ (int) $b['ret_day_id'] ] : null;
		$route  = $out ? mxt_airport_label( $out['origin'] ) . ( $ret ? ' ⇄ ' : ' → ' ) . mxt_airport_label( $out['destination'] ) : '';
		$rows[] = array(
			(string) $b['ref'],
			mxt_booking_status_label( (string) $b['status'] ),
			$route,
			$out ? mxt_format_date( $out['flight_date'] ) : '',
			$out ? $out['flight_no'] . ' ' . $out['dep_time'] : '',
			$ret ? mxt_format_date( $ret['flight_date'] ) : '',
			$ret ? $ret['flight_no'] . ' ' . $ret['dep_time'] : '',
			isset( $cabins[ $b['cabin'] ] ) ? $cabins[ $b['cabin'] ] : (string) $b['cabin'],
			(int) $b['adults'],
			(int) $b['children'],
			(int) $b['infants'],
			(string) $b['contact_name'],
			(string) $b['contact_phone'],
			(string) $b['contact_email'],
			(int) $b['fare_total'],
			(int) $b['tax_total'],
			(int) $b['discount_total'],
			(int) $b['grand_total'],
			mxt_format_vnd( (int) $b['grand_total'] ),
			mxt_format_utc_local( (string) $b['created_at'] ),
			! empty( $b['paid_at'] ) ? mxt_format_utc_local( (string) $b['paid_at'] ) : '',
			'cancelled' === $b['status'] ? mxt_booking_cancel_reason( (string) $b['note'] ) : '',
		);
	}
	return $rows;
}

/**
 * Trang "Xuất CSV".
 *
 * @return void
 */
function mxt_admin_export_page() {
	mxt_admin_require_cap();
	$counts = mxt_repository()->count_bookings_by_status();
	echo '<div class="wrap mxt-adm"><h1>' . esc_html__( 'Xuất CSV đặt chỗ', 'mxt' ) . '</h1>';
	echo '<p>' . esc_html__( 'Tệp CSV mã hoá UTF-8 có BOM (mở bằng Excel vẫn đúng dấu tiếng Việt). Ô bắt đầu bằng = + - @ được thêm dấu nháy đơn để không bị hiểu là công thức. Tệp chứa dữ liệu cá nhân của khách (thử nghiệm) – không chia sẻ.', 'mxt' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mxt_export_csv">';
	wp_nonce_field( 'mxt_export_csv' );
	echo '<p><label for="mxt-exp-status">' . esc_html__( 'Trạng thái', 'mxt' ) . '</label> <select id="mxt-exp-status" name="status"><option value="">' . esc_html( sprintf( /* translators: %d: số đặt chỗ. */ __( 'Tất cả (%d)', 'mxt' ), array_sum( $counts ) ) ) . '</option>';
	foreach ( $counts as $status => $n ) {
		echo '<option value="' . esc_attr( $status ) . '">' . esc_html( mxt_booking_status_label( $status ) . ' (' . $n . ')' ) . '</option>';
	}
	echo '</select></p>';
	submit_button( __( 'Tải tệp CSV', 'mxt' ), 'primary', 'submit', false );
	echo '</form></div>';
}

/**
 * Handler tải CSV (admin-post `mxt_export_csv`).
 *
 * @return void
 */
function mxt_admin_export_csv() {
	mxt_admin_require_cap();
	check_admin_referer( 'mxt_export_csv' );
	$status = mxt_input_string( $_POST, 'status', 12 );
	$status = in_array( $status, array( 'pending', 'confirmed', 'cancelled' ), true ) ? $status : '';
	$name   = 'mxt-dat-cho-' . wp_date( 'Ymd-Hi' ) . ( '' !== $status ? '-' . $status : '' ) . '.csv';
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	$fh = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- luồng ra của PHP, không phải tệp.
	if ( false === $fh ) {
		wp_die( esc_html__( 'Không tạo được tệp CSV.', 'mxt' ), '', array( 'response' => 500 ) );
	}
	fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM UTF-8.
	fputcsv( $fh, array_map( 'mxt_csv_cell', mxt_csv_columns() ), ',', '"', '\\' );
	foreach ( mxt_csv_rows( $status ) as $row ) {
		fputcsv( $fh, array_map( 'mxt_csv_cell', $row ), ',', '"', '\\' );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- đóng luồng ra.
	exit;
}
add_action( 'admin_post_mxt_export_csv', 'mxt_admin_export_csv' );
