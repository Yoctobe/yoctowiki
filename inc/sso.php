<?php
/**
 * Sign in with WordPress.com only: passwords of this site are refused.
 * WordPress.com does the sign-in (with its own two-step) through Jetpack's free "Secure Sign On".
 *
 * It takes effect only after an administrator has really signed in that way on this site, and only while Jetpack is
 * connected, so nobody is locked out. Way back in: define( 'YW_PASSWORD_LOGIN', true ); in wp-config.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Is WordPress.com sign-in switched on and connected? */
function yw_sso_ready() {
	$m = '\Automattic\Jetpack\Modules';
	$c = '\Automattic\Jetpack\Connection\Manager';
	$s = '\Automattic\Jetpack\Status';
	if ( ! class_exists( $m ) || ! class_exists( $c ) || ! class_exists( $s ) ) {
		return false;
	}
	$s = new $s();
	return ( new $m() )->is_active( 'sso' ) && ( new $c() )->is_connected() && ! $s->is_offline_mode() && ! $s->in_safe_mode();
}

/** Has an administrator, who still is one, come in that way? */
function yw_sso_proven() {
	$id = (int) get_option( 'yw_sso_ok' );
	return $id && user_can( $id, 'manage_options' );
}

/** Are passwords refused right now? */
function yw_wponly() {
	return yw_opt( 'wponly' ) && ! ( defined( 'YW_PASSWORD_LOGIN' ) && YW_PASSWORD_LOGIN ) && yw_sso_proven() && yw_sso_ready();
}

/* The proof: a finished sign-in through WordPress.com by an administrator whose WordPress.com account has two-step on. */
add_action( 'jetpack_sso_handle_login', function ( $user, $data = null ) {
	if ( $user instanceof WP_User && $user->has_cap( 'manage_options' ) && ! empty( $data->two_step_enabled ) && (int) get_option( 'yw_sso_ok' ) !== $user->ID ) {
		update_option( 'yw_sso_ok', $user->ID );
		yw_log( 'login', 'First sign-in through WordPress.com.', $user );
	}
}, 10, 2 );

/* Two-step on WordPress.com is asked for as soon as the option is chosen; the password form goes when the proof is there. */
add_filter( 'jetpack_sso_require_two_step', function ( $on ) {
	return yw_opt( 'wponly' ) ? true : $on;
}, 50 );
add_filter( 'jetpack_remove_login_form', function ( $on ) {
	return yw_wponly() ? true : $on;
}, 50 );

/* The server refuses passwords itself; hiding the form would not stop a robot. Signed-in cookies and Jetpack's own signed
   requests pass, and application passwords have their own switch. */
add_filter( 'authenticate', function ( $user, $name = '', $pass = '' ) {
	if ( ( '' !== (string) $name || '' !== (string) $pass ) && yw_wponly() ) {
		remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
		remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
	}
	return $user;
}, 1, 3 );
add_filter( 'authenticate', function ( $user, $name = '', $pass = '' ) {
	$GLOBALS['yw_signed'] = $user instanceof WP_User; // Someone already proven without a password.
	return $user;
}, 19, 3 );
add_filter( 'authenticate', function ( $user, $name = '', $pass = '' ) {
	if ( ( '' === (string) $name && '' === (string) $pass ) || ! empty( $GLOBALS['yw_signed'] ) || did_action( 'application_password_did_authenticate' ) || ! yw_wponly() ) {
		return $user;
	}
	return new WP_Error( 'yw_wponly', '<strong>Passwords are not accepted here.</strong> Sign in with your WordPress.com account.' );
}, 100, 3 );

/* A new password would open nothing. */
add_filter( 'allow_password_reset', function ( $ok ) {
	return yw_wponly() ? false : $ok;
}, 50 );

/** One line for the Security page: state, title, text. */
function yw_sso_state() {
	$try = '<a href="' . esc_url( add_query_arg( 'action', 'jetpack-sso', wp_login_url() ) ) . '">Sign in through WordPress.com</a>';
	if ( yw_wponly() ) {
		return array( 'ok', 'Only WordPress.com sign-in is accepted', 'Passwords of this site are refused, and your WordPress.com account must have two-step on. Locked out one day? Add <code>define( \'YW_PASSWORD_LOGIN\', true );</code> to wp-config.php.' );
	}
	if ( defined( 'YW_PASSWORD_LOGIN' ) && YW_PASSWORD_LOGIN ) {
		return array( 'warn', 'Passwords are accepted again', 'wp-config.php contains YW_PASSWORD_LOGIN. Remove that line once you are back in.' );
	}
	if ( ! yw_sso_ready() ) {
		return array( 'warn', 'Passwords are still accepted: WordPress.com sign-in is not ready', 'Jetpack has to be connected, with "WordPress.com log in" (Secure Sign On) switched on under Jetpack > Settings > Security.' );
	}
	return array( 'warn', 'Passwords are still accepted: one step left', $try . ' once. When that works, passwords are refused from then on.' );
}
