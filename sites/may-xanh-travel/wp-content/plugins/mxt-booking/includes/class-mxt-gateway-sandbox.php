<?php
/**
 * Cổng "Thanh toán thử (sandbox)" (T14a) – tự viết, KHÔNG gọi mạng, KHÔNG thu tiền, không dùng khóa nào.
 *
 * Chỉ khả dụng khi môi trường không phải `production` (mxt_environment_type(), lọc được để kiểm).
 * process_payment(): kiểm đặt chỗ còn giữ ghế → `payment_complete()` (đơn `processing`) → lớp cầu nối xác nhận
 * đặt chỗ + gửi email → chuyển tới trang `/xac-nhan/`.
 *
 * Nạp ở `plugins_loaded` khi WooCommerce đã có lớp WC_Payment_Gateway.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cổng thanh toán thử.
 */
class Mxt_Gateway_Sandbox extends WC_Payment_Gateway {

	/**
	 * Khởi tạo.
	 */
	public function __construct() {
		$this->id                 = 'mxt_sandbox';
		$this->has_fields         = false;
		$this->method_title       = __( 'Thanh toán thử (sandbox)', 'mxt' );
		$this->method_description = __( 'Cổng giả lập của Mây Xanh Travel: không kết nối ngân hàng, không thu tiền thật, không cần khóa. Tự tắt khi WP_ENVIRONMENT_TYPE là production.', 'mxt' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = (string) $this->get_option( 'title' );
		$this->description = (string) $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Trường cài đặt.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'Bật/Tắt', 'mxt' ),
				'type'    => 'checkbox',
				'label'   => __( 'Bật cổng Thanh toán thử (sandbox)', 'mxt' ),
				'default' => 'yes',
			),
			'title'       => array(
				'title'   => __( 'Tiêu đề', 'mxt' ),
				'type'    => 'text',
				'default' => __( 'Thanh toán thử (sandbox)', 'mxt' ),
			),
			'description' => array(
				'title'   => __( 'Mô tả', 'mxt' ),
				'type'    => 'textarea',
				'default' => __( 'Giả lập thanh toán thành công, dùng để trải nghiệm trọn luồng đặt vé. Không thu tiền thật.', 'mxt' ),
			),
		);
	}

	/**
	 * Chỉ khả dụng ngoài môi trường production.
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && mxt_sandbox_payments_allowed();
	}

	/**
	 * "Thanh toán": không gọi mạng; xác nhận đơn ngay nếu đặt chỗ còn giữ ghế.
	 *
	 * @param int $order_id Id đơn.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! mxt_sandbox_payments_allowed() ) {
			wc_add_notice( __( 'Cổng thanh toán thử không khả dụng.', 'mxt' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$booking_id = Mxt_Woo_Bridge::order_booking_id( $order );
		$booking    = $booking_id ? mxt_repository()->find_booking( $booking_id ) : null;
		if ( ! $booking || ! mxt_booking_hold_valid( $booking ) ) {
			wc_add_notice( mxt_error_message( 'hold_expired' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->add_order_note( __( 'Thanh toán thử (sandbox): giả lập thành công, không thu tiền thật.', 'mxt' ) );
		$order->payment_complete( 'SANDBOX-' . strtoupper( wp_generate_password( 10, false, false ) ) );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
