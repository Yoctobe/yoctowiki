<?php
/**
 * Guard: who is at the door (login limits, two-step sign-in), who may become administrator, what may be
 * published (betting and pharmacy spam), and a record of what happened.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Whose request is this? ---------- */

/** Is an address inside a range such as 104.16.0.0/13? */
function yw_in_range( $ip, $range ) {
	list( $net, $bits ) = explode( '/', $range );
	$a = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- false for anything that is not an address.
	$b = inet_pton( $net );
	if ( false === $a || strlen( $a ) !== strlen( $b ) ) {
		return false;
	}
	$full = intdiv( (int) $bits, 8 );
	$rest = (int) $bits % 8;
	if ( substr( $a, 0, $full ) !== substr( $b, 0, $full ) ) {
		return false;
	}
	return ! $rest || ( ord( $a[ $full ] ) >> ( 8 - $rest ) ) === ( ord( $b[ $full ] ) >> ( 8 - $rest ) );
}

/** Did this request really pass through Cloudflare? Anyone can send its headers; only Cloudflare has its addresses. */
function yw_behind_cloudflare() {
	static $is = null;
	if ( null === $is ) {
		$is = false;
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore -- compared only.
		foreach ( explode( ' ', '173.245.48.0/20 103.21.244.0/22 103.22.200.0/22 103.31.4.0/22 141.101.64.0/18 108.162.192.0/18 190.93.240.0/20 188.114.96.0/20 197.234.240.0/22 198.41.128.0/17 162.158.0.0/15 104.16.0.0/13 104.24.0.0/14 172.64.0.0/13 131.0.72.0/22 2400:cb00::/32 2606:4700::/32 2803:f800::/32 2405:b500::/32 2405:8100::/32 2a06:98c0::/29 2c0f:f248::/32' ) as $r ) {
			if ( yw_in_range( $ip, $r ) ) {
				$is = true;
				break;
			}
		}
		// Some hosts already put the visitor's address in REMOTE_ADDR and keep the header as it came.
		if ( ! $is && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && $_SERVER['HTTP_CF_CONNECTING_IP'] === $ip ) { // phpcs:ignore -- compared only.
			$is = true;
		}
	}
	return $is;
}

/** The visitor's address. A header is believed only when a proxy that sets it sent the request. */
function yw_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore -- validated below.
	if ( yw_behind_cloudflare() && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && filter_var( $_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP ) ) { // phpcs:ignore
		return (string) $_SERVER['HTTP_CF_CONNECTING_IP']; // phpcs:ignore
	}
	if ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && filter_var( $ip, FILTER_VALIDATE_IP ) && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		// A proxy on the server's own network added the last address in the list.
		$list = array_map( 'trim', explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) ); // phpcs:ignore
		$last = end( $list );
		if ( filter_var( $last, FILTER_VALIDATE_IP ) ) {
			return $last;
		}
	}
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/* ---------- Record and messages ---------- */
function yw_log( $type, $text, $user = null ) {
	$u    = null === $user ? wp_get_current_user() : $user;
	$log  = (array) get_option( 'yw_log', array() );
	array_unshift( $log, array( time(), $type, wp_strip_all_tags( substr( $text, 0, 400 ) ), $u instanceof WP_User && $u->ID ? $u->user_login : '', wp_doing_cron() ? 'server' : yw_ip() ) );
	update_option( 'yw_log', array_slice( $log, 0, 300 ), false );
}

/** Email to the site's address, at most once an hour for the same kind of event. */
function yw_alert( $kind, $subject, $text ) {
	if ( ! yw_opt( 'alerts' ) || get_transient( 'yw_alert_' . $kind ) ) {
		return;
	}
	set_transient( 'yw_alert_' . $kind, 1, HOUR_IN_SECONDS );
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	wp_mail( get_option( 'admin_email' ), '[' . $host . '] ' . $subject, $text . "\n\nAddress: " . ( wp_doing_cron() ? 'the server itself' : yw_ip() ) . "\nTime: " . wp_date( 'j F Y, H:i' ) . "\n\nSecurity page: " . admin_url( 'admin.php?page=yw-security' ) . "\n\nYou can switch these messages off under Appearance > Yoctowiki." );
}

/* ---------- Login limits ---------- */

