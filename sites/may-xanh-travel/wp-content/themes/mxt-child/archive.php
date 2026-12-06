<?php
/**
 * Lưu trữ (chuyên mục, thẻ, tác giả của Cẩm nang): tiêu đề + lưới thẻ bài như trang Cẩm nang.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();

$mxt_posts_page = (int) get_option( 'page_for_posts' );
$mxt_trail      = $mxt_posts_page ? array( array( get_the_title( $mxt_posts_page ), get_permalink( $mxt_posts_page ) ) ) : array();
$mxt_title      = wp_strip_all_tags( get_the_archive_title() );
?>
<div id="main" class="mxt-main" tabindex="-1">
	<div class="mxt-container">
		<?php echo mxt_child_crumbs( $mxt_trail, $mxt_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?>
		<header class="mxt-page-head">
			<h1><?php echo esc_html( $mxt_title ); ?></h1>
		</header>
		<section class="mxt-section mxt-section-tight">
			<?php if ( have_posts() ) : ?>
				<div class="mxt-post-grid">
					<?php
					while ( have_posts() ) {
						the_post();
						echo mxt_child_post_card( get_post(), 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
					}
					?>
				</div>
				<?php the_posts_pagination(); ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Chưa có bài viết nào.', 'mxt' ); ?></p>
			<?php endif; ?>
		</section>
	</div>
</div>
<?php
get_footer();
