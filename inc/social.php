<?php
/**
 * Social profiles with follower counts (Appearance > Social profiles).
 *
 * Counts are fetched in the background twice a day and stored, so visitors never wait for, or get
 * tracked by, a social network. When a network does not answer, the last known number stays.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const YW_GRAPH = 'https://graph.facebook.com/v26.0/';

function yw_social_networks() {
	static $n = null;
	if ( null === $n ) {
		$n = require get_template_directory() . '/inc/social-icons.php';
	}
	return $n;
}

/** Your profiles, filled in from the start for the bundled brands. */
function yw_social_defaults() {
	$p = 'default' === yw_preset() ? array() : array(
		'facebook' => array( 'https://www.facebook.com/yoctobe/', 2026 ),
		'youtube'  => array( 'https://www.youtube.com/@yoctobe', 93 ),
		'linkedin' => array( 'https://www.linkedin.com/company/yoctobe', 0 ),
		'x'        => array( 'https://x.com/yoctobe', 0 ),
		'tiktok'   => array( 'https://www.tiktok.com/@yoctobe', 0 ),
	);
	return array( 'p' => $p, 'places' => array( 'foot', 'side' ), 'min' => 1, 'same' => 0 );
}

function yw_social_set() {
	return wp_parse_args( (array) get_option( 'yw_social', array() ), yw_social_defaults() );
}

/** Keys for the automatic counters. The Yoctobe page ID is known, so only a token is missing. */
function yw_social_keys() {
	$k = (array) get_option( 'yw_social_keys', array() );
	if ( ! isset( $k['page'] ) && 'default' !== yw_preset() ) {
		$k['page'] = '445561015616678';
	}
	return $k;
}

/** 2026 becomes 2K, 12345 becomes 12.3K. */
function yw_short_number( $n ) {
	$fr = 0 === strpos( determine_locale(), 'fr' );
	foreach ( array( array( 1000000, 'M' ), array( 1000, 'K' ) ) as $u ) {
		if ( $n >= $u[0] ) {
			$v = floor( $n / $u[0] * 10 ) / 10;
			$s = $v >= 100 || floor( $v ) == $v ? (string) floor( $v ) : (string) $v; // phpcs:ignore
			return $fr ? str_replace( '.', ',', $s ) . "\xc2\xa0" . ( 'K' === $u[1] ? 'k' : 'M' ) : $s . $u[1];
		}
	}
	return (string) $n;
}

/** Rows to show: network, name, icon path, link, count (0 = no counter). */
function yw_social_rows() {
	$o    = yw_social_set();
	$live = (array) get_option( 'yw_social_live', array() );
	$rows = array();
	foreach ( yw_social_networks() as $k => $n ) {
		if ( empty( $o['p'][ $k ][0] ) ) {
			continue;
		}
		$count      = isset( $live[ $k ][0] ) ? (int) $live[ $k ][0] : (int) $o['p'][ $k ][1];
		$rows[ $k ] = array( $n[0], $n[1], $o['p'][ $k ][0], $count >= max( 1, (int) $o['min'] ) ? $count : 0 );
	}
	return $rows;
}

function yw_social_html( $title = '' ) {
	$rows = yw_social_rows();
	if ( ! $rows ) {
		return '';
	}
	$o    = yw_social_set();
	$html = '<div class="soc">' . ( $title ? '<p class="soc-t">' . esc_html( $title ) . '</p>' : '' ) . '<ul>';
	foreach ( $rows as $k => $r ) {
		$label = $r[0] . ( $r[3] ? ', ' . sprintf( yw_t( '%s followers' ), number_format_i18n( $r[3] ) ) : '' );
		$html .= '<li><a href="' . esc_url( $r[2] ) . '" rel="' . ( $o['same'] ? 'me ' : '' ) . 'noopener" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">'
			. '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . esc_attr( $r[1] ) . '"/></svg>'
			. ( $r[3] ? '<span>' . esc_html( yw_short_number( $r[3] ) ) . '</span>' : '' ) . '</a></li>';
	}
	return $html . '</ul></div>';
}

/** Prints the profiles in "foot", "side" or "end" when that place is ticked. */
function yw_social( $place, $title = '' ) {
	if ( in_array( $place, (array) yw_social_set()['places'], true ) ) {
		echo yw_social_html( $title ); // phpcs:ignore -- escaped above.
	}
}
add_shortcode( 'social', function () {
	return yw_social_html();
} );

