<?php
/**
 * Seed lớp WooCommerce của luồng đặt vé (T12–T14, nhánh A).
 * Chạy bằng: bash scripts/wp.sh may-xanh-travel eval-file sites/may-xanh-travel/seed/woo.php (seed.sh bước 5).
 *
 * Idempotent: mỗi mục đọc trạng thái hiện tại, chỉ ghi khi lệch; không xóa gì.
 * - Trang WooCommerce đổi slug tiếng Việt: thanh-toan, gio-hang, tai-khoan; trang cửa hàng → draft (không có shop công khai).
 *   Tác giả hư cấu "Quang Minh", không bình luận, Kadence ẩn tiêu đề (trang tự in H1).
 * - 1 sản phẩm ảo ẩn dùng chung "Đặt chỗ máy bay" (meta mxt_seed_key = booking-product), giá do plugin tính lại.
 *   Sản phẩm thử SPIKE T02 (SKU MXT-SPIKE-T02) → draft.
 * - Mã giảm giá baydi50k: fixed_cart 50.000 ₫, dùng riêng.
 * - Cổng: "Thanh toán thử (sandbox)" (mxt_sandbox) + "Chuyển khoản VietQR (mẫu)" (bacs, tài khoản MẪU), tắt séc/COD;
 *   thứ tự sandbox trước. Không cổng nào gọi mạng hay dùng khóa.
 * - Quốc gia bán: chỉ Việt Nam.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_page_id' ) ) {
	WP_CLI::error( 'WooCommerce chưa bật – chạy seed/setup.sh trước.' );
}

$mxt_author_user = get_user_by( 'login', 'quang.minh' );
if ( ! $mxt_author_user ) {
	WP_CLI::error( 'Thiếu tác giả hư cấu quang.minh – chạy seed/pages.php trước (seed.sh bước 4).' );
}
$mxt_author = (int) $mxt_author_user->ID;

/**
 * Cập nhật option khi khác giá trị hiện tại.
 *
 * @param string $name  Tên option.
 * @param mixed  $value Giá trị.
 * @return void
 */
function mxt_seed_woo_option( $name, $value ) {
	$current = get_option( $name );
	$same    = is_scalar( $value ) ? is_scalar( $current ) && (string) $current === (string) $value : $current === $value;
	if ( ! $same ) {
		update_option( $name, $value );
		WP_CLI::log( '• option ' . $name . ' cập nhật' );
	}
}

/**
 * Trang WooCommerce: slug/tiêu đề/nội dung/trạng thái/tác giả + meta hiển thị Kadence.
 *
 * @param string $key     Khóa trang Woo (checkout|cart|myaccount|shop).
 * @param array  $want    post_name, post_title, post_content, post_status.
 * @param int    $author  Tác giả.
 * @return int
 */
function mxt_seed_woo_page( $key, array $want, $author ) {
	$id = (int) wc_get_page_id( $key );
	if ( $id <= 0 || ! get_post( $id ) ) {
		$id = (int) wp_insert_post(
			array_merge(
				$want,
				array(
					'post_type'      => 'page',
					'post_author'    => $author,
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				)
			)
		);
		update_option( 'woocommerce_' . $key . '_page_id', $id );
		WP_CLI::log( '• trang Woo ' . $key . ' (#' . $id . ') đã tạo' );
	}
	$post   = get_post( $id );
	$update = array();
	foreach ( $want as $field => $value ) {
		if ( (string) $post->$field !== (string) $value ) {
			$update[ $field ] = $value;
		}
	}
	if ( (int) $post->post_author !== $author ) {
		$update['post_author'] = $author;
	}
	if ( 'closed' !== $post->comment_status ) {
		$update['comment_status'] = 'closed';
		$update['ping_status']    = 'closed';
	}
	if ( $update ) {
		$update['ID'] = $id;
		wp_update_post( $update );
		WP_CLI::log( '• trang Woo ' . $key . ' (#' . $id . ') cập nhật: ' . implode( ', ', array_keys( $update ) ) );
	} else {
		WP_CLI::log( '• trang Woo ' . $key . ' (#' . $id . ') /' . $post->post_name . '/ đã đúng' );
	}
	foreach ( array(
		'mxt_seed_key'            => 'woo-' . $key,
		'_kad_post_title'         => 'hide',
		'_kad_post_layout'        => 'fullwidth',
		'_kad_post_content_style' => 'unboxed',
		'_kad_post_feature'       => 'hide',
	) as $meta => $value ) {
		if ( get_post_meta( $id, $meta, true ) !== $value ) {
			update_post_meta( $id, $meta, $value );
		}
	}
	return $id;
}

/**
 * Nội dung trang: nhóm khối có class giao diện của plugin bọc shortcode WooCommerce.
 *
 * @param string $shortcode Shortcode.
 * @param string $class     Class thêm.
 * @return string
 */
function mxt_seed_woo_content( $shortcode, $class ) {
	return "<!-- wp:group {\"className\":\"mxt-ui mxt-wrap {$class}\"} -->\n<div class=\"wp-block-group mxt-ui mxt-wrap {$class}\"><!-- wp:shortcode -->\n[{$shortcode}]\n<!-- /wp:shortcode --></div>\n<!-- /wp:group -->";
}

