<?php
/**
 * Cầu nối WooCommerce (T13, nhánh A): đặt chỗ `pending` ↔ giỏ + đơn hàng WooCommerce.
 *
 * - Dùng MỘT sản phẩm ảo ẩn dùng chung "Đặt chỗ máy bay" (tạo idempotent bởi seed/woo.php, option
 *   `mxt_woo_product_id`); không tạo sản phẩm mới cho mỗi lần đặt.
 * - Giỏ nhận đặt chỗ qua liên kết có chữ ký HMAC (`/thanh-toan/?mxt_b=<id>&mxt_t=<chữ ký>`), không qua
 *   `?add-to-cart=` (mọi đường thêm vào giỏ khác bị chặn). Giỏ chỉ chứa 1 đặt chỗ: thêm mới thì thay, đặt chỗ cũ
 *   chưa có đơn bị huỷ và trả ghế.
 * - Giá tính lại ở server bằng Mxt_Pricing từ giá chuyến-ngày trong DB (`woocommerce_before_calculate_totals`);
 *   giá/tham số client gửi lên bị bỏ qua. Mã giảm giá = coupon WooCommerce `fixed_cart` hợp lệ cho vé (mxt_promo_amount()).
 * - Giữ chỗ hết hạn → không cho thanh toán (kiểm khi nạp giỏ, khi kiểm checkout, và trong cổng thanh toán).
 * - Trạng thái đơn → đặt chỗ: processing/completed → xác nhận; on-hold (chuyển khoản) → giữ chỗ thêm 4 giờ nếu trong giới hạn (SEC-MXT-02);
 *   cancelled/failed/refunded → huỷ + trả ghế (đúng một lần nhờ compare-and-set ở booking-finalize.php).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cầu nối giỏ/đơn WooCommerce.
 */
final class Mxt_Woo_Bridge {

	/** Khóa cart item / order item meta chứa id đặt chỗ. */
	const ITEM_KEY = 'mxt_booking_id';

	/** Order meta (ẩn) id đặt chỗ. */
	const ORDER_META = '_mxt_booking_id';

	/** Order meta (ẩn) mã đặt chỗ. */
	const ORDER_REF_META = '_mxt_booking_ref';

	/** Option id sản phẩm ẩn dùng chung. */
	const PRODUCT_OPTION = 'mxt_woo_product_id';

	/** Khóa seed của sản phẩm ẩn. */
	const PRODUCT_SEED_KEY = 'booking-product';

	/**
	 * Đang thêm vào giỏ qua cầu nối (cho phép add_to_cart).
	 *
	 * @var bool
	 */
	private static $adding = false;

	/**
	 * Đang bỏ item khỏi giỏ do cầu nối (không coi là khách bỏ đặt chỗ).
	 *
	 * @var bool
	 */
	private static $internal_remove = false;

