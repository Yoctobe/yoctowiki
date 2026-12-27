<?php
/**
 * Portfolio: projects with a cover, a few facts (role, period, technologies, links) and their own page.
 *
 * The post type and topic names are the same ones common portfolio plugins use ("portfolio",
 * "portfolio_category", "portfolio_tag"), so projects made with such a plugin carry on here once it is
 * switched off, without an export. While the plugin is still active, it keeps the type and this only draws it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_pf_on() {
	$p = yw_opt( 'portfolio' );
	return 'on' === $p || ( 'auto' === $p && 'ayoubb' === yw_preset() );
}

/** Extra fields: key => label, help. */
function yw_pf_fields() {
	return array(
		'name'   => array( 'Short name', 'Shown on the cards and as the page heading. Empty: the title.' ),
		'role'   => array( 'Your role', 'For example: Lead developer' ),
		'period' => array( 'Period', 'For example: 2019 – 2023' ),
		'stack'  => array( 'Technologies', 'Separated by commas' ),
		'url'    => array( 'Product address', 'https://' ),
		'code'   => array( 'Source code address', 'https://' ),
	);
}

function yw_pf_clean( $key, $v ) {
	$v = is_scalar( $v ) ? (string) $v : '';
	if ( 'url' === $key || 'code' === $key ) {
		return esc_url_raw( trim( $v ), array( 'https', 'http' ) );
	}
	if ( 'stack' === $key ) {
		return implode( ', ', array_slice( array_unique( array_filter( array_map( 'sanitize_text_field', explode( ',', $v ) ) ) ), 0, 30 ) );
	}
	return sanitize_text_field( $v );
}

add_action( 'init', function () {
	if ( ! yw_pf_on() ) {
		return;
	}
	if ( ! post_type_exists( 'portfolio' ) ) {
		$tax = array( 'public' => true, 'show_in_rest' => true, 'show_admin_column' => true );
		register_taxonomy( 'portfolio_category', 'portfolio', $tax + array( 'hierarchical' => true, 'labels' => array( 'name' => 'Platforms', 'singular_name' => 'Platform' ), 'rewrite' => array( 'slug' => 'portfolio-category' ) ) );
		register_taxonomy( 'portfolio_tag', 'portfolio', $tax + array( 'labels' => array( 'name' => 'Project tags', 'singular_name' => 'Project tag' ), 'rewrite' => array( 'slug' => 'portfolio-tag' ) ) );
		register_post_type( 'portfolio', array(
			'labels'        => array( 'name' => yw_t( 'Portfolio' ), 'singular_name' => 'Project', 'add_new' => 'Add project', 'add_new_item' => 'Add project', 'edit_item' => 'Edit project', 'new_item' => 'New project', 'view_item' => 'View project', 'search_items' => 'Search projects', 'not_found' => 'No projects yet.', 'all_items' => 'All projects' ),
			'public'        => true,
			'show_in_rest'  => true,
			'has_archive'   => 'portfolio',
			'rewrite'       => array( 'slug' => 'portfolio', 'with_front' => false ),
			'menu_icon'     => 'dashicons-portfolio',
			'menu_position' => 20,
			'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'page-attributes', 'revisions' ),
			'taxonomies'    => array( 'portfolio_category', 'portfolio_tag' ),
		) );
		$GLOBALS['yw_pf_own'] = true;
	} else {
		add_post_type_support( 'portfolio', array( 'custom-fields', 'excerpt', 'page-attributes' ) );
	}
	foreach ( array_keys( yw_pf_fields() ) as $k ) {
		register_post_meta( 'portfolio', 'yw_pf_' . $k, array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'auth_callback'     => 'yw_meta_auth',
			'sanitize_callback' => function ( $v ) use ( $k ) {
				return yw_pf_clean( $k, $v );
			},
		) );
	}
	register_post_meta( 'portfolio', 'yw_pf_star', array( 'type' => 'boolean', 'single' => true, 'default' => false, 'show_in_rest' => true, 'auth_callback' => 'yw_meta_auth' ) );
}, 20 );

