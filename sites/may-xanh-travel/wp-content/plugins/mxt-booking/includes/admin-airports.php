<?php
/**
 * Màn hình Mây Xanh → Sân bay (QC-BACKEND BE-MXT-05): thêm, sửa, tắt/bật, xoá sân bay.
 *
 * - Lưu option `mxt_airports` (mã IATA => thành phố, tên, đang mở bán). Chưa lưu lần nào → 8 sân bay của
 *   `data/airports.php`. Filter `mxt_airports` giữ nguyên (includes/helpers.php).
 * - Mã IATA: đúng 3 chữ in hoa A–Z, không trùng. Thành phố bắt buộc (≤ 60 ký tự), tên sân bay ≤ 100 ký tự.
 * - Tắt: sân bay biến khỏi form tìm chuyến, REST và bộ sinh lịch (chuyến mẫu của nó ngừng sinh ngày mới); đặt chỗ cũ vẫn
 *   hiện đúng tên thành phố. Xoá: chỉ khi không còn chuyến bay mẫu nào (mọi trạng thái) dùng sân bay đó.
 * - Mọi hành động qua admin-post.php: quyền `manage_options` + nonce riêng theo hành động và mã.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submenu "Sân bay".
 *
 * @return void
 */
function mxt_admin_airports_menu() {
	add_submenu_page( 'mxt-bookings', __( 'Mây Xanh – Sân bay', 'mxt' ), __( 'Sân bay', 'mxt' ), MXT_ADMIN_CAP, 'mxt-airports', 'mxt_admin_airports_page' );
}
add_action( 'admin_menu', 'mxt_admin_airports_menu', 15 );

/**
 * Số chuyến bay mẫu (mọi trạng thái trừ thùng rác) dùng từng sân bay làm điểm đi hoặc điểm đến.
 *
 * @return array<string, int>
 */
