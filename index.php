<?php
/**
 * Home, archives and search results.
 */
defined( 'ABSPATH' ) || exit;
get_header();
$yw_home = is_home() && ! is_paged();
$yw_nav  = is_category() ? yw_section_nav() : '';
if ( $yw_home ) :
	?>
<div class="hero"><div>
<h1><?php bloginfo( 'name' ); ?></h1>
<p><?php bloginfo( 'description' ); ?></p>
</div></div>
<?php endif; ?>
<div class="shell<?php echo $yw_home ? ' wide' : esc_attr( yw_columns( $yw_nav ) ); ?>">
<?php echo $yw_nav; // phpcs:ignore -- built and escaped in inc/nav.php. ?>
<div class="mid">
<main class="main" id="content">
<?php
if ( $yw_home ) :
	$yw_topics = get_categories( array( 'parent' => 0, 'hide_empty' => true, 'number' => 9, 'orderby' => 'count', 'order' => 'DESC', 'exclude' => yw_term_all( (int) get_option( 'default_category' ) ) ) );
	if ( $yw_topics ) :
		?>
<h2><?php echo esc_html( yw_t( 'Browse by topic' ) ); ?></h2>
<ul class="cards">
		<?php foreach ( $yw_topics as $yw_c ) : ?>
<li><?php yw_icon( 'topic' ); ?><a href="<?php echo esc_url( get_category_link( $yw_c ) ); ?>"><?php echo esc_html( $yw_c->name ); ?></a>
			<?php if ( ! empty( $yw_c->description ) ) : ?>
<p><?php echo esc_html( wp_strip_all_tags( $yw_c->description ) ); ?></p>
			<?php endif; ?>
<small><?php echo esc_html( sprintf( 1 === (int) $yw_c->count ? yw_t( '%d article' ) : yw_t( '%d articles' ), (int) $yw_c->count ) ); ?></small></li>
		<?php endforeach; ?>
</ul>
	<?php endif; ?>
	<?php
	yw_promo( 'home' );
	yw_widgets( 'yw-home' );
	?>
<h2><?php echo esc_html( yw_t( 'Latest articles' ) ); ?></h2>
	<?php
else :
	yw_breadcrumbs();
	if ( is_search() ) {
		$yw_h = sprintf( yw_t( 'Search results for “%s”' ), get_search_query( false ) );
	} elseif ( is_archive() ) {
		$yw_h = is_category() || is_tag() || is_tax() ? single_term_title( '', false ) : wp_strip_all_tags( get_the_archive_title() );
	} else {
		$yw_h = yw_t( 'Latest articles' );
	}
	echo '<header class="head"><h1>' . esc_html( $yw_h ) . '</h1>';
	if ( is_archive() ) {
		the_archive_description( '<div class="deck">', '</div>' );
	}
	echo '</header>';
endif;

if ( have_posts() ) {
	echo '<div class="items">';
	while ( have_posts() ) {
		the_post();
		yw_item();
	}
	echo '</div>';
	yw_pagination();
} else {
	echo '<p><strong>' . esc_html( yw_t( 'Nothing found' ) ) . '.</strong> ' . esc_html( yw_t( 'Try another search.' ) ) . '</p>';
}
?>
</main>
<?php
get_footer();
