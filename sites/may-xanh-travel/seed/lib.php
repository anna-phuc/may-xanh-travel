<?php
/**
 * Hàm dùng chung cho các bước seed (pages.php, content.php). Chạy qua `wp eval-file`.
 *
 * Nguyên tắc idempotent: tìm theo meta `mxt_seed_key` rồi theo slug; không xóa gì.
 * Đồng bộ nội dung có kiểm soát: lưu `_mxt_seed_src` (md5 nội dung nguồn trong repo) và `_mxt_seed_db` (md5 nội dung
 * đã ghi). Khi nguồn đổi, chỉ ghi đè nếu nội dung trong DB vẫn đúng như seed đã ghi lần trước (chưa ai sửa tay).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

if ( function_exists( 'mxt_seed_lib_loaded' ) ) {
	return;
}

/**
 * Đánh dấu đã nạp.
 *
 * @return bool
 */
function mxt_seed_lib_loaded() {
	return true;
}

// Nội dung seed là nội dung tin cậy trong repo (có block HTML, SVG icon) → không lọc kses khi chạy bằng WP-CLI.
kses_remove_filters();

/**
 * Tác giả hư cấu vai trò author (tạo nếu chưa có; mật khẩu ngẫu nhiên, không in ra). Cập nhật tiểu sử nếu lệch.
 *
 * @param string $login   Tên đăng nhập.
 * @param string $display Tên hiển thị.
 * @param string $bio     Tiểu sử (hộp tác giả).
 * @return int User id.
 */
function mxt_seed_user( $login, $display, $bio = '' ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		$id = (int) $user->ID;
	} else {
		$parts = explode( ' ', $display, 2 );
		$id    = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $login . '@example.com',
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $display,
				'first_name'   => $parts[0],
				'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
				'nickname'     => $display,
				'role'         => 'author',
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( 'Không tạo được tác giả ' . $login . ': ' . $id->get_error_message() );
		}
		WP_CLI::log( '• tác giả hư cấu ' . $login . ' (#' . $id . ') đã tạo' );
	}
	if ( '' !== $bio && get_user_meta( $id, 'description', true ) !== $bio ) {
		update_user_meta( $id, 'description', $bio );
	}
	return (int) $id;
}

/**
 * Tác giả mặc định của trang luồng đặt vé.
 *
 * @return int
 */
function mxt_seed_author() {
	return mxt_seed_user( 'quang.minh', 'Quang Minh', 'Phụ trách sản phẩm của Mây Xanh Travel, viết về mẹo săn vé và cách đọc giá vé cho đúng. Nhân vật hư cấu của trang web demo.' );
}

/**
 * Tìm bài/trang theo mxt_seed_key rồi theo slug.
 *
 * @param string $type Post type.
 * @param string $key  Khóa seed.
 * @param string $slug Slug.
 * @return int
 */
