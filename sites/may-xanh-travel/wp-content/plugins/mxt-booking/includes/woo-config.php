<?php
/**
 * Cấu hình WooCommerce cho luồng đặt vé (T12, nhánh A) + nạp cổng thanh toán (T14) và cầu nối giỏ (T13).
 *
 * - Checkout classic `[woocommerce_checkout]` ở `/thanh-toan/`: chỉ họ tên + SĐT Việt Nam + email, không địa chỉ,
 *   không vận chuyển, không ghi chú đơn; dải "Bản demo" (dòng "Website demo" chỉ ở footer – đúng 1 lần mỗi trang), stepper, đồng hồ giữ chỗ, tóm tắt đặt chỗ.
 * - Không có cửa hàng/sản phẩm công khai: trang cửa hàng, trang sản phẩm, danh mục sản phẩm → 404; sản phẩm không có
 *   trong sitemap; Store API (`/wc/store/…`) tắt (checkout classic không dùng).
 * - Email khách của WooCommerce (đang xử lý / tạm giữ / hoàn thành) và email "đơn mới" cho quản trị tắt: plugin gửi
 *   email tiếng Việt riêng (emails.php) để không trùng.
 * Phần option (VND, không thập phân, tắt vận chuyển/thuế…) đặt bằng seed/setup.sh; trang, sản phẩm ẩn, mã giảm giá,
 * cổng thanh toán đặt bằng seed/woo.php (idempotent).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Môi trường đang chạy (lọc được qua `mxt_environment_type` – dùng để kiểm cổng sandbox ở "production").
 *
 * @return string local|development|staging|production.
 */
function mxt_environment_type() {
	return (string) apply_filters( 'mxt_environment_type', wp_get_environment_type() );
}

/**
 * Cho phép thanh toán thử (sandbox)? Không bao giờ ở production.
 *
 * @return bool
 */
function mxt_sandbox_payments_allowed() {
	return 'production' !== mxt_environment_type();
}

/**
 * WooCommerce đang chạy?
 *
 * @return bool
 */
function mxt_woo_active() {
	return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
}

/**
 * Nạp cổng sandbox + cầu nối khi WooCommerce đã nạp.
 *
 * @return void
 */
