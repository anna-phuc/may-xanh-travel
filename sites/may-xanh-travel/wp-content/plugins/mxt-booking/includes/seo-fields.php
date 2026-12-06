<?php
/**
 * Ô SEO cho từng trang/bài (QC-BACKEND BE-MXT-09): `mxt_seo_title` (≤ 70 ký tự) và `mxt_meta_description` (≤ 160 ký tự).
 *
 * - register_post_meta cho `page` và `post` (show_in_rest, single, sanitize_callback, auth_callback = edit_post).
 * - Hộp "SEO" ở màn sửa (hiện cả trong trình soạn thảo khối): nonce + current_user_can, bộ đếm ký tự nhỏ.
 * - includes/seo.php: ô có giá trị thì dùng ô; trống thì giữ logic tự sinh (excerpt → nội dung → tagline).
 * - Gõ được [mxt_hold], [mxt_tax]… trong ô (thay bằng giá trị ở Cài đặt website khi in).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loại bài có ô SEO (loại công khai đang in meta description).
 *
 * @return string[]
 */
function mxt_seo_post_types() {
	return array( 'page', 'post' );
}

/**
 * Giới hạn độ dài: khóa meta => số ký tự.
 *
 * @return array<string, int>
 */
function mxt_seo_field_limits() {
	return array(
		'mxt_seo_title'        => 70,
		'mxt_meta_description' => 160,
	);
}

/**
 * Làm sạch ô SEO: chữ thuần một dòng, cắt theo giới hạn.
 *
 * @param mixed  $value    Giá trị.
 * @param string $meta_key Khóa meta.
 * @return string
 */
function mxt_seo_sanitize_field( $value, $meta_key = '' ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$limits = mxt_seo_field_limits();
	$max    = isset( $limits[ $meta_key ] ) ? $limits[ $meta_key ] : 160;
	return mb_substr( trim( sanitize_text_field( $value ) ), 0, $max );
}

/**
 * Quyền sửa ô SEO = quyền sửa bài.
 *
 * @param bool   $allowed  Mặc định.
 * @param string $meta_key Khóa.
 * @param int    $post_id  Bài.
 * @return bool
 */
function mxt_seo_meta_auth( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Đăng ký meta.
 *
 * @return void
 */
function mxt_seo_register_meta() {
	foreach ( mxt_seo_post_types() as $type ) {
		foreach ( array_keys( mxt_seo_field_limits() ) as $key ) {
			register_post_meta(
				$type,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'mxt_seo_sanitize_field',
					'auth_callback'     => 'mxt_seo_meta_auth',
				)
			);
		}
	}
}
add_action( 'init', 'mxt_seo_register_meta' );

/**
 * Hộp "SEO" ở màn sửa trang/bài.
 *
 * @return void
 */
function mxt_seo_add_meta_box() {
	add_meta_box( 'mxt-seo', __( 'SEO', 'mxt' ), 'mxt_seo_meta_box', mxt_seo_post_types(), 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'mxt_seo_add_meta_box' );

/**
 * Nội dung hộp SEO.
 *
 * @param WP_Post $post Bài.
 * @return void
 */
function mxt_seo_meta_box( $post ) {
	wp_nonce_field( 'mxt_seo_save_' . $post->ID, 'mxt_seo_nonce' );
	$fields = array(
		'mxt_seo_title'        => array( __( 'Tiêu đề SEO', 'mxt' ), __( 'Hiện trên tab trình duyệt và kết quả tìm kiếm. Trống = tiêu đề trang + tên website.', 'mxt' ) ),
		'mxt_meta_description' => array( __( 'Mô tả SEO (meta description)', 'mxt' ), __( 'Trống = đoạn tóm tắt (excerpt) hoặc đầu nội dung. Gõ được [mxt_hold], [mxt_tax].', 'mxt' ) ),
	);
	echo '<div class="mxt-seo-box">';
	foreach ( mxt_seo_field_limits() as $key => $max ) {
		$value = (string) get_post_meta( $post->ID, $key, true );
		$id    = 'mxt-seo-' . $key;
		echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $fields[ $key ][0] ) . '</strong></label><br>';
		if ( 'mxt_meta_description' === $key ) {
			echo '<textarea class="widefat" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" maxlength="' . (int) $max . '" data-mxt-count="' . esc_attr( $id ) . '-n">' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input type="text" class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) $max . '" data-mxt-count="' . esc_attr( $id ) . '-n">';
		}
		/* translators: 1: số ký tự đã gõ, 2: số ký tự tối đa. */
		echo '<span class="description"><span id="' . esc_attr( $id ) . '-n">' . esc_html( (string) mb_strlen( $value ) ) . '</span>/' . (int) $max . ' · ' . esc_html( $fields[ $key ][1] ) . '</span></p>';
	}
	echo '</div>';
	// Bộ đếm ký tự (nhỏ, chỉ trong hộp này).
	wp_print_inline_script_tag( "document.querySelectorAll('[data-mxt-count]').forEach(function(f){var n=document.getElementById(f.getAttribute('data-mxt-count'));f.addEventListener('input',function(){if(n){n.textContent=f.value.length;}});});" );
}

/**
 * Lưu hộp SEO (nonce + quyền + kiểu dữ liệu).
 *
 * @param int $post_id Bài.
 * @return void
 */
function mxt_seo_save_meta_box( $post_id ) {
	if ( ! isset( $_POST['mxt_seo_nonce'] ) || ! is_string( $_POST['mxt_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mxt_seo_nonce'] ) ), 'mxt_seo_save_' . $post_id ) ) {
		return;
	}
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	foreach ( array_keys( mxt_seo_field_limits() ) as $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			continue;
		}
		$value = mxt_seo_sanitize_field( wp_unslash( $_POST[ $key ] ), $key ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- làm sạch trong mxt_seo_sanitize_field().
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
add_action( 'save_post', 'mxt_seo_save_meta_box' );
