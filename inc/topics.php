<?php
/**
 * Topics (categories) in every language: names, descriptions, addresses and the links between translations.
 * Two abilities let an administrator's assistant read and correct them. An address that changes keeps leading to its topic.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every category, with its language and translations. */
function yw_topics_read() {
	$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'lang' => '', 'orderby' => 'term_id' ) );
	$seo   = (array) get_option( 'wpseo_taxonomy_meta', array() );
	$out   = array();
	foreach ( is_array( $terms ) ? $terms : array() as $t ) {
		$out[] = array(
			'id'           => $t->term_id,
			'name'         => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
			'slug'         => $t->slug,
			'parent'       => $t->parent,
			'articles'     => $t->count,
			'lang'         => function_exists( 'pll_get_term_language' ) ? (string) pll_get_term_language( $t->term_id ) : '',
			'translations' => (object) ( function_exists( 'pll_get_term_translations' ) ? pll_get_term_translations( $t->term_id ) : array() ),
			'description'  => $t->description,
			'seo'          => (object) ( isset( $seo['category'][ $t->term_id ] ) ? array_intersect_key( (array) $seo['category'][ $t->term_id ], array( 'wpseo_title' => 1, 'wpseo_desc' => 1 ) ) : array() ),
			'link'         => (string) get_category_link( $t ),
		);
	}
	return array( 'default' => (int) get_option( 'default_category' ), 'languages' => array_keys( yw_langs() ), 'home' => (object) get_option( 'yw_home_desc', array() ), 'tagline' => (object) get_option( 'yw_tagline', array() ), 'moved' => (object) get_option( 'yw_topic_moved', array() ), 'topics' => $out );
}

/** Remember that an old address belongs to a topic. */
function yw_topic_moved( $slug, $id ) {
	$m = (array) get_option( 'yw_topic_moved', array() );
	foreach ( $m as $s => $to ) {
		if ( get_term_by( 'slug', $s, 'category' ) || ! get_term( (int) $to, 'category' ) instanceof WP_Term ) {
			unset( $m[ $s ] ); // The address is in use again, or the topic is gone.
		}
	}
	$m[ $slug ] = (int) $id;
	update_option( 'yw_topic_moved', $m );
}