function mxt_core_woo_boot() {
	if ( ! mxt_woo_active() || ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	require_once MXT_BOOKING_DIR . 'includes/class-mxt-gateway-sandbox.php';
	Mxt_Woo_Bridge::init();
	add_filter( 'woocommerce_payment_gateways', 'mxt_core_woo_gateways' );
}
add_action( 'plugins_loaded', 'mxt_core_woo_boot', 20 );

/**
 * Đăng ký cổng "Thanh toán thử (sandbox)".
 *
 * @param array $gateways Lớp cổng.
 * @return array
 */
function mxt_core_woo_gateways( $gateways ) {
	$gateways[] = 'Mxt_Gateway_Sandbox';
	return $gateways;
}

// Trường checkout: họ tên + SĐT Việt Nam + email.

/**
 * Chỉ giữ họ tên, SĐT, email; bỏ địa chỉ, vận chuyển, ghi chú đơn.
 *
 * @param array $fields Trường checkout.
 * @return array
 */
function mxt_core_woo_checkout_fields( $fields ) {
	$billing = isset( $fields['billing'] ) && is_array( $fields['billing'] ) ? $fields['billing'] : array();
	$keep    = array(
		'billing_first_name' => array(
			'label'             => __( 'Họ và tên', 'mxt' ),
			'type'              => 'text',
			'required'          => true,
			'class'             => array( 'form-row-wide' ),
			'autocomplete'      => 'name',
			'priority'          => 10,
			'custom_attributes' => array( 'maxlength' => '80' ),
		),
		'billing_phone'      => array(
			'label'             => __( 'Số điện thoại', 'mxt' ),
			'type'              => 'tel',
			'required'          => true,
			'class'             => array( 'form-row-first' ),
			'autocomplete'      => 'tel',
			'placeholder'       => '0912 345 678',
			'validate'          => array( 'phone' ),
			'priority'          => 20,
			'custom_attributes' => array(
				'maxlength' => '20',
				'inputmode' => 'tel',
			),
		),
		'billing_email'      => array(
			'label'             => __( 'Email nhận vé', 'mxt' ),
			'type'              => 'email',
			'required'          => true,
			'class'             => array( 'form-row-last' ),
			'autocomplete'      => 'email',
			'validate'          => array( 'email' ),
			'priority'          => 30,
			'custom_attributes' => array( 'maxlength' => '100' ),
		),
	);
	foreach ( $keep as $key => $def ) {
		$keep[ $key ] = array_merge( isset( $billing[ $key ] ) ? $billing[ $key ] : array(), $def );
	}
	$fields['billing']  = $keep;
	$fields['shipping'] = array();
	$fields['order']    = array();
	return $fields;
}
add_filter( 'woocommerce_checkout_fields', 'mxt_core_woo_checkout_fields', 20 );
add_filter( 'woocommerce_enable_order_notes_field', '__return_false' );
add_filter( 'woocommerce_cart_needs_shipping', '__return_false' );
add_filter( 'woocommerce_cart_needs_shipping_address', '__return_false' );

/**
 * Điền sẵn người liên hệ từ đặt chỗ trong giỏ (khách nhập ở bước Hành khách).
 *
 * @param mixed  $value Giá trị trước (null = để WooCommerce tự lấy).
 * @param string $input Tên trường.
 * @return mixed
 */
function mxt_core_woo_prefill( $value, $input ) {
	$map = array(
		'billing_first_name' => 'contact_name',
		'billing_phone'      => 'contact_phone',
		'billing_email'      => 'contact_email',
	);
	if ( null !== $value || ! isset( $map[ $input ] ) || ! class_exists( 'Mxt_Woo_Bridge' ) ) {
		return $value;
	}
	$booking = Mxt_Woo_Bridge::cart_booking();
	return $booking && '' !== (string) $booking[ $map[ $input ] ] ? (string) $booking[ $map[ $input ] ] : $value;
}
add_filter( 'woocommerce_checkout_get_value', 'mxt_core_woo_prefill', 10, 2 );

/**
 * Chuẩn hóa SĐT Việt Nam: bỏ khoảng trắng/dấu chấm/gạch/ngoặc.
 *
 * @param string $phone SĐT nhập.
 * @return string
 */
function mxt_normalize_vn_phone( $phone ) {
	return (string) preg_replace( '/[\s.\-()]/', '', (string) $phone );
}

/**
 * SĐT Việt Nam hợp lệ: `^(0|\+84)\d{9}$` (sau khi chuẩn hóa).
 *
 * @param string $phone SĐT đã chuẩn hóa.
 * @return bool
 */
function mxt_is_vn_phone( $phone ) {
	return is_string( $phone ) && 1 === preg_match( '/^(0|\+84)\d{9}$/', $phone );
}

/**
 * Dữ liệu checkout sau khi WooCommerce đọc: chuẩn hóa SĐT, quốc gia VN (không có ô địa chỉ).
 *
 * @param array $data Dữ liệu.
 * @return array
 */
function mxt_core_woo_posted_data( $data ) {
	if ( isset( $data['billing_phone'] ) && is_string( $data['billing_phone'] ) ) {
		$data['billing_phone'] = mxt_normalize_vn_phone( $data['billing_phone'] );
	}
	if ( isset( $data['billing_first_name'] ) && is_string( $data['billing_first_name'] ) ) {
		$data['billing_first_name'] = trim( (string) preg_replace( '/\s+/u', ' ', $data['billing_first_name'] ) );
	}
	$data['billing_country']   = 'VN';
	$data['billing_last_name'] = '';
	return $data;
}
add_filter( 'woocommerce_checkout_posted_data', 'mxt_core_woo_posted_data' );

/**
 * Kiểm họ tên + SĐT ở server (lỗi tiếng Việt).
 *
 * @param array    $data   Dữ liệu checkout.
 * @param WP_Error $errors Lỗi.
 * @return void
 */
function mxt_core_woo_validate_contact( $data, $errors ) {
	$name  = isset( $data['billing_first_name'] ) && is_string( $data['billing_first_name'] ) ? $data['billing_first_name'] : '';
	$phone = isset( $data['billing_phone'] ) && is_string( $data['billing_phone'] ) ? $data['billing_phone'] : '';
	if ( '' !== $name && ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 80 || 1 !== preg_match( "/^\\p{L}[\\p{L}\\s'.-]*$/u", $name ) ) ) {
		$errors->add( 'billing_first_name_validation', __( 'Họ và tên chỉ gồm chữ cái và khoảng trắng (2–80 ký tự).', 'mxt' ), array( 'id' => 'billing_first_name' ) );
	}
	if ( '' !== $phone && ! mxt_is_vn_phone( $phone ) ) {
		$errors->add( 'billing_phone_validation', __( 'Số điện thoại chưa đúng: cần 10 số bắt đầu bằng 0 (ví dụ 0912 345 678) hoặc dạng +84.', 'mxt' ), array( 'id' => 'billing_phone' ) );
	}
}
add_action( 'woocommerce_after_checkout_validation', 'mxt_core_woo_validate_contact', 10, 2 );

