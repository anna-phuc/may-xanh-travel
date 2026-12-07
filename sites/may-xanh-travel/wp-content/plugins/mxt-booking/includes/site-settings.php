<?php
/**
 * Cài đặt website dùng chung (QC-BACKEND BE-MXT-01, 04, 08, 09, 10): một nguồn duy nhất cho
 * - thông tin liên hệ: tên, hotline, email, giờ làm việc, địa chỉ, thời gian phản hồi, đoạn giới thiệu footer;
 * - giá & chính sách (BE-MXT-04): thuế phí/khách, % trẻ em, % em bé, số khách tối đa, thời gian giữ chỗ, hạn mức giữ chỗ;
 * - form liên hệ & bản tin (BE-MXT-10): danh sách chủ đề, lời cảm ơn sau khi gửi;
 * - dải đăng ký nhận tin dùng chung (BE-MXT-08, block `mxt/newsletter`): tiêu đề, mô tả, ảnh nền;
 * - SEO (BE-MXT-09): mô tả tổ chức trong JSON-LD.
 *
 * - Option mảng `mxt_site_settings` (Settings API), sửa ở Mây Xanh → Cài đặt website (quyền `manage_options`).
 * - Chưa ai lưu → dùng giá trị mặc định = đúng chuỗi/số đã có trên site, nên giao diện không đổi.
 * - Đọc qua mxt_site_settings() / mxt_site_setting() / mxt_rule() (includes/rules.php).
 * - Shortcode cho nội dung trang: [mxt_phone], [mxt_email], [mxt_hours], [mxt_address], [mxt_contact_info];
 *   số liệu chính sách: [mxt_hold], [mxt_tax], [mxt_child_pct], [mxt_infant_pct], [mxt_max_pax] (rules.php).
 * - Shortcode trình bày: [mxt_icon], [mxt_stars], [mxt_reviewer].
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Chủ đề form liên hệ mặc định (mỗi dòng một mục).
 *
 * @return string
 */
function mxt_site_default_topics() {
	return implode(
		"\n",
		array(
			__( 'Hỗ trợ đặt vé mới', 'mxt' ),
			__( 'Đổi chuyến, hoàn vé', 'mxt' ),
			__( 'Thanh toán, chuyển khoản', 'mxt' ),
			__( 'Hành lý, giấy tờ', 'mxt' ),
			__( 'Góp ý cho website', 'mxt' ),
			__( 'Chủ đề khác', 'mxt' ),
		)
	);
}

/**
 * Giá trị mặc định (đúng chuỗi/số đang hiển thị trước khi có trang cài đặt). Mọi giá trị lưu dạng chuỗi.
 *
 * @return array<string, string>
 */
function mxt_site_settings_defaults() {
	return array(
		'name'              => __( 'Mây Xanh Travel', 'mxt' ),
		'phone'             => __( '1900 12 34 (giả lập)', 'mxt' ),
		'phone_tel'         => '+84190012345',
		'email'             => 'hotro@mayxanhtravel.example',
		'hours'             => __( '08:00 – 21:00 hằng ngày', 'mxt' ),
		'address'           => __( '12 Đường Mây Trắng, Quận 1, TP. Hồ Chí Minh', 'mxt' ),
		'response_time'     => __( 'Phản hồi trong vòng một ngày làm việc', 'mxt' ),
		'footer_about'      => __( 'Đại lý vé máy bay nội địa: tìm chuyến, giữ chỗ [mxt_hold], nhận vé điện tử qua email. Giá hiển thị đã gồm thuế phí ngay từ bước chọn chuyến.', 'mxt' ),
		// Giá & chính sách (BE-MXT-04).
		'tax_per_pax'       => '450000',
		'child_percent'     => '75',
		'infant_percent'    => '10',
		'max_pax'           => '9',
		'hold_minutes'      => '15',
		'pending_per_ip'    => '2',
		'pending_per_email' => '2',
		'holds_per_hour'    => '3',
		// Form (BE-MXT-10).
		'contact_topics'    => mxt_site_default_topics(),
		'contact_sent'      => __( 'Cảm ơn bạn! Tin nhắn đã được gửi, Mây Xanh sẽ trả lời trong vòng một ngày làm việc.', 'mxt' ),
		'newsletter_sent'   => __( 'Cảm ơn bạn đã đăng ký! Ưu đãi mới sẽ có trong hộp thư mỗi thứ Năm.', 'mxt' ),
		// Dải bản tin dùng chung (BE-MXT-08).
		'nl_heading'        => __( 'Nhận ưu đãi vé rẻ mỗi tuần', 'mxt' ),
		'nl_text'           => __( 'Mỗi thứ Năm một email ngắn: đường bay đang giảm giá và mã khuyến mãi mới. Huỷ đăng ký bất cứ lúc nào.', 'mxt' ),
		'nl_image'          => '0',
		// SEO (BE-MXT-09).
		'org_description'   => __( 'Đại lý vé máy bay nội địa (bản demo): tìm chuyến, giữ chỗ [mxt_hold], vé điện tử qua email.', 'mxt' ),
	);
}