/* ---------- Fetching the counts ---------- */
function yw_social_json( $url, $headers = array() ) {
	// Keys travel in headers, not in the address, so they do not end up in logs. No redirects: nobody else gets them.
	$r = wp_safe_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 200000, 'headers' => $headers + array( 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $r ) ) {
		return 'No answer from the network.';
	}
	$j = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $r ) || ! is_array( $j ) ) {
		$m = isset( $j['error']['message'] ) ? $j['error']['message'] : ( isset( $j['message'] ) ? $j['message'] : 'Error ' . wp_remote_retrieve_response_code( $r ) );
		return is_string( $m ) ? substr( sanitize_text_field( $m ), 0, 160 ) : 'Unexpected answer.';
	}
	return $j;
}

/** Can this network be counted automatically with what has been filled in? */
function yw_social_auto( $k, $o, $keys ) {
	if ( empty( $o['p'][ $k ][0] ) ) {
		return false;
	}
	if ( in_array( $k, array( 'github', 'bluesky', 'mastodon' ), true ) ) {
		return true;
	}
	if ( 'youtube' === $k ) {
		return ! empty( $keys['youtube'] );
	}
	return in_array( $k, array( 'facebook', 'instagram' ), true ) && ! empty( $keys['meta'] ) && ! empty( $keys['page'] );
}

function yw_social_refresh() {
	$o    = yw_social_set();
	$keys = yw_social_keys();
	$live = (array) get_option( 'yw_social_live', array() );
	$meta = null;
	foreach ( array_keys( yw_social_networks() ) as $k ) {
		if ( ! yw_social_auto( $k, $o, $keys ) ) {
			unset( $live[ $k ] );
			continue;
		}
		$url  = $o['p'][ $k ][0];
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$bits = explode( '/', $path );
		$n    = null;
		$err  = 'The answer had no follower count.';
		if ( 'github' === $k ) {
			$j = yw_social_json( 'https://api.github.com/users/' . rawurlencode( $bits[0] ) );
			$n = isset( $j['followers'] ) ? $j['followers'] : null;
		} elseif ( 'bluesky' === $k ) {
			$j = yw_social_json( 'https://public.api.bsky.app/xrpc/app.bsky.actor.getProfile?actor=' . rawurlencode( end( $bits ) ) );
			$n = isset( $j['followersCount'] ) ? $j['followersCount'] : null;
		} elseif ( 'mastodon' === $k ) {
			$j = yw_social_json( 'https://' . wp_parse_url( $url, PHP_URL_HOST ) . '/api/v1/accounts/lookup?acct=' . rawurlencode( ltrim( $bits[0], '@' ) ) );
			$n = isset( $j['followers_count'] ) ? $j['followers_count'] : null;
		} elseif ( 'youtube' === $k ) {
			$who = 'channel' === $bits[0] && isset( $bits[1] ) ? 'id=' . rawurlencode( $bits[1] ) : 'forHandle=' . rawurlencode( ltrim( end( $bits ), '@' ) );
			$j   = yw_social_json( 'https://www.googleapis.com/youtube/v3/channels?part=statistics&' . $who, array( 'X-Goog-Api-Key' => $keys['youtube'] ) );
			if ( isset( $j['items'][0]['statistics'] ) ) {
				$st = $j['items'][0]['statistics'];
				$n  = empty( $st['hiddenSubscriberCount'] ) && isset( $st['subscriberCount'] ) ? $st['subscriberCount'] : null;
				$err = 'The channel hides its subscriber count.';
			} elseif ( is_array( $j ) ) {
				$err = 'Channel not found.';
			}
		} else {
			// One request answers for the Facebook page and the Instagram account linked to it.
			if ( null === $meta ) {
				$meta = yw_social_json( YW_GRAPH . rawurlencode( $keys['page'] ) . '?fields=' . rawurlencode( 'followers_count,instagram_business_account{followers_count}' ), array( 'Authorization' => 'Bearer ' . $keys['meta'] ) );
			}
			$j = $meta;
			$n = 'facebook' === $k ? ( isset( $j['followers_count'] ) ? $j['followers_count'] : null ) : ( isset( $j['instagram_business_account']['followers_count'] ) ? $j['instagram_business_account']['followers_count'] : null );
		}
		if ( is_numeric( $n ) ) {
			$live[ $k ] = array( (int) $n, time(), '' );
		} else {
			$old        = isset( $live[ $k ] ) ? $live[ $k ] : array( null, 0 );
			$live[ $k ] = array( $old[0], $old[1], is_string( $j ) ? $j : $err );
		}
	}
	update_option( 'yw_social_live', $live );
}
add_action( 'yw_social_refresh', 'yw_social_refresh' );
add_action( 'admin_init', function () {
	if ( ! wp_next_scheduled( 'yw_social_refresh' ) ) {
		wp_schedule_event( time() + 60, 'twicedaily', 'yw_social_refresh' );
	}
} );
add_action( 'switch_theme', function () {
	wp_clear_scheduled_hook( 'yw_social_refresh' );
} );

