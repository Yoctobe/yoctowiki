<?php
/**
 * Footer: sits in the middle column, then the "In this article" column, then the page closes.
 */
defined( 'ABSPATH' ) || exit;
$yw_cats = get_categories( array( 'parent' => 0, 'hide_empty' => true, 'number' => 8, 'orderby' => 'count', 'order' => 'DESC', 'exclude' => yw_term_all( (int) get_option( 'default_category' ) ) ) );
?>
<footer class="foot">
<?php yw_widgets( 'yw-foot' ); ?>
<?php if ( $yw_cats || has_nav_menu( 'footer' ) ) : ?>
<nav aria-label="<?php echo esc_attr( yw_t( 'Footer menu' ) ); ?>">
	<?php foreach ( array_chunk( $yw_cats, 4 ) as $yw_i => $yw_group ) : ?>
<div><?php echo 0 === $yw_i ? '<h2>' . esc_html( yw_t( 'Topics' ) ) . '</h2>' : '<p class="gap" aria-hidden="true">&nbsp;</p>'; ?><ul>
		<?php foreach ( $yw_group as $yw_c ) : ?>
<li><a href="<?php echo esc_url( get_category_link( $yw_c ) ); ?>"><?php echo esc_html( $yw_c->name ); ?></a></li>
		<?php endforeach; ?>
</ul></div>
	<?php endforeach; ?>
	<?php if ( has_nav_menu( 'footer' ) ) : ?>
<div><h2><?php bloginfo( 'name' ); ?></h2><?php wp_nav_menu( array( 'theme_location' => 'footer', 'menu_class' => 'flinks', 'container' => false, 'depth' => 1, 'fallback_cb' => false ) ); ?></div>
	<?php endif; ?>
</nav>
<?php endif; ?>
<div class="legal"><p>© <?php echo esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?>. <?php echo esc_html( get_bloginfo( 'description' ) ); ?></p>
<?php yw_social( 'foot' ); ?></div>
</footer>
</div>
<?php echo yw_rail(); // phpcs:ignore -- built and escaped in inc/widgets.php. ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