/**
 * Cài đặt hiện tại (option + mặc định).
 *
 * @return array<string, string>
 */
function mxt_site_settings() {
	$defaults = mxt_site_settings_defaults();
	$saved    = get_option( 'mxt_site_settings', array() );
	$saved    = is_array( $saved ) ? array_intersect_key( $saved, $defaults ) : array();
	$saved    = array_filter(
		$saved,
		static function ( $value ) {
			return is_string( $value ) && '' !== trim( $value );
		}
	);
	/**
	 * Lọc thông tin kinh doanh của site.
	 *
	 * @param array<string, string> $settings Cài đặt đã gộp mặc định.
	 */
	return (array) apply_filters( 'mxt_site_settings', wp_parse_args( $saved, $defaults ) );
}

/**
 * Một giá trị cài đặt.
 *
 * @param string $key Khóa.
 * @return string
 */
function mxt_site_setting( $key ) {
	$settings = mxt_site_settings();
	return isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
}

/**
 * Thẻ HTML được phép trong đoạn giới thiệu footer.
 *
 * @return array<string, array<string, bool>>
 */
function mxt_site_settings_inline_tags() {
	return array(
		'a'      => array(
			'href'  => true,
			'title' => true,
		),
		'strong' => array(),
		'em'     => array(),
		'br'     => array(),
	);
}

/**
 * Các nhóm của trang cài đặt: khóa => [tiêu đề, mô tả].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function mxt_site_settings_sections() {
	return array(
		'contact'    => array( __( 'Thông tin liên hệ và giới thiệu', 'mxt' ), __( 'Một nguồn duy nhất: footer, trang Liên hệ, dữ liệu có cấu trúc (JSON-LD), email và vé PDF cùng đọc các giá trị này.', 'mxt' ) ),
		'rules'      => array( __( 'Giá & chính sách', 'mxt' ), __( 'Áp dụng ngay cho tìm chuyến, giữ chỗ, giỏ hàng và thanh toán. Đơn đã đặt giữ nguyên giá cũ. Trong trình soạn thảo trang/bài: nút "Chèn giá trị từ Cài đặt website" trên thanh công cụ chèn các giá trị này vào chữ (ô nền nhạt, tự đổi theo các ô dưới đây).', 'mxt' ) ),
		'forms'      => array( __( 'Form liên hệ và bản tin', 'mxt' ), __( 'Danh sách chủ đề của form Liên hệ và câu cảm ơn hiện sau khi gửi.', 'mxt' ) ),
		'newsletter' => array( __( 'Dải "Đăng ký nhận tin" (dùng chung)', 'mxt' ), __( 'Khối "Dải đăng ký nhận tin" ở trang chủ, trang Khuyến mãi và mọi trang có chèn khối này cùng đọc các ô dưới đây.', 'mxt' ) ),
		'seo'        => array( __( 'SEO', 'mxt' ), __( 'Tiêu đề và mô tả của từng trang/bài sửa ở hộp "SEO" trong màn sửa trang/bài.', 'mxt' ) ),
	);
}

/**
 * Mô tả các trường của trang cài đặt.
 *
 * Kiểu: text, tel, email, textarea (HTML nội dòng), plain (chữ nhiều dòng không HTML), lines (mỗi dòng một mục),
 * int (số nguyên trong [min, max]), image (ID ảnh Thư viện, 0 = ảnh mặc định).
 *
 * @return array<string, array<string, mixed>>
 */
