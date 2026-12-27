<?php
/**
 * Per-site brand presets: picked by domain, overridable in the Customizer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_presets() {
	return array(
		// Accent in light mode, accent in dark mode, extra rules (amber links, so notes use a neutral grey).
		'default'              => array( '#0061eb', '#8ab4f8' ),
		'magazinescience'      => array( '#2459a9', '#93b8f3' ),
		'analyticaltoxicology' => array( '#8a5a00', '#ffc61a', ':root{--info:#4a5768}html[data-theme=dark]{--info:#a9b4c0}@media (prefers-color-scheme:dark){html:not([data-theme=light]){--info:#a9b4c0}}' ),
		'ayoubb'               => array( '#2a762a', '#8bd658' ),
	);
}

function yw_preset() {
	$p = get_theme_mod( 'yw_preset', 'auto' );
	if ( 'auto' === $p ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$p    = 'default';
		foreach ( array( 'magazinescience', 'ayoubb', 'analyticaltoxicology' ) as $k ) {
			if ( false !== strpos( $host, $k ) ) {
				$p = $k;
			}
		}
	}
	return array_key_exists( $p, yw_presets() ) ? $p : 'default'; // Used in a file name, so never anything else.
}

/** Text font: 'sans' (Inter, the default) or 'serif' (Source Serif 4 for headings and article text). */
function yw_reading() {
	return 'serif' === get_theme_mod( 'yw_font', 'sans' ) ? 'serif' : 'sans';
}

function yw_reading_css() {
	if ( 'serif' !== yw_reading() ) {
		return '';
	}
	$f = get_template_directory_uri() . '/assets/fonts/';
	return '@font-face{font-family:"Source Serif VF";font-style:normal;font-weight:200 900;font-display:swap;src:url(' . $f . 'source-serif-vf.woff2) format("woff2")}'
		. '@font-face{font-family:"Source Serif VF";font-style:italic;font-weight:200 900;font-display:swap;src:url(' . $f . 'source-serif-vf-italic.woff2) format("woff2")}'
		. ':root{--display:"Source Serif VF",Georgia,serif;--read:var(--display);--fs:1.25rem;--lh:1.58}';
}

function yw_preset_css() {
	$all = yw_presets();
	$p   = yw_preset();
	$v   = isset( $all[ $p ] ) ? $all[ $p ] : $all['default'];
	$l   = sanitize_hex_color( get_theme_mod( 'yw_accent', '' ) );
	$l   = $l ? $l : $v[0];
	$d   = $v[1];
	return yw_reading_css()
		. ':root{--link:' . $l . ';--accent:' . $l . '}'
		. 'html[data-theme=dark]{--link:' . $d . ';--accent:' . $d . '}'
		. '@media (prefers-color-scheme:dark){html:not([data-theme=light]){--link:' . $d . ';--accent:' . $d . '}}'
		. ( isset( $v[2] ) ? $v[2] : '' );
}
