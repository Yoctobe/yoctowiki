<?php
/**
 * Search form.
 */
defined( 'ABSPATH' ) || exit;
$yw_id = wp_unique_id( 'yw-s' );
?>
<form class="search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
<label class="sr" for="<?php echo esc_attr( $yw_id ); ?>"><?php echo esc_html( yw_t( 'Search this site' ) ); ?></label>
<?php yw_icon( 'search' ); ?>
<input id="<?php echo esc_attr( $yw_id ); ?>" type="search" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php echo esc_attr( yw_t( 'Search' ) ); ?>…" autocomplete="off">
<kbd aria-hidden="true">Ctrl+K</kbd>
<button class="sr" type="submit"><?php echo esc_html( yw_t( 'Search' ) ); ?></button>
</form>
