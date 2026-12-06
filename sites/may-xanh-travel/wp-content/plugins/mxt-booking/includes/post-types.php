<?php
/**
 * CPT `mxt_flight` (chuyến bay mẫu – lịch tuần) và taxonomy `mxt_airline` (hãng hư cấu) – T04.
 *
 * Cả hai không công khai (không URL, không REST, không sitemap); chỉ quản trị viên quản lý
 * (cap riêng map về `manage_options`). Bộ sinh lịch (T07) đọc meta của bài mẫu để tạo dòng
 * `mxt_flight_days` theo ngày.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Định nghĩa meta của chuyến bay mẫu: khóa => [kiểu, giá trị mặc định].
 *
 * @return array<string, array{type: string, default: mixed}>
 */
function mxt_flight_meta_fields() {
	return array(
		'mxt_origin'       => array(
			'type'    => 'string',
			'default' => '',
		),
		'mxt_destination'  => array(
			'type'    => 'string',
			'default' => '',
		),
		'mxt_dep_time'     => array(
			'type'    => 'string',
			'default' => '',
		),
		'mxt_duration_min' => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_weekdays'     => array(
			'type'    => 'string',
			'default' => '1,2,3,4,5,6,7',
		),
		'mxt_base_eco'     => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_base_prem'    => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_base_biz'     => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_seats_eco'    => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_seats_prem'   => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_seats_biz'    => array(
			'type'    => 'integer',
			'default' => 0,
		),
		// Dải giá Phổ thông theo ngày (bộ sinh lịch kẹp giá trong dải; 0 = không kẹp).
		'mxt_price_min'    => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'mxt_price_max'    => array(
			'type'    => 'integer',
			'default' => 0,
		),
	);
}

/**
 * Cap của dữ liệu chỉ quản trị viên quản lý: mọi cap nguyên thủy map về `manage_options`.
 *
 * @param bool $allow_create Cho phép tạo mới bằng tay (chuyến bay: có; liên hệ: không).
 * @return array<string, string>
 */
function mxt_admin_only_caps( $allow_create = true ) {
	$admin = 'manage_options';
	return array(
		'edit_posts'             => $admin,
		'edit_others_posts'      => $admin,
		'edit_private_posts'     => $admin,
		'edit_published_posts'   => $admin,
		'publish_posts'          => $admin,
		'read_private_posts'     => $admin,
		'delete_posts'           => $admin,
		'delete_private_posts'   => $admin,
		'delete_published_posts' => $admin,
		'delete_others_posts'    => $admin,
		'create_posts'           => $allow_create ? $admin : 'do_not_allow',
	);
}

/**
 * Đăng ký CPT `mxt_flight` và taxonomy `mxt_airline`.
 *
 * @return void
 */