// 1) Trang WooCommerce – slug tiếng Việt.
mxt_seed_woo_page(
	'checkout',
	array(
		'post_name'    => 'thanh-toan',
		'post_title'   => 'Thanh toán',
		'post_content' => mxt_seed_woo_content( 'woocommerce_checkout', 'mxt-co-page' ),
		'post_status'  => 'publish',
	),
	$mxt_author
);
mxt_seed_woo_page(
	'cart',
	array(
		'post_name'    => 'gio-hang',
		'post_title'   => 'Giỏ hàng',
		'post_content' => mxt_seed_woo_content( 'woocommerce_cart', 'mxt-cart-page' ),
		'post_status'  => 'publish',
	),
	$mxt_author
);
mxt_seed_woo_page(
	'myaccount',
	array(
		'post_name'    => 'tai-khoan',
		'post_title'   => 'Tài khoản',
		'post_content' => mxt_seed_woo_content( 'woocommerce_my_account', 'mxt-account-page' ),
		'post_status'  => 'publish',
	),
	$mxt_author
);
mxt_seed_woo_page(
	'shop',
	array(
		'post_name'   => 'cua-hang',
		'post_title'  => 'Cửa hàng',
		'post_status' => 'draft',
	),
	$mxt_author
);

// 2) Sản phẩm ảo ẩn dùng chung.
$mxt_found = get_posts(
	array(
		'post_type'      => 'product',
		'post_status'    => 'any',
		'meta_key'       => 'mxt_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- seed chạy một lần.
		'meta_value'     => 'booking-product', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- seed chạy một lần.
		'fields'         => 'ids',
		'posts_per_page' => 1,
	)
);
$mxt_product = $mxt_found ? wc_get_product( (int) $mxt_found[0] ) : new WC_Product_Simple();
$mxt_props   = array(
	'name'               => 'Đặt chỗ máy bay',
	'slug'               => 'dat-cho-may-bay',
	'status'             => 'publish',
	'catalog_visibility' => 'hidden',
	'virtual'            => true,
	'downloadable'       => false,
	'sold_individually'  => true,
	'regular_price'      => '0',
	'tax_status'         => 'none',
	'manage_stock'       => false,
	'reviews_allowed'    => false,
	'short_description'  => 'Sản phẩm kỹ thuật dùng chung cho mọi đặt chỗ (ẩn, không bán lẻ). Giá do plugin Mây Xanh Booking tính lại cho từng đặt chỗ. Website demo — vé không có giá trị sử dụng.',
);
$mxt_changed = array();
foreach ( $mxt_props as $mxt_prop => $mxt_value ) {
	$mxt_current = call_user_func( array( $mxt_product, 'get_' . $mxt_prop ), 'edit' );
	if ( $mxt_current !== $mxt_value ) {
		call_user_func( array( $mxt_product, 'set_' . $mxt_prop ), $mxt_value );
		$mxt_changed[] = $mxt_prop;
	}
}
if ( ! $mxt_product->get_id() || $mxt_changed ) {
	$mxt_product_id = $mxt_product->save();
	WP_CLI::log( '• sản phẩm ẩn "Đặt chỗ máy bay" (#' . $mxt_product_id . ') lưu: ' . implode( ', ', $mxt_changed ) );
} else {
	$mxt_product_id = $mxt_product->get_id();
	WP_CLI::log( '• sản phẩm ẩn "Đặt chỗ máy bay" (#' . $mxt_product_id . ') đã đúng' );
}
if ( get_post_meta( $mxt_product_id, 'mxt_seed_key', true ) !== 'booking-product' ) {
	update_post_meta( $mxt_product_id, 'mxt_seed_key', 'booking-product' );
}
if ( (int) get_post_field( 'post_author', $mxt_product_id ) !== $mxt_author ) {
	wp_update_post(
		array(
			'ID'          => $mxt_product_id,
			'post_author' => $mxt_author,
		)
	);
}
mxt_seed_woo_option( 'mxt_woo_product_id', (int) $mxt_product_id );

// Sản phẩm thử của spike T02 → draft (không xóa; người dùng tự dọn nếu muốn).
$mxt_spike = wc_get_product_id_by_sku( 'MXT-SPIKE-T02' );
if ( $mxt_spike && 'publish' === get_post_status( $mxt_spike ) ) {
	wp_update_post(
		array(
			'ID'          => $mxt_spike,
			'post_status' => 'draft',
		)
	);
	WP_CLI::log( '• sản phẩm thử SPIKE #' . $mxt_spike . ' → draft' );
}

