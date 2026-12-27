<?php
/**
 * Section navigation: a documentation-style tree in the left column.
 *
 * Posts: the article's top-level category, its sub-categories as collapsible groups,
 * and the articles inside. Pages: the page tree under the top-level parent.
 * The list is built once and cached, so it costs one cached lookup per page view.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Main category of a post: the SEO plugin's primary category when set, else the most specific one. */
function yw_primary_category( $post_id ) {
	$cats = get_the_category( $post_id );
	if ( ! $cats ) {
		return null;
	}
	$primary = 0;
	if ( function_exists( 'yoast_get_primary_term_id' ) ) {
		$primary = (int) yoast_get_primary_term_id( 'category', $post_id );
	}
	if ( ! $primary ) {
		$primary = (int) get_post_meta( $post_id, 'rank_math_primary_category', true );
	}
	$best  = $cats[0];
	$depth = -1;
	foreach ( $cats as $c ) {
		if ( $primary && (int) $c->term_id === $primary ) {
			return $c;
		}
		$d = count( get_ancestors( $c->term_id, 'category' ) );
		if ( $d > $depth ) {
			$depth = $d;
			$best  = $c;
		}
	}
	return $best;
}

/* The cached lists are thrown away whenever articles or categories change. */
function yw_nav_flush() {
	update_option( 'yw_nav_v', (string) time() );
}
foreach ( array( 'save_post_post', 'deleted_post', 'created_category', 'edited_category', 'delete_category', 'customize_save_after', 'switch_theme' ) as $yw_hook ) {
	add_action( $yw_hook, 'yw_nav_flush' );
}

/** List items for one top-level category (cached). */
function yw_nav_tree( $top ) {
	$order = get_theme_mod( 'yw_nav_order', 'title' );
	$key   = 'yw_nav_' . (int) $top->term_id . '_' . $order . '_' . YW_VER . '_' . get_option( 'yw_nav_v', '1' );
	$html  = get_transient( $key );
	if ( false !== $html ) {
		return $html;
	}
	$limit = (int) apply_filters( 'yw_nav_limit', 150 );
	$args  = array(
		// Not 'cat': Polylang drops that one for a category without a language, and every article came back.
		'category__in'           => array_merge( array( (int) $top->term_id ), array_map( 'intval', (array) get_term_children( $top->term_id, 'category' ) ) ),
		'posts_per_page'         => $limit,
		'post_status'            => 'publish',
		'orderby'                => 'title' === $order ? 'title' : 'date',
		'order'                  => 'date' === $order ? 'DESC' : 'ASC',
		'no_found_rows'          => true,
		'ignore_sticky_posts'    => true,
		'update_post_meta_cache' => false,
	);
	$posts  = get_posts( $args );
	$groups = array();
	foreach ( get_categories( array( 'parent' => (int) $top->term_id, 'hide_empty' => true ) ) as $kid ) {
		$groups[ (int) $kid->term_id ] = array( 'name' => $kid->name, 'items' => '' );
	}
	$item = function ( $p ) {
		return '<li><a href="' . esc_url( get_permalink( $p ) ) . '" data-p="' . (int) $p->ID . '">' . esc_html( get_the_title( $p ) ) . '</a></li>';
	};
	$loose = '';
	foreach ( $posts as $p ) {
		$gid = 0;
		foreach ( (array) get_the_category( $p->ID ) as $t ) {
			if ( isset( $groups[ (int) $t->term_id ] ) ) {
				$gid = (int) $t->term_id;
				break;
			}
			foreach ( get_ancestors( $t->term_id, 'category' ) as $a ) {
				if ( isset( $groups[ (int) $a ] ) ) {
					$gid = (int) $a;
					break 2;
				}
			}
		}
		if ( $gid ) {
			$groups[ $gid ]['items'] .= $item( $p );
		} else {
			$loose .= $item( $p );
		}
	}
	$html = '';
	foreach ( $groups as $gid => $g ) {
		if ( '' !== $g['items'] ) {
			$html .= '<li><details data-g="' . $gid . '"><summary>' . esc_html( $g['name'] ) . '</summary><ul>' . $g['items'] . '</ul></details></li>';
		}
	}
	$html .= $loose;
	if ( count( $posts ) >= $limit ) {
		$html .= '<li><a class="all" href="' . esc_url( get_category_link( $top ) ) . '">' . esc_html( yw_t( 'All articles' ) ) . ' →</a></li>';
	}
	set_transient( $key, $html, 12 * HOUR_IN_SECONDS );
	return $html;
}

/** Top-level category of the current article or category archive, or null. */
function yw_current_top() {
	$cat = null;
	if ( is_singular( 'post' ) ) {
		$cat = yw_primary_category( get_queried_object_id() );
	} elseif ( is_category() ) {
		$cat = get_queried_object();
	}
	if ( ! $cat ) {
		return null;
	}
	$anc = get_ancestors( $cat->term_id, 'category' );
	$top = $anc ? get_term( end( $anc ), 'category' ) : $cat;
	return ! $top || is_wp_error( $top ) ? null : $top;
}

/** The whole navigation column for the current article, category or page, or '' when there is none. */
function yw_section_nav() {
	$id  = get_queried_object_id();
	$top = yw_current_top();
	if ( $top ) {
		$list = yw_nav_tree( $top );
		if ( '' === $list ) {
			return '';
		}
		if ( is_category() ) {
			$list = str_replace( '<details data-g="' . $id . '"', '<details open data-g="' . $id . '"', $list );
		} else {
			// Mark the current article and open the group it sits in.
			$list = str_replace( 'data-p="' . $id . '"', 'data-p="' . $id . '" aria-current="page"', $list );
			$open = preg_replace( '#<details (data-g="\d+")>((?:(?!</details>).)*?aria-current="page")#s', '<details $1 open>$2', $list, 1 );
			$list = null === $open ? $list : $open;
		}
		$title = $top->name;
		$url   = get_category_link( $top );
	} elseif ( is_page() && ! is_front_page() ) {
		$anc  = get_post_ancestors( $id );
		$root = $anc ? end( $anc ) : $id;
		$list = wp_list_pages( array( 'child_of' => $root, 'title_li' => '', 'echo' => 0, 'depth' => 3, 'sort_column' => 'menu_order,post_title' ) );
		if ( ! $list ) {
			return '';
		}
		$title = get_the_title( $root );
		$url   = get_permalink( $root );
	} else {
		return '';
	}
	return '<nav class="snav" id="yw-nav" aria-label="' . esc_attr( $title ) . '">'
		. '<a class="back" href="' . esc_url( yw_home() ) . '">' . esc_html( yw_t( 'All topics' ) ) . '</a>'
		. '<a class="sec" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>'
		. '<ul>' . $list . '</ul></nav>';
}
