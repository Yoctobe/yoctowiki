<?php
/**
 * Promotions: ads for your own products and services, managed under "Promotions" in the admin.
 *
 * Each one is a banner, a card or a line of text. It can appear by itself inside articles, after
 * them, in the right column or on the home page, or be placed by hand with the widget, the block
 * or the [promo] shortcode. Everything is plain HTML built on the server: no script, no outside request.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Settings ---------- */
function yw_promo_set( $key ) {
	static $o = null;
	if ( null === $o ) {
		$o = wp_parse_args( (array) get_option( 'yw_promo', array() ), array( 'first' => 3, 'every' => 8, 'max' => 2, 'label' => '', 'utm' => 1 ) );
	}
	return $o[ $key ];
}

function yw_promo_places() {
	return array(
		'text' => 'Inside articles, between paragraphs',
		'end'  => 'After the article',
		'side' => 'Right column (desktop)',
		'home' => 'Home page, above the latest articles',
	);
}

function yw_promo_fields() {
	return array( 'text' => '', 'url' => '', 'btn' => '', 'style' => 'card', 'color' => '#475569', 'places' => '', 'cats' => '', 'from' => '', 'to' => '', 'lang' => '' );
}

function yw_promo_clean( $key, $v ) {
	if ( is_array( $v ) ) {
		$v = implode( ',', array_map( 'sanitize_key', $v ) );
	}
	switch ( $key ) {
		case 'url':
			return esc_url_raw( trim( (string) $v ) );
		case 'text':
			return sanitize_textarea_field( (string) $v );
		case 'style':
			return in_array( $v, array( 'card', 'banner', 'line' ), true ) ? $v : 'card';
		case 'color':
			$c = sanitize_hex_color( (string) $v );
			return $c ? $c : '#475569';
		case 'places':
			return implode( ',', array_intersect( array_keys( yw_promo_places() ), explode( ',', (string) $v ) ) );
		case 'cats':
			return implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $v ) ) ) );
		case 'lang':
			return sanitize_key( (string) $v );
		case 'from':
		case 'to':
			return preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $v ) ? $v : '';
	}
	return sanitize_text_field( (string) $v );
}

add_action( 'init', function () {
	$cap = 'edit_others_posts';
	register_post_type( 'yw_promo', array(
		'labels'              => array( 'name' => 'Promotions', 'singular_name' => 'Promotion', 'add_new' => 'Add promotion', 'add_new_item' => 'Add promotion', 'edit_item' => 'Edit promotion', 'new_item' => 'New promotion', 'search_items' => 'Search promotions', 'not_found' => 'No promotions yet. Add one, or load the starter promotions under Promotions > Settings.', 'featured_image' => 'Image or banner', 'set_featured_image' => 'Choose image or banner', 'remove_featured_image' => 'Remove image', 'use_featured_image' => 'Use as image' ),
		'public'              => false,
		'show_ui'             => true,
		'show_in_rest'        => true,
		'exclude_from_search' => true,
		'menu_icon'           => 'dashicons-megaphone',
		'menu_position'       => 21,
		'supports'            => array( 'title', 'thumbnail', 'custom-fields' ),
		'map_meta_cap'        => false,
		'capabilities'        => array( 'edit_post' => $cap, 'read_post' => $cap, 'delete_post' => $cap, 'edit_posts' => $cap, 'edit_others_posts' => $cap, 'delete_posts' => $cap, 'publish_posts' => $cap, 'read_private_posts' => $cap, 'create_posts' => $cap ),
	) );
	$auth = function () use ( $cap ) {
		return current_user_can( $cap );
	};
	foreach ( yw_promo_fields() as $k => $d ) {
		register_post_meta( 'yw_promo', 'yw_' . $k, array(
			'type'              => 'string',
			'single'            => true,
			'default'           => $d,
			'show_in_rest'      => true,
			'auth_callback'     => $auth,
			'sanitize_callback' => function ( $v ) use ( $k ) {
				return yw_promo_clean( $k, $v );
			},
		) );
	}
	foreach ( array( 'post', 'page' ) as $type ) {
		register_post_meta( $type, 'yw_nopromo', array( 'type' => 'boolean', 'single' => true, 'default' => false, 'show_in_rest' => true, 'auth_callback' => 'yw_meta_auth' ) );
	}
} );

