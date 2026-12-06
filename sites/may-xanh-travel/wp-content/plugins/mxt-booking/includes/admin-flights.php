<?php
/**
 * Trang quản trị "Lịch bay" (T18): lọc chuyến-ngày theo tuyến/ngày, sửa giá và số ghế còn lại của từng chuyến-ngày.
 *
 * - `manage_options`, nonce riêng theo id dòng (`mxt_save_day_<id>`), sanitize + kiểm kiểu từng trường.
 * - Giá: số nguyên 1–100.000.000 ₫. Ghế: số nguyên 0–999 – số âm / chữ / mảng bị từ chối, KHÔNG lưu trường nào.
 * - Số ghế là ghế còn lại (đã trừ ghế đang giữ): tìm chuyến (`/wp-json/mxt/v1/search`) phản ánh ngay.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số dòng mỗi trang. */
const MXT_ADMIN_DAYS_PER_PAGE = 30;

/**
 * Bộ lọc hiện tại (kiểm kiểu + danh sách trắng).
 *
 * @return array{from: string, to: string, date: string}
 */
function mxt_admin_days_filter() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chỉ đọc bộ lọc hiển thị.
	$from = strtoupper( mxt_input_string( $_GET, 'from', 3 ) );
	$to   = strtoupper( mxt_input_string( $_GET, 'to', 3 ) );
	$date = mxt_input_string( $_GET, 'date', 10 );
	// phpcs:enable
	return array(
		'from' => null !== mxt_airport( $from, true ) ? $from : '',
		'to'   => null !== mxt_airport( $to, true ) ? $to : '',
		'date' => mxt_is_ymd( $date ) ? $date : '',
	);
}

/**
 * Trang "Lịch bay": danh sách hoặc form sửa (`&edit=<id>`).
 *
 * @return void
 */
