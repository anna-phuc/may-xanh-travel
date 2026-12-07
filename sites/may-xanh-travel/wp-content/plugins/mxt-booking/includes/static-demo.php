<?php
/**
 * Chỉ cho bản tĩnh (Vercel, không có PHP): form demo. Request thường không chạy gì ở đây.
 *
 * Khi scripts/static-export.sh xuất site (wpp_is_static_export(), mu-plugin dùng chung), mỗi form in trên trang có
 * template ở footer: hộp thành công dựng bằng chính mxt_form_status_html() như sau khi gửi thật (kèm số tham chiếu
 * demo cùng dạng `LH-XXXXXX`), hộp tóm tắt lỗi và cùng quy tắc + câu lỗi với handler trong form-contact.php,
 * form-newsletter.php, lookup.php. shared/static-demo/static-demo-forms.js (chỉ có trong bản tĩnh) kiểm dữ liệu trên
 * trình duyệt và hiện các hộp đó – không gửi request nào, không lưu gì.
 * Tra cứu đặt chỗ: kiểm mã + email như lookup.js rồi báo bản xem tĩnh không có dữ liệu đặt chỗ.
 * Tìm chuyến: form vẫn chạy (search-form.js kiểm rồi mở /tim-chuyen/?…, trang tĩnh có sẵn); tới trang đó với tham số
 * tìm kiếm thì hiện thông báo kết quả chỉ có ở bản đầy đủ. Đặt vé/thanh toán/tài khoản: thông báo thay cho lỗi 403/405.
 * Tài liệu: docs/static-demo-forms.md.
 *
 * Sửa câu lỗi ở handler thì sửa cả ở đây (cùng msgid nên bản dịch dùng chung).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ghi nhận form đã in trên trang (gọi từ mxt_form_hidden_fields() và lookup khi xuất tĩnh).
 *
 * @param string|null $form Tên form cần thêm; null chỉ đọc.
 * @return string[] Các form đã in.
 */
function mxt_static_demo_mark( $form = null ) {
	static $forms = array();

	if ( null !== $form && ! in_array( $form, $forms, true ) ) {
		$forms[] = $form;
	}

	return $forms;
}

/**
 * Quy tắc kiểm từng form theo thứ tự trường: cùng quy tắc và câu lỗi với handler.
 *
 * @param string $form contact|newsletter|lookup.
 * @return array<string,array> Tên trường => danh sách [ quy tắc, …tham số, câu lỗi ].
 */
function mxt_static_demo_rules( $form ) {
	$email_bad = __( 'Email chưa đúng, ví dụ ten@example.com', 'mxt' );

	if ( 'newsletter' === $form ) {
		return array(
			'email' => array(
				array( 'required', __( 'Vui lòng nhập email để nhận ưu đãi.', 'mxt' ) ),
				array( 'length', 0, 100, $email_bad ),
				array( 'email', $email_bad ),
			),
		);
	}

	if ( 'lookup' === $form ) {
		// Như lookup.js: mã 6 ký tự (bộ chữ không có I, O, 0, 1; ô nhập tự viết hoa) và email.
		return array(
			'ref'   => array(
				array( 'pattern', '^\\s*[A-HJ-NP-Za-hj-np-z2-9]{6}\\s*$', mxt_lookup_message( 'ref' ) ),
			),
			'email' => array(
				array( 'email', mxt_lookup_message( 'email' ) ),
			),
		);
	}

	return array(
		'name'    => array(
			array( 'required', __( 'Vui lòng nhập họ và tên.', 'mxt' ) ),
			array( 'length', MXT_CONTACT_NAME_MIN, MXT_CONTACT_NAME_MAX, __( 'Họ và tên dài từ 2 đến 80 ký tự.', 'mxt' ) ),
		),
		'email'   => array(
			array( 'required', __( 'Vui lòng nhập email.', 'mxt' ) ),
			array( 'length', 0, 100, $email_bad ),
			array( 'email', $email_bad ),
		),
		// mxt_contact_normalize_phone(): bỏ khoảng trắng . - ( ), +84 → 0, rồi 0[35789] + 8 số.
		'phone'   => array(
			array( 'optional' ),
			array( 'pattern', '^[\\s.()-]*(?:\\+[\\s.()-]*8[\\s.()-]*4|0)[\\s.()-]*[35789](?:[\\s.()-]*\\d){8}[\\s.()-]*$', __( 'Số điện thoại cần 10 số, bắt đầu bằng 0 (ví dụ 0912 345 678), hoặc để trống.', 'mxt' ) ),
		),
		'topic'   => array(
			array( 'required', __( 'Vui lòng chọn chủ đề.', 'mxt' ) ),
		),
		'message' => array(
			array( 'required', __( 'Vui lòng nhập nội dung tin nhắn.', 'mxt' ) ),
			array( 'length', MXT_CONTACT_MSG_MIN, 1000000, __( 'Nội dung cần ít nhất 20 ký tự để chúng tôi hiểu rõ yêu cầu.', 'mxt' ) ),
			array( 'length', 0, MXT_CONTACT_MSG_MAX, __( 'Nội dung tối đa 2000 ký tự.', 'mxt' ) ),
		),
		'consent' => array(
			array( 'checked', __( 'Vui lòng đồng ý với Chính sách bảo mật để gửi tin nhắn.', 'mxt' ) ),
		),
	);
}