/* Future and hidden promotions are not for visitors: the REST address is for editors only. */
add_filter( 'rest_pre_dispatch', function ( $out, $server, $req ) {
	if ( null === $out && preg_match( '#^/wp/v2/yw_promo(?:/|$)#i', $req->get_route() ) && ! current_user_can( 'edit_others_posts' ) ) {
		return new WP_Error( 'rest_forbidden', 'Sorry, you are not allowed to do that.', array( 'status' => rest_authorization_required_code() ) );
	}
	return $out;
}, 10, 3 );

/* ---------- Editing screen ---------- */
add_action( 'add_meta_boxes', function () {
	remove_meta_box( 'postcustom', 'yw_promo', 'normal' );
	add_meta_box( 'yw_promo_box', 'Promotion', 'yw_promo_box', 'yw_promo', 'normal', 'high' );
	add_meta_box( 'yw_nopromo', 'Promotions', function ( $post ) {
		wp_nonce_field( 'yw_nopromo', 'yw_nopromo_nonce' );
		echo '<label><input type="checkbox" name="yw_nopromo" value="1"' . checked( (bool) get_post_meta( $post->ID, 'yw_nopromo', true ), true, false ) . '> No automatic promotions on this page</label>';
	}, array( 'post', 'page' ), 'side', 'low' );
} );