function mxt_site_settings_fields() {
	return array(
		'name'              => array(
			'section' => 'contact',
			'label'   => __( 'Tên doanh nghiệp', 'mxt' ),
			'type'    => 'text',
			'help'    => __( 'Hiện ở dòng bản quyền cuối trang. Tên trên logo lấy từ Cài đặt → Tổng quan → Tiêu đề trang.', 'mxt' ),
		),
		'phone'             => array(
			'section' => 'contact',
			'label'   => __( 'Hotline (chữ hiển thị)', 'mxt' ),
			'type'    => 'text',
			'help'    => __( 'Footer, trang Liên hệ, trang thanh toán, email.', 'mxt' ),
		),
		'phone_tel'         => array(
			'section' => 'contact',
			'label'   => __( 'Số gọi (liên kết tel:)', 'mxt' ),
			'type'    => 'tel',
			'help'    => __( 'Chỉ chữ số, có thể bắt đầu bằng +, ví dụ +84190012345. Dùng cho liên kết bấm gọi và JSON-LD.', 'mxt' ),
		),
		'email'             => array(
			'section' => 'contact',
			'label'   => __( 'Email hỗ trợ', 'mxt' ),
			'type'    => 'email',
			'help'    => __( 'Footer, trang Liên hệ, vé PDF, JSON-LD.', 'mxt' ),
		),
		'hours'             => array(
			'section' => 'contact',
			'label'   => __( 'Giờ làm việc', 'mxt' ),
			'type'    => 'text',
			'help'    => __( 'Ví dụ: 08:00 – 21:00 hằng ngày.', 'mxt' ),
		),
		'address'           => array(
			'section' => 'contact',
			'label'   => __( 'Địa chỉ văn phòng', 'mxt' ),
			'type'    => 'text',
			'help'    => __( 'Trang Liên hệ.', 'mxt' ),
		),
		'response_time'     => array(
			'section' => 'contact',
			'label'   => __( 'Thời gian phản hồi email', 'mxt' ),
			'type'    => 'text',
			'help'    => __( 'Dòng dưới email ở trang Liên hệ.', 'mxt' ),
		),
		'footer_about'      => array(
			'section' => 'contact',
			'label'   => __( 'Đoạn giới thiệu ở footer', 'mxt' ),
			'type'    => 'textarea',
			'help'    => __( 'Cho phép liên kết, chữ đậm, chữ nghiêng và [mxt_hold]. Tối đa 600 ký tự.', 'mxt' ),
		),
		'tax_per_pax'       => array(
			'section' => 'rules',
			'label'   => __( 'Thuế phí mỗi khách mỗi chiều (₫)', 'mxt' ),
			'type'    => 'int',
			'min'     => 0,
			'max'     => 5000000,
			'step'    => 1000,
			'help'    => __( 'Số nguyên đồng, 0 – 5.000.000. Tính cho cả trẻ em và em bé.', 'mxt' ),
		),
		'child_percent'     => array(
			'section' => 'rules',
			'label'   => __( 'Giá trẻ em (% giá vé người lớn)', 'mxt' ),
			'type'    => 'int',
			'min'     => 0,
			'max'     => 100,
			'step'    => 1,
			'help'    => __( 'Trẻ từ 2 đến dưới 12 tuổi. 0 – 100, làm tròn lên nghìn đồng.', 'mxt' ),
		),
		'infant_percent'    => array(
			'section' => 'rules',
			'label'   => __( 'Giá em bé (% giá vé người lớn)', 'mxt' ),
			'type'    => 'int',
			'min'     => 0,
			'max'     => 100,
			'step'    => 1,
			'help'    => __( 'Em bé dưới 2 tuổi, ngồi cùng người lớn. 0 – 100.', 'mxt' ),
		),
		'max_pax'           => array(
			'section' => 'rules',
			'label'   => __( 'Số khách tối đa mỗi đơn', 'mxt' ),
			'type'    => 'int',
			'min'     => 1,
			'max'     => 9,
			'step'    => 1,
			'help'    => __( 'Tính cả em bé. 1 – 9.', 'mxt' ),
		),
		'hold_minutes'      => array(
			'section' => 'rules',
			'label'   => __( 'Thời gian giữ chỗ (phút)', 'mxt' ),
			'type'    => 'int',
			'min'     => 5,
			'max'     => 60,
			'step'    => 1,
			'help'    => __( 'Từ khi khách bấm "Tiếp tục thanh toán" tới khi ghế được trả lại. 5 – 60.', 'mxt' ),
		),
		'pending_per_ip'    => array(
			'section' => 'rules',
			'label'   => __( 'Đặt chỗ chưa thanh toán tối đa mỗi IP', 'mxt' ),
			'type'    => 'int',
			'min'     => 1,
			'max'     => 10,
			'step'    => 1,
			'help'    => __( 'Chống giữ ghế hàng loạt. 1 – 10.', 'mxt' ),
		),
		'pending_per_email' => array(
			'section' => 'rules',
			'label'   => __( 'Đặt chỗ chưa thanh toán tối đa mỗi email', 'mxt' ),
			'type'    => 'int',
			'min'     => 1,
			'max'     => 10,
			'step'    => 1,
			'help'    => __( '1 – 10.', 'mxt' ),
		),
		'holds_per_hour'    => array(
			'section' => 'rules',
			'label'   => __( 'Lượt giữ chỗ tối đa mỗi giờ mỗi IP', 'mxt' ),
			'type'    => 'int',
			'min'     => 1,
			'max'     => 30,
			'step'    => 1,
			'help'    => __( '1 – 30.', 'mxt' ),
		),
		'contact_topics'    => array(
			'section' => 'forms',
			'label'   => __( 'Chủ đề form Liên hệ', 'mxt' ),
			'type'    => 'lines',
			'help'    => __( 'Mỗi dòng một chủ đề (1 – 12 dòng, mỗi dòng tối đa 60 ký tự). Thứ tự dòng là thứ tự trong ô chọn.', 'mxt' ),
		),
		'contact_sent'      => array(
			'section' => 'forms',
			'label'   => __( 'Câu cảm ơn sau khi gửi form Liên hệ', 'mxt' ),
			'type'    => 'plain',
			'help'    => __( 'Tối đa 300 ký tự. Số tham chiếu tự hiện ngay dưới câu này.', 'mxt' ),
		),
		'newsletter_sent'   => array(
			'section' => 'forms',
			'label'   => __( 'Câu cảm ơn sau khi đăng ký bản tin', 'mxt' ),
			'type'    => 'plain',
			'help'    => __( 'Tối đa 300 ký tự.', 'mxt' ),
		),
		'nl_heading'        => array(
			'section' => 'newsletter',
			'label'   => __( 'Tiêu đề dải bản tin', 'mxt' ),
			'type'    => 'text',
			'help'    => '',
		),
		'nl_text'           => array(
			'section' => 'newsletter',
			'label'   => __( 'Mô tả dải bản tin', 'mxt' ),
			'type'    => 'plain',
			'help'    => __( 'Tối đa 300 ký tự.', 'mxt' ),
		),
		'nl_image'          => array(
			'section' => 'newsletter',
			'label'   => __( 'Ảnh nền dải bản tin', 'mxt' ),
			'type'    => 'image',
			'help'    => __( 'Ảnh trang trí (không cần mô tả thay thế). Bỏ ảnh → dùng ảnh hero mặc định.', 'mxt' ),
		),
		'org_description'   => array(
			'section' => 'seo',
			'label'   => __( 'Mô tả tổ chức (JSON-LD Organization)', 'mxt' ),
			'type'    => 'plain',
			'help'    => __( 'Tối đa 300 ký tự, dùng được [mxt_hold].', 'mxt' ),
		),
	);
}