/** One topic: rename, describe, move, translate, or merge into another. */
function yw_topic_save( $in ) {
	$in = (array) $in;
	$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
	$t  = $id ? get_term( $id, 'category' ) : null;
	if ( $id && ! $t instanceof WP_Term ) {
		return new WP_Error( 'yw_topic', 'No topic has this id.' );
	}
	$to = isset( $in['merge_into'] ) ? (int) $in['merge_into'] : 0;
	if ( $to ) {
		if ( ! $t || $to === $id || ! get_term( $to, 'category' ) instanceof WP_Term || (int) get_option( 'default_category' ) === $id ) {
			return new WP_Error( 'yw_topic', 'This topic cannot be merged there.' );
		}
		foreach ( (array) get_objects_in_term( $id, 'category' ) as $p ) {
			wp_set_object_terms( (int) $p, $to, 'category', true );
			wp_remove_object_terms( (int) $p, $id, 'category' );
		}
		$ok = wp_delete_term( $id, 'category' );
		if ( true !== $ok ) {
			return is_wp_error( $ok ) ? $ok : new WP_Error( 'yw_topic', 'WordPress kept this topic.' );
		}
		$moved = array_map( function ( $v ) use ( $id, $to ) {
			return (int) $v === $id ? $to : (int) $v;
		}, (array) get_option( 'yw_topic_moved', array() ) );
		update_option( 'yw_topic_moved', $moved );
		yw_topic_moved( $t->slug, $to );
		return $to;
	}
	$a = array();
	if ( isset( $in['name'] ) && '' !== trim( $in['name'] ) ) {
		$a['name'] = sanitize_text_field( $in['name'] );
	}
	if ( isset( $in['description'] ) ) {
		$a['description'] = sanitize_textarea_field( $in['description'] );
	}
	if ( isset( $in['slug'] ) && '' !== sanitize_title( $in['slug'] ) ) {
		$a['slug'] = sanitize_title( $in['slug'] );
	}
	if ( isset( $in['parent'] ) ) {
		$a['parent'] = (int) $in['parent'];
	}
	if ( ! $id && empty( $a['name'] ) ) {
		return new WP_Error( 'yw_topic', 'A new topic needs a name.' );
	}
	if ( $id ) {
		$r = $a ? wp_update_term( $id, 'category', wp_slash( $a ) ) : array( 'term_id' => $id );
	} else {
		$r = wp_insert_term( wp_slash( $a['name'] ), 'category', wp_slash( array_diff_key( $a, array( 'name' => 1 ) ) ) );
	}
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$id  = (int) $r['term_id'];
	$new = get_term( $id, 'category' );
	if ( $t && $new instanceof WP_Term && $new->slug !== $t->slug ) {
		yw_topic_moved( $t->slug, $id );
	}
	$langs = array_keys( yw_langs() );
	if ( ! empty( $in['lang'] ) && in_array( $in['lang'], $langs, true ) && function_exists( 'pll_set_term_language' ) ) {
		pll_set_term_language( $id, $in['lang'] );
	}
	if ( ! empty( $in['translations'] ) && function_exists( 'pll_save_term_translations' ) ) {
		$tr = array();
		foreach ( array_map( 'intval', (array) $in['translations'] ) as $l => $x ) {
			if ( in_array( $l, $langs, true ) && $x && pll_get_term_language( $x ) === $l ) {
				$tr[ $l ] = $x;
			}
		}
		$tr[ pll_get_term_language( $id ) ] = $id;
		pll_save_term_translations( $tr );
	}
	return $id;
}

function yw_topics_write( $in ) {
	$in  = (array) $in;
	$out = array();
	foreach ( array_slice( isset( $in['topics'] ) ? (array) $in['topics'] : array(), 0, 60 ) as $i => $t ) {
		$r     = yw_topic_save( $t );
		$out[] = is_wp_error( $r ) ? array( 'row' => $i, 'error' => $r->get_error_message() ) : array( 'row' => $i, 'id' => $r );
	}
	foreach ( isset( $in['articles'] ) && function_exists( 'pll_set_post_language' ) ? (array) $in['articles'] : array() as $p => $l ) {
		$p = (int) $p;
		if ( ! get_post( $p ) || ! in_array( $l, array_keys( yw_langs() ), true ) ) {
			$out[] = array( 'article' => $p, 'error' => 'No such article or language.' );
			continue;
		}
		$c = array();
		foreach ( wp_get_post_categories( $p ) as $x ) {
			$t   = pll_get_term_language( $x ) === $l ? $x : (int) pll_get_term( $x, $l );
			$c[] = $t ? $t : (int) pll_get_term( (int) get_option( 'default_category' ), $l );
		}
		pll_set_post_language( $p, $l );
		wp_set_post_categories( $p, array_values( array_unique( array_filter( $c ) ) ) );
		$out[] = array( 'article' => $p, 'link' => get_permalink( $p ) );
	}
	if ( isset( $in['home'] ) ) {
		update_option( 'yw_home_desc', array_filter( array_map( 'sanitize_textarea_field', array_intersect_key( (array) $in['home'], yw_langs() ) ) ) );
	}
	if ( isset( $in['tagline'] ) ) {
		update_option( 'yw_tagline', array_filter( array_map( 'sanitize_text_field', array_intersect_key( (array) $in['tagline'], yw_langs() ) ) ) );
	}
	return array( 'results' => $out, 'now' => yw_topics_read() );
}

add_action( 'wp_abilities_api_categories_init', function () {
	wp_register_ability_category( 'yoctowiki', array( 'label' => 'Yoctowiki', 'description' => 'Topics and languages of a site that runs the Yoctowiki theme.' ) );
} );