function mxt_register_flight_types() {
	register_post_type(
		'mxt_flight',
		array(
			'labels'              => array(
				'name'               => __( 'Chuyến bay mẫu', 'mxt' ),
				'singular_name'      => __( 'Chuyến bay mẫu', 'mxt' ),
				'menu_name'          => __( 'Chuyến bay', 'mxt' ),
				'all_items'          => __( 'Tất cả chuyến bay mẫu', 'mxt' ),
				'add_new'            => __( 'Thêm chuyến', 'mxt' ),
				'add_new_item'       => __( 'Thêm chuyến bay mẫu', 'mxt' ),
				'edit_item'          => __( 'Sửa chuyến bay mẫu', 'mxt' ),
				'new_item'           => __( 'Chuyến bay mẫu mới', 'mxt' ),
				'search_items'       => __( 'Tìm chuyến bay mẫu', 'mxt' ),
				'not_found'          => __( 'Chưa có chuyến bay mẫu.', 'mxt' ),
				'not_found_in_trash' => __( 'Thùng rác không có chuyến bay mẫu.', 'mxt' ),
			),
			'description'         => __( 'Lịch tuần của một số hiệu chuyến bay (dữ liệu giả lập). Bộ sinh lịch tạo từng ngày bay từ mẫu này.', 'mxt' ),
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
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-airplane',
			'supports'            => array( 'title' ),
			'capability_type'     => array( 'mxt_flight', 'mxt_flights' ),
			'capabilities'        => mxt_admin_only_caps( true ),
			'map_meta_cap'        => true,
		)
	);

	register_taxonomy(
		'mxt_airline',
		array( 'mxt_flight' ),
		array(
			'labels'             => array(
				'name'          => __( 'Hãng bay', 'mxt' ),
				'singular_name' => __( 'Hãng bay', 'mxt' ),
				'menu_name'     => __( 'Hãng bay', 'mxt' ),
				'all_items'     => __( 'Tất cả hãng bay', 'mxt' ),
				'edit_item'     => __( 'Sửa hãng bay', 'mxt' ),
				'add_new_item'  => __( 'Thêm hãng bay', 'mxt' ),
				'search_items'  => __( 'Tìm hãng bay', 'mxt' ),
				'not_found'     => __( 'Chưa có hãng bay.', 'mxt' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_nav_menus'  => false,
			'show_tagcloud'      => false,
			'show_in_quick_edit' => true,
			'show_admin_column'  => true,
			'show_in_rest'       => false,
			'hierarchical'       => false,
			'rewrite'            => false,
			'query_var'          => false,
			'capabilities'       => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'manage_options',
			),
		)
	);

	foreach ( mxt_flight_meta_fields() as $key => $field ) {
		register_post_meta(
			'mxt_flight',
			$key,
			array(
				'type'              => $field['type'],
				'single'            => true,
				'default'           => $field['default'],
				'show_in_rest'      => false,
				'sanitize_callback' => 'mxt_sanitize_flight_meta',
				'auth_callback'     => 'mxt_flight_meta_auth',
			)
		);
	}

	register_term_meta(
		'mxt_airline',
		'mxt_code',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => 'mxt_sanitize_airline_code',
			'auth_callback'     => 'mxt_airline_meta_auth',
		)
	);
	register_term_meta(
		'mxt_airline',
		'mxt_color',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => 'mxt_sanitize_hex_color',
			'auth_callback'     => 'mxt_airline_meta_auth',
		)
	);
}
add_action( 'init', 'mxt_register_flight_types' );

/**
 * Sanitize meta chuyến bay mẫu theo khóa (kiểm kiểu trước; giá trị sai → giá trị mặc định).
 *
 * @param mixed  $value    Giá trị.
 * @param string $meta_key Khóa meta.
 * @return string|int
 */
function mxt_sanitize_flight_meta( $value, $meta_key ) {
	$fields  = mxt_flight_meta_fields();
	$default = isset( $fields[ $meta_key ] ) ? $fields[ $meta_key ]['default'] : '';

	if ( ! is_scalar( $value ) ) {
		return $default;
	}
	$value = trim( (string) $value );

	switch ( $meta_key ) {
		case 'mxt_origin':
		case 'mxt_destination':
			$code = strtoupper( $value );
			return null !== mxt_airport( $code, true ) ? $code : '';
		case 'mxt_dep_time':
			return mxt_is_hm( $value ) ? $value : '';
		case 'mxt_weekdays':
			return mxt_sanitize_weekdays( $value );
		case 'mxt_duration_min':
			return min( 1440, max( 0, (int) $value ) );
		case 'mxt_seats_eco':
		case 'mxt_seats_prem':
		case 'mxt_seats_biz':
			return min( 999, max( 0, (int) $value ) );
		default:
			// Giá nền VND (số nguyên không âm, tối đa 100 triệu).
			return min( 100000000, max( 0, (int) $value ) );
	}
}

/**
 * Chuẩn hóa danh sách thứ trong tuần `1,2,…,7` (1 = thứ Hai), bỏ trùng, sắp tăng.
 *
 * @param mixed $value Chuỗi CSV hoặc mảng số.
 * @return string
 */