/**
 * Tách danh sách "mỗi dòng một mục": bỏ dòng trống, làm sạch từng dòng.
 *
 * @param string $raw Chuỗi nhiều dòng.
 * @return string[]
 */
function mxt_site_settings_lines( $raw ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
		$line = sanitize_text_field( $line );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return $out;
}

/**
 * Kiểm + làm sạch một giá trị theo kiểu trường.
 *
 * @param array  $field Mô tả trường.
 * @param string $raw   Giá trị gửi lên (đã unslash).
 * @return array{0: string, 1: bool} [giá trị, hợp lệ].
 */
function mxt_site_settings_clean_value( array $field, $raw ) {
	switch ( $field['type'] ) {
		case 'email':
			$value = sanitize_email( $raw );
			return array( $value, '' !== $value && is_email( $value ) );
		case 'tel':
			$value = (string) preg_replace( '/[^0-9+]/', '', $raw );
			$valid = 1 === preg_match( '/^\+?[0-9]{3,15}$/', $value );
			return array( $value, $valid );
		case 'textarea':
			$value = trim( wp_kses( $raw, mxt_site_settings_inline_tags() ) );
			return array( $value, '' !== $value && mb_strlen( $value ) <= 600 );
		case 'plain':
			$value = trim( sanitize_textarea_field( $raw ) );
			return array( $value, '' !== $value && mb_strlen( $value ) <= 300 );
		case 'lines':
			$lines = mxt_site_settings_lines( $raw );
			$ok    = count( $lines ) >= 1 && count( $lines ) <= 12;
			foreach ( $lines as $line ) {
				$ok = $ok && mb_strlen( $line ) <= 60;
			}
			return array( implode( "\n", $lines ), $ok && count( array_unique( $lines ) ) === count( $lines ) );
		case 'int':
			$digits = (string) preg_replace( '/[\s.,]/', '', $raw );
			$ok     = 1 === preg_match( '/^\d{1,9}$/', $digits ) && (int) $digits >= (int) $field['min'] && (int) $digits <= (int) $field['max'];
			return array( $ok ? (string) (int) $digits : '', $ok );
		case 'image':
			$digits = trim( $raw );
			if ( '' === $digits || '0' === $digits ) {
				return array( '0', true );
			}
			$id = 1 === preg_match( '/^\d{1,12}$/', $digits ) ? (int) $digits : 0;
			return array( (string) $id, $id > 0 && wp_attachment_is_image( $id ) );
	}
	$value = sanitize_text_field( $raw );
	return array( $value, '' !== $value && mb_strlen( $value ) <= 200 );
}

