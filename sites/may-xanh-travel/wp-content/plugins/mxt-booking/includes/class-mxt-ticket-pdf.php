<?php
/**
 * Vé điện tử PDF (T16) bằng Dompdf (vendor/, cài bằng composer) – font DejaVu Sans đi kèm Dompdf, đủ dấu tiếng Việt.
 *
 * Dompdf chạy hoàn toàn cục bộ: tắt tải tài nguyên từ xa, tắt PHP nhúng, chroot vào thư mục plugin. Template:
 * `templates/ticket.php` (chỉ bảng + màu phẳng, theo design/wireframes/ticket-pdf.html).
 * Không có Dompdf (chưa chạy composer) → render() trả rỗng; trang xác nhận báo lỗi 500, email gửi không kèm PDF.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tạo vé PDF.
 */
final class Mxt_Ticket_Pdf {

	/**
	 * Dompdf đã sẵn sàng?
	 *
	 * @return bool
	 */
	public static function available() {
		if ( ! class_exists( '\Dompdf\Dompdf' ) && is_readable( MXT_BOOKING_DIR . 'vendor/autoload.php' ) ) {
			require_once MXT_BOOKING_DIR . 'vendor/autoload.php';
		}
		return class_exists( '\Dompdf\Dompdf' );
	}

	/**
	 * Tên tệp tải về: `ve-may-xanh-K7M3PX.pdf`.
	 *
	 * @param array $booking Đặt chỗ.
	 * @return string
	 */
	public static function filename( array $booking ) {
		return 've-may-xanh-' . preg_replace( '/[^A-Z0-9]/', '', (string) $booking['ref'] ) . '.pdf';
	}

	/**
	 * Dữ liệu cho template (đã chuẩn bị chuỗi hiển thị; template tự escape).
	 *
	 * @param array $booking Đặt chỗ.
	 * @return array
	 */
	public static function view_data( array $booking ) {
		$cabins = mxt_cabins();
		$info   = mxt_cabin_info();
		$types  = mxt_pax_type_meta();
		$legs   = array();
		foreach ( mxt_booking_legs( $booking ) as $leg ) {
			$day     = $leg['day'];
			$airline = mxt_airline_by_id( $day['airline_id'] );
			$legs[]  = array(
				'title'    => ( 'out' === $leg['type'] ? __( 'CHIỀU ĐI', 'mxt' ) : __( 'CHIỀU VỀ', 'mxt' ) ) . ' · ' . mxt_format_date_long( $day['flight_date'] ) . ' · ' . ( $airline ? $airline['name'] . ' ' : '' ) . $day['flight_no'] . ' · ' . ( isset( $cabins[ $leg['cabin'] ] ) ? $cabins[ $leg['cabin'] ] : '' ),
				'dep'      => $day['dep_time'],
				'arr'      => $day['arr_time'],
				'from'     => mxt_airport_label( $day['origin'] ),
				'to'       => mxt_airport_label( $day['destination'] ),
				'duration' => mxt_format_duration( $day['duration_min'] ),
				'bag'      => isset( $info[ $leg['cabin'] ] ) ? $info[ $leg['cabin'] ]['bag'] : '',
			);
		}
		$pax = array();
		foreach ( mxt_booking_passengers( $booking ) as $p ) {
			$pax[] = array(
				'name' => $p['name'],
				'type' => isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ][0] : '',
				'dob'  => mxt_is_ymd( $p['dob'] ) ? mxt_format_date( $p['dob'] ) : '',
			);
		}
		return array(
			'ref'      => (string) $booking['ref'],
			'issued'   => current_datetime()->format( 'd/m/Y' ),
			'legs'     => $legs,
			'pax'      => $pax,
			'total'    => mxt_format_vnd( $booking['grand_total'] ),
			'discount' => (int) $booking['discount_total'] > 0,
			'promo'    => (int) $booking['discount_total'] > 0 ? mxt_booking_promo_code( $booking ) : '',
			'support'  => mxt_site_setting( 'email' ),
			'contact'  => (string) $booking['contact_name'],
			'bars'     => self::barcode( (string) $booking['ref'] ),
		);
	}

	/**
	 * Mã vạch MẪU (trang trí, không theo chuẩn): độ rộng vạch suy ra từ mã đặt chỗ.
	 *
	 * @param string $ref Mã.
	 * @return int[] Độ rộng (px) xen kẽ vạch đen/trắng.
	 */
	public static function barcode( $ref ) {
		$bars = array( 2, 1, 2, 1 );
		$hash = hash( 'sha256', $ref );
		for ( $i = 0; $i < 36; $i++ ) {
			$bars[] = 1 + ( hexdec( $hash[ $i ] ) % 3 );
		}
		return array_merge( $bars, array( 1, 2, 1, 2 ) );
	}

	/**
	 * HTML vé (dùng chung cho PDF; kiểm thử được không cần Dompdf).
	 *
	 * @param array $booking Đặt chỗ.
	 * @return string
	 */
	public static function html( array $booking ) {
		$mxt_ticket = self::view_data( $booking );
		ob_start();
		include MXT_BOOKING_DIR . 'templates/ticket.php';
		return (string) ob_get_clean();
	}

	/**
	 * Nội dung tệp PDF.
	 *
	 * @param array $booking Đặt chỗ (đã xác nhận).
	 * @return string Nhị phân PDF, rỗng nếu không tạo được.
	 */
	public static function render( array $booking ) {
		if ( ! self::available() || ! Mxt_Booking_Ref::is_valid( $booking['ref'] ) ) {
			return '';
		}
		$options = new \Dompdf\Options();
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'isPhpEnabled', false );
		$options->set( 'isJavascriptEnabled', false );
		$options->set( 'defaultFont', 'DejaVu Sans' );
		$options->set( 'defaultPaperSize', 'a4' );
		$options->set( 'chroot', array( MXT_BOOKING_DIR ) );
		$options->set( 'tempDir', get_temp_dir() );
		try {
			$dompdf = new \Dompdf\Dompdf( $options );
			$dompdf->loadHtml( self::html( $booking ), 'UTF-8' );
			$dompdf->setPaper( 'A4', 'portrait' );
			$dompdf->addInfo( 'Title', 'Vé điện tử ' . $booking['ref'] . ' – Mây Xanh Travel (demo)' );
			$dompdf->render();
			return (string) $dompdf->output();
		} catch ( Exception $e ) {
			return '';
		}
	}
}
