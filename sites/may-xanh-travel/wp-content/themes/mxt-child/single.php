<?php
/**
 * Bài Cẩm nang (guide-post.html): breadcrumb, chuyên mục, H1, tác giả hư cấu + ngày + thời gian đọc, ảnh đại diện,
 * nội dung `.mxt-prose`, thẻ tag, hộp tác giả, bài liên quan. Không bình luận.
 *
 * @package Mxt_Child
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="main" class="mxt-main" tabindex="-1">
	<div class="mxt-container">
		<?php
		while ( have_posts() ) {
			the_post();
			$mxt_post       = get_post();
			$mxt_posts_page = (int) get_option( 'page_for_posts' );
			$mxt_trail      = $mxt_posts_page ? array( array( get_the_title( $mxt_posts_page ), get_permalink( $mxt_posts_page ) ) ) : array();
			$mxt_label      = mxt_child_post_label( $mxt_post->ID );
			$mxt_author     = get_the_author_meta( 'display_name', (int) $mxt_post->post_author );
			$mxt_bio        = get_the_author_meta( 'description', (int) $mxt_post->post_author );
			echo mxt_child_crumbs( $mxt_trail, '' !== $mxt_label ? $mxt_label : get_the_title() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
			?>
			<article <?php post_class( 'mxt-article' ); ?>>
				<header class="mxt-prose mxt-article-head">
					<?php if ( '' !== $mxt_label ) : ?>
						<span class="mxt-eyebrow-sm"><?php echo esc_html( $mxt_label ); ?></span>
					<?php endif; ?>
					<h1><?php the_title(); ?></h1>
					<div class="mxt-post-meta">
						<span class="mxt-avatar" aria-hidden="true"><?php echo esc_html( mb_substr( (string) $mxt_author, 0, 1 ) ); ?></span>
						<span>
						<?php
						/* translators: %s: tên tác giả. */
						echo wp_kses( sprintf( __( 'Bởi %s', 'mxt' ), '<strong>' . esc_html( $mxt_author ) . '</strong>' ), array( 'strong' => array() ) );
						?>
						</span>
						<span><time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'd/m/Y' ) ); ?></time></span>
						<span><?php echo mxt_child_icon( 'clock', 'mxt-ic-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
						<?php
						/* translators: %d: số phút. */
						echo esc_html( sprintf( __( '%d phút đọc', 'mxt' ), mxt_child_reading_minutes( $mxt_post ) ) );
						?>
						</span>
					</div>
				</header>
				<?php if ( has_post_thumbnail() ) : ?>
					<figure class="mxt-post-hero">
						<?php
						the_post_thumbnail(
							'mxt-hero',
							array(
								'loading'       => false,
								'fetchpriority' => 'high',
								'decoding'      => 'async',
								'sizes'         => '(min-width: 1100px) 1040px, 100vw',
							)
						);
						?>
					</figure>
				<?php endif; ?>
				<div class="mxt-prose mxt-article-body">
					<?php the_content(); ?>
					<?php
					$mxt_tags = get_the_tags();
					if ( $mxt_tags ) :
						?>
						<ul class="mxt-tags" aria-label="<?php esc_attr_e( 'Thẻ', 'mxt' ); ?>">
							<?php foreach ( $mxt_tags as $mxt_tag ) : ?>
								<li><a href="<?php echo esc_url( get_tag_link( $mxt_tag ) ); ?>">#<?php echo esc_html( $mxt_tag->name ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<div class="mxt-author-box">
						<span class="mxt-avatar" aria-hidden="true"><?php echo esc_html( mb_substr( (string) $mxt_author, 0, 1 ) ); ?></span>
						<div>
							<strong><?php echo esc_html( $mxt_author ); ?></strong>
							<?php if ( '' !== $mxt_bio ) : ?>
								<p><?php echo esc_html( $mxt_bio ); ?></p>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</article>
			<?php
			$mxt_related = get_posts(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'posts_per_page'      => 3,
					'post__not_in'        => array( $mxt_post->ID ),
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
				)
			);
			if ( $mxt_related ) :
				?>
				<section class="mxt-section mxt-related" aria-labelledby="mxt-rel-h">
					<div class="mxt-section-head"><h2 id="mxt-rel-h"><?php esc_html_e( 'Bài liên quan', 'mxt' ); ?></h2></div>
					<div class="mxt-grid-3">
						<?php
						foreach ( $mxt_related as $mxt_rel ) {
							echo mxt_child_post_card( $mxt_rel, 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dựng bằng esc_*.
						}
						?>
					</div>
				</section>
				<?php
			endif;
		}
		?>
	</div>
</div>
<?php
get_footer();
