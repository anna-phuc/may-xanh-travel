<?php
/**
 * Thông báo lỗi WooCommerce (bản sửa của template notices/error.php 8.6.0).
 *
 * Bản gốc đặt role="alert" lên chính <ul>, làm mất vai trò danh sách của <li> (axe `listitem` serious,
 * `aria-allowed-role`; QC r1 BUG-006). Ở đây role="alert" nằm trên khung <div class="woocommerce-error">, bên trong là
 * <ul> bình thường; class giữ nguyên để JS checkout của WooCommerce vẫn tìm/xoá được thông báo.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package Mxt_Child
 * @version 8.6.0
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $notices ) ) {
	return;
}
?>
<div class="woocommerce-error mxt-woo-error" role="alert">
	<ul>
		<?php foreach ( $notices as $mxt_notice ) : ?>
			<li<?php echo wc_get_notice_data_attr( $mxt_notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hàm của WooCommerce tự escape. ?>>
				<?php echo wc_kses_notice( $mxt_notice['notice'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_kses_notice() lọc HTML. ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
