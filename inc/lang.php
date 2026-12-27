<?php
/**
 * Polylang: language switcher, home links per language, and promotions per language.
 * Every function falls back to normal WordPress when Polylang is not active.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Home page of the current language. */
function yw_home() {
	return function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' );
}

/** Current language code, or '' on a one-language site. */
function yw_lang() {
	return function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '';
}

/** All languages as code => name; empty on a one-language site. */
function yw_langs() {
	if ( ! function_exists( 'pll_languages_list' ) ) {
		return array();
	}
	$l = array_combine( pll_languages_list(), pll_languages_list( array( 'fields' => 'name' ) ) );
	return $l && count( $l ) > 1 ? $l : array();
}

/** A category's ids in every language. */
function yw_term_all( $id ) {
	$t = function_exists( 'pll_get_term_translations' ) ? pll_get_term_translations( $id ) : array();
	return array_map( 'intval', $t ? array_values( $t ) : array( $id ) );
}

/** Two languages: one button to the other one. More: a small list. Leads to this same page when it is translated. */
function yw_switcher() {
	if ( ! get_theme_mod( 'yw_switch', 1 ) || ! function_exists( 'pll_the_languages' ) ) {
		return;
	}
	$all = pll_the_languages( array( 'raw' => 1, 'hide_if_empty' => 1 ) );
	if ( ! is_array( $all ) || count( $all ) < 2 ) {
		return;
	}
	$link = function ( $l, $short ) {
		$tag = esc_attr( str_replace( '_', '-', $l['locale'] ) );
		return '<a' . ( $short ? ' class="ib lg" aria-label="' . esc_attr( $l['name'] ) . '" title="' . esc_attr( $l['name'] ) . '"' : '' ) . ' href="' . esc_url( $l['url'] ) . '" hreflang="' . $tag . '" lang="' . $tag . '"' . ( $l['current_lang'] ? ' aria-current="true"' : '' ) . '>' . esc_html( $short ? strtoupper( $l['slug'] ) : $l['name'] ) . '</a>';
	};
	$others = array_filter( $all, function ( $l ) {
		return ! $l['current_lang'];
	} );
	if ( 1 === count( $others ) ) {
		echo $link( reset( $others ), true ); // phpcs:ignore -- escaped above.
		return;
	}
	echo '<details class="lgs"><summary class="ib lg" aria-label="' . esc_attr( yw_t( 'Language' ) ) . '">' . esc_html( strtoupper( yw_lang() ) ) . '</summary><ul>';
	foreach ( $all as $l ) {
		echo '<li>' . $link( $l, false ) . '</li>'; // phpcs:ignore -- escaped above.
	}
	echo '</ul></details>';
}

/* A new translation starts with the same featured video and promotion choice; later edits stay separate. */
add_filter( 'pll_copy_post_metas', function ( $metas, $sync ) {
	return $sync ? $metas : array_merge( $metas, array( 'yw_video', 'yw_nopromo' ) );
}, 10, 2 );

/* The promotion label can be translated under Languages > Translations. */
add_action( 'admin_init', function () {
	if ( function_exists( 'pll_register_string' ) && yw_promo_set( 'label' ) ) {
		pll_register_string( 'promotion_label', yw_promo_set( 'label' ), 'Yoctowiki' );
	}
} );

/* The top bar has its own language button, so a Polylang switcher inside the main menu would be a second one. */
add_filter( 'wp_nav_menu_objects', function ( $items, $args ) {
	if ( ! isset( $args->theme_location ) || 'primary' !== $args->theme_location || ! yw_langs() || ! get_theme_mod( 'yw_switch', 1 ) ) {
		return $items;
	}
	return array_filter( $items, function ( $i ) {
		return '#pll_switcher' !== $i->url && ! array_intersect( array( 'lang-item', 'pll-parent-menu-item' ), (array) $i->classes );
	} );
}, 20, 2 );

/**
 * Polylang keeps menus per theme and per language, so a new theme starts without any. Once, bring over
 * the menus of the theme used before this one.
 */
add_action( 'wp_loaded', function () {
	$me = get_stylesheet();
	if ( ! function_exists( 'PLL' ) || ! PLL() || get_option( 'yw_menus_' . $me ) || ! yw_langs() ) {
		return;
	}
	$saved = get_option( 'polylang' );
	$menus = isset( $saved['nav_menus'] ) && is_array( $saved['nav_menus'] ) ? $saved['nav_menus'] : array();
	$mine  = isset( $menus[ $me ] ) ? (array) $menus[ $me ] : array();
	// Other copies of this theme come first, then the theme that was switched off last.
	$from = array();
	$prev = '';
	$last = -1;
	foreach ( array_keys( $menus ) as $t ) {
		if ( $t === $me || ! array_filter( array_map( 'array_filter', array_filter( (array) $menus[ $t ], 'is_array' ) ) ) ) {
			continue;
		}
		if ( 0 === strpos( $t, 'yoctowiki' ) ) {
			$from[] = $t;
			continue;
		}
		$mods = get_option( 'theme_mods_' . $t );
		$time = isset( $mods['sidebars_widgets']['time'] ) ? (int) $mods['sidebars_widgets']['time'] : 0;
		if ( $time > $last ) {
			$last = $time;
			$prev = $t;
		}
	}
	if ( $prev ) {
		$from[] = $prev;
	}
	update_option( 'yw_menus_' . $me, $from ? implode( ',', $from ) : '-' );
	$map = array(
		'primary' => '/^(primary|main|header|top|menu-1|navigation)/',
		'footer'  => '/^(footer|meta|bottom|secondary|menu-2)/',
	);
	foreach ( $from as $t ) {
		foreach ( $map as $loc => $like ) {
			foreach ( $menus[ $t ] as $old => $langs ) {
				if ( preg_match( $like, $old ) && is_array( $langs ) ) {
					foreach ( array_filter( $langs ) as $lang => $id ) {
						if ( empty( $mine[ $loc ][ $lang ] ) && wp_get_nav_menu_object( $id ) ) {
							$mine[ $loc ][ $lang ] = (int) $id;
						}
					}
				}
			}
		}
	}
	if ( ! $mine ) {
		return;
	}
	$menus[ $me ]                = $mine;
	PLL()->options['nav_menus'] = $menus;
	if ( is_object( PLL()->options ) && method_exists( PLL()->options, 'save' ) ) {
		PLL()->options->save();
	} else {
		$saved['nav_menus'] = $menus;
		update_option( 'polylang', $saved );
	}
	// WordPress only looks at locations that exist in the theme's own settings.
	$locs = (array) get_option( 'theme_mods_' . $me, array() );
	$have = isset( $locs['nav_menu_locations'] ) ? (array) $locs['nav_menu_locations'] : array();
	$def  = function_exists( 'pll_default_language' ) ? pll_default_language() : '';
	foreach ( $mine as $loc => $langs ) {
		$have[ $loc ] = isset( $langs[ $def ] ) ? $langs[ $def ] : reset( $langs );
	}
	$locs['nav_menu_locations'] = $have;
	update_option( 'theme_mods_' . $me, $locs );
} );