/* The addresses change when the theme takes the type over from a plugin: rebuild them once, on the next visit. */
add_action( 'wp_loaded', function () {
	$now = yw_pf_on() ? ( empty( $GLOBALS['yw_pf_own'] ) ? 'plugin' : 'theme' ) : 'off';
	if ( get_option( 'yw_pf_rules', 'off' ) !== $now ) {
		update_option( 'yw_pf_rules', $now );
		add_action( 'shutdown', function () {
			delete_option( 'rewrite_rules' );
		} );
	}
} );

/* ---------- Which page is this? ---------- */
function yw_pf_is_list() {
	return yw_pf_on() && ( is_post_type_archive( 'portfolio' ) || is_tax( array( 'portfolio_category', 'portfolio_tag' ) ) );
}

/* All projects on one page, in the order set by hand (Order field), then newest first. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() && $q->is_main_query() && yw_pf_on() && ( $q->is_post_type_archive( 'portfolio' ) || $q->is_tax( array( 'portfolio_category', 'portfolio_tag' ) ) ) && ! $q->is_feed() ) {
		$q->set( 'posts_per_page', 100 );
		$q->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'DESC' ) );
	}
} );

add_filter( 'template_include', function ( $t ) {
	if ( yw_pf_is_list() && ! is_post_type_archive( 'portfolio' ) ) {
		$own = locate_template( 'archive-portfolio.php' );
		return $own ? $own : $t;
	}
	return $t;
} );

/* Addresses of the previous portfolio pages lead to the new ones. */
add_action( 'template_redirect', function () {
	if ( ! is_404() || empty( $GLOBALS['yw_pf_own'] ) ) {
		return;
	}
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore -- matched below.
	if ( preg_match( '#/portfolio-\d+(?:/([a-z0-9-]+))?/?$#', $path, $m ) ) {
		$to = empty( $m[1] ) ? null : get_page_by_path( $m[1], OBJECT, 'portfolio' );
		wp_safe_redirect( $to && 'publish' === $to->post_status ? get_permalink( $to ) : get_post_type_archive_link( 'portfolio' ), 301 );
		exit;
	}
}, 5 );

add_filter( 'nav_menu_css_class', function ( $c, $item ) {
	if ( ( is_singular( 'portfolio' ) || yw_pf_is_list() ) && yw_pf_on() && untrailingslashit( (string) $item->url ) === untrailingslashit( (string) get_post_type_archive_link( 'portfolio' ) ) ) {
		$c[] = 'current-menu-item';
	}
	return array_unique( $c );
}, 10, 2 );

add_action( 'wp_head', function () {
	if ( is_singular( 'portfolio' ) || yw_pf_is_list() ) {
		$css = (string) file_get_contents( get_template_directory() . '/assets/portfolio.css' );
		echo '<style id="yw-pf-css">' . preg_replace( array( '#/\*.*?\*/#s', '/\s*\n\s*/' ), '', $css ) . '</style>' . "\n"; // phpcs:ignore -- bundled file.
	}
}, 6 );

/* Yoast names the page "Portfolio Archive". */
foreach ( array( 'wpseo_title', 'wpseo_opengraph_title' ) as $yw_hook ) {
	add_filter( $yw_hook, function ( $t ) {
		return is_post_type_archive( 'portfolio' ) ? str_replace( yw_t( 'Portfolio' ) . ' Archive', yw_t( 'Portfolio' ), (string) $t ) : $t;
	} );
}

/* ---------- Reading a project ---------- */
function yw_pf( $key, $post = null ) {
	return trim( (string) get_post_meta( get_post( $post )->ID, 'yw_pf_' . $key, true ) );
}

function yw_pf_name( $post = null ) {
	$n = yw_pf( 'name', $post );
	return $n ? $n : get_the_title( $post );
}