/**
 * Footer: template demo cho mọi form đã in trên trang.
 *
 * @return void
 */
function mxt_static_demo_print() {
	$state = array(
		'status' => 'sent',
		'values' => array(),
		'errors' => array(),
		'ref'    => '',
	);

	foreach ( mxt_static_demo_mark() as $form ) {
		$config = array(
			'rules'     => mxt_static_demo_rules( $form ),
			'wrap'      => '.mxt-field',
			'wrapClass' => 'has-error',
		);
		$parts  = array();

		if ( 'contact' === $form ) {
			$selector         = 'form[data-mxt-form="contact"]';
			$parts['success'] = mxt_form_status_html( $form, array_merge( $state, array( 'ref' => '{{ref}}' ) ) );
			// Một dòng mẫu: JS nhân bản cho từng lỗi (liên kết tới ô nhập như bản thật).
			$parts['summary'] = mxt_form_status_html(
				$form,
				array_merge(
					$state,
					array(
						'status' => 'error',
						'errors' => array( 'name' => '{{message}}' ),
					)
				)
			);
			$config['ref']    = 'LH-{A}{A}{A}{A}{A}{A}';
			$config['focus']  = 'summary';
			$config['anchor'] = 'mxt-contact';
		} elseif ( 'newsletter' === $form ) {
			$selector         = 'form[data-mxt-form="newsletter"]';
			$parts['success'] = mxt_form_status_html( $form, $state );
			// Như bản thật: lỗi của ô email chỉ hiện dưới hàng nhập, không có hộp tóm tắt.
			$config['fields'] = array(
				'email' => array(
					'wrap'      => '.mxt-row-form',
					'wrapClass' => 'has-error',
				),
			);
		} elseif ( 'lookup' === $form ) {
			$selector               = 'form.mxt-lookup-form';
			$parts['success']       = '<div class="mxt-alert mxt-alert-info" role="status" tabindex="-1">' . mxt_icon( 'info' ) . '<p>' . esc_html__( 'Bản xem tĩnh không có dữ liệu đặt chỗ nên không tra cứu được. Tra cứu đặt chỗ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README).', 'mxt' ) . '</p></div>';
			$config['statusTarget'] = '[data-mxt-lookup-out]';
			$config['note']         = false;
			$config['reset']        = false;
		} else {
			continue;
		}

		echo wpp_static_demo_templates( $selector, $parts, $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup dựng bằng mxt_form_status_html()/esc_html__(); cấu hình escape bên trong.
	}
}

/**
 * Cấu hình script demo của site: câu thông báo, giao diện hộp thông báo, phần cần máy chủ.
 *
 * @param array $config Cấu hình.
 * @return array
 */
function mxt_static_demo_site( $config ) {
	$full = __( 'chỉ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README).', 'mxt' );

	return array_merge(
		(array) $config,
		array(
			'strings'   => array(
				'note'    => __( '(Demo – bản xem này không gửi và không lưu dữ liệu.)', 'mxt' ),
				/* translators: %s: "chỉ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README)." */
				'search'  => sprintf( __( 'Bản xem tĩnh chưa có kết quả tìm chuyến: tìm chuyến, giữ chỗ và thanh toán %s', 'mxt' ), $full ),
				/* translators: %s: "chỉ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README)." */
				'booking' => sprintf( __( 'Đặt vé và thanh toán %s', 'mxt' ), $full ),
				/* translators: %s: "chỉ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README)." */
				'account' => sprintf( __( 'Tài khoản khách hàng %s', 'mxt' ), $full ),
				/* translators: %s: "chỉ chạy ở bản WordPress đầy đủ của Mây Xanh Travel (xem video demo trong README)." */
				'generic' => sprintf( __( 'Tính năng này %s', 'mxt' ), $full ),
				'close'   => __( 'Đóng thông báo', 'mxt' ),
			),
			'noticeTpl' => '<div class="mxt-alert mxt-alert-info">' . mxt_icon( 'info' ) . '<p>{{message}}</p></div>',
			// Form tìm chuyến: search-form.js kiểm rồi mở trang tĩnh /tim-chuyen/ (không POST, không lỗi); trang đó có sẵn
			// ghi chú "tìm chuyến, giữ chỗ và thanh toán chỉ hoạt động ở bản WordPress đầy đủ" (results-page.php).
			'allow'     => array( 'form[data-mxt-search]' ),
			'links'     => array(
				array(
					're'   => '^(https?://[^/]+)?/(hanh-khach|gio-hang|thanh-toan|xac-nhan)(/|$|\\?)',
					'kind' => 'booking',
				),
				array(
					're'   => '^(https?://[^/]+)?/tai-khoan(/|$|\\?)',
					'kind' => 'account',
				),
			),
		)
	);
}

if ( mxt_is_static_export() ) {
	// Trước sprite icon (ưu tiên 5): icon trong template dùng chung sprite đó.
	add_action( 'wp_footer', 'mxt_static_demo_print', 4 );
	add_filter( 'wpp_static_demo_site_config', 'mxt_static_demo_site' );
}
