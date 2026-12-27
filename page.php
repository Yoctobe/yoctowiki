<?php
/**
 * Page.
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
	<?php if ( ! is_front_page() ) : ?>
<header class="head"><h1><?php the_title(); ?></h1></header>
	<?php endif; ?>
<div class="entry"><?php echo $yw_content; // phpcs:ignore -- already filtered by the_content. ?></div>
</article>
	<?php
	if ( comments_open() || get_comments_number() ) {
		comments_template();
	}
	?>
</main>
	<?php
endwhile;
get_footer();
