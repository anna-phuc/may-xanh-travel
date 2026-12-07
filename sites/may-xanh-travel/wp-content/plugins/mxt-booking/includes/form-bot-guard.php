<?php
/**
 * Lớp chống bot cho form liên hệ, bản tin, hành khách và tra cứu (audit chống bot 2026-12-07, BOT-01…06), theo bản
 * tham chiếu đã đạt QC của An Khang Dental (akd-core/includes/forms.php):
 *
 * - Chặn im lặng: yêu cầu trông như bot (điền honeypot, thiếu hẳn ô token thời gian, token giả, gửi chưa tới 3 giây
 *   sau khi tải trang, tên có link, nội dung quá nhiều link hoặc ký tự lạ) nhận đúng câu trả lời của lần gửi thật
 *   (`mxt_status=sent`, không có số tham chiếu). Không lưu, không gửi email gì. Form hành khách không thể giả "đã giữ
 *   chỗ" (bước sau cần đặt chỗ thật) nên trả câu chung "phiên đã hết hạn" – xem mxt_core_handle_passengers().
 * - Kiểm header: email có ký tự xuống dòng (CR/LF thật hoặc `%0D`/`%0A`), hoặc bị sanitize_email() làm đổi, và tên có
 *   ký tự xuống dòng → lỗi cạnh trường như nhập sai bình thường; không bao giờ "làm sạch rồi nhận".
 * - Nhật ký chặn: option `mxt_form_blocked` (không autoload, mới nhất trước, tối đa MXT_BLOCK_LOG_SIZE dòng). Mỗi dòng
 *   chỉ có thời gian, form và lý do – không IP, không băm IP, không gì khách đã nhập. Xem ở Liên hệ → Lượt gửi bị chặn
 *   (chỉ `manage_options`).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/** Số dòng tối đa giữ trong nhật ký chặn. */
const MXT_BLOCK_LOG_SIZE = 100;

/**
 * Một trường POST đúng như được gửi (bỏ slash, tối đa 20.000 byte), CHỈ để kiểm bot: tìm xuống dòng, link, ký tự lạ
 * trước khi hàm sanitize xóa mất. Không bao giờ lưu, in ra hay gửi email.
 *
 * @param array  $source Mảng input ($_POST).
 * @param string $key    Tên trường.
 * @return string Rỗng nếu thiếu hoặc không phải chuỗi.
 */
function mxt_input_raw( array $source, $key ) {
	if ( ! isset( $source[ $key ] ) || ! is_string( $source[ $key ] ) ) {
		return '';
	}
	return substr( wp_unslash( $source[ $key ] ), 0, 20000 );
}

/**
 * Lý do chặn và nhãn hiển thị trong trang quản trị.
 *
 * @return array<string, string>
 */
function mxt_form_block_reasons() {
	return array(
		'honeypot'      => __( 'Điền ô ẩn (honeypot)', 'mxt' ),
		'stamp-missing' => __( 'Yêu cầu thiếu hẳn ô token thời gian', 'mxt' ),
		'stamp'         => __( 'Token thời gian giả hoặc sai định dạng', 'mxt' ),
		'too-fast'      => __( 'Gửi quá nhanh sau khi tải trang', 'mxt' ),
		'links'         => __( 'Quá nhiều link, hoặc tên có link', 'mxt' ),
		'characters'    => __( 'Ký tự lạ (điều khiển, vô hình, chữ chồng dấu…)', 'mxt' ),
		'header'        => __( 'Tên hoặc email có ký tự xuống dòng (hiện: lỗi cạnh trường)', 'mxt' ),
		'nonce'         => __( 'Mã bảo mật sai (hiện: phiên đã hết hạn)', 'mxt' ),
		'expired'       => __( 'Token thời gian quá 2 giờ (hiện: phiên đã hết hạn)', 'mxt' ),
		'rate'          => __( 'Gửi quá nhiều lần từ một kết nối (hiện: thử lại sau)', 'mxt' ),
	);
}

/**
 * Ghi một dòng vào nhật ký chặn (chỉ thời gian, form, lý do; giới hạn số dòng; không autoload).
 *
 * @param string $form   Tên form (contact|newsletter|pax|lookup).
 * @param string $reason Khóa trong mxt_form_block_reasons().
 * @return void
 */
function mxt_form_log_block( $form, $reason ) {
	$log = get_option( 'mxt_form_blocked', array() );
	$log = is_array( $log ) ? $log : array();

	array_unshift(
		$log,
		array(
			'time'   => time(),
			'form'   => sanitize_key( $form ),
			'reason' => sanitize_key( $reason ),
		)
	);
	update_option( 'mxt_form_blocked', array_slice( $log, 0, MXT_BLOCK_LOG_SIZE ), false );

	/**
	 * Chạy sau khi một lượt gửi form bị chặn (để site tự theo dõi nếu cần).
	 *
	 * @param string $form   Tên form.
	 * @param string $reason Lý do.
	 */
	do_action( 'mxt_form_blocked', $form, $reason );
}

