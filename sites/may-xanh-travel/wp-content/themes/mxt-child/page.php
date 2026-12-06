<?php
/**
 * Trang thường (T20).
 * - Trang luồng đặt vé / Woo (meta `_kad_post_title` = hide): shortcode tự in H1 và khung → chỉ in nội dung.
 * - Trang nội dung (Giới thiệu, Liên hệ, Khuyến mãi, Điều kiện vé, Chính sách): breadcrumb + H1 + `.mxt-prose`
 *   (hoặc khung rộng nếu trang có class `mxt-wide` trong nội dung).
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main" class="mxt-main" tabindex="-1">
	<?php
	while ( have_posts() ) {
		the_post();
		if ( 'hide' === get_post_meta( get_the_ID(), '_kad_post_title', true ) ) {
			echo '<div class="mxt-app-page">';
			the_content();
			echo '</div>';
			continue;
		}
		$mxt_lead = has_excerpt() ? get_the_excerpt() : '';
		// BE-MXT-04: mã số liệu ([mxt_hold]…) trong đoạn tóm tắt → giá trị ở Mây Xanh → Cài đặt website.
		$mxt_lead = function_exists( 'mxt_seo_expand_rules' ) ? mxt_seo_expand_rules( $mxt_lead ) : $mxt_lead;
		?>
		<article <?php post_class( 'mxt-page' ); ?>>
			<div class="mxt-container">
				<?php echo mxt_child_crumbs( array(), get_the_title() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*. ?>
				<header class="mxt-page-head">
					<h1><?php the_title(); ?></h1>
					<?php if ( '' !== $mxt_lead ) : ?>
						<p><?php echo esc_html( $mxt_lead ); ?></p>
					<?php endif; ?>
				</header>
				<div class="mxt-page-body">
					<?php the_content(); ?>
				</div>
			</div>
		</article>
		<?php
		if ( mxt_child_has_newsletter() ) {
			get_template_part( 'template-parts/newsletter' );
		}
	}
	?>
</div>
<?php
get_footer();
