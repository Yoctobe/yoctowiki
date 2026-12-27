<?php
/**
 * Header: one bar with logo, menu, search and colour mode.
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light">
<?php yw_mode_first(); ?>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#content"><?php echo esc_html( yw_t( 'Skip to content' ) ); ?></a>
<header class="top" id="yw-top">
<div class="bar">
<button class="ib burger" id="yw-burger" type="button" aria-expanded="false" aria-label="<?php echo esc_attr( yw_t( 'Main menu' ) ); ?>"><?php yw_icon( 'menu' ); ?></button>
<?php yw_logo(); ?>
<nav class="menu" aria-label="<?php echo esc_attr( yw_t( 'Main menu' ) ); ?>">
<?php
if ( has_nav_menu( 'primary' ) ) {
	wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'depth' => 2, 'fallback_cb' => false ) );
} else {
	$yw_top = yw_current_top();
	echo '<ul>';
	wp_list_categories( array( 'title_li' => '', 'depth' => 1, 'number' => 8, 'orderby' => 'count', 'order' => 'DESC', 'exclude' => yw_term_all( (int) get_option( 'default_category' ) ), 'current_category' => $yw_top ? (int) $yw_top->term_id : 0 ) );
	echo '</ul>';
}
?>
</nav>
<?php get_search_form(); ?>
<button class="ib find" id="yw-find" type="button" aria-expanded="false" aria-label="<?php echo esc_attr( yw_t( 'Search' ) ); ?>"><?php yw_icon( 'search' ); ?></button>
<?php yw_switcher(); ?>
<button class="ib mode" id="yw-mode" type="button" aria-label="<?php echo esc_attr( yw_t( 'Switch colour mode' ) ); ?>"><?php yw_icon( 'sun' ); yw_icon( 'moon' ); ?></button>
</div>
</header>
