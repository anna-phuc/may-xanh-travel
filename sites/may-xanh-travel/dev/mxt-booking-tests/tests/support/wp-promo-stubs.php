<?php
/**
 * Bản giả tối thiểu của WordPress + WooCommerce để test includes/promos.php (BE-MXT-03) mà không nạp WordPress.
 *
 * Coupon giả lưu trong Mxt_Test_Coupons::$rows (id => thuộc tính, cùng tên getter của WC_Coupon). Sản phẩm đặt chỗ
 * ẩn giả là #108 như site thật. Cờ Mxt_Test_Coupons::$woo_active = false giả lập WooCommerce đang tắt.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/**
 * Kho coupon giả + cờ bật/tắt WooCommerce.
 */
final class Mxt_Test_Coupons {

	/**
	 * Coupon: id => thuộc tính.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $rows = array();

	/**
	 * WooCommerce có bật không.
	 *
	 * @var bool
	 */
	public static bool $woo_active = true;

	/**
	 * Thêm một coupon (mặc định giống baydi50k #109: cố định 50.000 ₫, áp cho #108, không hạn).
	 *
	 * @param string               $code  Mã.
	 * @param array<string, mixed> $props Thuộc tính ghi đè.
	 * @return int Id.
	 */
	public static function add( string $code, array $props = array() ): int {
		$id                = 1000 + count( self::$rows );
		self::$rows[ $id ] = array_merge(
			array(
				'code'                 => $code,
				'discount_type'        => 'fixed_cart',
				'amount'               => '50000',
				'product_ids'          => array( 108 ),
				'excluded_product_ids' => array(),
				'date_expires'         => null,
				'usage_limit'          => 0,
				'usage_count'          => 0,
			),
			$props
		);
		return $id;
	}
}

if ( ! class_exists( 'WooCommerce' ) ) {
	/** Lớp đánh dấu WooCommerce. */
	final class WooCommerce {}
}

if ( ! class_exists( 'WC_Coupon' ) ) {
	/** WC_Coupon giả: đọc thuộc tính từ Mxt_Test_Coupons. */
	final class WC_Coupon {

		/**
		 * Thuộc tính.
		 *
		 * @var array<string, mixed>
		 */
		private array $props;

		/**
		 * @param int $id Id coupon.
		 */
		public function __construct( int $id ) {
			$this->props = Mxt_Test_Coupons::$rows[ $id ] ?? array();
		}

		/**
		 * Getter chung (get_amount, get_discount_type…; tham số context bị bỏ qua).
		 *
		 * @param string $name Tên phương thức.
		 * @param array  $args Tham số.
		 * @return mixed
		 */
		public function __call( string $name, array $args ): mixed {
			return $this->props[ substr( $name, 4 ) ] ?? null;
		}
	}
}

if ( ! class_exists( 'Mxt_Woo_Bridge' ) ) {
	/** Cầu nối giả: sản phẩm đặt chỗ ẩn #108. */
	final class Mxt_Woo_Bridge {
		/**
		 * @return int
		 */
		public static function product_id() {
			return 108;
		}
	}
}

if ( ! function_exists( 'mxt_woo_active' ) ) {
	/**
	 * @return bool
	 */
	function mxt_woo_active() {
		return Mxt_Test_Coupons::$woo_active;
	}
}

if ( ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
	/**
	 * Tra id theo mã, không phân biệt hoa thường (như WooCommerce).
	 *
	 * @param string $code Mã.
	 * @return int
	 */
	function wc_get_coupon_id_by_code( $code ) {
		foreach ( Mxt_Test_Coupons::$rows as $id => $row ) {
			if ( strtolower( trim( (string) $row['code'] ) ) === strtolower( trim( (string) $code ) ) ) {
				return $id;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * @param string $hook  Tên hook.
	 * @param mixed  $value Giá trị.
	 * @return mixed
	 */
	function apply_filters( $hook, $value ) {
		return $value;
	}
}

if ( ! function_exists( 'add_shortcode' ) ) {
	/**
	 * @param string   $tag      Tên.
	 * @param callable $callback Hàm.
	 * @return void
	 */
	function add_shortcode( $tag, $callback ) {}
}

if ( ! function_exists( 'shortcode_atts' ) ) {
	/**
	 * @param array        $pairs Mặc định.
	 * @param array|string $atts  Thuộc tính.
	 * @return array
	 */
	function shortcode_atts( $pairs, $atts ) {
		$atts = (array) $atts;
		$out  = array();
		foreach ( $pairs as $name => $default ) {
			$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
		}
		return $out;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text Chuỗi.
	 * @return string
	 */
	function __( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * @param string $text Chuỗi.
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * @param mixed $value Giá trị.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'mxt_format_vnd' ) ) {
	/**
	 * Như includes/helpers.php.
	 *
	 * @param mixed $amount Số tiền.
	 * @return string
	 */
	function mxt_format_vnd( $amount ) {
		$amount = is_numeric( $amount ) ? (int) round( (float) $amount ) : 0;
		return number_format( $amount, 0, ',', '.' ) . ' ₫';
	}
}