/* ---------- Settings screen ---------- */
add_action( 'admin_menu', function () {
	add_theme_page( 'Social profiles', 'Social profiles', 'manage_options', 'yw-social', 'yw_social_page' );
} );

function yw_social_page() {
	$o    = yw_social_set();
	$keys = yw_social_keys();
	$live = (array) get_option( 'yw_social_live', array() );
	$need = array( 'youtube' => 'Automatic with a YouTube key', 'facebook' => 'Automatic with a Meta token', 'instagram' => 'Automatic with a Meta token (Instagram linked to your page)', 'github' => 'Automatic', 'bluesky' => 'Automatic', 'mastodon' => 'Automatic' );
	echo '<div class="wrap"><h1>Social profiles</h1>';
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
	}
	echo '<p>Fill in the profiles you want to show. Where a network allows it, the count updates by itself twice a day. For the others, type the number.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="yw_social">';
	wp_nonce_field( 'yw_social' );
	echo '<table class="widefat striped" style="max-width:62rem"><thead><tr><th>Network</th><th>Profile link</th><th>Followers</th><th>Counter</th></tr></thead><tbody>';
	foreach ( yw_social_networks() as $k => $n ) {
		$auto = yw_social_auto( $k, $o, $keys );
		$l    = isset( $live[ $k ] ) ? $live[ $k ] : array( null, 0, '' );
		if ( $auto && ! empty( $l[2] ) ) {
			$st = $l[2] . ( null !== $l[0] ? ' Showing the last known number.' : '' );
		} elseif ( $auto ) {
			$st = $l[1] ? 'Updated ' . human_time_diff( $l[1] ) . ' ago' : 'Waiting for the first update';
		} else {
			$st = isset( $need[ $k ] ) ? $need[ $k ] : 'Type the number; the network has no open counter';
		}
		$val = $auto && null !== $l[0] ? $l[0] : ( isset( $o['p'][ $k ][1] ) ? (int) $o['p'][ $k ][1] : 0 );
		echo '<tr><td><label for="yw_u_' . esc_attr( $k ) . '"><strong>' . esc_html( $n[0] ) . '</strong></label></td>'
			. '<td><input type="url" class="large-text" id="yw_u_' . esc_attr( $k ) . '" name="u[' . esc_attr( $k ) . ']" value="' . esc_attr( isset( $o['p'][ $k ][0] ) ? $o['p'][ $k ][0] : '' ) . '" placeholder="https://"></td>'
			. '<td><input type="number" min="0" style="width:8em" name="n[' . esc_attr( $k ) . ']" aria-label="' . esc_attr( $n[0] . ' followers' ) . '" value="' . ( $val ? (int) $val : '' ) . '"' . ( $auto && null !== $l[0] ? ' readonly' : '' ) . '></td><td>' . esc_html( $st ) . '</td></tr>';
	}
	echo '</tbody></table><h2>Automatic counters</h2><table class="form-table" role="presentation">';
	$secret = function ( $k, $label, $help ) use ( $keys ) {
		$has = ! empty( $keys[ $k ] );
		echo '<tr><th scope="row"><label for="yw_k_' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="password" autocomplete="off" class="regular-text" id="yw_k_' . esc_attr( $k ) . '" name="k[' . esc_attr( $k ) . ']" value="" placeholder="' . ( $has ? 'Saved. Leave empty to keep it.' : '' ) . '">'
			. ( $has ? ' <label><input type="checkbox" name="rm[]" value="' . esc_attr( $k ) . '"> Remove</label>' : '' ) . '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
	};
	$secret( 'youtube', 'YouTube key', 'Free: Google Cloud console, enable "YouTube Data API v3", create an API key.' );
	echo '<tr><th scope="row"><label for="yw_page">Facebook page ID</label></th><td><input type="text" inputmode="numeric" class="regular-text" id="yw_page" name="page" value="' . esc_attr( isset( $keys['page'] ) ? $keys['page'] : '' ) . '"><p class="description">Facebook page > About > Page transparency.</p></td></tr>';
	$secret( 'meta', 'Meta page token', 'A long-lived page access token with pages_read_engagement (add instagram_basic for Instagram). Covers Facebook and the Instagram account linked to the page.' );
	echo '</table><h2>Display</h2><table class="form-table" role="presentation"><tr><th scope="row">Show in</th><td>';
	foreach ( array( 'foot' => 'Footer', 'side' => 'Right column of articles (desktop)', 'end' => 'After each article' ) as $k => $l ) {
		echo '<label style="display:block;margin:.3em 0"><input type="checkbox" name="places[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $o['places'], true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	echo '<p class="description">Also available as the "Social profiles" widget and block, and the shortcode [social].</p></td></tr>';
	echo '<tr><th scope="row"><label for="yw_min">Show a number from</label></th><td><input type="number" min="1" class="small-text" id="yw_min" name="min" value="' . (int) $o['min'] . '"> followers<p class="description">Below this, only the icon is shown.</p></td></tr>';
	echo '<tr><th scope="row">Search engines</th><td><label><input type="checkbox" name="same" value="1"' . checked( (bool) $o['same'], true, false ) . '> These profiles belong to this site itself</label><p class="description">Adds them to the site\'s search markup. Leave unticked when they belong to another brand.</p></td></tr></table>';
	submit_button( 'Save and update counts' );
	echo '</form></div>';
}