/** One counter per address (per network for IPv6). A device that signed in before has its own counter. */
function yw_login_key() {
	if ( yw_known_device() ) {
		return 'yw_try_' . substr( md5( 'device|' . (string) $_COOKIE['yw_device'] ), 0, 20 ); // phpcs:ignore -- hashed only.
	}
	$ip = yw_ip();
	if ( false !== strpos( $ip, ':' ) ) {
		$ip = bin2hex( substr( inet_pton( $ip ), 0, 8 ) );
	}
	return 'yw_try_' . substr( md5( $ip ), 0, 20 );
}

function yw_device_sign( $id, $until ) {
	$u = get_userdata( $id );
	return $u ? hash_hmac( 'sha256', $id . '|' . $until . '|' . substr( $u->user_pass, -12 ), wp_salt( 'auth' ) ) : '';
}

function yw_known_device() {
	$c = isset( $_COOKIE['yw_device'] ) ? explode( '|', (string) $_COOKIE['yw_device'] ) : array(); // phpcs:ignore -- signature checked below.
	return 3 === count( $c ) && (int) $c[1] > time() && hash_equals( yw_device_sign( (int) $c[0], $c[1] ), $c[2] );
}

function yw_login_blocked() {
	$t = get_transient( yw_login_key() );
	return is_array( $t ) && $t[1] > time() ? $t[1] - time() : 0;
}

if ( yw_opt( 'limit' ) ) {
	/** Five wrong tries: 15 minutes. Again: an hour. After that: a day. */
	$yw_miss = function () {
		$k = yw_login_key();
		$t = get_transient( $k );
		$t = is_array( $t ) ? $t : array( 0, 0, 0 ); // Tries, blocked until, times blocked.
		if ( $t[1] > time() ) {
			return;
		}
		if ( ++$t[0] >= 5 ) {
			$wait = array( 15 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, DAY_IN_SECONDS );
			$t    = array( 0, time() + $wait[ min( 2, $t[2] ) ], $t[2] + 1 );
			yw_log( 'lock', 'Too many wrong logins: this address has to wait ' . human_time_diff( time(), $t[1] ) . '.', false );
		}
		set_transient( $k, $t, 2 * DAY_IN_SECONDS );
	};
	add_action( 'wp_login_failed', function ( $name, $err = null ) use ( $yw_miss ) {
		if ( ! ( $err instanceof WP_Error && $err->get_error_message( 'yw_locked' ) ) ) {
			$yw_miss();
		}
	}, 10, 2 );
	add_action( 'application_password_failed_authentication', $yw_miss );
	add_filter( 'authenticate', function ( $user, $name = '', $pass = '' ) {
		$wait = '' !== (string) $name || '' !== (string) $pass ? yw_login_blocked() : 0;
		return $wait ? new WP_Error( 'yw_locked', '<strong>Too many wrong tries.</strong> Please wait ' . esc_html( human_time_diff( time(), time() + $wait ) ) . ' and try again.' ) : $user;
	}, 95, 3 );
}

