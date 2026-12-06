<?php
/**
 * Trang 404 riêng (T20): thông báo tiếng Việt, nút "Về trang chủ", form tìm chuyến thu gọn, 3 đường bay gợi ý.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main" class="mxt-main" tabindex="-1">
	<div class="mxt-container">
		<div class="mxt-e404">
			<div class="mxt-e404-num" aria-hidden="true">404</div>
			<h1><?php esc_html_e( 'Không tìm thấy trang này', 'mxt' ); ?></h1>
			<p><?php esc_html_e( 'Đường dẫn có thể đã đổi hoặc gõ nhầm. Hãy tìm chuyến bay ngay bên dưới hoặc quay về trang chủ.', 'mxt' ); ?></p>
			<a class="mxt-btn-t mxt-btn-t-outline" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Về trang chủ', 'mxt' ); ?></a>
		</div>
		<div class="mxt-e404-form">
			<?php echo do_shortcode( '[mxt_search_form compact="1"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode của plugin tự escape. ?>
		</div>
		<section class="mxt-section mxt-e404-sg" aria-labelledby="mxt-sg-h">
			<h2 id="mxt-sg-h"><?php esc_html_e( 'Gợi ý cho bạn', 'mxt' ); ?></h2>
			<?php echo do_shortcode( '[mxt_popular_routes routes="HAN-DAD,SGN-DLI,HAN-VCA"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode của plugin tự escape. ?>
		</section>
	</div>
</div>
<?php
get_footer();
