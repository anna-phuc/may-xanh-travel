<?php
/**
 * Đường bay phổ biến (T19): shortcode `[mxt_popular_routes limit="8" from="" routes=""]` + block `mxt/popular-routes`.
 *
 * - Giá "từ …" = giá nền Phổ thông THẤP NHẤT còn ghế trong 60 ngày tới + thuế phí 450.000 ₫ (quy tắc giá của
 *   design.md/DR-04: mọi giá hiển thị đã gồm thuế phí, 1 người lớn).
 * - Một truy vấn GROUP BY cho mọi tuyến (giá thấp nhất, thời gian bay, ngày gần nhất còn chỗ từ ngày mai), kết quả
 *   cache transient 10 phút, chỉ ghi SAU khi tính xong; không chứa dữ liệu người dùng. Xóa cache khi quản trị sửa
 *   giá/ghế hoặc khi sinh thêm lịch bay.
 * - Thẻ link tới `/tim-chuyen/` với ngày gần nhất còn chỗ (1 người lớn, Phổ thông). Tuyến chưa có lịch: thẻ vẫn hiện,
 *   ghi "Chưa có lịch bay" và link tới trang tìm chuyến với tuyến đã chọn.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Khóa transient. */
const MXT_ROUTES_CACHE = 'mxt_popular_routes_v1';

/**
 * Thứ tự tuyến phổ biến (chiều bay) + ảnh địa danh ở điểm đến (design.md, CREDITS.md).
 *
 * @return array<string,string> "HAN-SGN" => khóa ảnh trong assets/img/routes/.
 */
function mxt_popular_route_list() {
	$routes = array(
		'HAN-SGN' => 'landmark-81',
		'SGN-DAD' => 'cau-rong',
		'HAN-DAD' => 'cau-vang',
		'SGN-PQC' => 'phu-quoc-sunset-town',
		'HAN-CXR' => 'nha-trang',
		'SGN-DLI' => 'da-lat',
		'SGN-HAN' => 'hoan-kiem',
		'HPH-SGN' => 'ben-thanh',
		'HAN-PQC' => 'phu-quoc-bai-khem',
		'HAN-VCA' => 'can-tho',
		'SGN-CXR' => 'nha-trang',
		'DAD-HAN' => 'hoan-kiem',
		'DAD-SGN' => 'landmark-81',
		'CXR-HAN' => 'hoan-kiem',
		'CXR-SGN' => 'landmark-81',
		'PQC-HAN' => 'hoan-kiem',
		'PQC-SGN' => 'landmark-81',
		'DLI-SGN' => 'ben-thanh',
		'SGN-HPH' => 'may-troi',
		'VCA-HAN' => 'hoan-kiem',
	);
	/**
	 * Lọc danh sách tuyến phổ biến (thứ tự = thứ tự hiển thị).
	 *
	 * @param array $routes "ĐI-ĐẾN" => khóa ảnh.
	 */
	return (array) apply_filters( 'mxt_popular_routes', $routes );
}

/**
 * Số liệu mọi tuyến trong 60 ngày tới (cache 10 phút).
 *
 * @return array<string,array{min: int, duration: int, next: string}> "HAN-SGN" => số liệu.
 */
function mxt_popular_route_stats() {
	$cached = get_transient( MXT_ROUTES_CACHE );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$table    = Mxt_DB::table( 'flight_days' );
	$today    = mxt_today();
	$tomorrow = mxt_add_days( $today, 1 );
	$last     = mxt_add_days( $today, 59 );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bảng tùy chỉnh, tên bảng từ code; kết quả cache transient.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT origin, destination, MIN(price_eco) AS min_price, MIN(duration_min) AS duration, MIN(CASE WHEN flight_date >= %s THEN flight_date END) AS next_date
			FROM {$table}
			WHERE flight_date >= %s AND flight_date <= %s AND seats_eco > 0
			GROUP BY origin, destination",
			$tomorrow,
			$today,
			$last
		),
		ARRAY_A
	);
	// phpcs:enable
	$stats = array();
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		$stats[ $row['origin'] . '-' . $row['destination'] ] = array(
			'min'      => (int) $row['min_price'],
			'duration' => (int) $row['duration'],
			'next'     => is_string( $row['next_date'] ) && mxt_is_ymd( $row['next_date'] ) ? $row['next_date'] : '',
		);
	}
	set_transient( MXT_ROUTES_CACHE, $stats, 10 * MINUTE_IN_SECONDS );
	return $stats;
}

