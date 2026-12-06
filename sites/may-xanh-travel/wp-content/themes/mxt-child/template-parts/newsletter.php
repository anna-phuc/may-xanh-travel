<?php
/**
 * Band "Đăng ký nhận tin" (T23/T24): nền ảnh parallax + lớp phủ navy, form MỘT HÀNG `[mxt_newsletter_form]` của
 * plugin mxt-booking (lưu bản ghi riêng tư, báo quản trị). page.php gọi ở trang Khuyến mãi; trang chủ đặt khối
 * mxt/newsletter ngay trong nội dung.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

if ( ! shortcode_exists( 'mxt_newsletter_form' ) ) {
	return;
}
// QC-BACKEND BE-MXT-08 (A5): dải bản tin là khối "Dải đăng ký nhận tin" (mxt/newsletter) của plugin – tiêu đề, mô tả,
// ảnh đọc từ Mây Xanh → Cài đặt website (một nguồn cho trang chủ và trang Khuyến mãi). Không có plugin → markup bên dưới.
if ( function_exists( 'mxt_block_newsletter_markup' ) ) {
	echo apply_filters( 'the_content', '<!-- wp:mxt/newsletter /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nội dung block, bộ lọc lõi the_content.
	return;
}
?>
<section class="mxt-nl" id="mxt-newsletter" aria-labelledby="mxt-nl-h">
	<div class="mxt-nl-bg" data-parallax aria-hidden="true">
		<picture><source type="image/webp" srcset="<?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-800.webp' ); ?> 800w, <?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-1400.webp' ); ?> 1400w" sizes="100vw"><img src="<?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-800.jpg' ); ?>" srcset="<?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-800.jpg' ); ?> 800w, <?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-1400.jpg' ); ?> 1400w" sizes="100vw" width="1400" height="787" alt="" loading="lazy" decoding="async"></picture>
	</div>
	<div class="mxt-container">
		<div class="mxt-nl-in mxt-reveal">
			<h2 id="mxt-nl-h"><?php esc_html_e( 'Nhận ưu đãi vé rẻ mỗi tuần', 'mxt' ); ?></h2>
			<p><?php esc_html_e( 'Mỗi thứ Năm một email ngắn: đường bay đang giảm giá và mã khuyến mãi mới. Huỷ đăng ký bất cứ lúc nào.', 'mxt' ); ?></p>
			<?php echo do_shortcode( '[mxt_newsletter_form]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode của plugin tự escape. ?>
		</div>
	</div>
</section>
