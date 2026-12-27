<?php
/**
 * Single article.
 */
defined( 'ABSPATH' ) || exit;
get_header();
while ( have_posts() ) :
	the_post();
	// Rendered first so the layout knows whether there is a contents column.
	ob_start();
	the_content();
	wp_link_pages();
	$yw_content = ob_get_clean();
	$yw_nav     = yw_section_nav();
	?>
<div class="shell<?php echo esc_attr( yw_columns( $yw_nav ) ); ?>">
	<?php echo $yw_nav; // phpcs:ignore -- built and escaped in inc/nav.php. ?>
<div class="mid">
<main class="main" id="content">
<article <?php post_class(); ?>>
	<?php yw_breadcrumbs(); ?>
<header>
<h1><?php the_title(); ?></h1>
	<?php yw_byline(); ?>
	<?php if ( has_excerpt() ) : ?>
<p class="deck"><?php echo esc_html( get_the_excerpt() ); ?></p>
	<?php endif; ?>
<div class="tools">
<button type="button" data-copy="link" data-done="<?php echo esc_attr( yw_t( 'Copied' ) ); ?>"><?php yw_icon( 'link' ); ?><span><?php echo esc_html( yw_t( 'Copy link' ) ); ?></span></button>
<button type="button" data-copy="md" data-done="<?php echo esc_attr( yw_t( 'Copied' ) ); ?>"><?php yw_icon( 'copy' ); ?><span><?php echo esc_html( yw_t( 'Copy page as Markdown' ) ); ?></span></button>
</div>
</header>
<div class="entry" id="yw-entry">
	<?php yw_lead_media(); ?>
	<?php echo $yw_content; // phpcs:ignore -- already filtered by the_content. ?>
</div>
	<?php if ( has_category() ) : ?>
<div class="cats"><strong><?php echo esc_html( yw_fr_spaces( yw_t( 'Categories' ) . ( 0 === strpos( determine_locale(), 'fr' ) ? ' :' : ':' ) ) ); ?></strong> <?php echo get_the_category_list(); // phpcs:ignore ?>
		<?php the_tags( '<br><strong>' . esc_html( yw_fr_spaces( yw_t( 'Tags' ) . ( 0 === strpos( determine_locale(), 'fr' ) ? ' :' : ':' ) ) ) . '</strong> ', ', ', '' ); ?>
</div>
	<?php endif; ?>
</article>
	<?php
	yw_social( 'end', yw_t( 'Follow us' ) );
	yw_promo( 'end' );
	yw_widgets( 'yw-end' );
	?>
	<?php
	$yw_cats = wp_get_post_categories( get_the_ID() );
	if ( $yw_cats ) :
		$yw_rel = new WP_Query( array( 'category__in' => $yw_cats, 'post__not_in' => array( get_the_ID() ), 'posts_per_page' => 6, 'no_found_rows' => true, 'ignore_sticky_posts' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) );
		if ( $yw_rel->have_posts() ) :
			?>
<section class="related"><h2><?php echo esc_html( yw_t( 'Related articles' ) ); ?></h2><ul>
			<?php
			while ( $yw_rel->have_posts() ) :
				$yw_rel->the_post();
				?>
<li><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></li>
			<?php endwhile; ?>
</ul></section>
			<?php
		endif;
		wp_reset_postdata();
	endif;
	?>
<nav class="pager" aria-label="<?php echo esc_attr( yw_t( 'Previous' ) . ' / ' . yw_t( 'Next' ) ); ?>">
	<?php previous_post_link( '<div class="pv">%link</div>', '<span>' . esc_html( yw_t( 'Previous' ) ) . '</span>%title' ); ?>
	<?php next_post_link( '<div class="nx">%link</div>', '<span>' . esc_html( yw_t( 'Next' ) ) . '</span>%title' ); ?>
</nav>
	<?php
	if ( comments_open() || get_comments_number() ) {
		comments_template();
	}
	?>
</main>
	<?php
endwhile;
get_footer();
