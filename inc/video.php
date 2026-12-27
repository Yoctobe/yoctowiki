<?php
/**
 * Featured video: a post can carry a video (YouTube, Vimeo or a video file) that takes
 * the place of the featured image. Nothing from the video host loads until the visitor
 * presses play, so page speed is unaffected.
 *
 * Stored in the post meta "yw_video" (also exposed in the REST API).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Only ordinary web addresses. */
function yw_video_clean( $url ) {
	return esc_url_raw( trim( (string) $url ), array( 'https', 'http' ) );
}

/** A field may be changed by whoever may edit that very article, not by every author. */
function yw_meta_auth( $ok, $key, $post_id ) {
	return current_user_can( 'edit_post', $post_id );
}

add_action( 'init', function () {
	foreach ( array( 'post', 'page', 'portfolio' ) as $type ) {
		register_post_meta( $type, 'yw_video', array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'yw_video_clean',
			'auth_callback'     => 'yw_meta_auth',
		) );
	}
} );

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'yw_video', yw_t( 'Featured video' ), 'yw_video_box', array( 'post', 'page', 'portfolio' ), 'side' );
} );

function yw_video_box( $post ) {
	wp_nonce_field( 'yw_video', 'yw_video_nonce' );
	echo '<p><label class="screen-reader-text" for="yw_video_f">' . esc_html( yw_t( 'Featured video' ) ) . '</label>';
	echo '<input type="url" id="yw_video_f" name="yw_video" class="widefat" placeholder="https://www.youtube.com/watch?v=…" value="' . esc_attr( get_post_meta( $post->ID, 'yw_video', true ) ) . '"></p>';
	echo '<p class="description">' . esc_html( yw_t( 'YouTube, Vimeo or .mp4 link. Shown in place of the featured image, which becomes the poster. Add #portrait for a vertical video.' ) ) . '</p>';
}

add_action( 'save_post', function ( $id ) {
	if ( ! isset( $_POST['yw_video_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['yw_video_nonce'] ), 'yw_video' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$url = isset( $_POST['yw_video'] ) ? yw_video_clean( wp_unslash( $_POST['yw_video'] ) ) : '';
	if ( $url ) {
		update_post_meta( $id, 'yw_video', $url );
	} else {
		delete_post_meta( $id, 'yw_video' );
	}
} );

/** Parsed video for a post, or false. */
function yw_video( $post = null ) {
	static $cache = array();
	$post = get_post( $post );
	if ( ! $post ) {
		return false;
	}
	if ( isset( $cache[ $post->ID ] ) ) {
		return $cache[ $post->ID ];
	}
	$url = trim( (string) get_post_meta( $post->ID, 'yw_video', true ) );
	$v   = false;
	if ( $url ) {
		$tall = (bool) preg_match( '~/shorts/|#(?:portrait|vertical)~i', $url );
		if ( preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/|v/))([\w-]{11})~i', $url, $m ) ) {
			$v = array(
				'type'  => 'youtube',
				'url'   => 'https://www.youtube.com/watch?v=' . $m[1],
				'embed' => 'https://www.youtube-nocookie.com/embed/' . $m[1],
				'query' => '?autoplay=1&rel=0&playsinline=1',
				'thumb' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg',
			);
		} elseif ( preg_match( '~vimeo\.com/(?:video/)?(\d+)~i', $url, $m ) ) {
			$v = array(
				'type'  => 'vimeo',
				'url'   => 'https://vimeo.com/' . $m[1],
				'embed' => 'https://player.vimeo.com/video/' . $m[1],
				'query' => '?autoplay=1',
				'thumb' => '',
			);
		} elseif ( preg_match( '~\.(mp4|m4v|mov|webm)(?:[?#].*)?$~i', $url, $m ) ) {
			$v = array(
				'type'  => 'file',
				'url'   => preg_replace( '~#.*$~', '', $url ),
				'embed' => '',
				'query' => '',
				'thumb' => '',
				'mime'  => 'webm' === strtolower( $m[1] ) ? 'video/webm' : 'video/mp4',
			);
		}
		if ( $v ) {
			$v['tall'] = $tall;
		}
	}
	$cache[ $post->ID ] = $v;
	return $v;
}

/** Featured video, or the featured image when the post has no video. */
function yw_lead_media() {
	$v       = yw_video();
	$caption = has_post_thumbnail() ? get_the_post_thumbnail_caption() : '';
	if ( ! $v ) {
		if ( ! has_post_thumbnail() ) {
			return;
		}
		$GLOBALS['yw_has_img'] = true;
		echo '<figure class="lead">';
		$alt = trim( (string) get_post_meta( get_post_thumbnail_id(), '_wp_attachment_image_alt', true ) );
		the_post_thumbnail( 'large', array( 'alt' => $alt ? $alt : get_the_title(), 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => '(min-width:80em) 881px, 100vw' ) );
	} else {
		$GLOBALS['yw_has_video'] = true;
		$img = array( 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => $v['tall'] ? '304px' : '(min-width:80em) 881px, 100vw' );
		echo '<figure class="lead lead-video' . ( $v['tall'] ? ' tall' : '' ) . '">';
		if ( 'file' === $v['type'] ) {
			$poster = has_post_thumbnail() ? get_the_post_thumbnail_url( null, 'large' ) : '';
			echo '<div class="video"><video controls preload="none" playsinline' . ( $poster ? ' poster="' . esc_url( $poster ) . '"' : '' ) . '><source src="' . esc_url( $v['url'] ) . '" type="' . esc_attr( $v['mime'] ) . '"></video></div>';
		} else {
			echo '<a class="video" href="' . esc_url( $v['url'] ) . '" data-embed="' . esc_url( $v['embed'] . $v['query'] ) . '" aria-label="' . esc_attr( sprintf( yw_t( 'Play video: %s' ), get_the_title() ) ) . '" rel="noopener">';
			if ( has_post_thumbnail() ) {
				the_post_thumbnail( 'large', $img );
			} elseif ( $v['thumb'] ) {
				echo '<img src="' . esc_url( $v['thumb'] ) . '" alt="" width="480" height="360" loading="eager" fetchpriority="high" decoding="async">';
			}
			echo '<span class="play" aria-hidden="true"></span></a>';
		}
	}
	if ( $caption ) {
		echo '<figcaption>' . esc_html( $caption ) . '</figcaption>';
	}
	echo '</figure>';
}

/** VideoObject structured data for the featured video. */
add_action( 'wp_head', function () {
	if ( ! is_singular() || defined( 'WPSEO_VIDEO_VERSION' ) ) {
		return;
	}
	$post = get_queried_object();
	$v    = yw_video( $post );
	if ( ! $v ) {
		return;
	}
	$thumb = has_post_thumbnail( $post ) ? get_the_post_thumbnail_url( $post, 'large' ) : $v['thumb'];
	if ( ! $thumb ) {
		return; // Search engines require a thumbnail for video results.
	}
	$desc = yw_description();
	$data = array(
		'@context'     => 'https://schema.org',
		'@type'        => 'VideoObject',
		'name'         => get_the_title( $post ),
		'description'  => $desc ? $desc : get_the_title( $post ),
		'thumbnailUrl' => array( $thumb ),
		'uploadDate'   => get_the_date( 'c', $post ),
	);
	if ( 'file' === $v['type'] ) {
		$data['contentUrl'] = $v['url'];
	} else {
		$data['embedUrl'] = $v['embed'];
	}
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
}, 7 );