add_action( 'wp_abilities_api_init', function () {
	$may = function () {
		return current_user_can( 'manage_options' );
	};
	wp_register_ability( 'yoctowiki/topics', array(
		'label'               => 'Read topics',
		'description'         => 'Lists every category with its language, translations, description and address, the home page descriptions, and the old addresses that still lead to a topic. Changes nothing.',
		'category'            => 'yoctowiki',
		'input_schema'        => array( 'type' => 'object', 'properties' => (object) array(), 'default' => array() ),
		'output_schema'       => array( 'type' => 'object' ),
		'execute_callback'    => 'yw_topics_read',
		'permission_callback' => $may,
		'meta'                => array( 'public' => true, 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
	) );
	wp_register_ability( 'yoctowiki/topics-save', array(
		'label'               => 'Save topics',
		'description'         => 'Changes categories: name, description, slug, parent, lang and translations ({en: id, fr: id}). Without an id it adds one. merge_into moves the articles to another category and deletes this one. A changed or merged address keeps working. home sets the home page description of each language ({en: text, fr: text}), and tagline the line under the site name. articles sets the language of articles ({id: fr}) and moves each to the same topics in that language.',
		'category'            => 'yoctowiki',
		'input_schema'        => array(
			'type'       => 'object',
			'properties' => array(
				'topics' => array( 'type' => 'array', 'maxItems' => 60, 'items' => array( 'type' => 'object' ) ),
				'home'   => array( 'type' => 'object' ),
				'tagline' => array( 'type' => 'object' ),
				'articles' => array( 'type' => 'object' ),
			),
		),
		'output_schema'       => array( 'type' => 'object' ),
		'execute_callback'    => 'yw_topics_write',
		'permission_callback' => $may,
		'meta'                => array( 'public' => true, 'show_in_rest' => true, 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ) ),
	) );
} );

/* An old topic address leads to the topic. */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$slug = basename( untrailingslashit( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ) ) ); // phpcs:ignore -- only compared.
	$page = '';
	if ( preg_match( '#/([^/]+)/(page/\d+|feed)/?$#', (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), $m ) ) { // phpcs:ignore -- only compared.
		$slug = $m[1];
		$page = 'feed' === $m[2] ? 'feed/' : $m[2] . '/';
	}
	$all = (array) get_option( 'yw_topic_moved', array() );
	if ( $slug && isset( $all[ $slug ] ) ) {
		$to = get_term_link( (int) $all[ $slug ], 'category' );
		if ( ! is_wp_error( $to ) ) {
			wp_safe_redirect( trailingslashit( $to ) . $page, 301 );
			exit;
		}
	}
}, 5 );

/* The home page description in the reader's language, and "Page not found" too. */
function yw_home_desc( $d = '' ) {
	$all = (array) get_option( 'yw_home_desc', array() );
	$l   = yw_lang();
	return is_front_page() && $l && ! empty( $all[ $l ] ) ? $all[ $l ] : $d;
}
add_filter( 'wpseo_metadesc', 'yw_home_desc', 20 );
add_filter( 'wpseo_opengraph_desc', 'yw_home_desc', 20 );
add_filter( 'wpseo_twitter_description', 'yw_home_desc', 20 );
function yw_404_title( $t ) {
	return is_404() ? yw_t( 'Page not found' ) . ' » ' . get_bloginfo( 'name' ) : $t;
}
add_filter( 'wpseo_title', 'yw_404_title', 20 );
add_filter( 'wpseo_opengraph_title', 'yw_404_title', 20 );

/* The site's tagline in the reader's language. The one in Settings stays the one the dashboard shows. */
add_filter( 'option_blogdescription', function ( $d ) {
	if ( is_admin() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $d;
	}
	$all = (array) get_option( 'yw_tagline', array() );
	$l   = $all ? yw_lang() : '';
	return $l && ! empty( $all[ $l ] ) ? $all[ $l ] : $d;
} );