/**
 * Xóa cache số liệu tuyến (khi giá/ghế/lịch bay đổi).
 *
 * @return void
 */
function mxt_popular_routes_flush() {
	delete_transient( MXT_ROUTES_CACHE );
}
add_action( 'mxt_flight_day_updated', 'mxt_popular_routes_flush' );
add_action( 'mxt_schedule_generated', 'mxt_popular_routes_flush' );

/**
 * Chọn tuyến theo thuộc tính.
 *
 * @param int    $limit  1–20.
 * @param string $from   Mã sân bay đi ('' = mọi).
 * @param string $routes Danh sách "HAN-SGN,SGN-DAD" ('' = mặc định).
 * @return array<string,string> tuyến => khóa ảnh.
 */
function mxt_popular_routes_pick( $limit, $from, $routes ) {
	$all  = mxt_popular_route_list();
	$pick = array();
	if ( '' !== $routes ) {
		foreach ( explode( ',', strtoupper( $routes ) ) as $key ) {
			$key = trim( $key );
			if ( 1 === preg_match( '/^([A-Z]{3})-([A-Z]{3})$/', $key, $m ) && mxt_airport( $m[1] ) && mxt_airport( $m[2] ) && $m[1] !== $m[2] ) {
				$pick[ $key ] = isset( $all[ $key ] ) ? $all[ $key ] : 'may-troi';
			}
		}
	} else {
		foreach ( $all as $key => $img ) {
			if ( '' === $from || 0 === strpos( $key, $from . '-' ) ) {
				$pick[ $key ] = $img;
			}
		}
	}
	return array_slice( $pick, 0, $limit, true );
}

/**
 * HTML danh sách thẻ tuyến.
 *
 * @param array $atts limit, from, routes, heading (h2|h3).
 * @return string
 */
