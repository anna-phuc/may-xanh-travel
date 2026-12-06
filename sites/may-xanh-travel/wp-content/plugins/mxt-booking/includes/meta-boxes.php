<?php
/**
 * Meta box + cột admin của chuyến bay mẫu, trường mã/màu của hãng bay (T04).
 *
 * Lưu: nonce riêng + kiểm quyền `edit_post` + bỏ qua autosave/revision; mọi giá trị đọc qua
 * mxt_input_string()/mxt_input_list() (kiểm kiểu trước) rồi qua sanitize callback đã đăng ký.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Đăng ký meta box "Lịch bay mẫu".
 *
 * @return void
 */
function mxt_flight_add_meta_box() {
	add_meta_box( 'mxt-flight-details', __( 'Lịch bay mẫu', 'mxt' ), 'mxt_flight_meta_box_render', 'mxt_flight', 'normal', 'high' );
}
add_action( 'add_meta_boxes_mxt_flight', 'mxt_flight_add_meta_box' );

/**
 * Tên thứ trong tuần (1 = thứ Hai).
 *
 * @return array<int, string>
 */
function mxt_weekday_labels() {
	return array(
		1 => __( 'Thứ Hai', 'mxt' ),
		2 => __( 'Thứ Ba', 'mxt' ),
		3 => __( 'Thứ Tư', 'mxt' ),
		4 => __( 'Thứ Năm', 'mxt' ),
		5 => __( 'Thứ Sáu', 'mxt' ),
		6 => __( 'Thứ Bảy', 'mxt' ),
		7 => __( 'Chủ nhật', 'mxt' ),
	);
}

/**
 * Hiển thị meta box.
 *
 * @param WP_Post $post Bài đang sửa.
 * @return void
 */
