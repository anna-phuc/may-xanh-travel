<?php
/**
 * Trang chủ: in nội dung trang "Trang chủ" (QC-BACKEND BE-MXT-02). Mọi section – hero (H1 + ảnh LCP + form tìm chuyến),
 * "Đường bay phổ biến", khuyến mãi, lý do, đánh giá, FAQ, dải bản tin – là khối nhóm "Mây Xanh" của plugin mxt-booking
 * (BE-MXT-08), sửa trực tiếp trong Trang → Trang chủ. Trang chưa có nội dung (cài mới, chưa chạy seed) → hero + tuyến.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main" class="mxt-main mxt-front" tabindex="-1">
	<?php
	$mxt_has_content = false;
	while ( have_posts() ) {
		the_post();
		if ( '' !== trim( (string) get_the_content() ) ) {
			$mxt_has_content = true;
			the_content();
		}
	}
	if ( ! $mxt_has_content && function_exists( 'mxt_block_front_fallback' ) ) {
		echo apply_filters( 'the_content', mxt_block_front_fallback() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nội dung block của plugin, bộ lọc lõi the_content.
	}
	?>
</div>
<?php
get_footer();