add_action( 'admin_post_yw_social', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'yw_social' ) ) {
		wp_die( 'Not allowed.' );
	}
	$in  = wp_unslash( $_POST ); // phpcs:ignore -- each value is cleaned below.
	$old = yw_social_set();
	$p   = array();
	foreach ( array_keys( yw_social_networks() ) as $k ) {
		$u = isset( $in['u'][ $k ] ) ? esc_url_raw( trim( (string) $in['u'][ $k ] ), array( 'https', 'http' ) ) : '';
		if ( $u ) {
			$p[ $k ] = array( $u, absint( isset( $in['n'][ $k ] ) ? $in['n'][ $k ] : 0 ) );
		}
	}
	update_option( 'yw_social', array(
		'p'      => $p,
		'places' => array_values( array_intersect( array( 'foot', 'side', 'end' ), isset( $in['places'] ) ? (array) $in['places'] : array() ) ),
		'min'    => max( 1, absint( isset( $in['min'] ) ? $in['min'] : 1 ) ),
		'same'   => empty( $in['same'] ) ? 0 : 1,
	) );
	$keys = yw_social_keys();
	foreach ( array( 'youtube', 'meta' ) as $k ) {
		$v = isset( $in['k'][ $k ] ) ? sanitize_text_field( (string) $in['k'][ $k ] ) : '';
		if ( '' !== $v ) {
			$keys[ $k ] = $v;
		} elseif ( isset( $in['rm'] ) && in_array( $k, (array) $in['rm'], true ) ) {
			unset( $keys[ $k ] );
		}
	}
	$keys['page'] = preg_replace( '/\D/', '', isset( $in['page'] ) ? (string) $in['page'] : '' );
	update_option( 'yw_social_keys', $keys, false ); // Not loaded on normal page views.
	// A changed address starts a fresh count.
	$live = (array) get_option( 'yw_social_live', array() );
	foreach ( array_keys( $live ) as $k ) {
		if ( ! isset( $p[ $k ], $old['p'][ $k ] ) || $p[ $k ][0] !== $old['p'][ $k ][0] ) {
			unset( $live[ $k ] );
		}
	}
	update_option( 'yw_social_live', $live );
	yw_social_refresh();
	wp_safe_redirect( admin_url( 'themes.php?page=yw-social&saved=1' ) );
	exit;
} );