	/**
	 * Gắn hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'mxt_after_passengers_redirect', array( __CLASS__, 'checkout_link_filter' ), 10, 2 );
		add_filter( 'mxt_checkout_url', array( __CLASS__, 'checkout_link_filter' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_add_from_link' ), 5 );

		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'guard_add_to_cart' ), 1, 2 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'sanitize_cart' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_prices' ), 20 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'on_item_removed' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'coupon_is_valid' ), 10, 2 );

		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'cart_item_name' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_permalink', '__return_empty_string' );

		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_checkout' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item' ), 10, 3 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'order_created' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_status_changed' ), 10, 4 );
		add_action( 'mxt_booking_cancelled', array( __CLASS__, 'cancel_order_of_booking' ), 10, 2 );
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'order_received_url' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_item_meta' ) );
	}

	// Sản phẩm + liên kết.

	/**
	 * Id sản phẩm ẩn dùng chung (0 nếu chưa seed).
	 *
	 * @return int
	 */
	public static function product_id() {
		$id = (int) get_option( self::PRODUCT_OPTION, 0 );
		return ( $id > 0 && 'product' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Liên kết thanh toán có chữ ký cho một đặt chỗ (filter `mxt_after_passengers_redirect` / `mxt_checkout_url`).
	 *
	 * @param string $url        URL mặc định.
	 * @param int    $booking_id Id đặt chỗ.
	 * @return string
	 */
	public static function checkout_link_filter( $url, $booking_id ) {
		$link = self::checkout_link( (int) $booking_id );
		return '' !== $link ? $link : (string) $url;
	}

	/**
	 * Liên kết `/thanh-toan/?mxt_b=&mxt_t=` (chữ ký = chữ ký màn giữ chỗ T11).
	 *
	 * @param int $booking_id Id đặt chỗ.
	 * @return string Rỗng nếu chưa có sản phẩm ẩn / đặt chỗ.
	 */
	public static function checkout_link( $booking_id ) {
		$booking = mxt_repository()->find_booking( $booking_id );
		if ( ! $booking || ! self::product_id() || ! function_exists( 'wc_get_checkout_url' ) ) {
			return '';
		}
		return add_query_arg(
			array(
				'mxt_b' => $booking['id'],
				'mxt_t' => mxt_sign( 'booking', $booking['id'] . '|' . $booking['created_at'] ),
			),
			wc_get_checkout_url()
		);
	}

	/**
	 * Mở `/thanh-toan/` bằng liên kết có chữ ký: đặt đặt chỗ vào giỏ rồi chuyển về URL sạch (PRG).
	 *
	 * @return void
	 */
	public static function maybe_add_from_link() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! isset( $_GET['mxt_b'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- liên kết dùng chữ ký HMAC thay nonce.
			return;
		}
		$id_raw  = mxt_input_string( $_GET, 'mxt_b', 12 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig     = mxt_input_string( $_GET, 'mxt_t', 64 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$booking = 1 === preg_match( '/^\d{1,10}$/', $id_raw ) ? mxt_repository()->find_booking( (int) $id_raw ) : null;
		nocache_headers();
		if ( ! $booking || ! mxt_sign_ok( 'booking', $booking['id'] . '|' . $booking['created_at'], $sig ) ) {
			wc_add_notice( __( 'Liên kết thanh toán không hợp lệ hoặc đã hết hạn. Vui lòng tìm chuyến và đặt lại.', 'mxt' ), 'error' );
			wp_safe_redirect( wc_get_cart_url(), 303 );
			exit;
		}
		// Đặt chỗ đã có đơn còn hiệu lực: không bỏ vào giỏ lần nữa (1 đặt chỗ = 1 đơn, SEC-MXT-06).
		$existing = self::live_order_of( $booking );
		if ( $existing ) {
			$target = $existing->has_status( 'pending' ) ? $existing->get_checkout_payment_url() : mxt_booking_view_url( $booking );
			wp_safe_redirect( '' !== $target ? $target : mxt_page_url( 'tra-cuu-dat-cho' ), 303 );
			exit;
		}
		if ( ! mxt_booking_hold_valid( $booking ) ) {
			// Màn giữ chỗ (T11) hiển thị "Hết thời gian giữ chỗ" + nút tìm chuyến lại.
			wp_safe_redirect(
				add_query_arg(
					array(
						'mxt_b' => $booking['id'],
						'mxt_t' => $sig,
					),
					mxt_page_url( 'hanh-khach' )
				),
				303
			);
			exit;
		}
		self::put_in_cart( $booking );
		wp_safe_redirect( wc_get_checkout_url(), 303 );
		exit;
	}

	/**
	 * Đơn WooCommerce đã gắn với đặt chỗ và còn hiệu lực (không huỷ / lỗi / hoàn tiền).
	 *
	 * @param array $booking Đặt chỗ.
	 * @return WC_Order|null
	 */
	public static function live_order_of( array $booking ) {
		if ( empty( $booking['order_id'] ) || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( (int) $booking['order_id'] );
		if ( ! $order instanceof WC_Order || $order->has_status( array( 'cancelled', 'failed', 'refunded', 'trash' ) ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * Đặt một đặt chỗ vào giỏ (giỏ chỉ chứa 1 đặt chỗ; đặt chỗ cũ chưa có đơn bị huỷ + trả ghế).
	 *
	 * @param array $booking Bản ghi đặt chỗ hợp lệ.
	 * @return bool
	 */
	public static function put_in_cart( array $booking ) {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! $cart || ! self::product_id() ) {
			return false;
		}
		$has = false;
		foreach ( $cart->get_cart() as $key => $item ) {
			$old = isset( $item[ self::ITEM_KEY ] ) ? (int) $item[ self::ITEM_KEY ] : 0;
			if ( $old === (int) $booking['id'] ) {
				$has = true;
				continue;
			}
			if ( $old > 0 ) {
				self::release_unordered( $old, 'replaced' );
			}
			self::$internal_remove = true;
			$cart->remove_cart_item( $key );
			self::$internal_remove = false;
		}
		if ( $has ) {
			return true;
		}
		self::$adding = true;
		$key          = $cart->add_to_cart( self::product_id(), 1, 0, array(), array( self::ITEM_KEY => (int) $booking['id'] ) );
		self::$adding = false;
		return false !== $key;
	}

	/**
	 * Huỷ + trả ghế một đặt chỗ `pending` chưa gắn đơn (bị thay hoặc bị bỏ khỏi giỏ).
	 *
	 * @param int    $booking_id Id.
	 * @param string $reason     Lý do.
	 * @return void
	 */
	private static function release_unordered( $booking_id, $reason ) {
		$old = mxt_repository()->find_booking( $booking_id );
		if ( $old && 'pending' === $old['status'] && empty( $old['order_id'] ) ) {
			mxt_booking_cancel( $booking_id, $reason );
		}
	}

	// Giỏ.

	/**
	 * Chặn mọi đường thêm vào giỏ ngoài cầu nối (`?add-to-cart=`, AJAX…).
	 *
	 * @param bool $passed     Kết quả trước.
	 * @param int  $product_id Sản phẩm.
	 * @return bool
	 */
	public static function guard_add_to_cart( $passed, $product_id ) {
		unset( $product_id );
		if ( self::$adding ) {
			return $passed;
		}
		wc_add_notice( __( 'Vé máy bay chỉ đặt được qua trang Tìm chuyến bay.', 'mxt' ), 'error' );
		return false;
	}

	/**
	 * Đặt chỗ của một cart item (null nếu không có / không tồn tại).
	 *
	 * @param array $item Cart item.
	 * @return array|null
	 */
	public static function item_booking( $item ) {
		$id = is_array( $item ) && isset( $item[ self::ITEM_KEY ] ) ? (int) $item[ self::ITEM_KEY ] : 0;
		return $id > 0 ? mxt_repository()->find_booking( $id ) : null;
	}

	/**
	 * Đặt chỗ hiện có trong giỏ.
	 *
	 * @return array|null
	 */
	public static function cart_booking() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$booking = self::item_booking( $item );
			if ( $booking ) {
				return $booking;
			}
		}
		return null;
	}

	/**
	 * Sau khi nạp giỏ từ session: bỏ item không phải đặt chỗ hợp lệ (hết giữ chỗ, đã huỷ, đã thanh toán,
	 * không có id) và chỉ giữ 1 đặt chỗ (mới nhất).
	 *
	 * @param WC_Cart $cart Giỏ.
	 * @return void
	 */
	public static function sanitize_cart( $cart ) {
		$keep    = '';
		$keep_id = 0;
		$expired = false;
		foreach ( $cart->get_cart() as $key => $item ) {
			$booking = self::item_booking( $item );
			if ( $booking && mxt_booking_hold_valid( $booking ) && $booking['id'] > $keep_id ) {
				$keep    = $key;
				$keep_id = $booking['id'];
			} elseif ( $booking && 'pending' === $booking['status'] ) {
				$expired = true;
			}
		}
		foreach ( array_keys( $cart->get_cart() ) as $key ) {
			if ( $key !== $keep ) {
				self::$internal_remove = true;
				$cart->remove_cart_item( $key );
				self::$internal_remove = false;
			}
		}
		if ( $expired && ! wp_doing_ajax() ) {
			wc_add_notice( mxt_error_message( 'hold_expired' ), 'error' );
		}
	}

	/**
	 * Ghi đè giá item bằng báo giá server (vé + thuế phí, chưa trừ mã giảm giá – mã là coupon của đơn).
	 *
	 * @param WC_Cart $cart Giỏ.
	 * @return void
	 */
	public static function set_prices( $cart ) {
		foreach ( $cart->get_cart() as $item ) {
			$booking  = self::item_booking( $item );
			$resolved = $booking ? mxt_booking_resolved( $booking ) : null;
			if ( isset( $item['data'] ) && $item['data'] instanceof WC_Product ) {
				// Không có báo giá hợp lệ → giá 0; checkout sẽ từ chối vì đặt chỗ không hợp lệ.
				$item['data']->set_price( $resolved ? $resolved['quote']['subtotal'] : 0 );
			}
		}
	}

	/**
	 * Khách tự bỏ đặt chỗ khỏi giỏ → huỷ + trả ghế ngay (chỉ khi chưa có đơn).
	 *
	 * @param string  $key  Khóa item.
	 * @param WC_Cart $cart Giỏ.
	 * @return void
	 */
	public static function on_item_removed( $key, $cart ) {
		if ( self::$internal_remove || ! isset( $cart->removed_cart_contents[ $key ] ) ) {
			return;
		}
		$booking = self::item_booking( $cart->removed_cart_contents[ $key ] );
		if ( $booking ) {
			self::release_unordered( (int) $booking['id'], 'removed' );
		}
	}

	/**
	 * Chỉ nhận coupon dùng được cho vé (mxt_promo_amount(): `fixed_cart`, số nguyên đồng, mã chữ/số, áp cho sản phẩm
	 * đặt chỗ). Số tiền giảm của báo giá Mxt_Pricing lấy từ chính coupon nên tổng WooCommerce luôn khớp.
	 * Hạn dùng/số lượt đã được WooCommerce kiểm trước bộ lọc này.
	 *
	 * @param bool      $valid  Kết quả trước.
	 * @param WC_Coupon $coupon Mã.
	 * @return bool
	 * @throws Exception Thông báo tiếng Việt khi mã không dùng được cho vé.
	 */
	public static function coupon_is_valid( $valid, $coupon ) {
		if ( ! $valid || ! $coupon instanceof WC_Coupon ) {
			return $valid;
		}
		if ( mxt_promo_amount( (string) $coupon->get_code(), false ) <= 0 ) {
			throw new Exception( esc_html__( 'Mã giảm giá này không áp dụng cho vé máy bay.', 'mxt' ) );
		}
		return true;
	}

	/**
	 * Tên dòng giỏ: "Vé máy bay Hà Nội → TP. Hồ Chí Minh".
	 *
	 * @param string $name Tên mặc định.
	 * @param array  $item Cart item.
	 * @return string
	 */
	public static function cart_item_name( $name, $item ) {
		$booking = self::item_booking( $item );
		return $booking ? esc_html( self::item_title( $booking ) ) : $name;
	}

	/**
	 * Tiêu đề dòng vé.
	 *
	 * @param array $booking Đặt chỗ.
	 * @return string
	 */
	public static function item_title( array $booking ) {
		$legs = mxt_booking_legs( $booking );
		/* translators: 1: hành trình, 2: "một chiều"/"khứ hồi". */
		return sprintf( __( 'Vé máy bay %1$s (%2$s)', 'mxt' ), mxt_booking_route_label( $legs ), count( $legs ) > 1 ? __( 'khứ hồi', 'mxt' ) : __( 'một chiều', 'mxt' ) );
	}

	/**
	 * Các dòng mô tả (chiều bay, hành khách, vé, thuế phí) cho giỏ và đơn.
	 *
	 * @param array $booking Đặt chỗ.
	 * @return array<int, array{0: string, 1: string}> Nhãn, giá trị.
	 */
	public static function describe( array $booking ) {
		$rows     = array();
		$resolved = mxt_booking_resolved( $booking );
		foreach ( mxt_booking_legs( $booking ) as $leg ) {
			$rows[] = array( 'out' === $leg['type'] ? __( 'Chiều đi', 'mxt' ) : __( 'Chiều về', 'mxt' ), mxt_booking_leg_label( $leg ) );
		}
		$rows[] = array( __( 'Hành khách', 'mxt' ), mxt_booking_pax_label( $booking ) );
		if ( $resolved ) {
			$rows[] = array( __( 'Giá vé', 'mxt' ), mxt_format_vnd( $resolved['quote']['fare_total'] ) );
			$rows[] = array( __( 'Thuế phí', 'mxt' ), mxt_format_vnd( $resolved['quote']['tax_total'] ) );
		}
		if ( Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
			$rows[] = array( __( 'Mã đặt chỗ', 'mxt' ), (string) $booking['ref'] );
		}
		return $rows;
	}

	/**
	 * Hiển thị dòng vé + thuế phí trong giỏ/checkout.
	 *
	 * @param array $data Dữ liệu sẵn có.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function cart_item_data( $data, $item ) {
		$booking = self::item_booking( $item );
		if ( ! $booking ) {
			return $data;
		}
		foreach ( self::describe( $booking ) as $row ) {
			$data[] = array(
				'key'   => $row[0],
				'value' => $row[1],
			);
		}
		return $data;
	}

	// Checkout + đơn.

	/**
	 * Mã giảm giá đang áp trong giỏ (mã đầu tiên, đã chuẩn hóa) – dùng cho báo giá Mxt_Pricing.
	 *
	 * @param string[] $codes Mã WooCommerce.
	 * @return string
	 */
	private static function promo_from_codes( array $codes ) {
		foreach ( $codes as $code ) {
			if ( mxt_promo_amount( (string) $code, false ) > 0 ) {
				return Mxt_Pricing::normalize_code( (string) $code );
			}
		}
		return '';
	}

	/**
	 * Báo giá server của đặt chỗ trong giỏ, có tính mã giảm giá đang áp.
	 *
	 * @param array $booking Đặt chỗ.
	 * @return array|null Báo giá Mxt_Pricing::quote().
	 */
	public static function cart_quote( array $booking ) {
		$codes    = WC()->cart ? WC()->cart->get_applied_coupons() : array();
		$resolved = mxt_booking_resolved( $booking, self::promo_from_codes( $codes ) );
		return $resolved ? $resolved['quote'] : null;
	}

	/**
	 * Kiểm checkout: đúng 1 đặt chỗ còn giữ ghế, tổng giỏ khớp Mxt_Pricing.
	 *
	 * @param array    $data   Dữ liệu checkout.
	 * @param WP_Error $errors Lỗi.
	 * @return void
	 */
	public static function validate_checkout( $data, $errors ) {
		unset( $data );
		$booking = self::cart_booking();
		if ( ! $booking || ! mxt_booking_hold_valid( $booking ) ) {
			$errors->add( 'mxt_hold', mxt_error_message( 'hold_expired' ) );
			return;
		}
		// Đặt chỗ đã có đơn khác còn hiệu lực (không phải đơn đang chờ thanh toán của chính phiên này) → không tạo đơn thứ hai (SEC-MXT-06).
		$existing = self::live_order_of( $booking );
		$awaiting = WC()->session ? (int) WC()->session->get( 'order_awaiting_payment' ) : 0;
		if ( $existing && $existing->get_id() !== $awaiting ) {
			$errors->add( 'mxt_has_order', __( 'Đặt chỗ này đã có đơn hàng. Vui lòng xem trang xác nhận hoặc tra cứu đặt chỗ.', 'mxt' ) );
			return;
		}
		$quote = self::cart_quote( $booking );
		$total = (int) round( (float) WC()->cart->get_total( 'edit' ) );
		if ( ! $quote || $quote['grand_total'] !== $total ) {
			$errors->add( 'mxt_total', __( 'Tổng tiền vừa thay đổi. Vui lòng tải lại trang để xem giá mới rồi đặt vé.', 'mxt' ) );
		}
	}

	/**
	 * Gắn id đặt chỗ + mô tả vào dòng đơn hàng.
	 *
	 * @param WC_Order_Item_Product $item   Dòng đơn.
	 * @param string                $key    Khóa giỏ.
	 * @param array                 $values Cart item.
	 * @return void
	 */
	public static function order_line_item( $item, $key, $values ) {
		unset( $key );
		$booking = self::item_booking( $values );
		if ( ! $booking ) {
			return;
		}
		$item->set_name( self::item_title( $booking ) );
		$item->add_meta_data( self::ORDER_META, (int) $booking['id'], true );
		foreach ( self::describe( $booking ) as $row ) {
			$item->add_meta_data( $row[0], $row[1], true );
		}
	}

	/**
	 * Id đặt chỗ của một đơn.
	 *
	 * @param WC_Order $order Đơn.
	 * @return int
	 */
	public static function order_booking_id( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return 0;
		}
		$id = (int) $order->get_meta( self::ORDER_META );
		if ( $id > 0 ) {
			return $id;
		}
		foreach ( $order->get_items() as $item ) {
			$id = (int) $item->get_meta( self::ORDER_META );
			if ( $id > 0 ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Đơn vừa tạo: gắn order ↔ đặt chỗ, cập nhật người liên hệ và số tiền theo báo giá server.
	 *
	 * @param WC_Order $order Đơn.
	 * @return void
	 */
	public static function order_created( $order ) {
		$booking_id = self::order_booking_id( $order );
		$booking    = $booking_id ? mxt_repository()->find_booking( $booking_id ) : null;
		if ( ! $booking ) {
			return;
		}
		// Đặt chỗ đã gắn một đơn khác còn hiệu lực → huỷ đơn mới, giữ liên kết cũ (SEC-MXT-06).
		$existing = self::live_order_of( $booking );
		if ( $existing && $existing->get_id() !== $order->get_id() ) {
			$order->update_meta_data( '_mxt_duplicate_of', $existing->get_id() );
			$order->save_meta_data();
			/* translators: %d: id đơn đã có. */
			$order->update_status( 'cancelled', sprintf( __( 'Đặt chỗ này đã có đơn #%d – huỷ đơn trùng, không thu tiền.', 'mxt' ), $existing->get_id() ) );
			return;
		}
		$resolved = mxt_booking_resolved( $booking, self::promo_from_codes( $order->get_coupon_codes() ) );
		$fields   = array(
			'order_id'      => $order->get_id(),
			'contact_name'  => mb_substr( trim( (string) $order->get_billing_first_name() ), 0, 100 ),
			'contact_phone' => mb_substr( (string) $order->get_billing_phone(), 0, 20 ),
			'contact_email' => mb_substr( (string) $order->get_billing_email(), 0, 100 ),
		);
		if ( $resolved ) {
			$fields['fare_total']     = $resolved['quote']['fare_total'];
			$fields['tax_total']      = $resolved['quote']['tax_total'];
			$fields['discount_total'] = $resolved['quote']['discount_total'];
			$fields['grand_total']    = $resolved['quote']['grand_total'];
			if ( (int) round( (float) $order->get_total( 'edit' ) ) !== $resolved['quote']['grand_total'] ) {
				$order->add_order_note( __( 'Cảnh báo: tổng đơn khác báo giá Mây Xanh, cần kiểm tra.', 'mxt' ) );
			}
		}
		mxt_repository()->update_booking( $booking_id, $fields, 'pending' );
		$order->update_meta_data( self::ORDER_META, $booking_id );
		$order->update_meta_data( self::ORDER_REF_META, (string) $booking['ref'] );
		$order->save();
	}

	/**
	 * Trạng thái đơn → trạng thái đặt chỗ / giữ ghế.
	 *
	 * @param int      $order_id Id đơn.
	 * @param string   $from     Trạng thái cũ.
	 * @param string   $to       Trạng thái mới.
	 * @param WC_Order $order    Đơn.
	 * @return void
	 */
	public static function order_status_changed( $order_id, $from, $to, $order ) {
		$booking_id = self::order_booking_id( $order );
		if ( ! $booking_id ) {
			return;
		}
		// Đơn trùng (đặt chỗ đã gắn đơn khác): không đụng tới đặt chỗ/ghế (SEC-MXT-06).
		$linked = mxt_repository()->find_booking( $booking_id );
		if ( $linked && ! empty( $linked['order_id'] ) && (int) $linked['order_id'] !== (int) $order_id ) {
			return;
		}
		if ( in_array( $to, array( 'processing', 'completed' ), true ) ) {
			$res = mxt_booking_confirm( $booking_id, 'order:' . (int) $order_id );
			if ( ! $res['ok'] ) {
				/* translators: %s: lý do. */
				$order->add_order_note( sprintf( __( 'Không xác nhận được đặt chỗ: %s', 'mxt' ), mxt_error_message( $res['code'] ) ) );
			} elseif ( $res['changed'] ) {
				$order->add_order_note( __( 'Đặt chỗ đã xác nhận, ghế đã chốt, email xác nhận + vé PDF đã gửi khách.', 'mxt' ) );
			}
		} elseif ( 'on-hold' === $to ) {
			$reason  = '';
			$expires = mxt_booking_await_transfer( $booking_id, $reason );
			if ( '' !== $expires ) {
				/* translators: %s: giờ hết hạn. */
				$order->add_order_note( sprintf( __( 'Chờ chuyển khoản: giữ ghế tới %s.', 'mxt' ), mxt_format_utc_local( $expires ) ) );
			} elseif ( in_array( $reason, array( 'transfer_contact', 'transfer_cap' ), true ) ) {
				$order->add_order_note(
					'transfer_contact' === $reason
						/* translators: %s: thời gian giữ chỗ, vd 15 phút. */
						? sprintf( __( 'Không gia hạn giữ chỗ cho chuyển khoản: email/IP này đã có một đặt chỗ chuyển khoản đang chờ. Ghế hết hạn theo thời gian giữ chỗ thường (%s).', 'mxt' ), mxt_rule_hold_text() )
						/* translators: %s: thời gian giữ chỗ, vd 15 phút. */
						: sprintf( __( 'Không gia hạn giữ chỗ cho chuyển khoản: chuyến đã chạm trần ghế dành cho chuyển khoản. Ghế hết hạn theo thời gian giữ chỗ thường (%s).', 'mxt' ), mxt_rule_hold_text() )
				);
			}
		} elseif ( in_array( $to, array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			if ( mxt_booking_cancel( $booking_id, $to ) ) {
				$order->add_order_note( __( 'Đặt chỗ đã huỷ, ghế đã trả lại.', 'mxt' ) );
			}
		}
		if ( in_array( $from, array( 'pending', 'checkout-draft' ), true ) && in_array( $to, array( 'on-hold', 'processing', 'completed' ), true ) && ! $order->get_meta( '_mxt_admin_notified' ) ) {
			$order->update_meta_data( '_mxt_admin_notified', 1 );
			$order->save_meta_data();
			/**
			 * Khách vừa đặt xong (đơn chuyển khỏi "chờ thanh toán"): báo quản trị (emails.php).
			 *
			 * @param int    $booking_id Id đặt chỗ.
			 * @param string $method     Tên phương thức thanh toán.
			 */
			do_action( 'mxt_booking_placed', $booking_id, (string) $order->get_payment_method_title() );
		}
	}

	/**
	 * Đặt chỗ bị huỷ ngoài luồng đơn (hết hạn giữ chỗ) → huỷ đơn còn đang chờ.
	 *
	 * @param int    $booking_id Id đặt chỗ.
	 * @param string $reason     Lý do.
	 * @return void
	 */
	public static function cancel_order_of_booking( $booking_id, $reason ) {
		$booking = mxt_repository()->find_booking( (int) $booking_id );
		if ( ! $booking || empty( $booking['order_id'] ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( (int) $booking['order_id'] );
		if ( $order instanceof WC_Order && $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status(
				'cancelled',
				'expired' === $reason ? __( 'Hết thời gian giữ chỗ – đặt chỗ đã huỷ, ghế đã trả lại.', 'mxt' ) : __( 'Đặt chỗ đã huỷ.', 'mxt' )
			);
		}
	}

	/**
	 * Sau khi đặt: chuyển tới trang `/xac-nhan/` của đặt chỗ thay cho trang "đã nhận đơn" của WooCommerce.
	 *
	 * @param string   $url   URL mặc định.
	 * @param WC_Order $order Đơn.
	 * @return string
	 */
	public static function order_received_url( $url, $order ) {
		$booking_id = self::order_booking_id( $order );
		$booking    = $booking_id ? mxt_repository()->find_booking( $booking_id ) : null;
		$view       = $booking ? mxt_booking_view_url( $booking ) : '';
		return '' !== $view ? $view : $url;
	}

	/**
	 * Ẩn meta kỹ thuật khỏi màn hình đơn.
	 *
	 * @param string[] $keys Khóa ẩn.
	 * @return string[]
	 */
	public static function hidden_item_meta( $keys ) {
		$keys[] = self::ORDER_META;
		return $keys;
	}
}