add_action( 'wp_login', function ( $login, $user = null ) {
	if ( ! $user instanceof WP_User ) {
		return;
	}
	if ( yw_opt( 'limit' ) ) {
		delete_transient( yw_login_key() );
		$until = time() + 90 * DAY_IN_SECONDS;
		$known = yw_known_device();
		if ( ! headers_sent() ) {
			setcookie( 'yw_device', $user->ID . '|' . $until . '|' . yw_device_sign( $user->ID, (string) $until ), array( 'expires' => $until, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => (string) COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		}
	} else {
		$known = true;
	}
	if ( $user->has_cap( 'edit_others_posts' ) ) {
		yw_log( 'login', 'Signed in' . ( $known ? '.' : ' from a new device.' ), $user );
		if ( ! $known ) {
			yw_alert( 'login' . $user->ID, 'Sign-in from a new device: ' . $user->user_login, 'The account "' . $user->user_login . "\" signed in from a device that was not used before.\n\nIf that was not you, change the password and press \"Sign everyone out\" on the Security page." );
		}
	}
}, 10, 2 );

/* ---------- Two-step sign-in with an authenticator app (RFC 6238) ---------- */
function yw_b32( $bin ) {
	$a   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$s   = '';
	$out = '';
	foreach ( str_split( $bin ) as $c ) {
		$s .= str_pad( decbin( ord( $c ) ), 8, '0', STR_PAD_LEFT );
	}
	foreach ( str_split( $s, 5 ) as $p ) {
		$out .= $a[ bindec( str_pad( $p, 5, '0' ) ) ];
	}
	return $out;
}

function yw_unb32( $s ) {
	$bits = '';
	foreach ( str_split( $s ) as $c ) {
		$bits .= str_pad( decbin( (int) strpos( 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c ) ), 5, '0', STR_PAD_LEFT );
	}
	$out = '';
	foreach ( str_split( $bits, 8 ) as $b ) {
		$out .= 8 === strlen( $b ) ? chr( bindec( $b ) ) : '';
	}
	return $out;
}

function yw_totp( $secret, $slot ) {
	$h = hash_hmac( 'sha1', pack( 'J', $slot ), yw_unb32( $secret ), true );
	$o = ord( $h[19] ) & 15;
	return str_pad( (string) ( ( unpack( 'N', substr( $h, $o, 4 ) )[1] & 0x7fffffff ) % 1000000 ), 6, '0', STR_PAD_LEFT );
}

/** The time slot a code belongs to (one before and one after are allowed), or 0. */
function yw_totp_slot( $secret, $code ) {
	$now = (int) floor( time() / 30 );
	foreach ( array( 0, -1, 1 ) as $d ) {
		if ( hash_equals( yw_totp( $secret, $now + $d ), $code ) ) {
			return $now + $d;
		}
	}
	return 0;
}

function yw_2fa( $id ) {
	return (string) get_user_meta( $id, 'yw_2fa', true );
}

/** Check a code from the app, or one of the spare codes. Each works once. */
function yw_2fa_check( $id, $code ) {
	$code = strtolower( preg_replace( '/[^0-9a-z]/i', '', $code ) );
	if ( preg_match( '/^\d{6}$/', $code ) ) {
		$slot = yw_totp_slot( yw_2fa( $id ), $code );
		if ( $slot && $slot > (int) get_user_meta( $id, 'yw_2fa_last', true ) ) {
			update_user_meta( $id, 'yw_2fa_last', $slot );
			return true;
		}
		return false;
	}
	$spare = (array) get_user_meta( $id, 'yw_2fa_spare', true );
	$h     = hash_hmac( 'sha256', $code, 'yw-spare|' . $id );
	if ( 10 === strlen( $code ) && in_array( $h, $spare, true ) ) {
		update_user_meta( $id, 'yw_2fa_spare', array_values( array_diff( $spare, array( $h ) ) ) );
		return true;
	}
	return false;
}

function yw_2fa_off() {
	return defined( 'YW_NO_2FA' ) && YW_NO_2FA;
}

/** Is there anyone who uses it? Then the login form asks for the code. */
function yw_2fa_used() {
	return ! yw_2fa_off() && (bool) get_option( 'yw_2fa_used' );
}

add_action( 'login_form', function () {
	if ( yw_2fa_used() && ! yw_wponly() ) {
		echo '<p><label for="yw_code">Code from your authenticator app</label><input type="text" name="yw_code" id="yw_code" class="input" size="20" inputmode="text" autocomplete="one-time-code" autocapitalize="off"><span class="description" style="display:block;margin:-10px 0 16px">Leave empty if you have not set one up. A spare code works too.</span></p>';
	}
} );

add_filter( 'authenticate', function ( $user, $name = '', $pass = '' ) {
	// Nothing typed: someone who is already signed in opened the login page.
	// Application passwords are separate keys for programs; they have their own switch.
	if ( ! $user instanceof WP_User || ( '' === (string) $name && '' === (string) $pass ) || ( yw_opt( 'limit' ) && yw_login_blocked() ) || yw_2fa_off() || '' === yw_2fa( $user->ID ) || did_action( 'application_password_did_authenticate' ) ) {
		return $user;
	}
	$code = isset( $_POST['yw_code'] ) ? (string) wp_unslash( $_POST['yw_code'] ) : ''; // phpcs:ignore -- compared only; the login form has no nonce.
	return yw_2fa_check( $user->ID, $code ) ? $user : new WP_Error( 'incorrect_password', '<strong>Error:</strong> The user name, the password or the code is not correct.' );
}, 90, 3 );

/* Set it up: on your own profile. */
add_action( 'show_user_profile', function ( $user ) {
	if ( yw_wponly() ) {
		echo '<h2 id="yw-2fa">Two-step sign-in</h2><p>This site accepts only your WordPress.com sign-in, so the two-step of your WordPress.com account protects it. Nothing to set up here.</p>';
		return;
	}
	echo '<h2 id="yw-2fa">Two-step sign-in</h2>';
	$codes = get_transient( 'yw_2fa_new_' . $user->ID );
	if ( $codes ) {
		delete_transient( 'yw_2fa_new_' . $user->ID );
		echo '<div class="notice notice-success inline"><p><strong>Two-step sign-in is on.</strong> Keep these spare codes somewhere safe, not on this computer. Each works once if you lose your phone. They are shown only now:</p><p><code style="font-size:15px;line-height:2">' . implode( '</code> &nbsp; <code style="font-size:15px;line-height:2">', array_map( 'esc_html', $codes ) ) . '</code></p></div>';
	}
	wp_nonce_field( 'yw_2fa', 'yw_2fa_nonce', false );
	echo '<table class="form-table" role="presentation"><tr><th scope="row">Authenticator app</th><td>';
	if ( yw_2fa( $user->ID ) ) {
		echo '<p><strong style="color:#00763d">On.</strong> ' . count( array_filter( (array) get_user_meta( $user->ID, 'yw_2fa_spare', true ) ) ) . ' spare codes left.</p><p><label><input type="checkbox" name="yw_2fa_stop" value="1"> Turn it off</label> &nbsp; <label>Current code <input type="text" name="yw_2fa_code" size="10" autocomplete="off"></label></p>';
	} else {
		$new = (string) get_user_meta( $user->ID, 'yw_2fa_try', true );
		if ( ! $new ) {
			$new = yw_b32( random_bytes( 20 ) );
			update_user_meta( $user->ID, 'yw_2fa_try', $new );
		}
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri  = 'otpauth://totp/' . rawurlencode( $site . ':' . $user->user_login ) . '?secret=' . $new . '&issuer=' . rawurlencode( $site );
		echo '<p>With this on, a stolen password is not enough to get in. Scan the picture with an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…), type the 6 digits it shows, then press Update Profile.</p><div id="yw-qr" data-uri="' . esc_attr( $uri ) . '" style="width:190px;height:190px;margin:12px 0;background:#fff"></div><p>No camera? Type this key in the app: <code>' . esc_html( trim( chunk_split( $new, 4, ' ' ) ) ) . '</code></p><p><label>The 6 digits <input type="text" name="yw_2fa_code" size="10" inputmode="numeric" autocomplete="off"></label></p>';
		echo '<script src="' . esc_url( get_template_directory_uri() . '/assets/qr.js?ver=' . YW_VER ) . '"></script><script>(function(){var e=document.getElementById("yw-qr"),q=qrcode(0,"M");q.addData(e.dataset.uri);q.make();e.innerHTML=q.createSvgTag({cellSize:4,margin:8,scalable:true})})()</script>'; // phpcs:ignore WordPress.WP.EnqueuedResources
	}
	echo '</td></tr></table>';
}, 1 );

add_action( 'personal_options_update', function ( $id ) {
	if ( (int) $id !== get_current_user_id() || ! isset( $_POST['yw_2fa_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['yw_2fa_nonce'] ), 'yw_2fa' ) ) {
		return;
	}
	$code = isset( $_POST['yw_2fa_code'] ) ? preg_replace( '/[^0-9a-zA-Z]/', '', (string) wp_unslash( $_POST['yw_2fa_code'] ) ) : ''; // phpcs:ignore -- cleaned here.
	$fail = function () {
		add_action( 'user_profile_update_errors', function ( $e ) {
			$e->add( 'yw_2fa', '<strong>Two-step sign-in:</strong> that code is not correct. Check that the clock of your phone is set automatically, then type the newest code.' );
		} );
	};
	if ( yw_2fa( $id ) ) {
		if ( ! empty( $_POST['yw_2fa_stop'] ) ) {
			yw_2fa_check( $id, $code ) ? yw_2fa_remove( $id ) : $fail();
		}
		return;
	}
	if ( '' === $code ) {
		return;
	}
	$secret = (string) get_user_meta( $id, 'yw_2fa_try', true );
	$slot   = $secret ? yw_totp_slot( $secret, $code ) : 0;
	if ( ! $slot ) {
		$fail();
		return;
	}
	$codes = array();
	for ( $i = 0; $i < 8; $i++ ) {
		$codes[] = strtolower( substr( yw_b32( random_bytes( 8 ) ), 0, 10 ) );
	}
	update_user_meta( $id, 'yw_2fa_spare', array_map( function ( $c ) use ( $id ) {
		return hash_hmac( 'sha256', $c, 'yw-spare|' . $id );
	}, $codes ) );
	update_user_meta( $id, 'yw_2fa_last', $slot );
	update_user_meta( $id, 'yw_2fa', $secret );
	delete_user_meta( $id, 'yw_2fa_try' );
	update_option( 'yw_2fa_used', 1 );
	set_transient( 'yw_2fa_new_' . $id, $codes, 10 * MINUTE_IN_SECONDS );
	yw_log( 'two-step', 'Turned on two-step sign-in.' );
} );

function yw_2fa_remove( $id ) {
	foreach ( array( 'yw_2fa', 'yw_2fa_spare', 'yw_2fa_last', 'yw_2fa_try' ) as $k ) {
		delete_user_meta( $id, $k );
	}
	if ( ! get_users( array( 'meta_key' => 'yw_2fa', 'number' => 1, 'fields' => 'ID' ) ) ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		delete_option( 'yw_2fa_used' );
	}
	$u = get_userdata( $id );
	yw_log( 'two-step', 'Two-step sign-in was turned off for ' . ( $u ? $u->user_login : $id ) . '.' );
	yw_alert( '2fa' . $id, 'Two-step sign-in was turned off', 'Two-step sign-in was turned off for the account "' . ( $u ? $u->user_login : $id ) . '".' );
}

/* An administrator can help someone who lost the phone and the spare codes. */
add_action( 'edit_user_profile', function ( $user ) {
	if ( yw_2fa( $user->ID ) && current_user_can( 'manage_options' ) ) {
		wp_nonce_field( 'yw_2fa_other', 'yw_2fa_other', false );
		echo '<h2>Two-step sign-in</h2><p><label><input type="checkbox" name="yw_2fa_reset" value="1"> Turn it off for this person (lost phone)</label></p>';
	}
} );
add_action( 'edit_user_profile_update', function ( $id ) {
	if ( ! empty( $_POST['yw_2fa_reset'] ) && isset( $_POST['yw_2fa_other'] ) && wp_verify_nonce( sanitize_key( $_POST['yw_2fa_other'] ), 'yw_2fa_other' ) && current_user_can( 'manage_options' ) && current_user_can( 'edit_user', $id ) ) {
		yw_2fa_remove( (int) $id );
	}
} );

/* ---------- Keys for programs ---------- */
if ( yw_opt( 'apppw' ) ) {
	add_filter( 'wp_is_application_passwords_available', '__return_false', 99 );
}

/* ---------- Nobody becomes administrator behind your back ---------- */

/** Roles that may change settings or install code. */
function yw_strong_role( $role ) {
	$r = get_role( $role );
	return $r && array_intersect( array( 'manage_options', 'install_plugins', 'edit_plugins', 'edit_themes', 'promote_users', 'create_users' ), array_keys( array_filter( $r->capabilities ) ) );
}

function yw_role_guard( $id, $role ) {
	static $busy = false;
	if ( $busy || ! $role || ! yw_strong_role( $role ) || wp_installing() || is_multisite() ) {
		return;
	}
	$u    = new WP_User( $id );
	$cli  = defined( 'WP_CLI' ) && WP_CLI;
	$good = $cli || current_user_can( 'promote_users' );
	if ( ! $good && yw_opt( 'admins' ) ) {
		$busy = true;
		$u->set_role( 'subscriber' );
		$busy = false;
	}
	static $told = array();
	if ( isset( $told[ $id . $role . (int) $good ] ) ) {
		return; // WordPress announces one change up to three times.
	}
	$told[ $id . $role . (int) $good ] = 1;
	yw_log( 'account', ( $good ? 'Made ' : 'Something tried to make ' ) . '"' . $u->user_login . '" ' . $role . ( $good ? '.' : ' without an administrator being signed in.' . ( yw_opt( 'admins' ) ? ' Refused.' : '' ) ) );
	yw_alert( 'role' . $id, ( $good ? 'New ' : 'Refused: a new ' ) . $role . ': ' . $u->user_login, 'Account: ' . $u->user_login . ' (' . $u->user_email . ")\n\n" . ( $good ? 'If you did not do this yourself, open the Security page now, press "Sign everyone out" and change your password.' : 'This was asked for while no administrator was signed in, which is what hidden code left by an intruder does. Run the check on the Security page.' ) );
}
add_action( 'set_user_role', 'yw_role_guard', 1, 2 );
add_action( 'add_user_role', 'yw_role_guard', 1, 2 );

add_action( 'profile_update', function ( $id, $old = null ) {
	$u = get_userdata( $id );
	if ( ! $u || ! $old || ! $u->has_cap( 'manage_options' ) ) {
		return;
	}
	$what = array_filter( array( $old->user_email !== $u->user_email ? 'email address (now ' . $u->user_email . ')' : '', $old->user_pass !== $u->user_pass ? 'password' : '' ) );
	if ( $what ) {
		yw_log( 'account', 'Changed for the administrator "' . $u->user_login . '": ' . implode( ' and ', $what ) . '.' );
		yw_alert( 'profile' . $id, 'Administrator account changed: ' . $u->user_login, 'Changed: ' . implode( ' and ', $what ) . '.' );
	}
}, 10, 2 );

/* ---------- Only administrators post ---------- */

/** A signed-in administrator, or someone with a shell on the server. */
function yw_boss() {
	return current_user_can( 'manage_options' ) || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_installing();
}

if ( yw_opt( 'closed' ) ) {
	add_filter( 'pre_option_users_can_register', function () {
		return '0';
	}, 99 );

	/** No new accounts, whatever way they are asked for: login page, REST, XML-RPC, a form plugin, hidden code. */
	add_filter( 'wp_pre_insert_user_data', function ( $data, $update ) {
		if ( $update || yw_boss() ) {
			return $data;
		}
		yw_log( 'account', 'Refused a new account: ' . ( isset( $data['user_login'] ) ? $data['user_login'] : '' ) . ' ' . ( isset( $data['user_email'] ) ? $data['user_email'] : '' ) );
		return array(); // WordPress answers "not enough data" and creates nothing.
	}, 99, 2 );

	/** Other accounts keep reading and their profile; every right to write or manage is taken away while this is on. */
	add_filter( 'user_has_cap', function ( $caps ) {
		if ( empty( $caps['manage_options'] ) ) {
			foreach ( $caps as $c => $on ) {
				if ( $on && preg_match( '/^(?:edit|publish|delete|create|upload|moderate|manage|unfiltered|import|export|install|activate|switch|update|list|promote|remove|assign|customize)_|^import$|^export$|^level_[1-9]/', (string) $c ) ) {
					$caps[ $c ] = false;
				}
			}
		}
		return $caps;
	}, 999 );

	/** The last gate: a public text is stored or changed only for an administrator. */
	add_filter( 'wp_insert_post_empty_content', function ( $refuse, $arr ) {
		$type = isset( $arr['post_type'] ) ? (string) $arr['post_type'] : 'post';
		if ( $refuse || yw_boss() || ! is_post_type_viewable( $type ) || 'attachment' === $type ) {
			return $refuse;
		}
		// Scheduled work of a plugin may go on with an existing text (the spam check still reads it), not make a new one.
		if ( wp_doing_cron() && ! empty( $arr['ID'] ) ) {
			return $refuse;
		}
		$title = wp_strip_all_tags( wp_unslash( isset( $arr['post_title'] ) ? (string) $arr['post_title'] : '' ) );
		yw_log( 'spam', 'Refused: "' . $title . '" – only an administrator can post.' );
		yw_alert( 'post', 'A text was refused', "Something other than a signed-in administrator tried to post or change a text:\n\n" . $title . "\n\nNothing was stored." );
		return true;
	}, 99, 2 );
}

/* ---------- What else is worth a line in the record ---------- */
add_action( 'activated_plugin', function ( $p ) {
	yw_log( 'plugin', 'Plugin switched on: ' . $p );
	yw_alert( 'plugin', 'Plugin switched on: ' . dirname( $p ), 'The plugin "' . $p . '" was switched on.' );
} );
add_action( 'deactivated_plugin', function ( $p ) {
	yw_log( 'plugin', 'Plugin switched off: ' . $p );
} );
add_action( 'upgrader_process_complete', function ( $up, $x ) {
	if ( isset( $x['action'], $x['type'] ) && 'install' === $x['action'] && in_array( $x['type'], array( 'plugin', 'theme' ), true ) ) {
		$n = isset( $up->result['destination_name'] ) ? $up->result['destination_name'] : '';
		yw_log( $x['type'], 'Installed: ' . $n );
		yw_alert( 'install', 'New ' . $x['type'] . ' installed: ' . $n, 'A new ' . $x['type'] . ' was installed: ' . $n );
	}
}, 10, 2 );
add_action( 'switch_theme', function ( $n ) {
	yw_log( 'theme', 'Theme changed to: ' . $n );
	yw_alert( 'theme', 'The theme was changed', 'The theme was changed to "' . $n . '". The protection that comes with Yoctowiki is no longer active.' );
} );

/* ---------- Betting and pharmacy spam ---------- */

/**
 * How much a text looks like the spam that intruders publish: 0 for a normal text, 6 or more is held.
 * One mention is not enough: an article on probability may speak of casinos, one on toxicology of sildenafil.
 */
function yw_spam_score( $title, $html ) {
	static $re = null;
	if ( null === $re ) {
		$edge = function ( $words ) {
			return '(?<![\p{L}\p{N}])(?:' . $words . ')(?![\p{L}\p{N}])';
		};
		$re = array(
			// Said only by those who sell it.
			'strong' => '/' . $edge( '(?:online|best|top|live|crypto|bitcoin|new|mobile|real money) casinos?|casinos? (?:online|en ligne|bonus(?:es)?|games?|slots?|sites?|reviews?|login|app|apk|utan|zonder|ohne)|casino\w* bonus|sportsbooks?|bookmakers?|(?:sports?|online|football) betting|slots? (?:gacor|online|machines? online|games?)|gacor|togel|judi (?:online|bola|slot)|situs (?:judi|slot)|bandar (?:judi|togel|bola|q)|sbobet|pkv games?|roulette (?:online|en ligne)|online (?:gambling|roulette|slots?)|free spins?|no deposit bonus|1xbet|1win|mostbet|melbet|betwinner|parimatch|pin[- ]?up (?:bet|casino)|bet365|22bet|mr ?bet|vavada|aviator game|paris sportifs?|machines? à sous en ligne|bonus sans dépôt|tragamonedas|apuestas deportivas|casas? de apuestas|scommesse|bahis\w*|canlı (?:bahis|casino)|kumarhane|deneme bonusu|zakłady bukmacherskie|(?:buy|cheap|order|acheter|kaufen|comprar) (?:generic )?(?:viagra|cialis|levitra|kamagra|tramadol|xanax)|(?:viagra|cialis|levitra|kamagra) (?:online|sans ordonnance|pas cher)|payday loans?|escort (?:girls?|service)|pornhub|xxx videos?|sex (?:cams?|videos?|dolls?)' ) . '|казино|ставки на спорт|букмекер|игровые автоматы|카지노|바카라|토토사이트|슬롯사이트|สล็อต|บาคาร่า|คาสิโน|เว็บพนัน|赌场|博彩|百家乐|オンラインカジノ|كازينو|מהמרים/iu',
			// Also found in honest texts.
			'weak'   => '/' . $edge( 'casinos?|kasino|cassino|casinò|baccarat|blackjack|jackpots?|online poker|poker online|welcome bonus|machines? à sous|slot machines?|kumar|escorts?|porn(?:o)?' ) . '/iu',
		);
	}
	$count = function ( $s, $k ) use ( $re ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
		return preg_match_all( $re[ $k ], function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s ), $m ) ? $m[0] : array();
	};
	$score = $count( $title, 'strong' ) ? 6 : 3 * min( 1, count( $count( $title, 'weak' ) ) );
	if ( '' === (string) $html ) {
		return $score;
	}
	$text   = wp_strip_all_tags( $html );
	$hard   = $count( $text, 'strong' );
	$soft   = $count( $text, 'weak' );
	$score += min( 6, 2 * count( array_unique( $hard ) ) ) + min( 2, max( 0, count( array_unique( $soft ) ) - 1 ) ) + min( 3, (int) floor( count( array_merge( $hard, $soft ) ) / 4 ) );
	$here   = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$links  = 0;
	if ( preg_match_all( '#<a\s[^>]*href\s*=\s*["\']?\s*(?:https?:)?//([^"\'\s>/]+)([^"\'\s>]*)[^>]*>(.*?)</a>#is', $html, $a, PREG_SET_ORDER ) ) {
		foreach ( $a as $x ) {
			$to = str_replace( array( '-', '.', '_', '/' ), ' ', rawurldecode( $x[1] . ' ' . $x[2] ) ) . ' ' . wp_strip_all_tags( $x[3] );
			if ( preg_replace( '/^www\./', '', strtolower( $x[1] ) ) !== $here && ! preg_match( '/(?:^|\.)(?:wikipedia\.org|wiktionary\.org|doi\.org|arxiv\.org|nih\.gov|[a-z]+\.edu|ac\.uk|gov\.uk|gov|who\.int|europa\.eu)$/i', $x[1] ) && ( $count( $to, 'strong' ) || $count( $to, 'weak' ) ) ) {
				$links++;
			}
		}
	}
	$score += 4 * min( 2, $links );
	// A link nobody can see is never there for the reader.
	if ( preg_match( '#<(div|span|p|ul)[^>]*style\s*=\s*["\'][^"\']*(?:display\s*:\s*none|visibility\s*:\s*hidden|(?:left|top|text-indent)\s*:\s*-\d{3,}|font-size\s*:\s*0|height\s*:\s*[01]px)[^>]*>(?:(?!</\1>).)*<a\s[^>]*href\s*=\s*["\']?(?:https?:)?//(?!(?:www\.)?' . preg_quote( $here, '#' ) . ')#is', $html ) ) {
		$score += 6;
	}
	return $score;
}

function yw_spam_watch( $type, $status ) {
	return yw_opt( 'spam' ) && in_array( $status, array( 'publish', 'future', 'private' ), true ) && is_post_type_viewable( $type );
}

/** Keep the refused text, so that nothing is lost when it was meant. */
function yw_spam_hold( $id, $title, $content ) {
	$held = (array) get_option( 'yw_held', array() );
	array_unshift( $held, array( 'key' => wp_generate_password( 12, false ), 'post' => (int) $id, 'title' => (string) $title, 'content' => (string) $content, 'at' => time(), 'by' => wp_get_current_user()->user_login, 'ip' => wp_doing_cron() ? 'server' : yw_ip() ) );
	update_option( 'yw_held', array_slice( $held, 0, 20 ), false );
	yw_log( 'spam', 'Held back: "' . wp_strip_all_tags( $title ) . '" looks like betting or pharmacy spam.' );
	yw_alert( 'spam', 'A text was held back', 'Something tried to publish a text that looks like betting or pharmacy spam:' . "\n\n" . wp_strip_all_tags( $title ) . "\n\nIt is not on the site. If you wrote it yourself, allow it on the Security page. If not, someone else can write on your site: press \"Sign everyone out\" there, change your password and run the check." );
}

/** Whatever way the text comes in: editor, REST, XML-RPC, a plugin or hidden code that calls WordPress. */
add_filter( 'wp_insert_post_data', function ( $data, $arr ) {
	if ( ! empty( $GLOBALS['yw_spam_ok'] ) || ! yw_spam_watch( $data['post_type'], $data['post_status'] ) ) {
		return $data;
	}
	$title = wp_unslash( $data['post_title'] );
	$body  = wp_unslash( $data['post_content'] . ' ' . $data['post_excerpt'] );
	$id    = isset( $arr['ID'] ) ? (int) $arr['ID'] : 0;
	if ( yw_spam_score( $title, $body ) < 6 || ( $id && get_post_meta( $id, '_yw_spam_ok', true ) ) ) {
		return $data;
	}
	$old = $id ? get_post( $id ) : null;
	yw_spam_hold( $id, $title, wp_unslash( $data['post_content'] ) );
	if ( $old && in_array( $old->post_status, array( 'publish', 'future', 'private' ), true ) && yw_spam_score( $old->post_title, $old->post_content ) < 6 ) {
		// A good article stays as it was.
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_name' ) as $f ) {
			$data[ $f ] = wp_slash( $old->$f );
		}
	} else {
		$data['post_status'] = 'pending';
	}
	return $data;
}, 99, 2 );

/* ---------- Files ---------- */

/** Uploads are pictures and documents. Tell the web server never to run a program from there. */
function yw_uploads_lock() {
	if ( ! yw_opt( 'uploads' ) ) {
		return;
	}
	$dir = wp_get_upload_dir();
	if ( empty( $dir['basedir'] ) || ! wp_is_writable( $dir['basedir'] ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	$file = $dir['basedir'] . '/.htaccess';
	if ( ! is_file( $file ) || false === strpos( (string) file_get_contents( $file ), '# BEGIN Yoctowiki' ) ) {
		insert_with_markers( $file, 'Yoctowiki', array( '<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht|phps|cgi|pl|py|sh)(\.|$)">', '<IfModule mod_authz_core.c>', 'Require all denied', '</IfModule>', '<IfModule !mod_authz_core.c>', 'Order allow,deny', 'Deny from all', '</IfModule>', '</FilesMatch>' ) );
	}
}

/* ---------- Once a day ---------- */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'yw_daily' ) ) {
		wp_schedule_event( time() + 120, 'daily', 'yw_daily' );
	}
} );
add_action( 'switch_theme', function () {
	wp_clear_scheduled_hook( 'yw_daily' );
} );
add_action( 'yw_daily', 'yw_uploads_lock' );