function mxt_render_popular_routes( array $atts ) {
	$limit   = max( 1, min( 20, absint( $atts['limit'] ) ) );
	$from    = strtoupper( sanitize_key( (string) $atts['from'] ) );
	$from    = null !== mxt_airport( $from ) ? $from : '';
	$heading = 'h2' === $atts['heading'] ? 'h2' : 'h3';
	$picks   = mxt_popular_routes_pick( $limit, $from, (string) $atts['routes'] );
	if ( ! $picks ) {
		return '';
	}
	wp_enqueue_style( 'mxt-routes' );
	$stats = mxt_popular_route_stats();
	$base  = MXT_BOOKING_URL . 'assets/img/routes/';
	$html  = '<ul class="mxt-ui mxt-routes" data-mxt-routes>';
	foreach ( $picks as $key => $img ) {
		list( $o, $d ) = explode( '-', $key );
		$origin        = mxt_airport( $o );
		$dest          = mxt_airport( $d );
		$stat          = isset( $stats[ $key ] ) ? $stats[ $key ] : null;
		$q             = array(
			'from'        => $o,
			'to'          => $d,
			'date'        => $stat && '' !== $stat['next'] ? $stat['next'] : '',
			'return_date' => '',
			'adults'      => 1,
			'children'    => 0,
			'infants'     => 0,
			'cabin'       => 'eco',
		);
		$url           = '' !== $q['date'] ? mxt_search_url( $q ) : add_query_arg(
			array(
				'from' => $o,
				'to'   => $d,
			),
			mxt_page_url( 'tim-chuyen' )
		);
		$html         .= '<li><article class="mxt-rc mxt-reveal" data-route="' . esc_attr( $key ) . '">';
		$html         .= '<div class="mxt-zoom"><img src="' . esc_url( $base . $img . '-640.jpg' ) . '" srcset="' . esc_url( $base . $img . '-320.jpg' ) . ' 320w, ' . esc_url( $base . $img . '-640.jpg' ) . ' 640w" sizes="(min-width: 1024px) 290px, (min-width: 768px) 140px, 112px" width="640" height="480" alt="" loading="lazy" decoding="async"></div>';
		$html         .= '<div class="mxt-rc-body"><span class="mxt-rc-code">' . esc_html( $o . ' → ' . $d ) . '</span>';
		$html         .= '<' . $heading . ' class="mxt-rc-title"><a class="mxt-stretch" href="' . esc_url( $url ) . '">' . esc_html( ( $origin ? $origin['city'] : $o ) . ' → ' . ( $dest ? $dest['city'] : $d ) ) . '</a></' . $heading . '>';
		if ( $stat ) {
			$html .= '<span class="mxt-rc-meta">' . esc_html__( 'Bay thẳng', 'mxt' ) . ' · <span class="mxt-nowrap">' . esc_html( mxt_format_duration( $stat['duration'] ) ) . '</span></span>';
			$html .= '<p class="mxt-rc-from"><small>' . esc_html__( 'từ', 'mxt' ) . '</small> <strong class="mxt-price" data-mxt-from="' . esc_attr( (string) Mxt_Pricing::adult_display_price( $stat['min'] ) ) . '">' . esc_html( mxt_format_vnd( Mxt_Pricing::adult_display_price( $stat['min'] ) ) ) . '</strong></p>';
			$html .= '<span class="mxt-rc-note">' . esc_html__( '1 người lớn, đã gồm thuế phí', 'mxt' ) . '</span>';
		} else {
			$html .= '<span class="mxt-rc-meta">' . esc_html__( 'Chưa có lịch bay trong 60 ngày tới', 'mxt' ) . '</span><span class="mxt-rc-note">' . esc_html__( 'Xem chuyến bay khác', 'mxt' ) . '</span>';
		}
		$html .= '</div></article></li>';
	}
	return $html . '</ul>';
}

/**
 * Shortcode `[mxt_popular_routes]`.
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_popular_routes_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'limit'   => '8',
			'from'    => '',
			'routes'  => '',
			'heading' => 'h3',
		),
		is_array( $atts ) ? $atts : array(),
		'mxt_popular_routes'
	);
	return mxt_render_popular_routes( array_map( 'strval', $atts ) );
}
add_shortcode( 'mxt_popular_routes', 'mxt_core_popular_routes_shortcode' );

/**
 * CSS thẻ tuyến + block `mxt/popular-routes` (động, render PHP).
 *
 * @return void
 */
function mxt_core_register_routes_assets() {
	$file = MXT_BOOKING_DIR . 'assets/css/routes.css';
	wp_register_style( 'mxt-routes', MXT_BOOKING_URL . 'assets/css/routes.css', array(), MXT_BOOKING_VERSION . '.' . ( is_readable( $file ) ? filemtime( $file ) : '0' ) );
}
add_action( 'wp_enqueue_scripts', 'mxt_core_register_routes_assets', 5 );
add_action( 'enqueue_block_editor_assets', 'mxt_core_register_routes_assets', 5 );

/**
 * Nạp CSS trong <head> khi trang có shortcode/block (tránh nháy giao diện).
 *
 * @return void
 */
function mxt_core_routes_enqueue_for_content() {
	$post = is_singular() ? get_post() : null;
	if ( $post instanceof WP_Post && ( has_shortcode( (string) $post->post_content, 'mxt_popular_routes' ) || has_block( 'mxt/popular-routes', $post ) ) ) {
		wp_enqueue_style( 'mxt-routes' );
	}
}
add_action( 'wp_enqueue_scripts', 'mxt_core_routes_enqueue_for_content', 20 );

// Khối `mxt/popular-routes`: blocks/popular-routes/block.json + mxt_block_render_popular_routes() (includes/blocks.php).