function mxt_admin_flight_days_page() {
	mxt_admin_require_cap();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc id để hiển thị form.
	$edit = absint( mxt_input_string( $_GET, 'edit', 12 ) );
	echo '<div class="wrap mxt-adm">';
	if ( $edit ) {
		mxt_admin_flight_day_form( $edit );
		echo '</div>';
		return;
	}
	$f = mxt_admin_days_filter();
	if ( '' === $f['date'] && '' === $f['from'] && '' === $f['to'] ) {
		$f['date'] = mxt_today();
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc số trang.
	$paged = max( 1, absint( mxt_input_string( $_GET, 'paged', 6 ) ) );
	$data  = mxt_repository()->admin_days( $f['from'], $f['to'], $f['date'], MXT_ADMIN_DAYS_PER_PAGE, ( $paged - 1 ) * MXT_ADMIN_DAYS_PER_PAGE );
	$cab   = mxt_cabins();

	echo '<h1>' . esc_html__( 'Lịch bay theo ngày', 'mxt' ) . '</h1>';
	mxt_admin_print_notice();
	mxt_admin_flight_days_generated_notice();
	// QC-BACKEND BE-MXT-06: sinh lịch ngay (không chờ cron hằng ngày).
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxt-adm-generate"><input type="hidden" name="action" value="mxt_generate_schedule">';
	wp_nonce_field( 'mxt_generate_schedule' );
	/* translators: %d: số ngày. */
	echo '<p>' . esc_html( sprintf( __( 'Lịch bay tự sinh cho %d ngày tới khi lưu chuyến bay mẫu và mỗi ngày một lần. Bấm để sinh ngay các ngày còn thiếu (ngày đã có giữ nguyên giá và ghế).', 'mxt' ), MXT_SCHEDULE_DAYS ) ) . ' ';
	submit_button( __( 'Sinh lịch ngay', 'mxt' ), 'secondary', 'submit', false );
	echo '</p></form>';
	/* translators: %s: thuế phí mỗi khách. */
	echo '<p>' . esc_html( sprintf( __( 'Giá là giá nền 1 người lớn (chưa gồm thuế phí %s). Số ghế là ghế còn lại, đã trừ ghế đang được giữ. Dữ liệu giả lập.', 'mxt' ), mxt_rule_tax_text() ) ) . '</p>';
	echo '<form method="get" class="mxt-adm-filter"><input type="hidden" name="page" value="mxt-flight-days">';
	foreach ( array(
		'from' => __( 'Điểm đi', 'mxt' ),
		'to'   => __( 'Điểm đến', 'mxt' ),
	) as $key => $label ) {
		echo '<label>' . esc_html( $label ) . ' <select name="' . esc_attr( $key ) . '"><option value="">' . esc_html__( 'Tất cả', 'mxt' ) . '</option>';
		foreach ( mxt_airports( true ) as $code => $airport ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $f[ $key ], $code, false ) . '>' . esc_html( $airport['city'] . ' (' . $code . ')' ) . '</option>';
		}
		echo '</select></label> ';
	}
	echo '<label>' . esc_html__( 'Ngày bay', 'mxt' ) . ' <input type="date" name="date" value="' . esc_attr( $f['date'] ) . '"></label> ';
	submit_button( __( 'Lọc', 'mxt' ), 'secondary', '', false );
	echo ' <a class="button-link" href="' . esc_url( admin_url( 'admin.php?page=mxt-flight-days&date=' ) ) . '">' . esc_html__( 'Bỏ lọc ngày', 'mxt' ) . '</a></form>';

	/* translators: %s: số chuyến-ngày. */
	echo '<p class="mxt-adm-count">' . esc_html( sprintf( __( '%s chuyến-ngày', 'mxt' ), number_format_i18n( $data['total'] ) ) ) . '</p>';
	echo '<table class="widefat striped mxt-adm-days"><thead><tr><th>' . esc_html__( 'Ngày', 'mxt' ) . '</th><th>' . esc_html__( 'Chuyến', 'mxt' ) . '</th><th>' . esc_html__( 'Tuyến', 'mxt' ) . '</th><th>' . esc_html__( 'Giờ', 'mxt' ) . '</th>';
	foreach ( $cab as $label ) {
		echo '<th class="num">' . esc_html( $label ) . '</th>';
	}
	echo '<th></th></tr></thead><tbody>';
	if ( ! $data['rows'] ) {
		echo '<tr><td colspan="8">' . esc_html__( 'Không có chuyến bay nào khớp bộ lọc.', 'mxt' ) . '</td></tr>';
	}
	foreach ( $data['rows'] as $row ) {
		$edit_url = add_query_arg( 'edit', (int) $row['id'], admin_url( 'admin.php?page=mxt-flight-days' ) );
		echo '<tr><td>' . esc_html( mxt_format_date( $row['flight_date'] ) ) . '</td><td><strong>' . esc_html( $row['flight_no'] ) . '</strong></td><td>' . esc_html( $row['origin'] . ' → ' . $row['destination'] ) . '</td><td>' . esc_html( $row['dep_time'] . '–' . $row['arr_time'] ) . '</td>';
		foreach ( array_keys( $cab ) as $c ) {
			$seats = (int) $row[ 'seats_' . $c ];
			echo '<td class="num">' . esc_html( mxt_format_vnd( (int) $row[ 'price_' . $c ] ) ) . '<br><small class="' . ( 0 === $seats ? 'mxt-adm-out' : '' ) . '">' . esc_html( 0 === $seats ? __( 'Hết chỗ', 'mxt' ) : sprintf( /* translators: %d: số ghế. */ __( '%d ghế', 'mxt' ), $seats ) ) . '</small></td>';
		}
		/* translators: 1: số hiệu, 2: ngày. */
		echo '<td><a class="button button-small" href="' . esc_url( $edit_url ) . '" aria-label="' . esc_attr( sprintf( __( 'Sửa %1$s ngày %2$s', 'mxt' ), $row['flight_no'], mxt_format_date( $row['flight_date'] ) ) ) . '">' . esc_html__( 'Sửa', 'mxt' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
	$pages = (int) ceil( $data['total'] / MXT_ADMIN_DAYS_PER_PAGE );
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
			(string) paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		) . '</div></div>';
	}
}

/**
 * Form sửa giá + ghế của một chuyến-ngày.
 *
 * @param int $id Id dòng.
 * @return void
 */
