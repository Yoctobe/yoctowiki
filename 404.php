<?php
/**
 * 404.
 */
defined( 'ABSPATH' ) || exit;
get_header();
?>
<div class="shell">
<div class="mid">
<main class="main" id="content">
<h1><?php echo esc_html( yw_t( 'Page not found' ) ); ?></h1>
<p class="deck"><?php echo esc_html( yw_t( 'The page you are looking for does not exist. Try a search.' ) ); ?></p>
<p><a href="<?php echo esc_url( yw_home() ); ?>"><?php echo esc_html( yw_t( 'Home' ) ); ?></a></p>
</main>
<?php
get_footer();