function yw_promo_box( $post ) {
	wp_nonce_field( 'yw_promo', 'yw_promo_nonce' );
	$v = array();
	foreach ( yw_promo_fields() as $k => $d ) {
		$v[ $k ] = get_post_meta( $post->ID, 'yw_' . $k, true );
	}
	if ( 'auto-draft' === $post->post_status ) {
		$v['places'] = 'text,end';
	}
	$row = function ( $label, $html, $help = '' ) {
		echo '<tr><th scope="row">' . $label . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore -- built below from escaped parts.
	};
	echo '<p>The title above is the headline. For a picture ad, set the image in the "Image or banner" box.</p><table class="form-table" role="presentation">';
	$styles = array( 'card' => 'Card: small image, headline, text and button', 'banner' => 'Banner: your picture, or a coloured text banner when there is no picture', 'line' => 'Text only: one short line with a link' );
	$h      = '';
	foreach ( $styles as $k => $l ) {
		$h .= '<label style="display:block;margin:.3em 0"><input type="radio" name="yw_style" value="' . $k . '"' . checked( $v['style'] ? $v['style'] : 'card', $k, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$row( 'Style', $h );
	$row( '<label for="yw_text">Text</label>', '<textarea id="yw_text" name="yw_text" rows="3" class="large-text">' . esc_textarea( $v['text'] ) . '</textarea>', 'One or two short sentences.' );
	$row( '<label for="yw_url">Link</label>', '<input type="url" id="yw_url" name="yw_url" class="large-text" value="' . esc_attr( $v['url'] ) . '" placeholder="https://">' );
	$row( '<label for="yw_btn">Button text</label>', '<input type="text" id="yw_btn" name="yw_btn" class="regular-text" value="' . esc_attr( $v['btn'] ) . '" placeholder="Book a demo">' );
	$row( '<label for="yw_color">Banner colour</label>', '<input type="color" id="yw_color" name="yw_color" value="' . esc_attr( $v['color'] ? $v['color'] : '#475569' ) . '">', 'Used by the text banner.' );
	$h  = '';
	$on = explode( ',', $v['places'] );
	foreach ( yw_promo_places() as $k => $l ) {
		$h .= '<label style="display:block;margin:.3em 0"><input type="checkbox" name="yw_places[]" value="' . $k . '"' . checked( in_array( $k, $on, true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$row( 'Show automatically', $h, 'Leave all unticked to place it by hand: Promotion block or widget, or the shortcode [promo id="' . (int) $post->ID . '"].' );
	$h  = '';
	$on = array_map( 'absint', explode( ',', $v['cats'] ) );
	foreach ( get_categories( array( 'hide_empty' => false ) ) as $c ) {
		$h .= '<label style="display:inline-block;margin:.2em 1em .2em 0"><input type="checkbox" name="yw_cats[]" value="' . (int) $c->term_id . '"' . checked( in_array( (int) $c->term_id, $on, true ), true, false ) . '> ' . esc_html( $c->name ) . '</label>';
	}
	$row( 'Only on these topics', $h, 'None ticked means every topic.' );
	if ( yw_langs() ) {
		$h = '<select name="yw_lang"><option value="">Every language</option>';
		foreach ( yw_langs() as $k => $l ) {
			$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $v['lang'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		$row( 'Language', $h . '</select>' );
	}
	$row( 'Dates', '<label>From <input type="date" name="yw_from" value="' . esc_attr( $v['from'] ) . '"></label> &nbsp; <label>until <input type="date" name="yw_to" value="' . esc_attr( $v['to'] ) . '"></label>', 'Optional. The last day is included.' );
	echo '</table>';
}

add_action( 'save_post', function ( $id, $post ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) ) {
		return;
	}
	if ( 'yw_promo' === $post->post_type ) {
		if ( isset( $_POST['yw_promo_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['yw_promo_nonce'] ), 'yw_promo' ) && current_user_can( 'edit_others_posts' ) ) {
			foreach ( yw_promo_fields() as $k => $d ) {
				update_post_meta( $id, 'yw_' . $k, wp_slash( yw_promo_clean( $k, isset( $_POST[ 'yw_' . $k ] ) ? wp_unslash( $_POST[ 'yw_' . $k ] ) : '' ) ) ); // phpcs:ignore -- cleaned by yw_promo_clean().
			}
		}
	} elseif ( isset( $_POST['yw_nopromo_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['yw_nopromo_nonce'] ), 'yw_nopromo' ) && current_user_can( 'edit_post', $id ) ) {
		if ( empty( $_POST['yw_nopromo'] ) ) {
			delete_post_meta( $id, 'yw_nopromo' );
		} else {
			update_post_meta( $id, 'yw_nopromo', 1 );
		}
	}
}, 10, 2 );

/* The ready-made list is rebuilt after any change to a promotion, its fields or its image. */
function yw_promo_flush() {
	delete_transient( 'yw_promos_' . YW_VER );
}
foreach ( array( 'save_post_yw_promo', 'deleted_post', 'trashed_post', 'switch_theme', 'update_option_yw_promo', 'edit_attachment' ) as $yw_hook ) {
	add_action( $yw_hook, 'yw_promo_flush' );
}
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $yw_hook ) {
	add_action( $yw_hook, function ( $mid, $pid ) {
		if ( 'yw_promo' === get_post_type( $pid ) ) {
			yw_promo_flush();
		}
	}, 10, 2 );
}

add_filter( 'manage_yw_promo_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Promotion', 'yw_style' => 'Style', 'yw_places' => 'Shows', 'yw_dates' => 'Dates', 'yw_code' => 'Shortcode' );
} );
add_action( 'manage_yw_promo_posts_custom_column', function ( $col, $id ) {
	if ( 'yw_style' === $col ) {
		echo esc_html( ucfirst( get_post_meta( $id, 'yw_style', true ) ) );
	} elseif ( 'yw_places' === $col ) {
		$short = array( 'text' => 'In text', 'end' => 'After article', 'side' => 'Right column', 'home' => 'Home' );
		$p     = array_intersect_key( $short, array_flip( explode( ',', get_post_meta( $id, 'yw_places', true ) ) ) );
		$l = get_post_meta( $id, 'yw_lang', true );
		echo esc_html( ( $p ? implode( ', ', $p ) : 'By hand only' ) . ( $l ? ' (' . strtoupper( $l ) . ')' : '' ) );
	} elseif ( 'yw_dates' === $col ) {
		$a = get_post_meta( $id, 'yw_from', true );
		$b = get_post_meta( $id, 'yw_to', true );
		echo esc_html( $a || $b ? ( $a ? $a : '…' ) . ' – ' . ( $b ? $b : '…' ) : 'Always' );
	} elseif ( 'yw_code' === $col ) {
		echo '<code>[promo id="' . (int) $id . '"]</code>';
	}
}, 10, 2 );

/* ---------- Choosing ---------- */

/** Every published promotion, in every language, ready to print. One cached lookup per page. */
function yw_promos() {
	static $all = null;
	if ( null !== $all ) {
		return $all;
	}
	$all = get_transient( 'yw_promos_' . YW_VER );
	if ( is_array( $all ) ) {
		return $all;
	}
	$all = array();
	foreach ( get_posts( array( 'post_type' => 'yw_promo', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true ) ) as $p ) {
		$a = array( 'id' => $p->ID, 'title' => $p->post_title, 'slug' => $p->post_name );
		foreach ( yw_promo_fields() as $k => $d ) {
			$a[ $k ] = (string) get_post_meta( $p->ID, 'yw_' . $k, true );
		}
		$a['places'] = array_filter( explode( ',', $a['places'] ) );
		$a['cats']   = array_filter( array_map( 'absint', explode( ',', $a['cats'] ) ) );
		$img         = get_post_thumbnail_id( $p->ID );
		$banner      = 'banner' === $a['style'];
		$alt         = $img ? trim( (string) get_post_meta( $img, '_wp_attachment_image_alt', true ) ) : '';
		$a['img']    = $img ? wp_get_attachment_image( $img, $banner ? 'large' : 'medium', false, array( 'alt' => $banner ? ( $alt ? $alt : $p->post_title ) : '', 'loading' => 'lazy', 'decoding' => 'async', 'class' => 'pick-i', 'sizes' => $banner ? '(min-width:80em) 881px, 100vw' : '180px' ) ) : '';
		$all[ $p->ID ] = $a;
	}
	set_transient( 'yw_promos_' . YW_VER, $all, 12 * HOUR_IN_SECONDS );
	return $all;
}

function yw_promo_live( $p ) {
	if ( $p['lang'] && yw_lang() && yw_lang() !== $p['lang'] ) {
		return false;
	}
	$today = current_time( 'Y-m-d' );
	return ! ( ( $p['from'] && $today < $p['from'] ) || ( $p['to'] && $today > $p['to'] ) );
}

/** Next promotion for a place: topic matches first, none twice on a page, a new turn each day. */
function yw_promo_pick( $place = '' ) {
	static $used = array(), $topics = null;
	if ( null === $topics ) {
		$topics = array();
		if ( is_singular( 'post' ) ) {
			$topics = wp_get_post_categories( get_queried_object_id() );
		} elseif ( is_category() ) {
			$topics = array( get_queried_object_id() );
		}
		foreach ( $topics as $t ) {
			$topics = array_merge( $topics, get_ancestors( $t, 'category' ) );
		}
		// A topic ticked in one language also counts in the others.
		foreach ( $topics as $t ) {
			$topics = array_merge( $topics, yw_term_all( $t ) );
		}
	}
	$match = array();
	$any   = array();
	foreach ( yw_promos() as $id => $p ) {
		if ( isset( $used[ $id ] ) || ! yw_promo_live( $p ) || ( $place && ! in_array( $place, $p['places'], true ) ) || ( ! $place && ! $p['places'] ) ) {
			continue;
		}
		if ( ! $p['cats'] ) {
			$any[] = $id;
		} elseif ( array_intersect( $p['cats'], $topics ) ) {
			$match[] = $id;
		}
	}
	$list = $match ? $match : $any;
	if ( ! $list ) {
		return '';
	}
	$id          = $list[ ( (int) get_queried_object_id() + (int) current_time( 'z' ) ) % count( $list ) ];
	$used[ $id ] = true;
	return yw_promo_html( $id, $place );
}

/* ---------- Printing ---------- */
function yw_promo_url( $p ) {
	$url  = $p['url'];
	$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$here = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$ext  = $host && $host !== $here;
	if ( $ext && yw_promo_set( 'utm' ) && false === strpos( $url, 'utm_' ) ) {
		$url = add_query_arg( array( 'utm_source' => $here, 'utm_medium' => 'promo', 'utm_campaign' => rawurlencode( $p['slug'] ) ), $url );
	}
	return array( $url, $ext );
}

function yw_promo_html( $id, $place = '' ) {
	$all = yw_promos();
	if ( ! isset( $all[ $id ] ) || ! yw_promo_live( $all[ $id ] ) ) {
		return '';
	}
	$p                = $all[ $id ];
	list( $url, $ext ) = yw_promo_url( $p );
	// Search engines ask for paid or promotional links to be marked as such.
	$href  = $url ? ' href="' . esc_url( $url ) . '"' . ( $ext ? ' rel="sponsored noopener"' : '' ) : '';
	$label = yw_promo_set( 'label' );
	$label = $label ? ( function_exists( 'pll__' ) ? pll__( $label ) : $label ) : yw_t( 'Promotion' );
	$tag   = '<span class="pick-l">' . esc_html( $label ) . '</span>';
	$title = esc_html( $p['title'] );
	$text  = $p['text'] ? '<span class="pick-x">' . nl2br( esc_html( $p['text'] ) ) . '</span>' : '';
	$btn   = $p['btn'] && $url ? '<span class="pick-b">' . esc_html( $p['btn'] ) . '</span>' : '';
	$css   = '';
	if ( 'line' === $p['style'] ) {
		$kind = 'line';
		$in   = $tag . '<span class="pick-x"><a' . $href . '>' . $title . '</a>' . ( $p['text'] ? ' ' . esc_html( $p['text'] ) : '' ) . '</span>';
	} elseif ( 'banner' === $p['style'] && $p['img'] ) {
		$kind = 'img';
		$in   = $tag . '<a' . $href . '>' . $p['img'] . '</a>';
	} elseif ( 'banner' === $p['style'] ) {
		$kind = 'wide';
		$css  = ' style="--p:' . esc_attr( $p['color'] ) . '"';
		$in   = '<span class="pick-c">' . $tag . '<a class="pick-t"' . $href . '>' . $title . '</a>' . $text . '</span>' . $btn;
	} else {
		$kind = 'card';
		$in   = $p['img'] . '<span class="pick-c">' . $tag . '<a class="pick-t"' . $href . '>' . $title . '</a>' . $text . '</span>' . $btn;
	}
	return '<section class="pick pick-' . $kind . ( $place ? ' in-' . esc_attr( $place ) : '' ) . '"' . $css . ' aria-label="' . esc_attr( $label ) . '" data-nosnippet>' . $in . '</section>';
}

function yw_promo_allowed() {
	return ! is_singular() || ! get_post_meta( get_queried_object_id(), 'yw_nopromo', true );
}

/**
 * Inside articles: only between two blocks of running text, or just before a heading. Never inside a
 * list, table, note or quote, and never between a sentence ending in ":" and what it introduces.
 */
add_filter( 'the_content', function ( $html ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || ! yw_promo_allowed() ) {
		return $html;
	}
	$first = max( 1, (int) yw_promo_set( 'first' ) );
	$every = max( 3, (int) yw_promo_set( 'every' ) );
	$max   = (int) yw_promo_set( 'max' );
	if ( $max < 1 || ! preg_match_all( '#<(/?)(p|div|blockquote|ul|ol|dl|table|figure|aside|section|details|pre|form|iframe)\b[^>]*>#i', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	$depth = 0;
	$n     = 0;
	$next  = $first;
	$spots = array();
	foreach ( $m as $t ) {
		$close = '/' === $t[1][0];
		if ( 'p' !== strtolower( $t[2][0] ) ) {
			$depth = max( 0, $depth + ( $close ? -1 : 1 ) );
			continue;
		}
		if ( ! $close || $depth ) {
			continue;
		}
		++$n;
		$at = $t[0][1] + strlen( $t[0][0] );
		if ( $n < $next || count( $spots ) >= $max ) {
			continue;
		}
		$before = rtrim( wp_strip_all_tags( substr( $html, max( 0, $at - 400 ), min( 400, $at ) ) ) );
		if ( ':' !== substr( $before, -1 ) && preg_match( '#\G(?:\s|<!--.*?-->)*<(?:p|h2|h3)\b#is', $html, $x, 0, $at ) ) {
			$spots[] = $at;
			$next    = $n + $every;
		}
	}
	$out  = '';
	$from = 0;
	foreach ( $spots as $at ) {
		$ad = yw_promo_pick( 'text' );
		if ( '' === $ad ) {
			break;
		}
		$out .= substr( $html, $from, $at - $from ) . $ad;
		$from = $at;
	}
	return $out . substr( $html, $from );
}, 22 );

/** Prints the automatic promotion for "end", "side" or "home". */
function yw_promo( $place ) {
	echo yw_promo_allowed() ? yw_promo_pick( $place ) : ''; // phpcs:ignore -- escaped in yw_promo_html().
}

/* ---------- By hand: shortcode, block, widget ---------- */
function yw_promo_by_hand( $id = 0 ) {
	return $id ? yw_promo_html( (int) $id ) : yw_promo_pick();
}
add_shortcode( 'promo', function ( $a ) {
	return yw_promo_by_hand( isset( $a['id'] ) ? absint( $a['id'] ) : 0 );
} );

/* ---------- Settings screen and starter promotions ---------- */
add_action( 'admin_init', function () {
	register_setting( 'yw_promo', 'yw_promo', array( 'type' => 'array', 'sanitize_callback' => function ( $v ) {
		$v = (array) $v;
		return array(
			'first' => min( 30, max( 1, absint( isset( $v['first'] ) ? $v['first'] : 3 ) ) ),
			'every' => min( 60, max( 3, absint( isset( $v['every'] ) ? $v['every'] : 8 ) ) ),
			'max'   => min( 6, absint( isset( $v['max'] ) ? $v['max'] : 2 ) ),
			'label' => sanitize_text_field( isset( $v['label'] ) ? $v['label'] : '' ),
			'utm'   => empty( $v['utm'] ) ? 0 : 1,
		);
	} ) );
} );
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=yw_promo', 'Promotion settings', 'Settings', 'manage_options', 'yw-promo', function () {
		echo '<div class="wrap"><h1>Promotion settings</h1>';
		if ( isset( $_GET['made'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( '%d starter promotions added as drafts. Open each one, check it and publish it.', absint( $_GET['made'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		settings_errors();
		echo '<form method="post" action="options.php">';
		settings_fields( 'yw_promo' );
		echo '<table class="form-table" role="presentation">';
		$num = function ( $k, $label, $min, $max, $help ) {
			echo '<tr><th scope="row"><label for="yw_' . $k . '">' . esc_html( $label ) . '</label></th><td><input type="number" class="small-text" id="yw_' . $k . '" name="yw_promo[' . $k . ']" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) yw_promo_set( $k ) . '"> ' . esc_html( $help ) . '</td></tr>'; // phpcs:ignore
		};
		$num( 'first', 'First one after paragraph', 1, 30, '' );
		$num( 'every', 'Then at least every', 3, 60, 'paragraphs' );
		$num( 'max', 'Most per article text', 0, 6, '(0 turns promotions inside articles off)' );
		echo '<tr><th scope="row"><label for="yw_label">Label</label></th><td><input type="text" id="yw_label" name="yw_promo[label]" value="' . esc_attr( yw_promo_set( 'label' ) ) . '" placeholder="Promotion"><p class="description">Small word shown on every promotion, so readers can tell it from the article.</p></td></tr>';
		echo '<tr><th scope="row">Campaign tags</th><td><label><input type="checkbox" name="yw_promo[utm]" value="1"' . checked( (bool) yw_promo_set( 'utm' ), true, false ) . '> Add UTM tags to outside links, so your analytics show which site and promotion brought the visit</label></td></tr>';
		echo '</table>';
		submit_button();
		echo '</form><h2>Starter promotions</h2><p>Adds ready-written promotions for Promed HIS, Prolab LIS, Yoctobe and BlackFlow as drafts, in ' . ( yw_langs() ? 'each language' : 'the language' ) . ' of this site.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="yw_promo_starter">';
		wp_nonce_field( 'yw_promo_starter' );
		submit_button( 'Add starter promotions', 'secondary', 'submit', false );
		echo '</form></div>';
	} );
} );

function yw_promo_starters( $fr = null ) {
	$g = '#42836a';
	$c = '#475569';
	if ( null === $fr ) {
		$fr = 0 === strpos( get_locale(), 'fr' );
	}
	if ( $fr ) {
		return array(
			array( 'Promed HIS : un hôpital, un seul système', 'Dossier patient, laboratoire, imagerie, pharmacie, rendez-vous et facturation réunis, module par module.', 'https://promedhis.com/demonstration/', 'Voir la démonstration', 'banner', $g, 'end,home' ),
			array( 'Prolab LIS : le laboratoire, enfin connecté', 'De la réception du patient au résultat validé et signé, le patient n’est saisi qu’une seule fois.', 'https://prolablis.com/demonstration/', 'Essayer la démo', 'card', $g, 'text,side' ),
			array( 'Connectez vos automates à votre SIL', 'Le middleware Yoctobe relie vos analyseurs en HL7, ASTM ou DICOM depuis un seul point central.', 'https://yoctobe.com/solutions/medical-instrument-middleware/', 'Découvrir le middleware', 'card', $c, 'text,side' ),
			array( 'Vos données de santé réunies dans une seule base.', 'Découvrez l’intégration de données par Yoctobe.', 'https://yoctobe.com/solutions/healthcare-data-integration/', '', 'line', $c, 'text' ),
			array( 'Un logiciel sur mesure pour votre activité.', 'BlackFlow le conçoit et le développe avec vous.', 'https://blackflow.co.uk/', '', 'line', $c, 'text' ),
		);
	}
	return array(
		array( 'Promed HIS: one system for the whole hospital', 'Patient records, laboratory, imaging, pharmacy, appointments and billing together. Use only the modules you need.', 'https://promedhis.com/demonstration/', 'See the demo', 'banner', $g, 'end,home' ),
		array( 'Prolab LIS: the connected laboratory', 'From reception to the signed result, each patient is typed only once.', 'https://prolablis.com/demonstration/', 'Try the demo', 'card', $g, 'text,side' ),
		array( 'Connect your analysers to your LIS', 'Yoctobe middleware links lab instruments over HL7, ASTM or DICOM from one central hub.', 'https://yoctobe.com/solutions/medical-instrument-middleware/', 'See the middleware', 'card', $c, 'text,side' ),
		array( 'Bring your healthcare data into one database.', 'See how Yoctobe handles data integration.', 'https://yoctobe.com/solutions/healthcare-data-integration/', '', 'line', $c, 'text' ),
		array( 'Need custom software?', 'BlackFlow designs and builds it with you.', 'https://blackflow.co.uk/', '', 'line', $c, 'text' ),
	);
}

add_action( 'admin_post_yw_promo_starter', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'yw_promo_starter' ) ) {
		wp_die( 'Not allowed.' );
	}
	$n    = 0;
	$sets = array_intersect( array( 'fr', 'en' ), array_keys( yw_langs() ) );
	foreach ( $sets ? $sets : array( '' ) as $lang ) {
		foreach ( yw_promo_starters( $lang ? 'fr' === $lang : null ) as $s ) {
			$id = wp_insert_post( wp_slash( array( 'post_type' => 'yw_promo', 'post_status' => 'draft', 'post_title' => $s[0], 'post_name' => sanitize_title( $s[0] ) ) ) );
			if ( $id ) {
				foreach ( array( 'text' => $s[1], 'url' => $s[2], 'btn' => $s[3], 'style' => $s[4], 'color' => $s[5], 'places' => $s[6], 'lang' => $lang ) as $k => $v ) {
					update_post_meta( $id, 'yw_' . $k, wp_slash( $v ) );
				}
				++$n;
			}
		}
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=yw_promo&page=yw-promo&made=' . $n ) );
	exit;
} );
