<?php
/**
 * One project.
 */
defined( 'ABSPATH' ) || exit;
get_header();
while ( have_posts() ) :
	the_post();
	ob_start();
	the_content();
	$yw_content = ob_get_clean();
	?>
<div class="shell wide">
<div class="mid">
<main class="main" id="content">
<article <?php post_class( 'pj' ); ?>>
	<?php yw_breadcrumbs(); ?>
<header class="pj-h">
<h1><?php echo esc_html( yw_pf_name() ); ?></h1>
<p class="deck"><?php echo esc_html( has_excerpt() ? get_the_excerpt() : ( yw_pf( 'name' ) ? get_the_title() : '' ) ); ?></p>
</header>
<div class="pj-g">
<div class="entry" id="yw-entry">
	<?php yw_lead_media(); ?>
	<?php echo $yw_content; // phpcs:ignore -- already filtered by the_content. ?>
</div>
	<?php yw_pf_facts(); ?>
</div>
</article>
	<?php
	$yw_ids  = wp_list_pluck( yw_pf_platforms(), 'term_id' );
	$yw_more = new WP_Query( array( 'post_type' => 'portfolio', 'post__not_in' => array( get_the_ID() ), 'posts_per_page' => 3, 'no_found_rows' => true, 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ), 'tax_query' => $yw_ids ? array( array( 'taxonomy' => 'portfolio_category', 'terms' => $yw_ids ) ) : array() ) ); // phpcs:ignore -- three rows, indexed.
	if ( $yw_more->have_posts() ) :
		?>
<section class="pj-m"><h2><?php echo esc_html( yw_t( 'More projects' ) ); ?></h2>
<ul class="pf">
		<?php
		while ( $yw_more->have_posts() ) {
			$yw_more->the_post();
			yw_pf_card();
		}
		wp_reset_postdata();
		?>
</ul></section>
	<?php endif; ?>
</main>
	<?php
endwhile;
get_footer();