function mxt_admin_airport_usage() {
	$ids   = get_posts(
		array(
			'post_type'      => 'mxt_flight',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- danh mục chuyến mẫu (~82), chỉ chạy trong trang quản trị.
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$count = array();
	update_meta_cache( 'post', $ids );
	foreach ( $ids as $id ) {
		foreach ( array_unique( array( (string) get_post_meta( $id, 'mxt_origin', true ), (string) get_post_meta( $id, 'mxt_destination', true ) ) ) as $code ) {
			if ( '' !== $code ) {
				$count[ $code ] = isset( $count[ $code ] ) ? $count[ $code ] + 1 : 1;
			}
		}
	}
	return $count;
}

/**
 * Lưu danh sách sân bay (chuẩn hoá) + xoá cache liên quan.
 *
 * @param array $airports Mã => [city, name, active].
 * @return void
 */
function mxt_admin_airports_store( array $airports ) {
	$clean = array();
	foreach ( $airports as $code => $row ) {
		$clean[ $code ] = array(
			'city'   => (string) $row['city'],
			'name'   => (string) $row['name'],
			'active' => ! empty( $row['active'] ),
		);
	}
	update_option( 'mxt_airports', $clean, false );
	delete_transient( 'mxt_popular_routes_v1' );
	if ( function_exists( 'mxt_core_flush_page_cache' ) ) {
		mxt_core_flush_page_cache();
	}
}

/**
 * Chuyển về màn hình Sân bay kèm mã thông báo.
 *
 * @param string $notice Mã thông báo.
 * @param string $code   Mã sân bay liên quan.
 * @param array  $extra  Tham số thêm.
 * @return void
 */
function mxt_admin_airports_redirect( $notice, $code = '', array $extra = array() ) {
	wp_safe_redirect(
		add_query_arg(
			array_merge(
				array(
					'page'       => 'mxt-airports',
					'mxt_notice' => $notice,
					'code'       => $code,
				),
				$extra
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/**
 * Thêm / sửa sân bay.
 *
 * @return void
 */
function mxt_admin_airport_save() {
	mxt_admin_require_cap();
	check_admin_referer( 'mxt_airport_save' );
	$original = strtoupper( mxt_input_string( $_POST, 'original', 3 ) );
	$code     = strtoupper( mxt_input_string( $_POST, 'code', 10 ) );
	$city     = trim( mxt_input_string( $_POST, 'city', 80 ) );
	$name     = trim( mxt_input_string( $_POST, 'name', 120 ) );
	$active   = '1' === mxt_input_string( $_POST, 'active', 1 );
	$list     = mxt_airports_all();
	$editing  = '' !== $original && isset( $list[ $original ] );
	$back     = array(
		'f_code' => rawurlencode( $code ),
		'f_city' => rawurlencode( $city ),
		'f_name' => rawurlencode( $name ),
		'edit'   => $editing ? $original : '',
	);
	if ( $editing ) {
		$code = $original; // Mã IATA không đổi khi sửa (chuyến mẫu và đặt chỗ đang tham chiếu mã).
	}
	if ( 1 !== preg_match( '/^[A-Z]{3}$/', $code ) ) {
		mxt_admin_airports_redirect( 'bad_code', '', $back );
	}
	if ( ! $editing && isset( $list[ $code ] ) ) {
		mxt_admin_airports_redirect( 'dup_code', $code, $back );
	}
	if ( '' === $city || mb_strlen( $city ) > 60 ) {
		mxt_admin_airports_redirect( 'bad_city', $code, $back );
	}
	if ( mb_strlen( $name ) > 100 ) {
		mxt_admin_airports_redirect( 'bad_name', $code, $back );
	}
	$list[ $code ] = array(
		'city'   => $city,
		'name'   => $name,
		'active' => $editing ? $active : true,
	);
	mxt_admin_airports_store( $list );
	mxt_admin_airports_redirect( $editing ? 'updated' : 'added', $code );
}
add_action( 'admin_post_mxt_airport_save', 'mxt_admin_airport_save' );

/**
 * Tắt / bật hoặc xoá sân bay.
 *
 * @return void
 */
function mxt_admin_airport_action() {
	mxt_admin_require_cap();
	$code = strtoupper( mxt_input_string( $_POST, 'code', 3 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce kiểm ngay bên dưới (tên hành động gồm thao tác + mã).
	$do   = mxt_input_string( $_POST, 'do', 10 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- như trên.
	if ( ! in_array( $do, array( 'toggle', 'delete' ), true ) ) {
		wp_die( esc_html__( 'Hành động không hợp lệ.', 'mxt' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( 'mxt_airport_' . $do . '_' . $code );
	$list = mxt_airports_all();
	if ( ! isset( $list[ $code ] ) ) {
		mxt_admin_airports_redirect( 'missing', $code );
	}
	if ( 'delete' === $do ) {
		$usage = mxt_admin_airport_usage();
		if ( ! empty( $usage[ $code ] ) ) {
			mxt_admin_airports_redirect( 'in_use', $code, array( 'n' => (int) $usage[ $code ] ) );
		}
		if ( 1 === count( $list ) ) {
			mxt_admin_airports_redirect( 'last_one', $code );
		}
		unset( $list[ $code ] );
		mxt_admin_airports_store( $list );
		mxt_admin_airports_redirect( 'deleted', $code );
	}
	$list[ $code ]['active'] = ! $list[ $code ]['active'];
	mxt_admin_airports_store( $list );
	mxt_admin_airports_redirect( $list[ $code ]['active'] ? 'enabled' : 'disabled', $code );
}
add_action( 'admin_post_mxt_airport_action', 'mxt_admin_airport_action' );

/**
 * Thông báo sau hành động.
 *
 * @return void
 */
function mxt_admin_airports_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chỉ đọc mã thông báo để hiển thị.
	$key  = mxt_input_string( $_GET, 'mxt_notice', 20 );
	$code = strtoupper( mxt_input_string( $_GET, 'code', 3 ) );
	$n    = absint( mxt_input_string( $_GET, 'n', 6 ) );
	// phpcs:enable
	$messages = array(
		/* translators: %s: mã sân bay. */
		'added'    => array( 'success', sprintf( __( 'Đã thêm sân bay %s.', 'mxt' ), $code ) ),
		/* translators: %s: mã sân bay. */
		'updated'  => array( 'success', sprintf( __( 'Đã lưu sân bay %s.', 'mxt' ), $code ) ),
		/* translators: %s: mã sân bay. */
		'enabled'  => array( 'success', sprintf( __( 'Đã bật sân bay %s: có lại trong form tìm chuyến, lịch bay được sinh tiếp.', 'mxt' ), $code ) ),
		/* translators: %s: mã sân bay. */
		'disabled' => array( 'warning', sprintf( __( 'Đã tắt sân bay %s: không còn trong form tìm chuyến; chuyến mẫu của sân bay này ngừng sinh ngày bay mới. Đặt chỗ cũ không đổi.', 'mxt' ), $code ) ),
		/* translators: %s: mã sân bay. */
		'deleted'  => array( 'success', sprintf( __( 'Đã xoá sân bay %s.', 'mxt' ), $code ) ),
		'bad_code' => array( 'error', __( 'Mã IATA phải gồm đúng 3 chữ cái in hoa A–Z, ví dụ HUI.', 'mxt' ) ),
		/* translators: %s: mã sân bay. */
		'dup_code' => array( 'error', sprintf( __( 'Mã %s đã có trong danh sách. Mỗi sân bay một mã IATA.', 'mxt' ), $code ) ),
		'bad_city' => array( 'error', __( 'Vui lòng nhập thành phố (tối đa 60 ký tự).', 'mxt' ) ),
		'bad_name' => array( 'error', __( 'Tên sân bay tối đa 100 ký tự.', 'mxt' ) ),
		/* translators: 1: mã sân bay, 2: số chuyến bay mẫu. */
		'in_use'   => array( 'error', sprintf( __( 'Không xoá được sân bay %1$s: còn %2$d chuyến bay mẫu dùng sân bay này. Hãy sửa/xoá các chuyến mẫu đó trước, hoặc chỉ tắt sân bay.', 'mxt' ), $code, $n ) ),
		'last_one' => array( 'error', __( 'Không xoá được sân bay cuối cùng.', 'mxt' ) ),
		/* translators: %s: mã sân bay. */
		'missing'  => array( 'error', sprintf( __( 'Không tìm thấy sân bay %s.', 'mxt' ), $code ) ),
	);
	if ( isset( $messages[ $key ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
	}
}

/**
 * Nút hành động một dòng (form POST nhỏ, nonce riêng).
 *
 * @param string $code  Mã sân bay.
 * @param string $op    toggle | delete.
 * @param string $label Chữ nút.
 * @param string $ask   Câu hỏi xác nhận ('' = không hỏi).
 * @return string
 */
function mxt_admin_airport_button( $code, $op, $label, $ask = '' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxt-adm-inline"' . ( '' !== $ask ? ' data-mxt-confirm="' . esc_attr( $ask ) . '"' : '' ) . '>'
		. '<input type="hidden" name="action" value="mxt_airport_action"><input type="hidden" name="code" value="' . esc_attr( $code ) . '"><input type="hidden" name="do" value="' . esc_attr( $op ) . '">'
		. wp_nonce_field( 'mxt_airport_' . $op . '_' . $code, '_wpnonce', true, false )
		. '<button type="submit" class="button button-small' . ( 'delete' === $op ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form>';
}

/**
 * Trang Sân bay: bảng + form thêm/sửa.
 *
 * @return void
 */
function mxt_admin_airports_page() {
	mxt_admin_require_cap();
	$list  = mxt_airports_all();
	$usage = mxt_admin_airport_usage();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chỉ đọc để điền lại form.
	$edit = strtoupper( mxt_input_string( $_GET, 'edit', 3 ) );
	$f    = array(
		'code' => strtoupper( mxt_input_string( $_GET, 'f_code', 10 ) ),
		'city' => mxt_input_string( $_GET, 'f_city', 80 ),
		'name' => mxt_input_string( $_GET, 'f_name', 120 ),
	);
	// phpcs:enable
	$editing = '' !== $edit && isset( $list[ $edit ] );
	if ( $editing && '' === $f['city'] ) {
		$f = array(
			'code' => $edit,
			'city' => $list[ $edit ]['city'],
			'name' => $list[ $edit ]['name'],
		);
	}

	echo '<div class="wrap mxt-adm"><h1>' . esc_html__( 'Sân bay', 'mxt' ) . '</h1>';
	mxt_admin_airports_notice();
	echo '<p>' . esc_html__( 'Danh sách sân bay của form tìm chuyến, lịch bay và chuyến bay mẫu. Tắt sân bay để tạm ngừng bán; chỉ xoá được sân bay không còn chuyến bay mẫu nào.', 'mxt' ) . '</p>';
	echo '<table class="widefat striped mxt-adm-airports"><thead><tr><th scope="col">' . esc_html__( 'Mã IATA', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Thành phố', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Tên sân bay', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Trạng thái', 'mxt' ) . '</th><th scope="col" class="num">' . esc_html__( 'Chuyến bay mẫu', 'mxt' ) . '</th><th scope="col">' . esc_html__( 'Thao tác', 'mxt' ) . '</th></tr></thead><tbody>';
	foreach ( $list as $code => $row ) {
		$used = isset( $usage[ $code ] ) ? (int) $usage[ $code ] : 0;
		echo '<tr><td><strong>' . esc_html( $code ) . '</strong></td><td>' . esc_html( $row['city'] ) . '</td><td>' . esc_html( $row['name'] ) . '</td>';
		echo '<td>' . ( $row['active'] ? esc_html__( 'Đang mở bán', 'mxt' ) : '<span class="mxt-adm-out">' . esc_html__( 'Đã tắt', 'mxt' ) . '</span>' ) . '</td>';
		echo '<td class="num">' . esc_html( number_format_i18n( $used ) ) . '</td><td class="mxt-adm-ap-actions">';
		/* translators: %s: mã sân bay. */
		echo '<a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=mxt-airports&edit=' . $code ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Sửa sân bay %s', 'mxt' ), $code ) ) . '">' . esc_html__( 'Sửa', 'mxt' ) . '</a> ';
		echo mxt_admin_airport_button( $code, 'toggle', $row['active'] ? __( 'Tắt', 'mxt' ) : __( 'Bật', 'mxt' ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
		/* translators: %s: mã sân bay. */
		echo mxt_admin_airport_button( $code, 'delete', __( 'Xoá', 'mxt' ), sprintf( __( 'Xoá sân bay %s?', 'mxt' ), $code ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
		echo '</td></tr>';
	}
	echo '</tbody></table>';

	/* translators: %s: mã sân bay. */
	echo '<h2>' . esc_html( $editing ? sprintf( __( 'Sửa sân bay %s', 'mxt' ), $edit ) : __( 'Thêm sân bay', 'mxt' ) ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mxt_airport_save">';
	wp_nonce_field( 'mxt_airport_save' );
	echo '<input type="hidden" name="original" value="' . esc_attr( $editing ? $edit : '' ) . '"><table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="mxt-ap-code">' . esc_html__( 'Mã IATA', 'mxt' ) . '</label></th><td><input type="text" id="mxt-ap-code" name="code" value="' . esc_attr( $f['code'] ) . '" maxlength="3" pattern="[A-Z]{3}" required class="small-text" style="text-transform:uppercase"' . ( $editing ? ' readonly' : '' ) . '><p class="description">' . esc_html__( '3 chữ cái in hoa, không trùng. Không đổi được sau khi tạo.', 'mxt' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="mxt-ap-city">' . esc_html__( 'Thành phố', 'mxt' ) . '</label></th><td><input type="text" id="mxt-ap-city" name="city" value="' . esc_attr( $f['city'] ) . '" maxlength="60" required class="regular-text"><p class="description">' . esc_html__( 'Hiện trong form tìm chuyến và vé.', 'mxt' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="mxt-ap-name">' . esc_html__( 'Tên sân bay', 'mxt' ) . '</label></th><td><input type="text" id="mxt-ap-name" name="name" value="' . esc_attr( $f['name'] ) . '" maxlength="100" class="regular-text"></td></tr>';
	if ( $editing ) {
		echo '<tr><th scope="row">' . esc_html__( 'Trạng thái', 'mxt' ) . '</th><td><label><input type="checkbox" name="active" value="1"' . checked( $list[ $edit ]['active'], true, false ) . '> ' . esc_html__( 'Đang mở bán', 'mxt' ) . '</label></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( $editing ? __( 'Lưu sân bay', 'mxt' ) : __( 'Thêm sân bay', 'mxt' ) );
	if ( $editing ) {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=mxt-airports' ) ) . '">' . esc_html__( '← Thêm sân bay mới', 'mxt' ) . '</a></p>';
	}
	echo '</form></div>';
}