function mxt_seed_find( $type, $key, $slug ) {
	$found = get_posts(
		array(
			'post_type'      => $type,
			'post_status'    => 'any',
			'meta_key'       => 'mxt_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- seed chạy tay.
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- seed chạy tay.
			'fields'         => 'ids',
			'posts_per_page' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	if ( 'page' === $type ) {
		$page = get_page_by_path( $slug );
		return $page instanceof WP_Post ? (int) $page->ID : 0;
	}
	$posts = get_posts(
		array(
			'post_type'      => $type,
			'post_status'    => 'any',
			'name'           => $slug,
			'fields'         => 'ids',
			'posts_per_page' => 1,
		)
	);
	return $posts ? (int) $posts[0] : 0;
}

/**
 * Ghi lại dấu md5 nguồn/DB sau khi ghi nội dung.
 *
 * @param int    $id      Bài.
 * @param string $content Nội dung nguồn.
 * @return void
 */
function mxt_seed_mark( $id, $content ) {
	update_post_meta( $id, '_mxt_seed_src', md5( $content ) );
	update_post_meta( $id, '_mxt_seed_db', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
}

/**
 * Đồng bộ nội dung bài đã có với nguồn trong repo (không ghi đè nội dung đã sửa tay).
 *
 * @param int      $id      Bài.
 * @param string   $content Nội dung nguồn mới.
 * @param string[] $legacy  Nội dung seed cũ (bản trước khi có dấu md5) được phép thay.
 * @param bool     $adopt   Cho phép nhận trang nháp mặc định của WordPress (vd Chính sách bảo mật).
 * @return string same | updated | kept
 */
function mxt_seed_sync( $id, $content, array $legacy = array(), $adopt = false ) {
	$src     = md5( $content );
	$db      = md5( (string) get_post_field( 'post_content', $id, 'raw' ) );
	$prev_db = (string) get_post_meta( $id, '_mxt_seed_db', true );
	// Nguồn không đổi → bỏ qua; trừ khi nội dung DB do seed ghi lại khác nguồn (bản cũ chưa wp_slash làm mất dấu \).
	if ( get_post_meta( $id, '_mxt_seed_src', true ) === $src && ( $db === $src || '' === $prev_db || ! hash_equals( $prev_db, $db ) ) ) {
		return 'same';
	}
	if ( '' !== $prev_db ) {
		$ok = hash_equals( $prev_db, $db );
	} else {
		$ok = $db === $src || in_array( $db, array_map( 'md5', $legacy ), true ) || ( $adopt && 'publish' !== get_post_status( $id ) );
	}
	if ( ! $ok ) {
		WP_CLI::log( '  ↳ #' . $id . ' đã được sửa tay → giữ nguyên nội dung' );
		return 'kept';
	}
	if ( $db !== $src ) {
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => wp_slash( $content ), // Thuộc tính khối JSON có \u0026… – giữ nguyên dấu \.
			)
		);
		WP_CLI::log( '  ↳ #' . $id . ' cập nhật nội dung theo seed' );
	}
	mxt_seed_mark( $id, $content );
	return $db !== $src ? 'updated' : 'same';
}

/**
 * Tạo/đồng bộ trang.
 *
 * @param string $key     Khóa seed.
 * @param string $slug    Slug.
 * @param string $title   Tiêu đề.
 * @param string $content Nội dung.
 * @param int    $author  Tác giả.
 * @param array  $opts    app (bool, trang luồng đặt vé tự in H1), excerpt, legacy (string[]), adopt (bool),
 *                        sync (bool, false = trang đã có thì không đồng bộ nội dung ở bước này).
 * @return int Page id.
 */
function mxt_seed_page( $key, $slug, $title, $content, $author, array $opts = array() ) {
	$opts = array_merge(
		array(
			'app'     => true,
			'excerpt' => '',
			'legacy'  => array(),
			'adopt'   => false,
			'sync'    => true,
		),
		$opts
	);
	$id   = mxt_seed_find( 'page', $key, $slug );
	if ( ! $id ) {
		$id = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_name'      => $slug,
				'post_title'     => $title,
				'post_content'   => wp_slash( $content ),
				'post_excerpt'   => $opts['excerpt'],
				'post_author'    => $author,
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( 'Không tạo được trang ' . $slug . ': ' . $id->get_error_message() );
		}
		mxt_seed_mark( $id, $content );
		WP_CLI::log( '• trang /' . $slug . '/ (#' . $id . ') đã tạo' );
	} else {
		WP_CLI::log( '• trang /' . $slug . '/ (#' . $id . ') đã có' );
		if ( $opts['sync'] ) {
			mxt_seed_sync( $id, $content, $opts['legacy'], $opts['adopt'] );
		}
		$post   = get_post( $id );
		$update = array();
		if ( $opts['adopt'] && 'publish' !== $post->post_status ) {
			$update['post_status'] = 'publish';
			$update['post_title']  = $title;
			$update['post_name']   = $slug;
		}
		if ( (int) $post->post_author !== $author && user_can( (int) $post->post_author, 'manage_options' ) ) {
			$update['post_author'] = $author; // Trang công khai không để tài khoản quản trị đứng tên.
		}
		if ( '' !== $opts['excerpt'] && '' === $post->post_excerpt ) {
			$update['post_excerpt'] = $opts['excerpt'];
		}
		if ( 'closed' !== $post->comment_status ) {
			$update['comment_status'] = 'closed';
			$update['ping_status']    = 'closed';
		}
		if ( $update ) {
			$update['ID'] = $id;
			wp_update_post( $update );
			WP_CLI::log( '  ↳ #' . $id . ' cập nhật: ' . implode( ', ', array_keys( array_diff_key( $update, array( 'ID' => 1 ) ) ) ) );
		}
	}
	update_post_meta( $id, 'mxt_seed_key', $key );
	// Kadence (theme cha) + page.php của child: trang luồng đặt vé tự in H1 → ẩn tiêu đề; trang nội dung → hiện.
	$meta = array(
		'_kad_post_title'         => $opts['app'] ? 'hide' : 'default',
		'_kad_post_layout'        => 'fullwidth',
		'_kad_post_content_style' => 'unboxed',
		'_kad_post_feature'       => 'hide',
	);
	foreach ( $meta as $name => $value ) {
		if ( get_post_meta( $id, $name, true ) !== $value ) {
			update_post_meta( $id, $name, $value );
		}
	}
	return (int) $id;
}
