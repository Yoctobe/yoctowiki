<?php
/**
 * Automatic table of contents, built on the server (no JavaScript).
 * Adds ids to h2/h3 in the content and collects them for the sidebar.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_toc_parse( $content ) {
	static $cache = array();
	$key = md5( $content );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$items = array();
	$used  = array();
	$html  = preg_replace_callback(
		'#<h([23])([^>]*)>(.*?)</h\1>#is',
		function ( $m ) use ( &$items, &$used ) {
			$text = trim( wp_strip_all_tags( $m[3] ) );
			if ( '' === $text ) {
				return $m[0];
			}
			if ( preg_match( '#\sid=(["\'])(.*?)\1#i', $m[2], $idm ) ) {
				$id    = $idm[2];
				$attrs = $m[2];
			} else {
				$id = sanitize_title( $text );
				$id = $id ? $id : 'section';
				$base = $id;
				$n    = 2;
				while ( isset( $used[ $id ] ) ) {
					$id = $base . '-' . $n++;
				}
				$attrs = $m[2] . ' id="' . esc_attr( $id ) . '"';
			}
			$used[ $id ] = true;
			$items[]     = array( (int) $m[1], $id, $text );
			return '<h' . $m[1] . $attrs . '>' . $m[3] . '<a class="anchor" href="#' . esc_attr( $id ) . '" aria-label="' . esc_attr( yw_t( 'Link to this section' ) ) . '"></a></h' . $m[1] . '>';
		},
		$content
	);
	$cache[ $key ] = array( null === $html ? $content : $html, $items );
	return $cache[ $key ];
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$r = yw_toc_parse( $content );
	$GLOBALS['yw_toc_items'] = $r[1];
	return $r[0];
}, 20 );

/** Layout classes for the page shell. */
function yw_columns( $nav ) {
		return ( $nav ? ' has-nav' : '' ) . ( '' !== yw_rail() ? ' has-toc' : '' );
}

function yw_toc( $items ) {
	if ( count( $items ) < 3 ) {
		return;
	}
	echo '<nav class="toc" id="yw-toc" aria-label="' . esc_attr( yw_t( 'In this article' ) ) . '"><p>' . esc_html( yw_t( 'In this article' ) ) . '…</p><ol>';
	$open = false;
	foreach ( $items as $i => $it ) {
		$link = '<a href="#' . esc_attr( $it[1] ) . '">' . esc_html( $it[2] ) . '</a>';
		if ( 3 === $it[0] && $i > 0 ) {
			echo ( $open ? '' : '<ol>' ) . '<li>' . $link . '</li>'; // phpcs:ignore
			$open = true;
		} else {
			echo ( $open ? '</ol>' : '' ) . ( $i > 0 ? '</li>' : '' ) . '<li>' . $link; // phpcs:ignore
			$open = false;
		}
	}
	echo ( $open ? '</ol>' : '' ) . '</li></ol></nav>';
}
