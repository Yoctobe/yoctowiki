<?php
/**
 * Built-in SEO markup. Steps aside when an SEO plugin is active, so nothing is duplicated.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_has_seo_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SLIM_SEO_VER' );
}

function yw_description() {
	if ( is_post_type_archive( 'portfolio' ) ) {
		$d = yw_pf_intro();
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		$d    = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_strip_all_tags( strip_shortcodes( yw_tex_plain( $post->post_content, true ) ) );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$d = term_description();
	} else {
		$d = get_bloginfo( 'description' );
	}
	$d = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $d ) ) );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $d ) > 158 ) {
		$d = rtrim( mb_substr( $d, 0, 155 ) ) . '…';
	}
	return $d;
}

/** Yoast leaves the description out when none was written. Use the summary or the first lines instead. */
add_filter( 'wpseo_metadesc', function ( $d ) {
	return trim( (string) $d ) || is_admin() || is_404() || is_search() ? $d : yw_description();
} );

add_action( 'wp_head', function () {
	if ( yw_has_seo_plugin() ) {
		return;
	}
	$desc  = yw_description();
	$title = wp_get_document_title();
	$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
	$img   = '';
	if ( is_singular() && has_post_thumbnail() ) {
		$img = get_the_post_thumbnail_url( null, 'large' );
	} elseif ( get_site_icon_url( 512 ) ) {
		$img = get_site_icon_url( 512 );
	}
	if ( $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	if ( is_search() || is_404() ) {
		echo '<meta name="robots" content="noindex,follow">' . "\n";
	} else {
		echo '<meta name="robots" content="max-image-preview:large,max-snippet:-1">' . "\n";
	}
	$og = array(
		'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
		'og:title'       => $title,
		'og:description' => $desc,
		'og:url'         => $url,
		'og:site_name'   => get_bloginfo( 'name' ),
		'og:locale'      => get_locale(),
		'og:image'       => $img,
	);
	foreach ( $og as $k => $v ) {
		if ( $v ) {
			echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '">' . "\n";
		}
	}
	echo '<meta name="twitter:card" content="' . ( $img ? 'summary_large_image' : 'summary' ) . '">' . "\n";

	$graph = array();
	$site  = array(
		'@type' => 'WebSite',
		'@id'   => home_url( '/#website' ),
		'url'   => yw_home(),
		'name'  => get_bloginfo( 'name' ),
		'description' => get_bloginfo( 'description' ),
		'inLanguage'  => get_bloginfo( 'language' ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => add_query_arg( 's', '{search_term_string}', yw_home() ),
			'query-input' => 'required name=search_term_string',
		),
	);
	$graph[] = $site;
	$org     = array( '@type' => 'Organization', '@id' => home_url( '/#organization' ), 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) );
	if ( yw_social_set()['same'] && yw_social_rows() ) {
		$org['sameAs'] = array_column( array_values( yw_social_rows() ), 2 );
	}
	if ( is_singular( 'post' ) ) {
		$post    = get_queried_object();
		$article = array(
			'@type'            => 'Article',
			'@id'              => get_permalink() . '#article',
			'headline'         => get_the_title(),
			'description'      => $desc,
			'datePublished'    => get_the_date( 'c' ),
			'dateModified'     => get_the_modified_date( 'c' ),
			'mainEntityOfPage' => get_permalink(),
			'inLanguage'       => get_bloginfo( 'language' ),
			'wordCount'        => str_word_count( wp_strip_all_tags( $post->post_content ) ),
			'author'           => array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ), 'url' => get_author_posts_url( $post->post_author ) ),
			'publisher'        => $org,
			'isPartOf'         => array( '@id' => home_url( '/#website' ) ),
		);
		if ( $img ) {
			$article['image'] = $img;
		}
		$graph[] = $article;
	}
	if ( ! is_front_page() ) {
		$list = array();
		foreach ( yw_breadcrumb_items() as $i => $it ) {
			$el = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $it[0] );
			if ( $it[1] ) {
				$el['item'] = $it[1];
			}
			$list[] = $el;
		}
		$graph[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $list );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
}, 6 );