/**
 * Nút đặt: "Đặt vé · 6.075.000 ₫".
 *
 * @param string $html HTML nút mặc định.
 * @return string
 */
function mxt_core_woo_order_button( $html ) {
	if ( ! WC()->cart ) {
		return $html;
	}
	$label = __( 'Đặt vé', 'mxt' ) . ' · ' . mxt_format_vnd( (int) round( (float) WC()->cart->get_total( 'edit' ) ) );
	// checkout.js đặt lại chữ nút bằng data-value mỗi khi chọn phương thức → data-value mang cả tổng tiền.
	return '<button type="submit" class="button alt mxt-btn mxt-btn-cta mxt-btn-block" name="woocommerce_checkout_place_order" id="place_order" value="' . esc_attr__( 'Đặt vé', 'mxt' ) . '" data-value="' . esc_attr( $label ) . '">' . mxt_icon( 'ticket' ) . '<span>' . esc_html( $label ) . '</span></button>';
}
add_filter( 'woocommerce_order_button_html', 'mxt_core_woo_order_button' );

/**
 * Chữ nút đặt (dùng khi JS đổi lại nhãn).
 *
 * @return string
 */
function mxt_core_woo_order_button_text() {
	return __( 'Đặt vé', 'mxt' );
}
add_filter( 'woocommerce_order_button_text', 'mxt_core_woo_order_button_text' );

/**
 * Đổi một số chuỗi WooCommerce cho đúng ngữ cảnh đặt vé (gói vi dịch theo ngữ cảnh "cửa hàng").
 *
 * @param string $translation Bản dịch.
 * @param string $text        Chuỗi gốc.
 * @param string $domain      Text domain.
 * @return string
 */
function mxt_core_woo_gettext( $translation, $text, $domain ) {
	if ( 'woocommerce' !== $domain ) {
		return $translation;
	}
	static $map = null;
	if ( null === $map ) {
		$map = array(
			'Billing details'                   => __( 'Người liên hệ', 'mxt' ),
			'Billing &amp; Shipping'            => __( 'Người liên hệ', 'mxt' ),
			'Your order'                        => __( 'Đặt chỗ của bạn', 'mxt' ),
			'Have a coupon?'                    => __( 'Bạn có mã giảm giá?', 'mxt' ),
			'Click here to enter your code'     => __( 'Nhập mã giảm giá', 'mxt' ),
			'If you have a coupon code, please apply it below.' => __( 'Nhập mã giảm giá (ví dụ BAYDI50K) rồi bấm Áp dụng.', 'mxt' ),
			'Coupon code'                       => __( 'Mã giảm giá', 'mxt' ),
			'Apply coupon'                      => __( 'Áp dụng', 'mxt' ),
			'Coupon code applied successfully.' => __( 'Đã áp dụng mã giảm giá.', 'mxt' ),
			'Coupon has been removed.'          => __( 'Đã bỏ mã giảm giá.', 'mxt' ),
			'Your cart is currently empty.'     => __( 'Chưa có đặt chỗ nào đang chờ thanh toán.', 'mxt' ),
			'Return to shop'                    => __( 'Tìm chuyến bay', 'mxt' ),
			'Browse products'                   => __( 'Tìm chuyến bay', 'mxt' ),
		);
	}
	return isset( $map[ $text ] ) ? $map[ $text ] : $translation;
}
add_filter( 'gettext', 'mxt_core_woo_gettext', 20, 3 );