/**
 * Chặn im lặng form liên hệ / bản tin: ghi nhật ký rồi trả lời như gửi thành công (không số tham chiếu).
 *
 * @param string $form   Tên form.
 * @param string $reason Lý do.
 * @return void
 */
function mxt_form_block( $form, $reason ) {
	mxt_form_log_block( $form, $reason );
	mxt_form_redirect( $form, 'sent' );
}

/**
 * Số link trong một đoạn văn: URL http(s)/ftp, địa chỉ "www.", link HTML và link BBCode.
 *
 * @param string $text Văn bản thô.
 * @return int
 */
function mxt_count_links( $text ) {
	$count = preg_match_all( '~(?:\b(?:https?|ftp)://|\bwww\.[a-z0-9-]|<a[\s>]|\[url\b|\[link\b)~i', (string) $text );
	return false === $count ? 0 : (int) $count;
}

/**
 * Văn bản có ký tự người thật không gõ vào form đặt vé: UTF-8 hỏng, ký tự điều khiển (trừ xuống dòng và tab), vùng
 * dùng riêng (private use), chồng từ 4 dấu kết hợp trở lên ("Zalgo"), từ 3 ký tự định dạng vô hình trở lên (khoảng
 * trắng độ rộng 0, BOM, dấu hướng chữ… – 1–2 ký tự có thể lẫn vào khi dán nên vẫn cho qua; dấu gạch nối mềm và ký tự
 * nối emoji không tính), hoặc – với từ 20 ký tự nhìn thấy trở lên – dưới 20 % là chữ cái. Chữ có dấu tiếng Việt, chữ
 * không phải Latin và emoji đều bình thường.
 *
 * @param string $text Văn bản thô.
 * @return bool
 */
function mxt_has_odd_characters( $text ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return false;
	}
	if ( '' === wp_check_invalid_utf8( $text ) ) {
		return true;
	}
	if ( preg_match( '/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]|\p{Co}|\p{Mn}{4,}/u', $text ) ) {
		return true;
	}
	$invisible = preg_match_all( '/[^\P{Cf}\x{00AD}\x{200D}]/u', $text );
	if ( false !== $invisible && $invisible >= 3 ) {
		return true;
	}

	$visible = preg_replace( '/\s+/u', '', $text );
	$total   = is_string( $visible ) ? mb_strlen( $visible ) : 0;
	if ( $total >= 20 ) {
		$letters = preg_match_all( '/\p{L}/u', $visible );
		if ( false !== $letters && $letters / $total < 0.2 ) {
			return true;
		}
	}

	return false;
}

/**
 * Lý do chặn theo nội dung ('' nếu ổn):
 * - ô một dòng (tên) có bất kỳ link nào;
 * - ô văn bản tự do có quá 2 link (người thật vẫn dán 1–2 link) – không được có link nào khi gửi không có token
 *   thời gian (tắt JavaScript), vì bẫy thời gian không chạy được cho lượt đó;
 * - ký tự lạ (mxt_has_odd_characters()) trong bất kỳ ô nào ở trên.
 *
 * @param array    $source $_POST.
 * @param string[] $lines  Ô một dòng.
 * @param string[] $texts  Ô văn bản tự do.
 * @param bool     $no_js  Lượt gửi không có token thời gian.
 * @return string '' | 'links' | 'characters'.
 */
function mxt_form_content_issue( array $source, array $lines, array $texts = array(), $no_js = false ) {
	$max_links = $no_js ? 0 : max( 0, (int) apply_filters( 'mxt_form_max_links', 2 ) );

	foreach ( $lines as $key ) {
		$raw = mxt_input_raw( $source, $key );
		if ( mxt_count_links( $raw ) > 0 ) {
			return 'links';
		}
		if ( mxt_has_odd_characters( $raw ) ) {
			return 'characters';
		}
	}
	foreach ( $texts as $key ) {
		$raw = mxt_input_raw( $source, $key );
		if ( mxt_count_links( $raw ) > $max_links ) {
			return 'links';
		}
		if ( mxt_has_odd_characters( $raw ) ) {
			return 'characters';
		}
	}
	return '';
}

/**
 * Kiểm nội dung form liên hệ / bản tin (sau mxt_form_guard(), trước validate): có vấn đề thì chặn im lặng.
 *
 * @param string   $form  Tên form.
 * @param string[] $lines Ô một dòng.
 * @param string[] $texts Ô văn bản tự do.
 * @param bool     $no_js Lượt gửi không có token thời gian.
 * @return void
 */
function mxt_form_check_content( $form, array $lines, array $texts = array(), $no_js = false ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce đã kiểm trong mxt_form_guard(); chỉ đọc để kiểm mẫu.
	$issue = mxt_form_content_issue( $_POST, $lines, $texts, $no_js );
	if ( '' !== $issue ) {
		mxt_form_block( $form, $issue );
	}
}