function mxt_sanitize_weekdays( $value ) {
	if ( is_string( $value ) ) {
		$value = explode( ',', $value );
	}
	if ( ! is_array( $value ) ) {
		return '';
	}
	$days = array();
	foreach ( $value as $day ) {
		if ( is_scalar( $day ) && 1 === preg_match( '/^[1-7]$/', trim( (string) $day ) ) ) {
			$days[] = (int) $day;
		}
	}
	$days = array_unique( $days );
	sort( $days );
	return implode( ',', $days );
}

/**
 * Sanitize mã hãng: 2–3 chữ in hoa/số.
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function mxt_sanitize_airline_code( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = strtoupper( trim( $value ) );
	return 1 === preg_match( '/^[A-Z0-9]{2,3}$/', $value ) ? $value : '';
}

/**
 * Sanitize màu hex (`#RRGGBB`).
 *
 * @param mixed $value Giá trị.
 * @return string
 */
function mxt_sanitize_hex_color( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$color = sanitize_hex_color( trim( $value ) );
	return is_string( $color ) ? $color : '';
}

/**
 * Quyền ghi meta chuyến bay: người sửa được bài đó.
 *
 * @param bool   $allowed  Mặc định.
 * @param string $meta_key Khóa.
 * @param int    $post_id  Id bài.
 * @return bool
 */
function mxt_flight_meta_auth( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Quyền ghi term meta hãng bay.
 *
 * @return bool
 */
function mxt_airline_meta_auth() {
	return current_user_can( 'manage_options' );
}

/**
 * Hãng bay theo mã (SM/LS/BX…), cache theo request.
 *
 * @return array<string, array{id: int, code: string, name: string, color: string}> Mã => thông tin.
 */
function mxt_airlines() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache = array();
	$terms = get_terms(
		array(
			'taxonomy'   => 'mxt_airline',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return $cache;
	}
	foreach ( $terms as $term ) {
		$code = (string) get_term_meta( $term->term_id, 'mxt_code', true );
		if ( '' === $code ) {
			continue;
		}
		$cache[ $code ] = array(
			'id'    => (int) $term->term_id,
			'code'  => $code,
			'name'  => $term->name,
			'color' => (string) get_term_meta( $term->term_id, 'mxt_color', true ),
		);
	}
	return $cache;
}

/**
 * Hãng bay theo term id.
 *
 * @param int $term_id Id term.
 * @return array|null
 */
function mxt_airline_by_id( $term_id ) {
	foreach ( mxt_airlines() as $airline ) {
		if ( (int) $term_id === $airline['id'] ) {
			return $airline;
		}
	}
	return null;
}

/**
 * Trả 404 cho `/?post_type=mxt_flight|mxt_inquiry` ở giao diện công khai.
 *
 * WordPress bỏ query var `post_type` của loại bài không công khai và rơi về trang chủ (200);
 * đổi thành 404 cho rõ ràng (PLAN T04).
 *
 * @return void
 */
function mxt_private_types_404() {
	if ( is_admin() || ! isset( $_GET['post_type'] ) || ! is_string( $_GET['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc để trả 404.
		return;
	}
	$type = sanitize_key( wp_unslash( $_GET['post_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc để trả 404.
	if ( in_array( $type, array( 'mxt_flight', 'mxt_inquiry' ), true ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
add_action( 'wp', 'mxt_private_types_404' );

/**
 * Loại CPT riêng khỏi sitemap (dù đã không công khai).
 *
 * @param array $post_types Loại bài trong sitemap.
 * @return array
 */
function mxt_sitemap_post_types( $post_types ) {
	unset( $post_types['mxt_flight'], $post_types['mxt_inquiry'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'mxt_sitemap_post_types' );

/**
 * Loại taxonomy hãng bay khỏi sitemap.
 *
 * @param array $taxonomies Taxonomy trong sitemap.
 * @return array
 */
function mxt_sitemap_taxonomies( $taxonomies ) {
	unset( $taxonomies['mxt_airline'] );
	return $taxonomies;
}
add_filter( 'wp_sitemaps_taxonomies', 'mxt_sitemap_taxonomies' );