/**
 * Kiểm và làm sạch dữ liệu gửi lên (sanitize_callback của register_setting). Giá trị sai → giữ giá trị cũ + báo lỗi.
 * Trường không có trong dữ liệu gửi lên (vd cập nhật một phần bằng WP-CLI) → giữ giá trị hiện tại, không báo lỗi.
 *
 * @param mixed $input Dữ liệu form.
 * @return array<string, string>
 */
function mxt_site_settings_sanitize( $input ) {
	$current = mxt_site_settings();
	if ( ! is_array( $input ) ) {
		return $current;
	}
	$clean = array();
	foreach ( mxt_site_settings_fields() as $key => $field ) {
		if ( ! array_key_exists( $key, $input ) ) {
			$clean[ $key ] = $current[ $key ];
			continue;
		}
		$raw                = is_string( $input[ $key ] ) || is_int( $input[ $key ] ) ? wp_unslash( (string) $input[ $key ] ) : '';
		list( $value, $ok ) = mxt_site_settings_clean_value( $field, $raw );
		if ( ! $ok ) {
			$value = $current[ $key ];
			add_settings_error(
				'mxt_site_settings',
				'mxt-invalid-' . $key,
				/* translators: %s: tên trường. */
				sprintf( __( '"%s" trống hoặc không hợp lệ – giữ giá trị cũ.', 'mxt' ), $field['label'] )
			);
		}
		$clean[ $key ] = $value;
	}
	return $clean;
}

/**
 * Đăng ký option + các nhóm + trường (Settings API).
 *
 * @return void
 */
function mxt_site_settings_register() {
	register_setting(
		'mxt_site_settings',
		'mxt_site_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'mxt_site_settings_sanitize',
			'show_in_rest'      => false,
			'default'           => array(),
		)
	);
	foreach ( mxt_site_settings_sections() as $section => $info ) {
		add_settings_section(
			'mxt_site_' . $section,
			$info[0],
			static function () use ( $info ) {
				echo '<p>' . esc_html( $info[1] ) . '</p>';
			},
			'mxt-settings'
		);
	}
	foreach ( mxt_site_settings_fields() as $key => $field ) {
		add_settings_field(
			'mxt_site_' . $key,
			$field['label'],
			'mxt_site_settings_field',
			'mxt-settings',
			'mxt_site_' . $field['section'],
			array(
				'key'       => $key,
				'label_for' => 'mxt-site-' . $key,
			) + $field
		);
	}
}
add_action( 'admin_init', 'mxt_site_settings_register' );

/**
 * In một ô nhập.
 *
 * @param array $args key, type, help, label_for (+ min, max, step với kiểu int).
 * @return void
 */
