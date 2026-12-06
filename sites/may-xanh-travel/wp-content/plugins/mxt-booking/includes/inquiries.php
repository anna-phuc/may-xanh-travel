<?php
/**
 * CPT `mxt_inquiry` – bản ghi riêng tư của form liên hệ và đăng ký bản tin (khung T04, form ở T23).
 *
 * Theo mẫu `xdj_inquiry` đã duyệt + bài học RV-203: không công khai, không REST/sitemap,
 * không tạo bằng tay (`create_posts = do_not_allow`), cap riêng map về `manage_options`
 * (tác giả/biên tập viên không thấy dữ liệu cá nhân), trạng thái `private`, `post_author` 0.
 * Không lưu IP thô.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loại bản ghi và nhãn.
 *
 * @return array<string, string>
 */
function mxt_inquiry_types() {
	return array(
		'contact'    => __( 'Liên hệ', 'mxt' ),
		'newsletter' => __( 'Bản tin', 'mxt' ),
	);
}

/**
 * Đăng ký CPT `mxt_inquiry`.
 *
 * @return void
 */
function mxt_register_inquiry_type() {
	register_post_type(
		'mxt_inquiry',
		array(
			'labels'              => array(
				'name'               => __( 'Liên hệ & bản tin', 'mxt' ),
				'singular_name'      => __( 'Tin nhắn', 'mxt' ),
				'menu_name'          => __( 'Liên hệ', 'mxt' ),
				'all_items'          => __( 'Tất cả tin nhắn', 'mxt' ),
				'edit_item'          => __( 'Chi tiết tin nhắn', 'mxt' ),
				'view_item'          => __( 'Xem tin nhắn', 'mxt' ),
				'search_items'       => __( 'Tìm tin nhắn', 'mxt' ),
				'not_found'          => __( 'Chưa có tin nhắn nào.', 'mxt' ),
				'not_found_in_trash' => __( 'Thùng rác không có tin nhắn.', 'mxt' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'menu_position'       => 26,
			'menu_icon'           => 'dashicons-email-alt',
			'supports'            => false,
			'capability_type'     => array( 'mxt_inquiry', 'mxt_inquiries' ),
			'capabilities'        => mxt_admin_only_caps( false ),
			'map_meta_cap'        => true,
		)
	);
}
add_action( 'init', 'mxt_register_inquiry_type' );

/**
 * Nhãn các trường được lưu, theo thứ tự hiển thị.
 *
 * @return array<string, string> Hậu tố meta => nhãn.
 */
function mxt_inquiry_fields() {
	return array(
		'type'    => __( 'Loại', 'mxt' ),
		'ref'     => __( 'Số tham chiếu', 'mxt' ),
		'name'    => __( 'Họ tên', 'mxt' ),
		'email'   => __( 'Email', 'mxt' ),
		'phone'   => __( 'Số điện thoại', 'mxt' ),
		'topic'   => __( 'Chủ đề', 'mxt' ),
		'message' => __( 'Nội dung', 'mxt' ),
		'consent' => __( 'Đồng ý chính sách lúc', 'mxt' ),
		'source'  => __( 'Gửi từ trang', 'mxt' ),
		'no_js'   => __( 'Gửi không có JavaScript', 'mxt' ),
	);
}

/**
 * Tạo một bản ghi riêng tư, lưu trường thành meta `mxt_inquiry_<khóa>` (dùng ở T23).
 *
 * @param string $type   contact|newsletter.
 * @param string $title  Tiêu đề trong admin.
 * @param array  $fields Giá trị đã sanitize, khóa theo mxt_inquiry_fields().
 * @return int Id bài, 0 nếu lỗi.
 */
function mxt_create_inquiry( $type, $title, array $fields ) {
	if ( ! isset( mxt_inquiry_types()[ $type ] ) ) {
		return 0;
	}
	$id = wp_insert_post(
		array(
			'post_type'      => 'mxt_inquiry',
			'post_status'    => 'private',
			'post_title'     => $title,
			'post_author'    => 0,
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_post_meta( $id, 'mxt_inquiry_type', $type );
	foreach ( $fields as $key => $value ) {
		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			continue;
		}
		update_post_meta( $id, 'mxt_inquiry_' . sanitize_key( $key ), $value );
	}
	return (int) $id;
}

/**
 * Giá trị hiển thị của một trường (văn bản thô, nơi gọi tự escape).
 *
 * @param int    $post_id Id bản ghi.
 * @param string $key     Khóa trường.
 * @return string
 */
function mxt_inquiry_value( $post_id, $key ) {
	$value = get_post_meta( $post_id, 'mxt_inquiry_' . $key, true );
	switch ( $key ) {
		case 'type':
			$types = mxt_inquiry_types();
			return isset( $types[ $value ] ) ? $types[ $value ] : ( is_scalar( $value ) ? (string) $value : '' );
		case 'consent':
			return $value ? wp_date( 'd/m/Y H:i', (int) $value ) : '';
		case 'no_js':
			return $value ? __( 'Có (không có token thời gian, chỉ qua honeypot + rate limit)', 'mxt' ) : '';
		default:
			return is_scalar( $value ) ? (string) $value : '';
	}
}

/**
 * Cột danh sách.
 *
 * @param array $columns Cột.
 * @return array
 */
function mxt_inquiry_columns( $columns ) {
	return array(
		'cb'        => isset( $columns['cb'] ) ? $columns['cb'] : '<input type="checkbox" />',
		'title'     => __( 'Tin nhắn', 'mxt' ),
		'mxt_type'  => __( 'Loại', 'mxt' ),
		'mxt_name'  => __( 'Tên', 'mxt' ),
		'mxt_email' => __( 'Email', 'mxt' ),
		'date'      => __( 'Ngày', 'mxt' ),
	);
}
add_filter( 'manage_mxt_inquiry_posts_columns', 'mxt_inquiry_columns' );

/**
 * Ô trong danh sách (đã escape).
 *
 * @param string $column  Cột.
 * @param int    $post_id Id.
 * @return void
 */
function mxt_inquiry_column( $column, $post_id ) {
	$map = array(
		'mxt_type'  => 'type',
		'mxt_name'  => 'name',
		'mxt_email' => 'email',
	);
	if ( ! isset( $map[ $column ] ) ) {
		return;
	}
	$value = mxt_inquiry_value( $post_id, $map[ $column ] );
	if ( 'mxt_email' === $column && is_email( $value ) ) {
		printf( '<a href="%s">%s</a>', esc_url( 'mailto:' . $value ), esc_html( $value ) );
		return;
	}
	echo '' === $value ? '&mdash;' : esc_html( $value );
}
add_action( 'manage_mxt_inquiry_posts_custom_column', 'mxt_inquiry_column', 10, 2 );

/**
 * Bộ lọc "Mọi loại" trên danh sách.
 *
 * @param string $post_type Loại bài đang xem.
 * @return void
 */
function mxt_inquiry_type_filter( $post_type ) {
	if ( 'mxt_inquiry' !== $post_type ) {
		return;
	}
	$current = sanitize_key( mxt_input_string( $_GET, 'mxt_type', 20 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bộ lọc chỉ đọc.
	?>
	<label class="screen-reader-text" for="mxt-type-filter"><?php esc_html_e( 'Lọc theo loại', 'mxt' ); ?></label>
	<select name="mxt_type" id="mxt-type-filter">
		<option value=""><?php esc_html_e( 'Mọi loại', 'mxt' ); ?></option>
		<?php foreach ( mxt_inquiry_types() as $key => $label ) : ?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>><?php echo esc_html( $label ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}
add_action( 'restrict_manage_posts', 'mxt_inquiry_type_filter' );

/**
 * Áp bộ lọc loại vào truy vấn danh sách admin.
 *
 * @param WP_Query $query Truy vấn.
 * @return void
 */
function mxt_inquiry_filter_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'mxt_inquiry' !== $query->get( 'post_type' ) ) {
		return;
	}
	$type = sanitize_key( mxt_input_string( $_GET, 'mxt_type', 20 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bộ lọc chỉ đọc.
	if ( isset( mxt_inquiry_types()[ $type ] ) ) {
		$query->set( 'meta_key', 'mxt_inquiry_type' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- danh sách admin nhỏ.
		$query->set( 'meta_value', $type ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- danh sách admin nhỏ.
	}
}
add_action( 'pre_get_posts', 'mxt_inquiry_filter_query' );

/**
 * Hộp chi tiết chỉ đọc.
 *
 * @return void
 */
function mxt_inquiry_meta_box() {
	add_meta_box( 'mxt-inquiry-details', __( 'Chi tiết tin nhắn', 'mxt' ), 'mxt_inquiry_meta_box_render', 'mxt_inquiry', 'normal', 'high' );
}
add_action( 'add_meta_boxes_mxt_inquiry', 'mxt_inquiry_meta_box' );

/**
 * Hiển thị hộp chi tiết (mọi giá trị đã escape, không sửa được).
 *
 * @param WP_Post $post Bản ghi.
 * @return void
 */
function mxt_inquiry_meta_box_render( $post ) {
	echo '<table class="widefat striped"><tbody>';
	foreach ( mxt_inquiry_fields() as $key => $label ) {
		$value = mxt_inquiry_value( $post->ID, $key );
		if ( '' === $value ) {
			continue;
		}
		printf(
			'<tr><th scope="row" class="mxt-inquiry-label">%s</th><td>%s</td></tr>',
			esc_html( $label ),
			nl2br( esc_html( $value ) )
		);
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Gửi qua form trên website. Thông tin chỉ để xem, không sửa được.', 'mxt' ) . '</p>';
}

/**
 * Bản ghi riêng tư (liên hệ/bản tin) và đơn WooCommerce không đổi trang công khai nào: không để WP Super Cache (T25)
 * xóa cache trang khi chúng được tạo/cập nhật.
 *
 * @param bool         $clear Cho phép xóa cache theo bài này.
 * @param WP_Post|null $post  Bài đang lưu.
 * @return bool
 */
function mxt_core_keep_page_cache( $clear, $post = null ) {
	if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'mxt_inquiry', 'shop_order', 'shop_order_placehold' ), true ) ) {
		return false;
	}
	return $clear;
}
add_filter( 'wp_super_cache_clear_post_cache', 'mxt_core_keep_page_cache', 10, 2 );

/**
 * Không đưa CPT riêng tư vào sitemap lõi (đã không public, thêm lớp chắc chắn).
 *
 * @param array $post_types Loại bài trong sitemap.
 * @return array
 */
function mxt_core_inquiry_sitemap( $post_types ) {
	unset( $post_types['mxt_inquiry'], $post_types['mxt_flight'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'mxt_core_inquiry_sitemap' );