/**
 * Giá trị thô có ký tự xuống dòng – thật (CR, LF) hoặc mã hóa URL (%0D, %0A).
 *
 * @param string $raw Giá trị thô.
 * @return bool
 */
function mxt_has_line_break( $raw ) {
	return 1 === preg_match( '/[\r\n]|%0[ad]/i', (string) $raw );
}

/**
 * Các ô một dòng đi vào header email (tên → tiêu đề, email → Reply-To) có ký tự xuống dòng trong yêu cầu thô. Trình
 * duyệt không gửi xuống dòng từ ô một dòng nên đây là yêu cầu tự dựng; handler báo lỗi cạnh trường (không lưu gì).
 * Ghi nhật ký một lần với lý do "header".
 *
 * @param string   $form   Tên form.
 * @param array    $source $_POST.
 * @param string[] $fields Tên ô.
 * @return string[] Các ô có ký tự xuống dòng.
 */
function mxt_form_header_fields( $form, array $source, array $fields ) {
	$hit = array();
	foreach ( $fields as $key ) {
		if ( mxt_has_line_break( mxt_input_raw( $source, $key ) ) ) {
			$hit[] = $key;
		}
	}
	if ( $hit ) {
		mxt_form_log_block( $form, 'header' );
	}
	return $hit;
}

/**
 * Email thô có dùng được đúng như đã gõ không: không ký tự điều khiển / xuống dòng mã hóa, và sanitize_email() không
 * làm đổi sau khi bỏ khoảng trắng hai đầu. Giá trị bị sanitize làm đổi thì từ chối, không làm sạch rồi nhận (BOT-03).
 *
 * @param string $raw Giá trị thô từ yêu cầu.
 * @return bool
 */
function mxt_form_email_ok( $raw ) {
	$raw = (string) $raw;
	if ( preg_match( '/[\x00-\x1F\x7F]|%0[ad]/i', $raw ) ) {
		return false;
	}
	$raw   = trim( $raw );
	$clean = sanitize_email( $raw );

	return '' !== $clean && $clean === $raw && false !== is_email( $clean );
}

/*
 * Liên hệ → Lượt gửi bị chặn (chỉ đọc).
 */

/**
 * Trang quản trị dưới menu "Liên hệ" (CPT mxt_inquiry).
 *
 * @return void
 */
function mxt_blocked_log_menu() {
	add_submenu_page(
		'edit.php?post_type=mxt_inquiry',
		__( 'Lượt gửi bị chặn', 'mxt' ),
		__( 'Lượt gửi bị chặn', 'mxt' ),
		'manage_options',
		'mxt-blocked-submissions',
		'mxt_blocked_log_render'
	);
}
add_action( 'admin_menu', 'mxt_blocked_log_menu' );

/**
 * In nhật ký chặn: mới nhất trước, mọi giá trị đều escape.
 *
 * @return void
 */
function mxt_blocked_log_render() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Bạn không có quyền xem trang này.', 'mxt' ) );
	}

	$log     = get_option( 'mxt_form_blocked', array() );
	$log     = is_array( $log ) ? $log : array();
	$reasons = mxt_form_block_reasons();
	$forms   = array(
		'contact'    => __( 'Liên hệ', 'mxt' ),
		'newsletter' => __( 'Bản tin', 'mxt' ),
		'pax'        => __( 'Thông tin hành khách', 'mxt' ),
		'lookup'     => __( 'Tra cứu đặt chỗ', 'mxt' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Lượt gửi bị chặn', 'mxt' ); ?></h1>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: số dòng được giữ. */
					__( 'Các lượt gửi form trông như tự động hoặc vượt giới hạn. Khách thấy câu trả lời bình thường (hoặc câu nêu trong cột lý do); không có gì được lưu thành bản ghi hay gửi email. Chỉ giữ %d dòng mới nhất; không lưu địa chỉ IP hay bất cứ gì khách đã nhập.', 'mxt' ),
					MXT_BLOCK_LOG_SIZE
				)
			);
			?>
		</p>
		<?php if ( ! $log ) : ?>
			<p><em><?php esc_html_e( 'Chưa có lượt nào bị chặn.', 'mxt' ); ?></em></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Thời gian', 'mxt' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Form', 'mxt' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Lý do', 'mxt' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $log as $entry ) :
						if ( ! is_array( $entry ) ) {
							continue;
						}
						$time   = isset( $entry['time'] ) ? (int) $entry['time'] : 0;
						$form   = isset( $entry['form'] ) && is_string( $entry['form'] ) ? $entry['form'] : '';
						$reason = isset( $entry['reason'] ) && is_string( $entry['reason'] ) ? $entry['reason'] : '';
						?>
						<tr>
							<td><?php echo esc_html( $time ? wp_date( 'd/m/Y H:i:s', $time ) : '' ); ?></td>
							<td><?php echo esc_html( isset( $forms[ $form ] ) ? $forms[ $form ] : $form ); ?></td>
							<td><?php echo esc_html( isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : $reason ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}