// 3) Mã giảm giá baydi50k (fixed_cart 50.000 ₫, dùng riêng, áp cho sản phẩm đặt chỗ). Từ QC-BACKEND BE-MXT-03 mã ưu đãi
//    WooCommerce là nguồn chính của khuyến mãi vé (mxt-booking/includes/promos.php): admin thêm/sửa mã ở Marketing → Mã ưu
//    đãi. Seed chỉ đảm bảo mã demo này tồn tại và đúng 50.000 ₫.
$mxt_coupon_id = wc_get_coupon_id_by_code( 'baydi50k' );
$mxt_coupon    = new WC_Coupon( $mxt_coupon_id ? $mxt_coupon_id : 0 );
$mxt_cprops    = array(
	'code'           => 'baydi50k',
	'discount_type'  => 'fixed_cart',
	'amount'         => '50000',
	'individual_use' => true,
	'description'    => 'BAYDI50K – giảm 50.000 ₫ mỗi đơn (website demo).',
	'product_ids'    => array( (int) $mxt_product_id ),
);
$mxt_changed   = array();
foreach ( $mxt_cprops as $mxt_prop => $mxt_value ) {
	$mxt_current = call_user_func( array( $mxt_coupon, 'get_' . $mxt_prop ), 'edit' );
	$mxt_same    = is_array( $mxt_value )
		? array_map( 'intval', (array) $mxt_current ) === $mxt_value
		: (string) $mxt_current === (string) $mxt_value;
	if ( ! $mxt_same ) {
		call_user_func( array( $mxt_coupon, 'set_' . $mxt_prop ), $mxt_value );
		$mxt_changed[] = $mxt_prop;
	}
}
if ( ! $mxt_coupon->get_id() || $mxt_changed ) {
	$mxt_coupon->save();
	WP_CLI::log( '• mã giảm giá baydi50k (#' . $mxt_coupon->get_id() . ') lưu: ' . implode( ', ', $mxt_changed ) );
} else {
	WP_CLI::log( '• mã giảm giá baydi50k (#' . $mxt_coupon->get_id() . ') đã đúng' );
}

// 4) Cổng thanh toán (không gọi mạng, không khóa).
$mxt_sandbox = array(
	'enabled'     => 'yes',
	'title'       => 'Thanh toán thử (sandbox)',
	'description' => 'Giả lập thanh toán thành công, dùng để trải nghiệm trọn luồng đặt vé. Không thu tiền thật.',
);
$mxt_bacs    = array(
	'enabled'         => 'yes',
	'title'           => 'Chuyển khoản VietQR (mẫu)',
	'description'     => 'Hiện mã QR mẫu và nội dung chuyển khoản sau khi đặt. Đặt chỗ ở trạng thái “Chờ thanh toán” (giữ ghế tối đa 4 giờ). Không chuyển tiền thật.',
	'instructions'    => 'Mã QR và tài khoản trên trang xác nhận là MẪU của website demo – không quét được, không chuyển khoản thật.',
	'account_details' => '',
);
foreach ( array(
	'woocommerce_mxt_sandbox_settings' => $mxt_sandbox,
	'woocommerce_bacs_settings'        => $mxt_bacs,
) as $mxt_opt => $mxt_want ) {
	$mxt_current = get_option( $mxt_opt );
	$mxt_merged  = array_merge( is_array( $mxt_current ) ? $mxt_current : array(), $mxt_want );
	mxt_seed_woo_option( $mxt_opt, $mxt_merged );
}
mxt_seed_woo_option(
	'woocommerce_bacs_accounts',
	array(
		array(
			'account_name'   => 'MAY XANH TRAVEL (DEMO)',
			'account_number' => '0123 456 789',
			'bank_name'      => 'Ngân hàng Mẫu (demo)',
			'sort_code'      => '',
			'iban'           => '',
			'bic'            => '',
		),
	)
);
foreach ( array( 'woocommerce_cheque_settings', 'woocommerce_cod_settings' ) as $mxt_opt ) {
	$mxt_current = get_option( $mxt_opt );
	if ( is_array( $mxt_current ) && isset( $mxt_current['enabled'] ) && 'no' !== $mxt_current['enabled'] ) {
		$mxt_current['enabled'] = 'no';
		mxt_seed_woo_option( $mxt_opt, $mxt_current );
	}
}
mxt_seed_woo_option(
	'woocommerce_gateway_order',
	array(
		'mxt_sandbox' => 0,
		'bacs'        => 1,
		'cheque'      => 2,
		'cod'         => 3,
	)
);

// 5) Chỉ bán cho Việt Nam (không ô quốc gia ở checkout).
mxt_seed_woo_option( 'woocommerce_allowed_countries', 'specific' );
mxt_seed_woo_option( 'woocommerce_specific_allowed_countries', array( 'VN' ) );

// 6) Câu về dữ liệu cá nhân ở checkout: option được lưu tiếng Anh lúc cài WooCommerce → đặt bản tiếng Việt.
mxt_seed_woo_option( 'woocommerce_checkout_privacy_policy_text', 'Họ tên, số điện thoại và email chỉ dùng để gửi vé và hỗ trợ đặt chỗ này. Đây là website demo: không thu tiền thật, vé không có giá trị sử dụng.' );
mxt_seed_woo_option( 'woocommerce_registration_privacy_policy_text', 'Thông tin của bạn chỉ dùng để quản lý đặt chỗ trên website demo này.' );

WP_CLI::success( 'Lớp WooCommerce của luồng đặt vé sẵn sàng.' );