function mxt_admin_flight_day_form( $id ) {
	$day  = mxt_repository()->find_day( (int) $id );
	$back = admin_url( 'admin.php?page=mxt-flight-days' );
	if ( ! $day ) {
		echo '<h1>' . esc_html__( 'Không tìm thấy chuyến bay', 'mxt' ) . '</h1><p><a href="' . esc_url( $back ) . '">' . esc_html__( '← Lịch bay', 'mxt' ) . '</a></p>';
		return;
	}
	$back = add_query_arg( 'date', $day['flight_date'], $back );
	/* translators: 1: số hiệu, 2: tuyến, 3: ngày. */
	echo '<h1>' . esc_html( sprintf( __( 'Sửa %1$s · %2$s · %3$s', 'mxt' ), $day['flight_no'], $day['origin'] . ' → ' . $day['destination'], mxt_format_date( $day['flight_date'] ) ) ) . '</h1>';
	mxt_admin_print_notice();
	echo '<p><a href="' . esc_url( $back ) . '">' . esc_html__( '← Lịch bay', 'mxt' ) . '</a></p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxt-adm-dayform"><input type="hidden" name="action" value="mxt_save_flight_day"><input type="hidden" name="day" value="' . esc_attr( (string) (int) $day['id'] ) . '">';
	wp_nonce_field( 'mxt_save_day_' . (int) $day['id'] );
	echo '<table class="form-table" role="presentation"><thead><tr><th></th><th>' . esc_html__( 'Giá nền 1 người lớn (₫)', 'mxt' ) . '</th><th>' . esc_html__( 'Ghế còn lại', 'mxt' ) . '</th></tr></thead><tbody>';
	foreach ( mxt_cabins() as $c => $label ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
		echo '<td><label class="screen-reader-text" for="mxt-price-' . esc_attr( $c ) . '">' . esc_html( $label . ' – ' . __( 'giá', 'mxt' ) ) . '</label><input class="regular-text" type="number" id="mxt-price-' . esc_attr( $c ) . '" name="price_' . esc_attr( $c ) . '" min="1" max="100000000" step="1000" required value="' . esc_attr( (string) (int) $day[ 'price_' . $c ] ) . '"></td>';
		echo '<td><label class="screen-reader-text" for="mxt-seats-' . esc_attr( $c ) . '">' . esc_html( $label . ' – ' . __( 'ghế', 'mxt' ) ) . '</label><input class="small-text" type="number" id="mxt-seats-' . esc_attr( $c ) . '" name="seats_' . esc_attr( $c ) . '" min="0" max="999" step="1" required value="' . esc_attr( (string) (int) $day[ 'seats_' . $c ] ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( __( 'Lưu thay đổi', 'mxt' ) );
	echo '</form>';
}

/**
 * Kiểm một số nguyên trong khoảng từ input (chuỗi chữ số, không dấu âm).
 *
 * @param array  $src Input.
 * @param string $key Khóa.
 * @param int    $min Nhỏ nhất.
 * @param int    $max Lớn nhất.
 * @return int|null null nếu sai kiểu / ngoài khoảng.
 */
function mxt_admin_int_field( array $src, $key, $min, $max ) {
	if ( ! isset( $src[ $key ] ) || ! is_string( $src[ $key ] ) ) {
		return null;
	}
	$raw = trim( wp_unslash( $src[ $key ] ) );
	if ( 1 !== preg_match( '/^\d{1,9}$/', $raw ) ) {
		return null;
	}
	$n = (int) $raw;
	return ( $n < $min || $n > $max ) ? null : $n;
}

/**
 * Handler lưu giá/ghế (admin-post `mxt_save_flight_day`).
 *
 * @return void
 */
function mxt_admin_save_flight_day() {
	mxt_admin_require_cap();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce kiểm ngay dưới theo id.
	$id = absint( mxt_input_string( $_POST, 'day', 12 ) );
	if ( ! $id ) {
		wp_die( esc_html__( 'Yêu cầu không hợp lệ.', 'mxt' ), esc_html__( 'Lỗi', 'mxt' ), array( 'response' => 400 ) );
	}
	check_admin_referer( 'mxt_save_day_' . $id );
	$fields = array();
	$valid  = null !== mxt_repository()->find_day( $id );
	foreach ( array_keys( mxt_cabins() ) as $c ) {
		$price = mxt_admin_int_field( $_POST, 'price_' . $c, 1, 100000000 );
		$seats = mxt_admin_int_field( $_POST, 'seats_' . $c, 0, 999 );
		if ( null === $price || null === $seats ) {
			$valid = false;
			break;
		}
		$fields[ 'price_' . $c ] = $price;
		$fields[ 'seats_' . $c ] = $seats;
	}
	$msg = ( $valid && mxt_repository()->update_day_fares( $id, $fields ) ) ? 'saved' : 'invalid';
	if ( 'saved' === $msg ) {
		/**
		 * Giá/ghế một chuyến-ngày vừa được quản trị sửa (xóa cache "đường bay phổ biến"…).
		 *
		 * @param int $id Id dòng lịch bay.
		 */
		do_action( 'mxt_flight_day_updated', $id );
	}
	wp_safe_redirect(
		add_query_arg(
			array(
				'page'    => 'mxt-flight-days',
				'edit'    => $id,
				'mxt_msg' => $msg,
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
add_action( 'admin_post_mxt_save_flight_day', 'mxt_admin_save_flight_day' );

/**
 * Báo kết quả nút "Sinh lịch ngay".
 *
 * @return void
 */
function mxt_admin_flight_days_generated_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc cờ hiển thị; kết quả lấy từ transient của người dùng.
	if ( '1' !== mxt_input_string( $_GET, 'mxt_generated', 1 ) ) {
		return;
	}
	$key   = 'mxt_sched_notice_' . get_current_user_id();
	$stats = get_transient( $key );
	if ( ! is_array( $stats ) ) {
		return;
	}
	delete_transient( $key );
	list( $type, $text ) = mxt_schedule_result_message( $stats );
	printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $text ) );
}