function mxt_site_settings_field( $args ) {
	$value = mxt_site_setting( $args['key'] );
	$name  = 'mxt_site_settings[' . $args['key'] . ']';
	switch ( $args['type'] ) {
		case 'textarea':
		case 'plain':
		case 'lines':
			$max = 'textarea' === $args['type'] ? 600 : ( 'plain' === $args['type'] ? 300 : 800 );
			printf(
				'<textarea id="%1$s" name="%2$s" rows="%3$d" class="large-text" maxlength="%4$d">%5$s</textarea>',
				esc_attr( $args['label_for'] ),
				esc_attr( $name ),
				'lines' === $args['type'] ? 7 : 3,
				(int) $max,
				esc_textarea( $value )
			);
			break;
		case 'int':
			printf(
				'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" step="%6$d" class="regular-text" required>',
				esc_attr( $args['label_for'] ),
				esc_attr( $name ),
				esc_attr( $value ),
				(int) $args['min'],
				(int) $args['max'],
				(int) $args['step']
			);
			break;
		case 'image':
			$id      = (int) $value;
			$preview = $id ? wp_get_attachment_image( $id, 'medium', false, array( 'style' => 'max-width:240px;height:auto;display:block;margin-bottom:8px' ) ) : '';
			echo '<div class="mxt-media-field" data-mxt-media>';
			echo '<div data-mxt-media-preview>' . wp_kses_post( $preview ) . '</div>';
			printf( '<input type="hidden" id="%1$s" name="%2$s" value="%3$s" data-mxt-media-id>', esc_attr( $args['label_for'] ), esc_attr( $name ), esc_attr( (string) $id ) );
			echo '<button type="button" class="button" data-mxt-media-pick>' . esc_html__( 'Chọn ảnh', 'mxt' ) . '</button> ';
			echo '<button type="button" class="button-link" data-mxt-media-clear' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Bỏ ảnh', 'mxt' ) . '</button>';
			echo '</div>';
			break;
		default:
			printf(
				'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text" maxlength="200">',
				esc_attr( 'tel' === $args['type'] ? 'tel' : ( 'email' === $args['type'] ? 'email' : 'text' ) ),
				esc_attr( $args['label_for'] ),
				esc_attr( $name ),
				esc_attr( $value )
			);
	}
	if ( '' !== $args['help'] ) {
		echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
	}
}

/**
 * Submenu "Cài đặt website" trong menu Mây Xanh.
 *
 * @return void
 */
function mxt_site_settings_menu() {
	add_submenu_page( 'mxt-bookings', __( 'Mây Xanh – Cài đặt website', 'mxt' ), __( 'Cài đặt website', 'mxt' ), 'manage_options', 'mxt-settings', 'mxt_site_settings_page' );
}
add_action( 'admin_menu', 'mxt_site_settings_menu', 20 );

/**
 * Bộ chọn ảnh Thư viện cho ô "Ảnh nền dải bản tin".
 *
 * @param string $hook Hook trang.
 * @return void
 */