function mxt_flight_meta_box_render( $post ) {
	wp_nonce_field( 'mxt_flight_save_' . $post->ID, 'mxt_flight_nonce' );
	$meta = array();
	foreach ( array_keys( mxt_flight_meta_fields() ) as $key ) {
		$meta[ $key ] = get_post_meta( $post->ID, $key, true );
	}
	$days = array_map( 'intval', array_filter( explode( ',', (string) $meta['mxt_weekdays'] ) ) );
	?>
	<p class="description"><?php esc_html_e( 'Số hiệu chuyến bay là tiêu đề (vd SM101). Hãng bay chọn ở hộp "Hãng bay". Giá là giá nền người lớn chưa gồm thuế phí, đơn vị đồng.', 'mxt' ); ?></p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="mxt_origin"><?php esc_html_e( 'Điểm đi', 'mxt' ); ?></label></th>
			<td><?php mxt_airport_select( 'mxt_origin', (string) $meta['mxt_origin'] ); ?></td>
		</tr>
		<tr>
			<th scope="row"><label for="mxt_destination"><?php esc_html_e( 'Điểm đến', 'mxt' ); ?></label></th>
			<td><?php mxt_airport_select( 'mxt_destination', (string) $meta['mxt_destination'] ); ?></td>
		</tr>
		<tr>
			<th scope="row"><label for="mxt_dep_time"><?php esc_html_e( 'Giờ cất cánh', 'mxt' ); ?></label></th>
			<td><input type="time" id="mxt_dep_time" name="mxt_dep_time" value="<?php echo esc_attr( (string) $meta['mxt_dep_time'] ); ?>" required></td>
		</tr>
		<tr>
			<th scope="row"><label for="mxt_duration_min"><?php esc_html_e( 'Thời gian bay (phút)', 'mxt' ); ?></label></th>
			<td><input type="number" id="mxt_duration_min" name="mxt_duration_min" min="1" max="1440" step="1" value="<?php echo esc_attr( (string) (int) $meta['mxt_duration_min'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Ngày bay trong tuần', 'mxt' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Ngày bay trong tuần', 'mxt' ); ?></legend>
					<?php foreach ( mxt_weekday_labels() as $num => $label ) : ?>
						<label style="margin-right:1em"><input type="checkbox" name="mxt_weekdays[]" value="<?php echo esc_attr( (string) $num ); ?>" <?php checked( in_array( $num, $days, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php foreach ( mxt_cabins() as $cabin => $label ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( $label ); ?></th>
				<td>
					<label for="mxt_base_<?php echo esc_attr( $cabin ); ?>"><?php esc_html_e( 'Giá nền (₫)', 'mxt' ); ?></label>
					<input type="number" id="mxt_base_<?php echo esc_attr( $cabin ); ?>" name="mxt_base_<?php echo esc_attr( $cabin ); ?>" min="0" step="1000" value="<?php echo esc_attr( (string) (int) $meta[ 'mxt_base_' . $cabin ] ); ?>">
					<label for="mxt_seats_<?php echo esc_attr( $cabin ); ?>"><?php esc_html_e( 'Số ghế', 'mxt' ); ?></label>
					<input type="number" id="mxt_seats_<?php echo esc_attr( $cabin ); ?>" name="mxt_seats_<?php echo esc_attr( $cabin ); ?>" min="0" max="999" step="1" value="<?php echo esc_attr( (string) (int) $meta[ 'mxt_seats_' . $cabin ] ); ?>">
				</td>
			</tr>
		<?php endforeach; ?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Dải giá Phổ thông theo ngày', 'mxt' ); ?></th>
			<td>
				<label for="mxt_price_min"><?php esc_html_e( 'Thấp nhất (₫)', 'mxt' ); ?></label>
				<input type="number" id="mxt_price_min" name="mxt_price_min" min="0" step="1000" value="<?php echo esc_attr( (string) (int) $meta['mxt_price_min'] ); ?>">
				<label for="mxt_price_max"><?php esc_html_e( 'Cao nhất (₫)', 'mxt' ); ?></label>
				<input type="number" id="mxt_price_max" name="mxt_price_max" min="0" step="1000" value="<?php echo esc_attr( (string) (int) $meta['mxt_price_max'] ); ?>">
				<p class="description"><?php esc_html_e( 'Bộ sinh lịch giữ giá Phổ thông từng ngày trong dải này (0 = không giới hạn).', 'mxt' ); ?></p>
			</td>
		</tr>
	</table>
	<p class="description"><?php esc_html_e( 'Khi bấm Đăng/Cập nhật, lịch bay 60 ngày tới của mẫu này được sinh ngay (chỉ thêm ngày còn thiếu). Sửa mẫu chỉ ảnh hưởng các ngày bay sinh sau; ngày đã sinh giữ nguyên giá và ghế (sửa ở trang Lịch bay).', 'mxt' ); ?></p>
	<?php
}

/**
 * Ô chọn sân bay.
 *
 * @param string $name     Tên/id trường.
 * @param string $selected Mã đang chọn.
 * @return void
 */
function mxt_airport_select( $name, $selected ) {
	printf( '<select id="%1$s" name="%1$s" required>', esc_attr( $name ) );
	printf( '<option value="">%s</option>', esc_html__( '— Chọn sân bay —', 'mxt' ) );
	$active = mxt_airports();
	foreach ( mxt_airports( true ) as $code => $airport ) {
		printf(
			'<option value="%1$s" %2$s>%3$s (%1$s)%4$s</option>',
			esc_attr( $code ),
			selected( $selected, $code, false ),
			esc_html( $airport['city'] ),
			isset( $active[ $code ] ) ? '' : esc_html__( ' – đã tắt', 'mxt' )
		);
	}
	echo '</select>';
}

/**
 * Lưu meta chuyến bay mẫu.
 *
 * @param int     $post_id Id bài.
 * @param WP_Post $post    Bài.
 * @return void
 */
function mxt_flight_save_meta( $post_id, $post ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || 'mxt_flight' !== $post->post_type ) {
		return;
	}
	$nonce = mxt_input_string( $_POST, 'mxt_flight_nonce', 64 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- đây là bước kiểm nonce.
	if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'mxt_flight_save_' . $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Nonce đã kiểm ở trên.
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$values = array();
	foreach ( array_keys( mxt_flight_meta_fields() ) as $key ) {
		if ( 'mxt_weekdays' === $key ) {
			$values[ $key ] = implode( ',', mxt_input_list( $_POST, 'mxt_weekdays', array( '1', '2', '3', '4', '5', '6', '7' ) ) );
			continue;
		}
		$values[ $key ] = mxt_input_string( $_POST, $key, 20 );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	// Điểm đi trùng điểm đến: không lưu điểm đến (bộ sinh lịch bỏ qua mẫu thiếu tuyến).
	if ( '' !== $values['mxt_origin'] && strtoupper( $values['mxt_origin'] ) === strtoupper( $values['mxt_destination'] ) ) {
		$values['mxt_destination'] = '';
	}
	foreach ( $values as $key => $value ) {
		update_post_meta( $post_id, $key, $value ); // Sanitize callback đã đăng ký sẽ chuẩn hóa.
	}
}
add_action( 'save_post_mxt_flight', 'mxt_flight_save_meta', 10, 2 );

/**
 * Cột danh sách chuyến bay mẫu.
 *
 * @param array $columns Cột.
 * @return array
 */
function mxt_flight_columns( $columns ) {
	$out = array();
	foreach ( $columns as $key => $label ) {
		if ( 'date' === $key ) {
			continue;
		}
		$out[ $key ] = $label;
		if ( 'title' === $key ) {
			$out['mxt_route']    = __( 'Tuyến', 'mxt' );
			$out['mxt_time']     = __( 'Giờ bay', 'mxt' );
			$out['mxt_weekdays'] = __( 'Ngày trong tuần', 'mxt' );
			$out['mxt_price']    = __( 'Giá nền Phổ thông', 'mxt' );
		}
	}
	return $out;
}
add_filter( 'manage_mxt_flight_posts_columns', 'mxt_flight_columns' );

/**
 * Ô trong danh sách chuyến bay mẫu.
 *
 * @param string $column  Cột.
 * @param int    $post_id Id.
 * @return void
 */
function mxt_flight_column( $column, $post_id ) {
	switch ( $column ) {
		case 'mxt_route':
			$from = (string) get_post_meta( $post_id, 'mxt_origin', true );
			$to   = (string) get_post_meta( $post_id, 'mxt_destination', true );
			echo esc_html( ( '' !== $from && '' !== $to ) ? $from . ' → ' . $to : '—' );
			break;
		case 'mxt_time':
			$dep = (string) get_post_meta( $post_id, 'mxt_dep_time', true );
			$dur = (int) get_post_meta( $post_id, 'mxt_duration_min', true );
			echo esc_html( mxt_is_hm( $dep ) ? $dep . '–' . mxt_arrival_time( $dep, $dur ) . ' (' . mxt_format_duration( $dur ) . ')' : '—' );
			break;
		case 'mxt_weekdays':
			$days = (string) get_post_meta( $post_id, 'mxt_weekdays', true );
			echo esc_html( '1,2,3,4,5,6,7' === $days ? __( 'Hằng ngày', 'mxt' ) : ( '' !== $days ? $days : '—' ) );
			break;
		case 'mxt_price':
			echo esc_html( mxt_format_vnd( (int) get_post_meta( $post_id, 'mxt_base_eco', true ) ) );
			break;
	}
}
add_action( 'manage_mxt_flight_posts_custom_column', 'mxt_flight_column', 10, 2 );

/**
 * Trường mã + màu khi thêm hãng bay.
 *
 * @return void
 */
function mxt_airline_add_fields() {
	?>
	<div class="form-field">
		<label for="mxt_code"><?php esc_html_e( 'Mã hãng (2–3 ký tự)', 'mxt' ); ?></label>
		<input type="text" id="mxt_code" name="mxt_code" maxlength="3" pattern="[A-Za-z0-9]{2,3}">
	</div>
	<div class="form-field">
		<label for="mxt_color"><?php esc_html_e( 'Màu nhận diện', 'mxt' ); ?></label>
		<input type="text" id="mxt_color" name="mxt_color" maxlength="7" placeholder="#1E88E5">
	</div>
	<?php
}
add_action( 'mxt_airline_add_form_fields', 'mxt_airline_add_fields' );

/**
 * Trường mã + màu khi sửa hãng bay.
 *
 * @param WP_Term $term Hãng.
 * @return void
 */
function mxt_airline_edit_fields( $term ) {
	?>
	<tr class="form-field">
		<th scope="row"><label for="mxt_code"><?php esc_html_e( 'Mã hãng (2–3 ký tự)', 'mxt' ); ?></label></th>
		<td><input type="text" id="mxt_code" name="mxt_code" maxlength="3" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, 'mxt_code', true ) ); ?>"></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="mxt_color"><?php esc_html_e( 'Màu nhận diện', 'mxt' ); ?></label></th>
		<td><input type="text" id="mxt_color" name="mxt_color" maxlength="7" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, 'mxt_color', true ) ); ?>"></td>
	</tr>
	<?php
}
add_action( 'mxt_airline_edit_form_fields', 'mxt_airline_edit_fields' );

/**
 * Lưu mã + màu hãng. Core đã kiểm nonce (`add-tag` / `update-tag_<id>`) trước các hook này;
 * kiểm thêm quyền và kiểu dữ liệu.
 *
 * @param int $term_id Id term.
 * @return void
 */
function mxt_airline_save_fields( $term_id ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce do core kiểm ở edit-tags.php / admin-ajax add-tag.
	if ( isset( $_POST['mxt_code'] ) ) {
		update_term_meta( $term_id, 'mxt_code', mxt_input_string( $_POST, 'mxt_code', 3 ) );
	}
	if ( isset( $_POST['mxt_color'] ) ) {
		update_term_meta( $term_id, 'mxt_color', mxt_input_string( $_POST, 'mxt_color', 7 ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}
add_action( 'created_mxt_airline', 'mxt_airline_save_fields' );
add_action( 'edited_mxt_airline', 'mxt_airline_save_fields' );
