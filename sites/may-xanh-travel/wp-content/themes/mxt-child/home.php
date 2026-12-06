<?php
/**
 * Cẩm nang bay (trang bài viết – `page_for_posts`): hero nền ảnh + lưới thẻ bài (guide-index.html).
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();

$mxt_posts_page = (int) get_option( 'page_for_posts' );
$mxt_title      = $mxt_posts_page ? get_the_title( $mxt_posts_page ) : __( 'Cẩm nang bay', 'mxt' );
$mxt_intro      = $mxt_posts_page && has_excerpt( $mxt_posts_page ) ? get_the_excerpt( $mxt_posts_page ) : __( 'Kinh nghiệm thực tế về hành lý, giấy tờ, check-in và săn vé rẻ cho chuyến bay nội địa.', 'mxt' );
?>
<div id="main" class="mxt-main" tabindex="-1">
	<section class="mxt-gh">
		<div class="mxt-gh-bg" data-parallax aria-hidden="true">
			<img src="<?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-1400.jpg' ); ?>" srcset="<?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-800.jpg' ); ?> 800w, <?php echo esc_url( MXT_CHILD_URI . '/assets/img/hero-1400.jpg' ); ?> 1400w" sizes="100vw" width="1400" height="787" alt="" decoding="async">
		</div>
		<div class="mxt-container">
			<?php echo mxt_child_crumbs( array(), $mxt_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?>
			<h1><?php echo esc_html( $mxt_title ); ?></h1>
			<p><?php echo esc_html( $mxt_intro ); ?></p>
		</div>
	</section>
	<section class="mxt-section">
		<div class="mxt-container">
			<?php if ( have_posts() ) : ?>
				<div class="mxt-post-grid">
					<?php
					while ( have_posts() ) {
						the_post();
						echo mxt_child_post_card( get_post(), 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
					}
					?>
				</div>
				<?php
				the_posts_pagination(
					array(
						'prev_text' => __( 'Trang trước', 'mxt' ),
						'next_text' => __( 'Trang sau', 'mxt' ),
					)
				);
				?>
			<?php else : ?>
				<p><?php esc_html_e( 'Chưa có bài viết nào.', 'mxt' ); ?></p>
			<?php endif; ?>
		</div>
	</section>
</div>
<?php
get_footer();
