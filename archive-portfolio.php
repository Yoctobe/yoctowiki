<?php
/**
 * Portfolio: selected work first, then every other project.
 */
defined( 'ABSPATH' ) || exit;
get_header();
$yw_top  = array();
$yw_rest = array();
while ( have_posts() ) {
	the_post();
	if ( get_post_meta( get_the_ID(), 'yw_pf_star', true ) ) {
		$yw_top[] = get_post();
	} else {
		$yw_rest[] = get_post();
	}
}
$yw_list = function ( $posts, $big ) {
	echo '<ul class="pf' . ( $big ? ' pf-top' : '' ) . '">';
	foreach ( $posts as $p ) {
		$GLOBALS['post'] = $p; // phpcs:ignore -- restored by wp_reset_postdata().
		setup_postdata( $p );
		yw_pf_card( $big );
	}
	echo '</ul>';
};
?>
<div class="hero hero-pf"><div>
<h1><?php echo esc_html( is_post_type_archive() ? yw_t( 'Portfolio' ) : single_term_title( '', false ) ); ?></h1>
<p><?php echo esc_html( yw_pf_intro() ); ?></p>
<?php yw_pf_filters(); ?>
</div></div>
<div class="shell wide">
<div class="mid">
<main class="main" id="content">
<?php
if ( $yw_top ) {
	echo '<h2>' . esc_html( yw_t( 'Selected work' ) ) . '</h2>';
	$yw_list( $yw_top, true );
}
if ( $yw_rest ) {
	if ( $yw_top ) {
		echo '<h2>' . esc_html( yw_t( 'More projects' ) ) . '</h2>';
	}
	$yw_list( $yw_rest, false );
}
if ( ! $yw_top && ! $yw_rest ) {
	echo '<p>' . esc_html( yw_t( 'Nothing found' ) ) . '.</p>';
}
wp_reset_postdata();
?>
</main>
<?php
get_footer();