function yw_pf_intro() {
	$i = trim( yw_opt( 'intro' ) );
	return $i ? $i : get_bloginfo( 'description' );
}

function yw_pf_platforms( $post = null ) {
	$t = get_the_terms( get_post( $post ), 'portfolio_category' );
	return is_array( $t ) ? $t : array();
}

function yw_pf_stack( $post = null ) {
	return array_filter( array_map( 'trim', explode( ',', yw_pf( 'stack', $post ) ) ) );
}

/** One or two sentences: the written summary, else the first lines. */
function yw_pf_summary( $post = null ) {
	$post = get_post( $post );
	$s    = has_excerpt( $post ) ? $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) );
	return wp_trim_words( wp_strip_all_tags( $s ), 30, '…' );
}

/** Period when written, else the year it was published. */
function yw_pf_when( $post = null ) {
	$p = yw_pf( 'period', $post );
	return $p ? $p : get_the_date( 'Y', $post );
}

/* ---------- Printing ---------- */
function yw_pf_card( $big = false ) {
	$v     = yw_video();
	$cover = '';
	if ( has_post_thumbnail() ) {
		$cover = get_the_post_thumbnail( null, $big ? 'large' : 'medium_large', array( 'alt' => '', 'loading' => $big ? 'eager' : 'lazy', 'decoding' => 'async', 'sizes' => $big ? '(min-width:64em) 640px, 100vw' : '(min-width:80em) 400px, (min-width:44em) 50vw, 100vw' ) );
	} elseif ( $v && $v['thumb'] ) {
		$cover = '<img src="' . esc_url( $v['thumb'] ) . '" alt="" width="480" height="360" loading="lazy" decoding="async">';
	}
	$name  = yw_pf_name();
	$plats = yw_pf_platforms();
	$stack = yw_pf_stack();
	$show  = array_slice( $stack, 0, $big ? 7 : 4 );
	echo '<li class="pc' . ( $big ? ' pc-big' : '' ) . '" data-f="' . esc_attr( implode( ' ', wp_list_pluck( $plats, 'slug' ) ) ) . '">';
	echo '<div class="pc-m' . ( $cover ? '' : ' pc-none' ) . '">' . ( $cover ? $cover : '<span aria-hidden="true">' . esc_html( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 ) ) . '</span>' ) . '</div>'; // phpcs:ignore -- escaped by WordPress.
	echo '<div class="pc-b"><p class="pc-k">' . esc_html( implode( ', ', array_unique( wp_list_pluck( $plats, 'name' ) ) ) ) . '<span>' . esc_html( yw_pf_when() ) . '</span></p>';
	echo '<h3><a href="' . esc_url( get_permalink() ) . '">' . esc_html( $name ) . '</a></h3>';
	echo '<p class="pc-s">' . esc_html( yw_pf_summary() ) . '</p>';
	if ( $show ) {
		echo '<ul class="chips">';
		foreach ( $show as $s ) {
			echo '<li>' . esc_html( $s ) . '</li>';
		}
		if ( count( $stack ) > count( $show ) ) {
			echo '<li class="more">+' . (int) ( count( $stack ) - count( $show ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div></li>';
}

/** The links that narrow the list to one platform. They are ordinary pages; a script filters in place. */
function yw_pf_filters() {
	$terms = get_terms( array( 'taxonomy' => 'portfolio_category', 'hide_empty' => true ) );
	if ( ! is_array( $terms ) || count( $terms ) < 2 ) {
		return;
	}
	$here = is_tax( 'portfolio_category' ) ? get_queried_object_id() : 0;
	$all  = is_post_type_archive( 'portfolio' );
	echo '<nav class="pf-f" id="yw-pf"' . ( $all ? ' data-all' : '' ) . ' aria-label="' . esc_attr( yw_t( 'Platform' ) ) . '"><a href="' . esc_url( (string) get_post_type_archive_link( 'portfolio' ) ) . '" data-f=""' . ( $all ? ' aria-current="true"' : '' ) . '>' . esc_html( yw_t( 'All' ) ) . '</a>';
	foreach ( $terms as $t ) {
		echo '<a href="' . esc_url( get_term_link( $t ) ) . '" data-f="' . esc_attr( $t->slug ) . '"' . ( $here === (int) $t->term_id ? ' aria-current="true"' : '' ) . '>' . esc_html( $t->name ) . ' <small>' . (int) $t->count . '</small></a>';
	}
	echo '</nav>';
}

/** The facts beside a project. */
function yw_pf_facts() {
	$url   = yw_pf( 'url' );
	$code  = yw_pf( 'code' );
	$plats = yw_pf_platforms();
	$rows  = array_filter( array( 'Role' => yw_pf( 'role' ), 'Period' => yw_pf_when() ) );
	echo '<aside class="pj-a">';
	if ( $url || $code ) {
		echo '<p class="pj-go">';
		if ( $url ) {
			echo '<a class="btn" href="' . esc_url( $url ) . '" rel="noopener">' . esc_html( yw_t( 'Visit the product' ) ) . '</a>';
		}
		if ( $code ) {
			echo '<a class="btn btn-2" href="' . esc_url( $code ) . '" rel="noopener">' . esc_html( yw_t( 'Source code' ) ) . '</a>';
		}
		echo '</p>';
	}
	echo '<dl>';
	foreach ( $rows as $k => $val ) {
		echo '<div><dt>' . esc_html( yw_t( $k ) ) . '</dt><dd>' . esc_html( $val ) . '</dd></div>';
	}
	if ( $plats ) {
		$l = array();
		foreach ( $plats as $t ) {
			$l[] = '<a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
		}
		echo '<div><dt>' . esc_html( yw_t( 'Platform' ) ) . '</dt><dd>' . implode( ', ', $l ) . '</dd></div>'; // phpcs:ignore -- escaped above.
	}
	$stack = yw_pf_stack();
	if ( $stack ) {
		echo '<div><dt>' . esc_html( yw_t( 'Built with' ) ) . '</dt><dd><ul class="chips">';
		foreach ( $stack as $s ) {
			echo '<li>' . esc_html( $s ) . '</li>';
		}
		echo '</ul></dd></div>';
	}
	echo '</dl>';
	if ( ! empty( $GLOBALS['yw_toc_items'] ) ) {
		yw_toc( $GLOBALS['yw_toc_items'] );
	}
	echo '</aside>';
}

/* ---------- Screenshots: a row of images, a gallery or a slideshow becomes one tidy grid ---------- */
function yw_shots( $html ) {
	$out = '';
	if ( preg_match_all( '#<img\b[^>]*>#i', $html, $m ) ) {
		foreach ( $m[0] as $img ) {
			// Leftovers of uploads that never finished point to an address inside the author's browser.
			if ( preg_match( '#\ssrc=["\'](?:https?:)?//#i', $img ) ) {
				$out .= '<figure>' . $img . '</figure>';
			}
		}
	}
	return $out ? '<div class="shots">' . $out . '</div>' : '';
}
foreach ( array( 'jetpack/slideshow', 'core/gallery' ) as $yw_block ) {
	add_filter( 'render_block_' . $yw_block, function ( $html ) {
		return is_singular( 'portfolio' ) ? yw_shots( $html ) : $html;
	}, 20 );
}
add_filter( 'the_content', function ( $html ) {
	if ( ! is_singular( 'portfolio' ) || ! in_the_loop() || ! is_main_query() ) {
		return $html;
	}
	// The video at the top is not shown a second time in the text.
	$v = yw_video();
	if ( $v && 'file' !== $v['type'] ) {
		$id  = preg_quote( basename( $v['embed'] ), '#' );
		$new = preg_replace( '#<figure class="wp-block-embed[^>]*>(?:(?!</figure>).)*[/=]' . $id . '\b(?:(?!</figure>).)*</figure>#s', '', $html );
		$html = null === $new ? $html : $new;
	}
	// A line that is only bold text is meant as a heading; headings without text are leftovers.
	$new  = preg_replace( array( '#<p[^>]*><strong>([^<]{2,60}?)\s*:?\s*</strong>\s*:?\s*</p>#u', '#<h([2-4])[^>]*>(?:\s|&nbsp;)*</h\1>#u' ), array( '<h2>$1</h2>', '' ), $html );
	$html = null === $new ? $html : $new;
	$new = preg_replace_callback( '#(?:<figure class="wp-block-image[^"]*"[^>]*>(?:(?!</figure>|<figcaption).)*</figure>\s*){2,}#s', function ( $m ) {
		return yw_shots( $m[0] );
	}, $html );
	return null === $new ? $html : $new;
}, 18 );

/** Filter in place, without loading a page. */
function yw_pf_js() {
	if ( ! yw_pf_is_list() ) {
		return '';
	}
	return "var P=I('yw-pf');if(P&&P.dataset.all!=null)P.onclick=function(e){var a=e.target.closest('a');if(!a||e.ctrlKey||e.metaKey||e.shiftKey)return;e.preventDefault();var f=a.dataset.f;P.querySelectorAll('a').forEach(function(x){x===a?x.setAttribute('aria-current','true'):x.removeAttribute('aria-current')});d.querySelectorAll('.pf').forEach(function(u){var n=0;[].forEach.call(u.children,function(c){var s=!f||(' '+c.dataset.f+' ').indexOf(' '+f+' ')>-1;c.hidden=!s;if(s)n++});u.hidden=!n;var t=u.previousElementSibling;if(t&&t.tagName=='H2')t.hidden=!n})};";
}

/* ---------- Editing ---------- */
add_action( 'add_meta_boxes_portfolio', function () {
	add_meta_box( 'yw_pf', 'Project details', function ( $post ) {
		wp_nonce_field( 'yw_pf', 'yw_pf_nonce' );
		echo '<table class="form-table" role="presentation">';
		foreach ( yw_pf_fields() as $k => $l ) {
			echo '<tr><th scope="row"><label for="yw_pf_' . esc_attr( $k ) . '">' . esc_html( $l[0] ) . '</label></th><td><input type="' . ( 'url' === $k || 'code' === $k ? 'url' : 'text' ) . '" class="large-text" id="yw_pf_' . esc_attr( $k ) . '" name="yw_pf[' . esc_attr( $k ) . ']" value="' . esc_attr( yw_pf( $k, $post ) ) . '" placeholder="' . esc_attr( $l[1] ) . '"></td></tr>';
		}
		echo '<tr><th scope="row">Selected work</th><td><label><input type="checkbox" name="yw_pf[star]" value="1"' . checked( (bool) get_post_meta( $post->ID, 'yw_pf_star', true ), true, false ) . '> Show large at the top of the portfolio</label></td></tr></table>';
		echo '<p class="description">The summary on the card is the excerpt. The cover is the featured image; a featured video plays on the project page.</p>';
	}, 'portfolio', 'normal', 'high' );
} );
add_action( 'save_post_portfolio', function ( $id ) {
	if ( ! isset( $_POST['yw_pf_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['yw_pf_nonce'] ), 'yw_pf' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$in = isset( $_POST['yw_pf'] ) && is_array( $_POST['yw_pf'] ) ? wp_unslash( $_POST['yw_pf'] ) : array(); // phpcs:ignore -- cleaned below.
	foreach ( array_keys( yw_pf_fields() ) as $k ) {
		$v = yw_pf_clean( $k, isset( $in[ $k ] ) ? $in[ $k ] : '' );
		if ( '' === $v ) {
			delete_post_meta( $id, 'yw_pf_' . $k );
		} else {
			update_post_meta( $id, 'yw_pf_' . $k, wp_slash( $v ) );
		}
	}
	update_post_meta( $id, 'yw_pf_star', empty( $in['star'] ) ? 0 : 1 );
} );
