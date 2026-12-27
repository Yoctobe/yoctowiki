<?php
/**
 * Hardening. Each part has its switch under Appearance > Yoctowiki.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- No code editing in the dashboard ---------- */
if ( yw_opt( 'editor' ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

/* ---------- User names stay private ---------- */
if ( yw_opt( 'users' ) ) {
	add_filter( 'rest_pre_dispatch', function ( $out, $server, $req ) {
		if ( null === $out && preg_match( '#^/wp/v2/users(?:/|$)#i', $req->get_route() ) && ! is_user_logged_in() ) {
			return new WP_Error( 'rest_user_cannot_view', 'Sorry, you are not allowed to list users.', array( 'status' => 401 ) );
		}
		return $out;
	}, 10, 3 );
	// ?author=1 would otherwise be answered with the address that holds the user name.
	add_action( 'parse_request', function ( $wp ) {
		if ( ! is_admin() && ! is_user_logged_in() && ! empty( $wp->query_vars['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	} );
	add_filter( 'wp_sitemaps_add_provider', function ( $p, $name ) {
		return 'users' === $name ? false : $p;
	}, 10, 2 );
	add_filter( 'oembed_response_data', function ( $d ) {
		unset( $d['author_url'] );
		return $d;
	} );
}

/* ---------- One message for every failed login ---------- */
if ( yw_opt( 'login' ) ) {
	add_filter( 'wp_login_errors', function ( $e ) {
		if ( ! is_wp_error( $e ) ) {
			return $e;
		}
		$hit = false;
		foreach ( array( 'invalid_username', 'invalid_email', 'incorrect_password' ) as $code ) {
			if ( $e->get_error_message( $code ) ) {
				$e->remove( $code );
				$hit = true;
			}
		}
		if ( $hit ) {
			$e->add( 'yw_login', '<strong>Error:</strong> ' . ( yw_2fa_used() ? 'The user name, the password or the code is not correct.' : 'The user name or the password is not correct.' ) );
		}
		return $e;
	}, 50 );
}

/* ---------- XML-RPC: password methods and pingbacks off, Jetpack's own signed requests untouched ---------- */
if ( yw_opt( 'xmlrpc' ) ) {
	add_filter( 'xmlrpc_enabled', function ( $on ) {
		return isset( $_GET['for'] ) && 'jetpack' === $_GET['for'] ? $on : false; // phpcs:ignore -- compared only.
	}, 50 );
	add_filter( 'xmlrpc_methods', function ( $m ) {
		unset( $m['pingback.ping'], $m['pingback.extensions.getPingbacks'] );
		return $m;
	}, 5 );
	add_filter( 'wp_headers', function ( $h ) {
		unset( $h['X-Pingback'] );
		return $h;
	} );
	add_filter( 'pre_option_default_pingback_flag', '__return_zero' );
}

/* ---------- Browser protection headers ---------- */
if ( yw_opt( 'headers' ) ) {
	add_filter( 'wp_headers', function ( $h ) {
		$h['X-Content-Type-Options'] = 'nosniff';
		$h['Referrer-Policy']        = 'strict-origin-when-cross-origin';
		if ( is_ssl() ) {
			$h['Strict-Transport-Security'] = 'max-age=31536000';
		}
		$h['Permissions-Policy']     = 'camera=(), microphone=(), geolocation=(), payment=(), usb=()';
		// Embeds of single articles on other WordPress sites are meant to be framed; everything else is not.
		if ( false === strpos( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '', '/embed' ) ) { // phpcs:ignore -- compared only.
			$h['Content-Security-Policy'] = "frame-ancestors 'self' https://wordpress.com https://*.wordpress.com; object-src 'self'; base-uri 'self'";
		}
		return $h;
	}, 50 );
}