function mxt_site_settings_assets( $hook ) {
	if ( false === strpos( (string) $hook, 'mxt-settings' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'mxt-admin-settings', MXT_BOOKING_URL . 'assets/js/admin-settings.js', array(), MXT_BOOKING_VERSION . '.' . filemtime( MXT_BOOKING_DIR . 'assets/js/admin-settings.js' ), true );
	wp_localize_script(
		'mxt-admin-settings',
		'mxtSettingsL10n',
		array(
			'title'  => __( 'Chọn ảnh nền dải bản tin', 'mxt' ),
			'button' => __( 'Dùng ảnh này', 'mxt' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'mxt_site_settings_assets' );

/**
 * Trang cài đặt.
 *
 * @return void
 */
function mxt_site_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Cài đặt website', 'mxt' ) . '</h1>';
	settings_errors();
	echo '<form method="post" action="options.php">';
	settings_fields( 'mxt_site_settings' );
	do_settings_sections( 'mxt-settings' );
	submit_button();
	echo '</form>';
	echo '<h2>' . esc_html__( 'Dùng trong nội dung trang', 'mxt' ) . '</h2>';
	echo '<p>' . esc_html__( 'Các section trang chủ, Khuyến mãi, Liên hệ là khối nhóm "Mây Xanh" trong trình soạn thảo: bấm vào chữ để sửa ngay, bấm vào ảnh để thay. Số liệu giữ chỗ, thuế phí, % trẻ em/em bé, số khách tối đa, số tiền giảm của mã: đặt con trỏ trong chữ rồi bấm nút "Chèn giá trị từ Cài đặt website" trên thanh công cụ. Ở ô chữ không có nút này (vd giới thiệu footer, ô SEO) vẫn gõ được các mã sau, chữ sẽ tự lấy từ trang này:', 'mxt' ) . '</p><ul class="ul-disc">';
	$codes = array(
		'[mxt_phone]'        => __( 'hotline (liên kết bấm gọi; link="0" để in chữ thường)', 'mxt' ),
		'[mxt_email]'        => __( 'email hỗ trợ (liên kết mailto)', 'mxt' ),
		'[mxt_hours]'        => __( 'giờ làm việc', 'mxt' ),
		'[mxt_address]'      => __( 'địa chỉ', 'mxt' ),
		'[mxt_hold]'         => __( 'thời gian giữ chỗ, vd "15 phút"', 'mxt' ),
		'[mxt_tax]'          => __( 'thuế phí mỗi khách, vd "450.000 ₫"', 'mxt' ),
		'[mxt_child_pct]'    => __( 'giá trẻ em, vd "75%"', 'mxt' ),
		'[mxt_infant_pct]'   => __( 'giá em bé, vd "10%"', 'mxt' ),
		'[mxt_max_pax]'      => __( 'số khách tối đa, vd "9"', 'mxt' ),
		'[mxt_promo_amount]' => __( 'số tiền giảm của mã ưu đãi (trong thẻ khuyến mãi: mã chọn ở thanh bên; nơi khác: code="baydi50k")', 'mxt' ),
	);
	foreach ( $codes as $code => $desc ) {
		echo '<li><code>' . esc_html( $code ) . '</code> – ' . esc_html( $desc ) . '</li>';
	}
	echo '</ul></div>';
}

/**
 * Liên kết tel: của hotline.
 *
 * @return string
 */
function mxt_site_phone_href() {
	return 'tel:' . mxt_site_setting( 'phone_tel' );
}

/**
 * [mxt_phone link="1"].
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_phone_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'link' => '1' ), $atts, 'mxt_phone' );
	$text = esc_html( mxt_site_setting( 'phone' ) );
	return '0' === (string) $atts['link'] ? $text : '<a href="' . esc_url( mxt_site_phone_href(), array( 'tel' ) ) . '">' . $text . '</a>';
}
add_shortcode( 'mxt_phone', 'mxt_core_phone_shortcode' );

/**
 * [mxt_email link="1"].
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_email_shortcode( $atts ) {
	$atts  = shortcode_atts( array( 'link' => '1' ), $atts, 'mxt_email' );
	$email = mxt_site_setting( 'email' );
	return '0' === (string) $atts['link'] ? esc_html( $email ) : '<a href="' . esc_url( 'mailto:' . $email, array( 'mailto' ) ) . '">' . esc_html( $email ) . '</a>';
}
add_shortcode( 'mxt_email', 'mxt_core_email_shortcode' );

/**
 * [mxt_hours].
 *
 * @return string
 */
function mxt_core_hours_shortcode() {
	return esc_html( mxt_site_setting( 'hours' ) );
}
add_shortcode( 'mxt_hours', 'mxt_core_hours_shortcode' );

/**
 * [mxt_address].
 *
 * @return string
 */
function mxt_core_address_shortcode() {
	return esc_html( mxt_site_setting( 'address' ) );
}
add_shortcode( 'mxt_address', 'mxt_core_address_shortcode' );

/**
 * [mxt_contact_info]: 4 thẻ liên hệ của trang Liên hệ (hotline + giờ, email + thời gian phản hồi, văn phòng, lưu ý demo).
 *
 * @return string
 */
function mxt_core_contact_info_shortcode() {
	$cards = array(
		array( 'phone', __( 'Hotline', 'mxt' ), mxt_core_phone_shortcode( array() ) . '<br>' . esc_html( mxt_site_setting( 'hours' ) ) ),
		array( 'mail', __( 'Email', 'mxt' ), mxt_core_email_shortcode( array() ) . '<br>' . esc_html( mxt_site_setting( 'response_time' ) ) ),
		array( 'map-pin', __( 'Văn phòng (giả lập)', 'mxt' ), esc_html( mxt_site_setting( 'address' ) ) ),
		array(
			'info',
			__( 'Lưu ý', 'mxt' ),
			// Bản tĩnh (Vercel): form chỉ là demo, không gửi và không lưu → câu khác.
			mxt_is_static_export()
				? esc_html__( 'Bản demo: trên bản xem này tin nhắn không được gửi hay lưu lại.', 'mxt' )
				: esc_html__( 'Bản demo: tin nhắn được lưu trong trang quản trị và chỉ báo về hộp thư quản trị của website, không gửi email tới người dùng.', 'mxt' ),
		),
	);
	$html  = '<aside class="mxt-panel mxt-contact-info" aria-label="' . esc_attr__( 'Thông tin liên hệ', 'mxt' ) . '">';
	foreach ( $cards as $card ) {
		$html .= '<div class="mxt-info-card"><span class="mxt-info-ico" aria-hidden="true">' . mxt_icon( $card[0] ) . '</span><div><h2>' . esc_html( $card[1] ) . '</h2><p>' . $card[2] . '</p></div></div>';
	}
	return $html . '</aside>';
}
add_shortcode( 'mxt_contact_info', 'mxt_core_contact_info_shortcode' );

/**
 * [mxt_icon name="clock" class="mxt-ic-sm"]: biểu tượng SVG (sprite) trong nội dung/pattern.
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_icon_shortcode( $atts ) {
	$atts    = shortcode_atts(
		array(
			'name'  => '',
			'class' => '',
		),
		$atts,
		'mxt_icon'
	);
	$classes = implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', (string) $atts['class'] ) ) ) );
	return mxt_icon( sanitize_key( (string) $atts['name'] ), $classes );
}
add_shortcode( 'mxt_icon', 'mxt_core_icon_shortcode' );

/**
 * [mxt_stars n="5"]: dải sao đánh giá (chữ cho trình đọc màn hình + SVG ẩn).
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_stars_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'n' => '5' ), $atts, 'mxt_stars' );
	$n    = max( 1, min( 5, absint( $atts['n'] ) ) );
	/* translators: %d: số sao. */
	$html = '<span class="mxt-sr-only">' . esc_html( sprintf( __( '%d trên 5 sao', 'mxt' ), $n ) ) . '</span>';
	// SVG in thẳng (không dùng sprite <use>): symbol của sprite có fill="none" nên CSS tô kín sao không tác dụng.
	$file = MXT_BOOKING_DIR . 'assets/icons/star.svg';
	$svg  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp cục bộ của plugin.
	$star = 1 === preg_match( '#<svg[^>]*>(.*)</svg>#s', $svg, $m )
		? '<svg class="mxt-ic" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . wp_kses( $m[1], mxt_svg_kses() ) . '</svg>'
		: mxt_icon( 'star' );
	return $html . str_repeat( $star, $n );
}
add_shortcode( 'mxt_stars', 'mxt_core_stars_shortcode' );

/**
 * [mxt_reviewer name="Nguyễn Thu Trang" city="Hà Nội"]: ảnh đại diện chữ cái (chữ đầu của tên gọi) + tên + nơi ở.
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_reviewer_shortcode( $atts ) {
	$atts  = shortcode_atts(
		array(
			'name' => '',
			'city' => '',
		),
		$atts,
		'mxt_reviewer'
	);
	$name  = sanitize_text_field( (string) $atts['name'] );
	$words = preg_split( '/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY );
	$last  = $words ? (string) end( $words ) : '';
	$html  = '<span class="mxt-avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $last, 0, 1 ) ) ) . '</span>';
	$html .= '<span><strong>' . esc_html( $name ) . '</strong>';
	if ( '' !== (string) $atts['city'] ) {
		$html .= '<span class="mxt-muted">' . esc_html( sanitize_text_field( (string) $atts['city'] ) ) . '</span>';
	}
	return $html . '</span>';
}
add_shortcode( 'mxt_reviewer', 'mxt_core_reviewer_shortcode' );

/**
 * Xóa cache trang WP Super Cache khi đổi giá trị kinh doanh (BE-MXT-R2-01, R2-02): cài đặt website và mã khuyến mãi
 * (coupon Woo) phải hiện ngay trên trang công khai, không chờ cache hết hạn. Không có plugin cache thì không làm gì.
 *
 * @return void
 */
function mxt_core_flush_page_cache() {
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
}
add_action( 'add_option_mxt_site_settings', 'mxt_core_flush_page_cache' );
add_action( 'update_option_mxt_site_settings', 'mxt_core_flush_page_cache' );
add_action( 'woocommerce_new_coupon', 'mxt_core_flush_page_cache' );
add_action( 'woocommerce_update_coupon', 'mxt_core_flush_page_cache' );
add_action( 'woocommerce_trash_coupon', 'mxt_core_flush_page_cache' );
add_action( 'woocommerce_delete_coupon', 'mxt_core_flush_page_cache' );