/**
 * Nút "quay lại cửa hàng" khi giỏ trống → trang tìm chuyến.
 *
 * @return string
 */
function mxt_core_woo_return_to_shop() {
	return mxt_page_url( 'tim-chuyen' );
}
add_filter( 'woocommerce_return_to_shop_redirect', 'mxt_core_woo_return_to_shop' );

// Không có cửa hàng / sản phẩm công khai.

/**
 * Cửa hàng, trang sản phẩm, danh mục/thẻ sản phẩm → 404; giỏ có đặt chỗ → chuyển thẳng tới thanh toán.
 *
 * @return void
 */
function mxt_core_woo_template_redirect() {
	if ( ! mxt_woo_active() ) {
		return;
	}
	if ( is_shop() || is_product() || is_product_taxonomy() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}
	if ( is_cart() && WC()->cart && ! WC()->cart->is_empty() ) {
		wp_safe_redirect( wc_get_checkout_url(), 302 );
		exit;
	}
}
add_action( 'template_redirect', 'mxt_core_woo_template_redirect', 8 );

/**
 * Bỏ sản phẩm khỏi sitemap.
 *
 * @param array $post_types Post type.
 * @return array
 */
function mxt_core_woo_sitemap_post_types( $post_types ) {
	unset( $post_types['product'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'mxt_core_woo_sitemap_post_types' );

/**
 * Bỏ danh mục/thẻ sản phẩm khỏi sitemap.
 *
 * @param array $taxonomies Taxonomy.
 * @return array
 */
function mxt_core_woo_sitemap_taxonomies( $taxonomies ) {
	unset( $taxonomies['product_cat'], $taxonomies['product_tag'] );
	return $taxonomies;
}
add_filter( 'wp_sitemaps_taxonomies', 'mxt_core_woo_sitemap_taxonomies' );

/**
 * Tắt Store API công khai của WooCommerce (`/wc/store/…`: liệt kê sản phẩm, giỏ, checkout) – checkout classic
 * không dùng; tránh thêm vào giỏ/đặt đơn đi vòng qua cầu nối.
 *
 * @param array $endpoints Route REST.
 * @return array
 */
function mxt_core_woo_rest_endpoints( $endpoints ) {
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( $route, '/wc/store' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'mxt_core_woo_rest_endpoints' );

/**
 * Sản phẩm/danh mục/thẻ WooCommerce không lộ qua `/wp/v2/product…` (sản phẩm ẩn "Đặt chỗ máy bay" là chi tiết nội bộ).
 * Sản phẩm dùng trình soạn thảo cổ điển của WooCommerce nên không cần REST.
 *
 * @param array $args Tham số đăng ký post type / taxonomy.
 * @return array
 */
function mxt_core_woo_hide_product_rest( $args ) {
	$args['show_in_rest'] = false;
	return $args;
}
add_filter( 'woocommerce_register_post_type_product', 'mxt_core_woo_hide_product_rest' );
add_filter( 'woocommerce_taxonomy_args_product_cat', 'mxt_core_woo_hide_product_rest' );
add_filter( 'woocommerce_taxonomy_args_product_tag', 'mxt_core_woo_hide_product_rest' );

/**
 * Email WooCommerce bị thay bằng email tiếng Việt của plugin (emails.php).
 *
 * @return bool
 */
function mxt_core_woo_disable_email() {
	return false;
}
// Email gửi KHÁCH về đơn Woo (hoàn tiền, hủy, hóa đơn…) cũng tắt: khách chỉ nhận email đặt chỗ của plugin. Email quản trị hủy/lỗi đơn giữ nguyên.
foreach ( array( 'new_order', 'customer_processing_order', 'customer_on_hold_order', 'customer_completed_order', 'customer_refunded_order', 'customer_partially_refunded_order', 'customer_failed_order', 'customer_cancelled_order', 'customer_invoice', 'customer_note', 'customer_review_request' ) as $mxt_email_id ) {
	add_filter( 'woocommerce_email_enabled_' . $mxt_email_id, 'mxt_core_woo_disable_email' );
}
unset( $mxt_email_id );

// Trang thanh toán.

/**
 * Đang ở trang thanh toán (không phải endpoint đơn)?
 *
 * @return bool
 */
function mxt_is_booking_checkout() {
	return mxt_woo_active() && is_checkout() && ! is_wc_endpoint_url();
}

/**
 * Bỏ bảng "đơn hàng của bạn" mặc định (đã có tóm tắt đặt chỗ riêng, cập nhật qua fragment).
 *
 * @return void
 */
function mxt_core_woo_checkout_layout() {
	if ( mxt_is_booking_checkout() ) {
		remove_action( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10 );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		add_action( 'woocommerce_before_checkout_form', 'mxt_core_woo_coupon_card', 10 );
	}
}
add_action( 'wp', 'mxt_core_woo_checkout_layout' );

/**
 * Dòng "đang áp dụng mã … · Bỏ mã" (fragment, nút bỏ mã dùng xử lý sẵn của checkout.js).
 *
 * @return string
 */
function mxt_core_woo_coupon_applied_html() {
	$html  = '<div class="mxt-coupon-applied" aria-live="polite">';
	$codes = WC()->cart ? WC()->cart->get_applied_coupons() : array();
	foreach ( $codes as $code ) {
		$code  = (string) $code;
		$html .= '<p class="mxt-alert mxt-alert-ok" role="status">' . mxt_icon( 'check' ) . '<span>' . esc_html(
			sprintf(
				/* translators: 1: mã giảm giá, 2: số tiền giảm. */
				__( 'Đã áp dụng mã %1$s: giảm %2$s.', 'mxt' ),
				Mxt_Pricing::normalize_code( $code ),
				mxt_format_vnd( mxt_promo_amount( $code, false ) )
			)
		) . ' <a href="#" role="button" class="woocommerce-remove-coupon" data-coupon="' . esc_attr( $code ) . '">' . esc_html__( 'Bỏ mã', 'mxt' ) . '</a></span></p>';
	}
	return $html . '</div>';
}

/**
 * Thẻ "Mã giảm giá" thay form mặc định (luôn hiện, một hàng; checkout.js gửi AJAX qua form.checkout_coupon).
 *
 * @return void
 */
function mxt_core_woo_coupon_card() {
	if ( ! wc_coupons_enabled() ) {
		return;
	}
	echo '<section class="mxt-card mxt-coupon" aria-labelledby="mxt-coupon-h">';
	echo '<h2 id="mxt-coupon-h">' . mxt_icon( 'tag' ) . esc_html__( 'Mã giảm giá', 'mxt' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	echo '<p class="mxt-muted">' . esc_html__( 'Nhập mã (ví dụ BAYDI50K) rồi bấm Áp dụng. Mỗi đặt chỗ dùng một mã.', 'mxt' ) . '</p>';
	echo '<form class="checkout_coupon woocommerce-form-coupon" method="post" id="woocommerce-checkout-form-coupon">';
	echo '<div class="mxt-coupon-field"><label class="mxt-sr-only" for="coupon_code">' . esc_html__( 'Mã giảm giá', 'mxt' ) . '</label>';
	echo '<input type="text" name="coupon_code" class="input-text" id="coupon_code" value="" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20"></div>';
	echo '<button type="submit" class="button" name="apply_coupon" value="' . esc_attr__( 'Áp dụng', 'mxt' ) . '">' . esc_html__( 'Áp dụng', 'mxt' ) . '</button>';
	echo '</form>';
	echo mxt_core_woo_coupon_applied_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
	echo '</section>';
}

/**
 * CSS/JS trang thanh toán.
 *
 * @return void
 */
function mxt_core_woo_checkout_assets() {
	// Giỏ trống, Tài khoản và endpoint đơn (order-pay, order-received) dùng cùng khung .mxt-wrap + nút của trang thanh toán (chỉ CSS).
	if ( mxt_woo_active() && ( is_cart() || is_account_page() || ( is_checkout() && is_wc_endpoint_url() ) ) ) {
		wp_enqueue_style( 'mxt-checkout' );
		return;
	}
	if ( ! mxt_is_booking_checkout() ) {
		return;
	}
	wp_enqueue_style( 'mxt-checkout' );
	wp_enqueue_script( 'mxt-hold-timer' );
	wp_enqueue_script( 'mxt-co-buybar' );
}
add_action( 'wp_enqueue_scripts', 'mxt_core_woo_checkout_assets', 20 );

/**
 * Tóm tắt đặt chỗ trong giỏ (có mã giảm giá đang áp) – HTML của khối `.mxt-co-sum`.
 *
 * @return string
 */
function mxt_core_woo_summary_html() {
	$booking = class_exists( 'Mxt_Woo_Bridge' ) ? Mxt_Woo_Bridge::cart_booking() : null;
	$codes   = WC()->cart ? WC()->cart->get_applied_coupons() : array();
	$promo   = '';
	foreach ( $codes as $code ) {
		if ( mxt_promo_amount( (string) $code, false ) > 0 ) {
			$promo = Mxt_Pricing::normalize_code( (string) $code );
			break;
		}
	}
	$resolved = $booking ? mxt_booking_resolved( $booking, $promo ) : null;
	if ( ! $resolved ) {
		return '<aside class="mxt-co-sum"></aside>';
	}
	$discount = array();
	if ( $resolved['quote']['discount_total'] > 0 ) {
		$discount = array(
			/* translators: %s: mã giảm giá. */
			'label'  => sprintf( __( 'Mã %s', 'mxt' ), $resolved['quote']['promo'] ),
			'amount' => $resolved['quote']['discount_total'],
		);
	}
	$pax   = $resolved['pax'];
	$n     = (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];
	$total = (int) $resolved['quote']['grand_total'];
	// Di động: tóm tắt thu gọn trong <details> (như trang hành khách); máy tính: bảng tóm tắt dính bên phải.
	$html  = '<aside class="mxt-co-sum" aria-label="' . esc_attr__( 'Tóm tắt đặt chỗ', 'mxt' ) . '">';
	$html .= '<details class="mxt-mob-sum"><summary><span>' . esc_html( sprintf( /* translators: %d: số khách. */ __( 'Tóm tắt đặt chỗ · %d khách', 'mxt' ), $n ) ) . '</span><span class="mxt-price">' . esc_html( mxt_format_vnd( $total ) ) . '</span></summary>';
	$html .= mxt_render_booking_summary( $resolved, 'co-mob', $total, $discount ) . '</details>';
	$html .= '<div class="mxt-desk-sum">' . mxt_render_booking_summary( $resolved, 'co', $total, $discount ) . '</div>';
	return $html . '</aside>';
}

/**
 * Đầu trang thanh toán: dải demo, stepper, H1, đồng hồ giữ chỗ; mở lưới 2 cột + tóm tắt.
 *
 * @return void
 */
function mxt_core_woo_checkout_head() {
	if ( ! mxt_is_booking_checkout() ) {
		return;
	}
	$booking = Mxt_Woo_Bridge::cart_booking();
	echo '<p class="mxt-demo-band" role="note">' . mxt_icon( 'info' ) . '<span>' . esc_html__( 'Bản demo — vé không có giá trị sử dụng. Không thu tiền thật.', 'mxt' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	echo mxt_render_steps( 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
	echo '<div class="mxt-page-head"><h1>' . esc_html__( 'Thanh toán', 'mxt' ) . '</h1></div>';
	if ( $booking && ! empty( $booking['hold_expires_at'] ) ) {
		$end  = (int) strtotime( $booking['hold_expires_at'] . ' UTC' );
		$left = max( 0, $end - time() );
		echo '<div class="mxt-timer" role="timer" data-mxt-timer data-expires="' . esc_attr( gmdate( 'Y-m-d\TH:i:s\Z', $end ) ) . '">' . mxt_icon( 'clock' ) . '<span>' . esc_html__( 'Chỗ của bạn được giữ trong', 'mxt' ) . ' <b data-mxt-timer-v>' . esc_html( sprintf( '%02d:%02d', intdiv( $left, 60 ), $left % 60 ) ) . '</b></span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
		echo '<p class="mxt-sr-only" aria-live="polite" data-mxt-timer-sr></p>';
		echo '<div class="mxt-alert mxt-alert-err" role="alert" data-mxt-timer-end hidden>' . mxt_icon( 'alert' ) . '<p>' . esc_html( mxt_error_message( 'hold_expired' ) ) . ' <a href="' . esc_url( mxt_page_url( 'tim-chuyen' ) ) . '">' . esc_html__( 'Tìm chuyến lại', 'mxt' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	}
	echo '<div class="mxt-co-grid">' . mxt_core_woo_summary_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
}
add_action( 'woocommerce_before_checkout_form', 'mxt_core_woo_checkout_head', 1 );

/**
 * Đóng lưới 2 cột.
 *
 * @return void
 */
function mxt_core_woo_checkout_foot() {
	if ( ! mxt_is_booking_checkout() ) {
		return;
	}
	echo '</div>';
	// Thanh tổng tiền bám đáy (< 1024 px, design DR-05): ẩn đến khi checkout-buybar.js bật; nút bấm hộ #place_order.
	$booking = Mxt_Woo_Bridge::cart_booking();
	if ( ! $booking || ! WC()->cart ) {
		return;
	}
	$n = 0;
	foreach ( array( 'adults', 'children', 'infants' ) as $mxt_key ) {
		$n += isset( $booking[ $mxt_key ] ) ? (int) $booking[ $mxt_key ] : 0;
	}
	$label = $n > 0
		/* translators: %d: số khách. */
		? sprintf( __( 'Tổng %d khách', 'mxt' ), $n )
		: __( 'Tổng thanh toán', 'mxt' );
	echo '<div class="mxt-buybar" role="region" aria-label="' . esc_attr__( 'Tổng tiền', 'mxt' ) . '" data-mxt-co-buybar hidden><div class="mxt-buybar-t"><small>' . esc_html( $label ) . '</small><strong class="mxt-price" data-mxt-co-total>' . esc_html( mxt_format_vnd( (int) round( (float) WC()->cart->get_total( 'edit' ) ) ) ) . '</strong></div><button class="mxt-btn mxt-btn-cta" type="button" data-mxt-co-submit>' . esc_html__( 'Đặt vé', 'mxt' ) . '</button></div>';
}
add_action( 'woocommerce_after_checkout_form', 'mxt_core_woo_checkout_foot', 99 );

/**
 * Cập nhật tóm tắt đặt chỗ khi WooCommerce tính lại (áp/bỏ mã giảm giá).
 *
 * @param array $fragments Fragment.
 * @return array
 */
function mxt_core_woo_fragments( $fragments ) {
	$fragments['.mxt-co-sum']         = mxt_core_woo_summary_html();
	$fragments['.mxt-coupon-applied'] = mxt_core_woo_coupon_applied_html();
	return $fragments;
}
add_filter( 'woocommerce_update_order_review_fragments', 'mxt_core_woo_fragments' );

/**
 * Tiêu đề thẻ "Phương thức thanh toán" (ngoài #payment nên không bị fragment thay).
 *
 * @return void
 */
function mxt_core_woo_payment_heading() {
	if ( mxt_is_booking_checkout() ) {
		echo '<h2 class="mxt-pay-h">' . mxt_icon( 'credit-card' ) . esc_html__( 'Phương thức thanh toán', 'mxt' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	}
}
add_action( 'woocommerce_review_order_before_payment', 'mxt_core_woo_payment_heading' );

/**
 * Hàng tin cậy + ghi chú cổng Stripe (chưa cấu hình) trước nút đặt vé.
 *
 * @return void
 */
function mxt_core_woo_before_submit() {
	$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
	if ( ! isset( $gateways['stripe'] ) ) {
		echo '<p class="mxt-gw-off">' . mxt_icon( 'credit-card' ) . '<span><strong>' . esc_html__( 'Thẻ quốc tế (Stripe, chế độ test)', 'mxt' ) . '</strong> ' . esc_html__( 'Chưa cấu hình khóa test nên tạm tắt.', 'mxt' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	}
	echo '<ul class="mxt-trust">';
	echo '<li>' . mxt_icon( 'shield-check' ) . esc_html__( 'Thanh toán thử nghiệm, không trừ tiền thật', 'mxt' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	/* translators: 1: hotline, 2: giờ làm việc (Mây Xanh → Cài đặt website). */
	echo '<li>' . mxt_icon( 'headset' ) . esc_html( sprintf( __( 'Hỗ trợ %1$s, %2$s', 'mxt' ), mxt_site_setting( 'phone' ), mxt_site_setting( 'hours' ) ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	echo '<li>' . mxt_icon( 'ticket' ) . esc_html__( 'Vé PDF gửi ngay qua email khi xác nhận', 'mxt' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon SVG tĩnh.
	echo '</ul>';
}
add_action( 'woocommerce_review_order_before_submit', 'mxt_core_woo_before_submit' );


/**
 * H1 cho trang giỏ (trống) và tài khoản: mỗi trang đúng một H1 (T25). Giỏ có đặt chỗ được chuyển thẳng tới thanh toán.
 *
 * @return void
 */
function mxt_core_woo_page_heading() {
	mxt_core_woo_print_heading( is_account_page() ? __( 'Tài khoản', 'mxt' ) : __( 'Giỏ đặt chỗ', 'mxt' ) );
}

/**
 * In H1 đúng một lần mỗi trang (dùng chung cho mọi màn WooCommerce).
 *
 * @param string $title Tiêu đề.
 * @return void
 */
function mxt_core_woo_print_heading( $title ) {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	echo '<header class="mxt-page-head"><h1>' . esc_html( $title ) . '</h1></header>';
}

/**
 * H1 cho màn quên mật khẩu / đã gửi link / đặt lại mật khẩu (QC r1 BUG-011). Chạy trước thông báo của Woo.
 *
 * @return void
 */
function mxt_core_woo_lost_password_heading() {
	mxt_core_woo_print_heading( __( 'Quên mật khẩu', 'mxt' ) );
}
add_action( 'woocommerce_before_lost_password_form', 'mxt_core_woo_lost_password_heading', 1 );
add_action( 'woocommerce_before_lost_password_confirmation_message', 'mxt_core_woo_lost_password_heading', 1 );

/**
 * H1 cho màn đặt mật khẩu mới.
 *
 * @return void
 */
function mxt_core_woo_reset_password_heading() {
	mxt_core_woo_print_heading( __( 'Đặt mật khẩu mới', 'mxt' ) );
}
add_action( 'woocommerce_before_reset_password_form', 'mxt_core_woo_reset_password_heading', 1 );

/**
 * H1 cho trang thanh toán đơn (order-pay), kể cả khi đơn không thanh toán được (QC r1 BUG-006/011).
 *
 * @return void
 */
function mxt_core_woo_order_pay_heading() {
	mxt_core_woo_print_heading( __( 'Thanh toán đơn đặt chỗ', 'mxt' ) );
}
add_action( 'before_woocommerce_pay', 'mxt_core_woo_order_pay_heading', 1 );

/**
 * H1 cho trang "đã nhận đơn" (order-received) khi khách mở thẳng URL của WooCommerce.
 *
 * @param string $template_name Tên template WooCommerce sắp nạp.
 * @return void
 */
function mxt_core_woo_template_heading( $template_name ) {
	if ( 'checkout/thankyou.php' === $template_name || 'checkout/form-verify-email.php' === $template_name ) {
		mxt_core_woo_print_heading( __( 'Đơn đặt chỗ', 'mxt' ) );
	}
}
add_action( 'woocommerce_before_template_part', 'mxt_core_woo_template_heading', 1 );
add_action( 'woocommerce_cart_is_empty', 'mxt_core_woo_page_heading', 1 );
add_action( 'woocommerce_before_cart', 'mxt_core_woo_page_heading', 1 );
add_action( 'woocommerce_before_customer_login_form', 'mxt_core_woo_page_heading', 1 );
add_action( 'woocommerce_before_account_navigation', 'mxt_core_woo_page_heading', 1 );
