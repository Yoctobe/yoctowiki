<?php
/**
 * The Security page: state of the site, held texts, the record, and a check for what intruders leave behind.
 * The check reads files and the database; it never changes or deletes anything by itself. A flagged file can be
 * looked at and deleted with the buttons beside it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- The checks. Each returns a list of array( ok|warn|bad|info, title, text, details, files ) ---------- */

function yw_check_steps() {
	$s = array( array( 'accounts', 'accounts' ), array( 'updates', 'updates' ), array( 'core', 'WordPress files' ), array( 'places', 'uploads and special folders' ), array( 'server', 'server settings' ), array( 'content', 'articles and settings' ), array( 'google', 'what Google sees' ), array( 'tasks', 'scheduled tasks' ) );
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( array_keys( get_plugins() ) as $f ) {
		$s[] = array( 'plugin:' . $f, 'plugin ' . ( strpos( $f, '/' ) ? dirname( $f ) : $f ) );
	}
	$s[] = array( 'themes', 'themes' );
	return $s;
}

function yw_check_run( $step ) {
	list( $name, $arg ) = array_pad( explode( ':', $step, 2 ), 2, '' );
	$all                = array( 'accounts', 'updates', 'core', 'places', 'server', 'content', 'google', 'tasks', 'plugin', 'themes' );
	return in_array( $name, $all, true ) ? call_user_func( 'yw_check_' . $name, $arg ) : array();
}

function yw_check_accounts() {
	$out  = array();
	$l    = array();
	$no2  = array();
	$keys = array();
	foreach ( get_users( array( 'role__in' => array_keys( array_filter( wp_roles()->roles, function ( $r ) {
		return ! empty( $r['capabilities']['publish_posts'] );
	} ) ) ) ) as $u ) {
		$l[] = $u->user_login . ' – ' . implode( ', ', $u->roles ) . ' – ' . $u->user_email . ' – since ' . mysql2date( 'j M Y', $u->user_registered ) . ' – ' . count_user_posts( $u->ID, 'post' ) . ' articles';
		if ( $u->has_cap( 'edit_others_posts' ) && '' === yw_2fa( $u->ID ) ) {
			$no2[] = $u->user_login;
		}
	}
	$out[] = array( 'info', 'Accounts that can publish: ' . count( $l ), 'Do you know each of them? Delete or lower the ones you do not.', $l );
	foreach ( get_users( array( 'meta_key' => '_application_passwords' ) ) as $u ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( (array) get_user_meta( $u->ID, '_application_passwords', true ) as $k ) {
			if ( isset( $k['name'] ) ) {
				$keys[] = $u->user_login . ' – "' . $k['name'] . '" – made ' . wp_date( 'j M Y', (int) $k['created'] ) . ( empty( $k['last_used'] ) ? ', never used' : ', last used ' . wp_date( 'j M Y', (int) $k['last_used'] ) . ' from ' . $k['last_ip'] );
			}
		}
	}
	if ( $keys ) {
		$out[] = array( 'warn', 'Application passwords exist: ' . count( $keys ), 'Such a key writes on the site without the login page. ' . ( yw_opt( 'apppw' ) ? 'They are blocked at the moment.' : 'Delete the ones you do not know (Users > Profile).' ), $keys );
	}
	if ( $no2 && ! yw_2fa_off() && ! yw_wponly() ) {
		$out[] = array( 'warn', 'Accounts without two-step sign-in: ' . count( $no2 ), 'A stolen password is then enough to get in. Each person turns it on under Users > Profile.', $no2 );
	}
	// Rights given in the database without a role, a common way to hide an administrator from the list.
	global $wpdb;
	$hid = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", $wpdb->get_blog_prefix() . 'capabilities' ) ) as $r ) {
		$caps = maybe_unserialize( $r->meta_value );
		$u    = get_userdata( (int) $r->user_id );
		if ( ! $u ) {
			$hid[] = 'Rights for an account that does not exist (number ' . (int) $r->user_id . ')';
		} elseif ( is_array( $caps ) && empty( $caps['administrator'] ) && user_can( $u, 'manage_options' ) ) {
			$hid[] = $u->user_login . ' – ' . $u->user_email . ' can change settings without being shown as administrator';
		}
	}
	if ( $hid ) {
		$out[] = array( 'bad', 'Hidden rights', 'These accounts have more rights than the list of users shows.', array_slice( $hid, 0, 50 ) );
	}
	if ( get_option( 'users_can_register' ) ) {
		$out[] = array( 'warn', 'Anyone can create an account', 'Settings > General > Membership. New accounts get the role "' . get_option( 'default_role' ) . '".', array() );
	}
	if ( 'subscriber' !== get_option( 'default_role' ) && yw_strong_role( (string) get_option( 'default_role' ) ) ) {
		$out[] = array( 'bad', 'New accounts become ' . get_option( 'default_role' ), 'Set it back to Subscriber in Settings > General.', array() );
	}
	return $out;
}

function yw_check_updates() {
	$l = array();
	foreach ( array( 'update_plugins' => 'plugin', 'update_themes' => 'theme' ) as $t => $w ) {
		$x = get_site_transient( $t );
		foreach ( isset( $x->response ) ? (array) $x->response : array() as $k => $v ) {
			$l[] = $w . ' ' . ( strpos( $k, '/' ) ? dirname( $k ) : $k ) . ' → ' . ( is_object( $v ) ? $v->new_version : $v['new_version'] );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/update.php';
	$c = get_core_updates();
	if ( ! empty( $c[0]->response ) && 'upgrade' === $c[0]->response ) {
		$l[] = 'WordPress ' . get_bloginfo( 'version' ) . ' → ' . $c[0]->version;
	}
	return array( $l ? array( 'warn', 'Updates are waiting: ' . count( $l ), 'Old plugins with a known hole are the usual way in. Install the updates, and delete plugins you do not use.', $l ) : array( 'ok', 'Everything is up to date', 'WordPress, plugins and themes.', array() ) );
}

/** Files under a folder, as paths from that folder. */
function yw_check_files( $dir, $re = '', $max = 30000 ) {
	$out = array();
	if ( ! is_dir( $dir ) ) {
		return $out;
	}
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		foreach ( $it as $f ) {
			$p = ltrim( str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) ) ), '/' );
			if ( ! $re || preg_match( $re, $p ) ) {
				$out[] = $p;
				if ( count( $out ) >= $max ) {
					break;
				}
			}
		}
	} catch ( Exception $e ) {
		return $out;
	}
	return $out;
}

function yw_check_php_re() {
	return '/\.(?:php\d?|phtml|phar|pht|phps)(?:\.|$)/i';
}

/**
 * Traits of hidden code. The words are written in pieces, or malware scanners would report this file.
 * Returns what was found in a program, or ''.
 */
function yw_check_code( $file ) {
	$s = (string) @file_get_contents( $file, false, null, 0, 600000 ); // phpcs:ignore -- reading a local file.
	$x = 'ev' . 'al';
	$d = 'base' . '64_dec' . 'ode';
	$g = 'gz' . '(?:inflate|uncompress|decode)';
	$r = '\$_(?:POST|GET|REQUEST|COOKIE)';
	$t = array(
		'runs hidden text'              => '/\b(?:' . $x . '|assert)\s*\(\s*(?:@?\s*(?:' . $d . '|' . $g . '|str_' . 'rot13|strrev|hex2bin|rawurldecode)\s*\(|' . $r . ')/i',
		'runs what a visitor sends'     => '/\b(?:' . $x . '|assert|system|exec|shell_' . 'exec|passthru|popen|proc_open|create_' . 'function)\s*\([^;]{0,60}' . $r . '/i',
		'calls a name a visitor sends'  => '/' . $r . '\s*\[[^\]]{1,40}\]\s*\(/',
		'unpacks itself'                => '/(?:' . $g . ')\s*\(\s*(?:' . $d . '|str_' . 'rot13)\s*\(/i',
		'writes a file sent by anyone'  => '/file_put_' . 'contents\s*\([^;]{0,80}' . $r . '/i',
		'hides its words in codes'      => '/(?:\\\\x[0-9a-f]{2}){40,}/i',
		'loads a picture as a program'  => '/\b(?:include|require)(?:_once)?\s*\(?\s*[^;]{0,160}\.(?:ico|png|jpe?g|gif|txt|log)[\'"]/i',
	);
	foreach ( $t as $n => $re ) {
		if ( preg_match( $re, $s ) ) {
			return $n;
		}
	}
	return '';
}

function yw_check_core() {
	require_once ABSPATH . 'wp-admin/includes/update.php';
	list( $v, $pack ) = yw_core_version();
	$sum = get_core_checksums( $v, $pack );
	$sum = $sum ? $sum : get_core_checksums( $v, 'en_US' );
	if ( ! $sum ) {
		return array( array( 'warn', 'WordPress files could not be compared', 'WordPress.org gave no list for version ' . $v . '.', array() ) );
	}
	$changed = array();
	$extra   = array();
	$files   = array();
	foreach ( $sum as $f => $m ) {
		if ( 0 !== strpos( $f, 'wp-content/' ) && is_file( ABSPATH . $f ) && ! in_array( md5_file( ABSPATH . $f ), (array) $m, true ) && ! in_array( $f, array( 'readme.html', 'license.txt', 'licens.html', 'wp-config-sample.php' ), true ) ) {
			$changed[] = $f;
		}
	}
	foreach ( array( 'wp-admin', 'wp-includes' ) as $d ) {
		foreach ( yw_check_files( ABSPATH . $d ) as $f ) {
			if ( ! isset( $sum[ $d . '/' . $f ] ) && ! preg_match( '/(?:^|\/)(?:error_log|\.htaccess|\.user\.ini|php\.ini)$/', $f ) ) {
				$extra[] = $d . '/' . $f;
				$files[] = $d . '/' . $f;
			}
		}
	}
	foreach ( (array) glob( ABSPATH . '*' ) as $f ) {
		$b = basename( $f );
		if ( is_file( $f ) && preg_match( yw_check_php_re(), $b ) && ! isset( $sum[ $b ] ) && 'wp-config.php' !== $b && ! yw_check_wordfence( $f ) ) {
			$extra[] = $b . ( yw_check_code( $f ) ? ' (' . yw_check_code( $f ) . ')' : '' ) . ', changed ' . wp_date( 'j M Y', filemtime( $f ) );
			$files[] = $b;
		}
	}
	$out = array();
	if ( $changed ) {
		$out[] = array( 'bad', 'Changed WordPress files: ' . count( $changed ), 'These files are not as WordPress.org made them. Dashboard > Updates > Re-install puts the originals back.', array_slice( $changed, 0, 80 ) );
	}
	if ( $extra ) {
		$out[] = array( 'bad', 'Files that do not belong to WordPress: ' . count( $extra ), 'They sit among WordPress\'s own files or in the main folder. Some hosts put a file of their own there; anything you cannot explain should go.', array_slice( $extra, 0, 80 ), array_slice( $files, 0, 80 ) );
	}
	return $out ? $out : array( array( 'ok', 'WordPress files are original', count( $sum ) . ' files compared with WordPress.org, version ' . $v . '.', array() ) );
}

/** Version and language of the package these files came from, as the files say it. */
function yw_core_version() {
	require ABSPATH . WPINC . '/version.php';
	return array( $wp_version, empty( $wp_local_package ) ? 'en_US' : $wp_local_package ); // phpcs:ignore -- set by the file above.
}

/** The start-up file that the Wordfence plugin puts in the main folder. It stays there when the plugin is deleted. */
function yw_check_wordfence( $file ) {
	return 'wordfence-waf.php' === basename( $file ) && filesize( $file ) < 1500 && ! yw_check_code( $file ) && preg_match( '#wordfence/waf/bootstrap\.php#', (string) file_get_contents( $file ) );
}

function yw_check_places() {
	$out = array();
	$up  = wp_get_upload_dir();
	$bad = array();
	$inf = array();
	$old = array();
	$rel = ltrim( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $up['basedir'] ) ), '/' ) . '/';
	$fb  = array();
	$fi  = array();
	foreach ( yw_check_files( $up['basedir'], yw_check_php_re() ) as $f ) {
		$p = $up['basedir'] . '/' . $f;
		$n = filesize( $p );
		$c = yw_check_code( $p );
		// Plugins put empty "silence" files there to hide the list of files.
		if ( ! $c && $n < 200 && ! preg_match( '/\$|\(/', preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents( $p ) ) ) ) {
			continue;
		}
		// Page templates that plugins translate to PHP: a folder named "cache" and files named by a 64-letter code.
		if ( ! $c && preg_match( '#^(.*\bcache)/(?:[0-9a-f]{2}/)?[0-9a-f]{64}\.php$#', $f, $m ) && preg_match( '/extends\s+\\\\?[\w\\\\]*Template\b/', (string) file_get_contents( $p ) ) ) {
			$old[ $m[1] ] = isset( $old[ $m[1] ] ) ? $old[ $m[1] ] + 1 : 1;
			continue;
		}
		$t = $f . ' – ' . size_format( $n ) . ', ' . wp_date( 'j M Y', filemtime( $p ) ) . ( $c ? ' – ' . $c : '' );
		if ( $c ) {
			array_unshift( $bad, $t ); // The worst first.
			array_unshift( $fb, $rel . $f );
		} elseif ( ! preg_match( '#^(?:cache|elementor|wpcf7|ninja-forms|wp-file-manager|redux|wc-logs|woocommerce_uploads)/#', $f ) ) {
			$bad[] = $t;
			$fb[]  = $rel . $f;
		} else {
			$inf[] = $t;
			$fi[]  = $rel . $f;
		}
	}
	foreach ( $old as $d => $n ) {
		$inf[] = $d . '/ – ' . $n . ' stored page templates';
		$fi[]  = $rel . $d . '/';
	}
	if ( $bad ) {
		$out[] = array( 'bad', 'Programs in the uploads folder: ' . count( $bad ), 'Uploads are pictures and documents. A program here is almost always left by an intruder.', array_slice( $bad, 0, 80 ), array_slice( $fb, 0, 80 ) );
	}
	if ( $inf ) {
		$out[] = array( 'info', 'Working files of plugins in the uploads folder: ' . count( $inf ), 'Made by plugins. A folder of a plugin you no longer have can be deleted.', array_slice( $inf, 0, 40 ), array_slice( $fi, 0, 40 ) );
	}
	if ( ! $bad && ! $inf ) {
		$out[] = array( 'ok', 'No programs in the uploads folder', '', array() );
	}
	$l   = array();
	$fl  = array();
	$bad = 'info';
	foreach ( yw_check_files( WPMU_PLUGIN_DIR, yw_check_php_re() ) as $f ) {
		$c   = yw_check_code( WPMU_PLUGIN_DIR . '/' . $f );
		$bad = $c ? 'bad' : $bad;
		$l[] = 'mu-plugins/' . $f . ', ' . wp_date( 'j M Y', filemtime( WPMU_PLUGIN_DIR . '/' . $f ) ) . ( $c ? ' – ' . $c : '' );
	}
	foreach ( (array) glob( WP_CONTENT_DIR . '/*' ) as $f ) {
		if ( is_file( $f ) && preg_match( yw_check_php_re(), $f ) && 'index.php' !== basename( $f ) ) {
			$c   = yw_check_code( $f );
			$bad = $c ? 'bad' : $bad;
			$l[] = basename( $f ) . ', ' . wp_date( 'j M Y', filemtime( $f ) ) . ( $c ? ' – ' . $c : '' );
			$fl[] = 'wp-content/' . basename( $f );
		}
	}
	foreach ( (array) glob( WP_CONTENT_DIR . '/*', GLOB_ONLYDIR ) as $f ) {
		if ( ! in_array( basename( $f ), array( 'plugins', 'themes', 'uploads', 'mu-plugins', 'languages', 'upgrade', 'upgrade-temp-backup', 'cache', 'litespeed', 'database', 'updraft', 'ai1wm-backups', 'fonts', 'wflogs', 'jetpack-waf', 'et-cache', 'maintenance', 'w3tc-config', 'webp-express', 'wpvividbackups', 'boost-cache' ), true ) ) {
			$n   = 0;
			$x   = '';
			foreach ( yw_check_files( $f, yw_check_php_re(), 2000 ) as $p ) {
				$n++;
				$c = $x ? '' : yw_check_code( $f . '/' . $p );
				$x = $c ? $p . ': ' . $c : $x;
			}
			$bad = $x ? 'bad' : $bad;
			$l[] = 'folder ' . basename( $f ) . '/' . ( $n ? ' – ' . $n . ' programs' : '' ) . ( $x ? ' – ' . $x : '' );
		}
	}
	foreach ( yw_check_files( WP_CONTENT_DIR . '/languages', yw_check_php_re() ) as $f ) {
		if ( ! preg_match( '/\.l10n\.php$/', $f ) ) {
			$l[] = 'languages/' . $f;
			$bad = 'bad';
		}
	}
	if ( $l ) {
		$out[] = array( $bad, 'Parts that load by themselves: ' . count( $l ), 'Files and folders beside your plugins and themes. Caches, hosts and backup tools use this place, and so do intruders.', array_slice( $l, 0, 60 ), $fl );
	}
	return $out;
}

function yw_check_server() {
	$bad = array();
	$wf  = array();
	$cfg = is_file( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
	foreach ( array( $cfg, ABSPATH . 'index.php' ) as $f ) {
		$c = is_readable( $f ) ? yw_check_code( $f ) : '';
		if ( $c ) {
			$bad[] = basename( $f ) . ' – ' . $c;
		}
		if ( is_readable( $f ) && preg_match( '/@\s*(?:include|require)/i', (string) file_get_contents( $f ) ) ) {
			$bad[] = basename( $f ) . ' – loads another file and hides its errors';
		}
	}
	foreach ( array( ABSPATH, WP_CONTENT_DIR . '/', WP_CONTENT_DIR . '/uploads/', ABSPATH . 'wp-admin/', ABSPATH . 'wp-includes/' ) as $d ) {
		foreach ( array( '.htaccess', '.user.ini', 'php.ini' ) as $n ) {
			$s = is_readable( $d . $n ) ? (string) file_get_contents( $d . $n ) : '';
			if ( preg_match( '/auto_(?:prepend|append)_file\s*=?\s*["\']?([^\s"\']+)/i', $s, $m ) && 'none' !== strtolower( $m[1] ) ) {
				$t = str_replace( ABSPATH, '', $d . $n ) . ' – starts ' . basename( $m[1] ) . ' before every page';
				if ( is_file( ABSPATH . 'wordfence-waf.php' ) && 'wordfence-waf.php' === basename( $m[1] ) && yw_check_wordfence( ABSPATH . 'wordfence-waf.php' ) ) {
					$wf[] = $t;
				} else {
					$bad[] = $t;
				}
			}
			if ( preg_match( '/(?:AddHandler|AddType|SetHandler)[^\n]*php[^\n]*\.(?:jpe?g|png|gif|ico|txt)/i', $s ) ) {
				$bad[] = str_replace( ABSPATH, '', $d . $n ) . ' – runs pictures as programs';
			}
			if ( preg_match( '/RewriteCond\s+%\{HTTP_(?:REFERER|USER_AGENT)\}[^\n]*(?:google|bing|yahoo)[^\n]*\n(?:\s*RewriteCond[^\n]*\n)*\s*RewriteRule\s+\S+\s+["\']?https?:\/\//i', $s ) ) {
				$bad[] = str_replace( ABSPATH, '', $d . $n ) . ' – sends visitors from search engines to another site';
			}
		}
	}
	$out = array( $bad ? array( 'bad', 'Settings to look at: ' . count( $bad ), 'Lines that intruders add to run their code on every page.', $bad ) : array( 'ok', 'Server settings look clean', 'wp-config.php, .htaccess and php settings.', array() ) );
	if ( $wf && ! is_dir( WP_PLUGIN_DIR . '/wordfence' ) ) {
		$out[] = array( 'warn', 'Leftovers of the Wordfence firewall', 'The plugin is gone, its start-up file is not. It does nothing now. First remove these lines, wait ten minutes, then delete wordfence-waf.php.', $wf );
	}
	if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== wp_parse_url( site_url(), PHP_URL_HOST ) ) {
		$out[] = array( 'warn', 'Two different site addresses', home_url() . ' and ' . site_url(), array() );
	}
	return $out;
}

function yw_check_plugin( $file ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$all = get_plugins();
	if ( ! isset( $all[ $file ] ) ) {
		return array();
	}
	$dir  = strpos( $file, '/' ) ? dirname( $file ) : '';
	$name = $all[ $file ]['Name'];
	$ver  = $all[ $file ]['Version'];
	$root = WP_PLUGIN_DIR . '/' . $dir;
	$sum  = null;
	if ( $dir ) {
		$r = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $dir ) . '/' . rawurlencode( $ver ) . '.json', array( 'timeout' => 15 ) );
		$j = 200 === wp_remote_retrieve_response_code( $r ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		$sum = isset( $j['files'] ) ? $j['files'] : null;
	}
	$changed = array();
	$extra   = array();
	$code    = array();
	foreach ( $dir ? yw_check_files( $root, yw_check_php_re() ) : array( $file ) as $f ) {
		$p = ( $dir ? $root : WP_PLUGIN_DIR ) . '/' . $f;
		if ( $sum && isset( $sum[ $f ] ) ) {
			if ( ! in_array( md5_file( $p ), (array) $sum[ $f ]['md5'], true ) ) {
				$changed[] = $f . ( yw_check_code( $p ) ? ' – ' . yw_check_code( $p ) : '' );
			}
		} elseif ( $sum ) {
			$extra[] = $f . ', ' . wp_date( 'j M Y', filemtime( $p ) ) . ( yw_check_code( $p ) ? ' – ' . yw_check_code( $p ) : '' );
		} else {
			$c = yw_check_code( $p );
			if ( $c ) {
				$code[] = $f . ' – ' . $c;
			}
		}
	}
	if ( $changed || $extra ) {
		return array( array( 'bad', $name . ': files that are not the original', 'Delete the plugin and install it again from WordPress.org.', array_slice( array_merge( $changed, $extra ), 0, 60 ) ) );
	}
	if ( $code ) {
		return array( array( 'warn', $name . ': code to look at', 'Not from WordPress.org, so it cannot be compared. These files have traits of hidden code; paid plugins sometimes have them too.', array_slice( $code, 0, 40 ) ) );
	}
	return array( array( $sum ? 'ok' : 'info', $name . ' ' . $ver, $sum ? 'All files are as WordPress.org published them.' : 'Not from WordPress.org, so it cannot be compared. No trace of hidden code in it.', array() ) );
}

function yw_check_themes() {
	$out  = array();
	$idle = array();
	$l    = array();
	foreach ( wp_get_themes() as $slug => $t ) {
		$dir = $t->get_stylesheet_directory();
		foreach ( yw_check_files( $dir, yw_check_php_re() ) as $f ) {
			$c = yw_check_code( $dir . '/' . $f );
			if ( $c ) {
				$l[] = $slug . '/' . $f . ' – ' . $c;
			}
		}
		if ( get_template() !== $slug && get_stylesheet() !== $slug ) {
			$idle[] = $t->get( 'Name' ) . ' ' . $t->get( 'Version' );
		}
	}
	$out[] = $l ? array( 'bad', 'Code to look at in themes: ' . count( $l ), 'These files have traits of hidden code. Delete a theme that is not in use; install one that is in use again.', array_slice( $l, 0, 60 ) ) : array( 'ok', 'No trace of hidden code in the themes', '', array() );
	if ( count( $idle ) > 1 ) {
		$out[] = array( 'warn', 'Themes that are not in use: ' . count( $idle ), 'Each one is code on your server that can have a hole. Keep one of WordPress\'s own as a spare and delete the rest under Appearance > Themes.', $idle );
	}
	return $out;
}

function yw_check_content( $short = false ) {
	global $wpdb;
	$out  = array();
	$bad  = array();
	$like = array();
	foreach ( array( 'casino', 'kasino', 'betting', 'gacor', 'togel', 'judi', 'slot online', 'jackpot', 'baccarat', '1xbet', 'mostbet', 'bet365', 'bahis', 'viagra', 'cialis', 'porn', 'payday loan', 'escort', 'казино', '카지노', '바카라', 'สล็อต', 'display:none', 'display: none', 'left:-', 'left: -' ) as $w ) {
		$q      = '%' . $wpdb->esc_like( $w ) . '%';
		$like[] = $wpdb->prepare( '(post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s)', $q, $q, $q );
	}
	$rows = (array) $wpdb->get_results( "SELECT ID, post_title, post_content, post_excerpt, post_status, post_type, post_date, post_author FROM {$wpdb->posts} WHERE post_type NOT IN ('revision') AND (" . implode( ' OR ', $like ) . ') ORDER BY ID DESC LIMIT 600' ); // phpcs:ignore WordPress.DB -- prepared above.
	foreach ( $rows as $r ) {
		if ( yw_spam_score( $r->post_title, $r->post_content . ' ' . $r->post_excerpt ) >= 6 && ! get_post_meta( $r->ID, '_yw_spam_ok', true ) ) {
			$u     = get_userdata( (int) $r->post_author );
			$bad[] = 'No. ' . $r->ID . ' – ' . $r->post_type . ', ' . $r->post_status . ', ' . mysql2date( 'j M Y', $r->post_date ) . ', by ' . ( $u ? $u->user_login : 'nobody' ) . ' – ' . $r->post_title;
		}
	}
	$out[] = $bad ? array( 'bad', 'Spam in articles or pages: ' . count( $bad ), 'They look like betting or pharmacy spam, or have links a reader cannot see. Drafts and the trash are included.', array_slice( $bad, 0, 100 ) ) : array( 'ok', 'No betting or pharmacy spam in the articles', 'All types and states were read, also drafts, private ones and the trash.', array() );
	if ( $short ) {
		return $out;
	}
	$l = array();
	foreach ( (array) $wpdb->get_results( "SELECT t.name, t.slug, x.taxonomy FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id" ) as $r ) {
		if ( yw_spam_score( $r->name . ' ' . str_replace( '-', ' ', $r->slug ), '' ) ) {
			$l[] = $r->taxonomy . ': ' . $r->name;
		}
	}
	if ( $l ) {
		$out[] = array( 'warn', 'Betting or adult words among topics and tags: ' . count( $l ), '', array_slice( $l, 0, 60 ) );
	}
	$l = array();
	$w = array( 'ev' . 'al(', 'base' . '64_dec' . 'ode', '<script', 'casino', '1xbet', 'gacor', 'fromCharCode', 'atob(' );
	$q = array();
	foreach ( $w as $x ) {
		$q[] = $wpdb->prepare( 'option_value LIKE %s', '%' . $wpdb->esc_like( $x ) . '%' );
	}
	foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '%transient%' AND option_name NOT IN ('yw_held','yw_log','yw_check') AND (" . implode( ' OR ', $q ) . ') LIMIT 100' ) as $r ) { // phpcs:ignore WordPress.DB -- prepared above.
		$f = array_filter( $w, function ( $x ) use ( $r ) {
			return false !== stripos( $r->option_value, $x );
		} );
		$l[] = $r->option_name . ' – contains ' . implode( ', ', $f );
	}
	if ( $l ) {
		$out[] = array( 'info', 'Settings that hold code: ' . count( $l ), 'Many plugins keep scripts in their settings. Look for a name that belongs to none of your plugins.', $l );
	}
	return $out;
}

/** Spam is often shown only to search engines. Fetch the home page the way Google does and compare. */
function yw_check_google() {
	$get = function ( $ua ) {
		$r = wp_remote_get( add_query_arg( 'yw', wp_rand(), home_url( '/' ) ), array( 'timeout' => 20, 'user-agent' => $ua, 'sslverify' => true, 'headers' => array( 'Referer' => 'https://www.google.com/' ) ) );
		return is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ? '' : wp_remote_retrieve_body( $r );
	};
	$a = $get( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36' );
	$b = $get( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' );
	if ( ! $a && ! $b ) {
		return array( array( 'info', 'The home page could not be fetched from the server', 'A firewall may refuse the server\'s own requests.', array() ) );
	}
	$hosts = function ( $h ) {
		preg_match_all( '#<a\s[^>]*href=["\']https?://([^"\'/]+)#i', $h, $m );
		return array_unique( $m[1] );
	};
	$body  = preg_replace( '#<(script|style)\b.*?</\1>#is', '', $b ? $b : $a );
	$more  = $a && $b ? array_diff( $hosts( $b ), $hosts( $a ) ) : array();
	if ( yw_spam_score( '', $body ) >= 6 || $more ) {
		return array( array( yw_spam_score( '', $body ) >= 6 ? 'bad' : 'warn', 'Google is shown something else', 'The home page as Google sees it holds spam or links that visitors do not get.', array_slice( array_values( $more ), 0, 40 ) ) );
	}
	return array( array( 'ok', 'Google sees the same home page as visitors', '', array() ) );
}

function yw_check_tasks() {
	$l = array();
	foreach ( (array) _get_cron_array() as $jobs ) {
		foreach ( array_keys( (array) $jobs ) as $h ) {
			if ( ! has_action( $h ) && ! preg_match( '/^(?:wp_|yw_|delete_expired|recovery_mode|jetpack|wpseo|woocommerce|wc_|action_scheduler|litespeed|imunify|elementor|googlesitekit|nf_|ninja|updraft|pll_|redirection|embedpress|loginizer|do_pings|publish_future)/', $h ) ) {
				$l[ $h ] = $h;
			}
		}
	}
	return array( $l ? array( 'info', 'Scheduled tasks nobody answers: ' . count( $l ), 'Usually left by plugins that were deleted. A name made of random letters deserves a closer look.', array_values( $l ) ) : array( 'ok', 'Scheduled tasks are known', '', array() ) );
}

/* ---------- Look at a flagged file, delete it ---------- */

/**
 * The full path when this page may touch the file, else ''. Only what the check itself would flag: programs in the
 * uploads folder, files WordPress does not know in its own folders and the main folder, and single programs in wp-content.
 */
function yw_file_ok( $rel ) {
	$rel  = str_replace( '\\', '/', (string) $rel );
	$root = wp_normalize_path( (string) realpath( ABSPATH ) ) . '/';
	$full = realpath( ABSPATH . $rel );
	if ( '' === $rel || false !== strpos( $rel, '..' ) || ! $full || is_link( rtrim( ABSPATH . $rel, '/' ) ) ) {
		return '';
	}
	$full = wp_normalize_path( $full );
	$up   = wp_normalize_path( (string) realpath( wp_get_upload_dir()['basedir'] ) ) . '/';
	if ( is_dir( $full ) ) {
		// Stored page templates: a folder named "cache" with nothing else in it than such files.
		if ( 0 !== strpos( $full, $up ) || 'cache' !== basename( $full ) ) {
			return '';
		}
		foreach ( yw_check_files( $full ) as $f ) {
			if ( ! preg_match( '#(?:^|/)(?:[0-9a-f]{64}\\.php|index\\.(?:php|html)|\\.htaccess)$#', $f ) ) {
				return '';
			}
		}
		return $full;
	}
	if ( 0 === strpos( $full, $up ) ) {
		return preg_match( yw_check_php_re(), $full ) ? $full : '';
	}
	$in = 0 === strpos( $full, $root ) ? substr( $full, strlen( $root ) ) : '';
	if ( preg_match( '#^wp-content/[^/]+$#', $in ) ) {
		return preg_match( yw_check_php_re(), $in ) && 'wp-content/index.php' !== $in ? $full : '';
	}
	if ( ! $in || 'wp-config.php' === $in || ( strpos( $in, '/' ) && ! preg_match( '#^wp-(?:admin|includes)/#', $in ) ) || ( ! strpos( $in, '/' ) && ! preg_match( yw_check_php_re(), $in ) ) ) {
		return '';
	}
	require_once ABSPATH . 'wp-admin/includes/update.php';
	list( $v, $pack ) = yw_core_version();
	$sum = get_core_checksums( $v, $pack );
	return $sum && ! isset( $sum[ $in ] ) ? $full : ''; // Without the list nothing is touched.
}

add_action( 'wp_ajax_yw_file', function () {
	check_ajax_referer( 'yw_check' );
	$rel = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
	$do  = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	$f   = current_user_can( 'manage_options' ) ? yw_file_ok( $rel ) : '';
	if ( ! $f ) {
		wp_send_json_error( 'This file cannot be handled here.', 403 );
	}
	if ( 'look' === $do ) {
		$s = is_dir( $f ) ? count( yw_check_files( $f ) ) . ' files' : (string) file_get_contents( $f, false, null, 0, 20000 );
		wp_send_json_success( function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $s, 'UTF-8', 'UTF-8' ) : wp_check_invalid_utf8( $s, true ) );
	}
	if ( 'delete' !== $do || ! wp_is_file_mod_allowed( 'yw_delete' ) ) {
		wp_send_json_error( 'Not allowed on this server.', 403 );
	}
	$n = 0;
	if ( is_dir( $f ) ) {
		foreach ( yw_check_files( $f ) as $x ) {
			wp_delete_file( $f . '/' . $x );
			$n++;
			@rmdir( dirname( $f . '/' . $x ) ); // phpcs:ignore -- goes only when it is empty.
		}
		@rmdir( $f ); // phpcs:ignore
	} else {
		yw_log( 'file', 'Content of the deleted file ' . $rel . ' (' . filesize( $f ) . ' bytes, ' . md5_file( $f ) . '): ' . preg_replace( '/\s+/', ' ', substr( (string) file_get_contents( $f ), 0, 200 ) ) );
		wp_delete_file( $f );
	}
	clearstatcache();
	if ( is_file( $f ) ) {
		wp_send_json_error( 'The server did not let the file go. Delete it with the file manager of your hosting.', 500 );
	}
	yw_log( 'file', 'Deleted: ' . $rel . ( $n ? ' (' . $n . ' files)' : '' ) );
	wp_send_json_success( 'Deleted.' );
} );

/* ---------- By hand, step by step ---------- */
add_action( 'wp_ajax_yw_check', function () {
	check_ajax_referer( 'yw_check' );
	$step = isset( $_POST['step'] ) ? sanitize_text_field( wp_unslash( $_POST['step'] ) ) : '';
	if ( ! current_user_can( 'manage_options' ) || ! in_array( $step, array_column( yw_check_steps(), 0 ), true ) ) {
		wp_send_json_error( null, 403 );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore -- not allowed on every host.
	}
	wp_send_json_success( yw_check_run( $step ) );
} );

/* ---------- Every day, by itself: the checks that need no judgement ---------- */
add_action( 'yw_daily', function () {
	$bad = array();
	foreach ( array( yw_check_core(), yw_check_places(), yw_check_server(), yw_check_content( true ), yw_check_google() ) as $set ) {
		foreach ( $set as $r ) {
			if ( 'bad' === $r[0] ) {
				$bad[] = $r[1] . "\n  " . implode( "\n  ", array_slice( $r[3], 0, 10 ) );
			}
		}
	}
	// Administrators that WordPress was not asked for (written straight into the database).
	$now = array();
	foreach ( get_users( array( 'role' => 'administrator' ) ) as $u ) {
		$now[ $u->ID ] = $u->user_login;
	}
	$old = get_option( 'yw_admins' );
	$new = is_array( $old ) ? array_diff_key( $now, $old ) : array();
	if ( $new ) {
		$bad[] = 'New administrators since yesterday: ' . implode( ', ', $new );
	}
	update_option( 'yw_admins', $now, false );
	$last = (array) get_option( 'yw_check', array() );
	$h    = md5( implode( '|', $bad ) );
	update_option( 'yw_check', array( 'at' => time(), 'bad' => $bad, 'h' => $h ), false );
	if ( $bad && ( ! isset( $last['h'] ) || $last['h'] !== $h ) ) {
		yw_log( 'check', 'The daily check found ' . count( $bad ) . ' things to look at.' );
		yw_alert( 'check', 'The daily security check found something', implode( "\n\n", $bad ) );
	}
}, 20 );

/* ---------- The page ---------- */
add_action( 'admin_menu', function () {
	$n = count( array_filter( (array) get_option( 'yw_held', array() ) ) );
	add_menu_page( 'Security', 'Security' . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' ), 'manage_options', 'yw-security', 'yw_security_screen', 'dashicons-shield', '3.2' );
} );

function yw_security_button( $do, $label, $sure = '', $extra = '', $class = 'button' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $sure ? ' data-sure="' . esc_attr( $sure ) . '"' : '' ) . '><input type="hidden" name="action" value="yw_security"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $extra . wp_nonce_field( 'yw_security_' . $do, '_wpnonce', true, false ) . '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
}

/** Accounts that can only read, and never wrote an article or a comment. */
function yw_idle_accounts( $count = true ) {
	global $wpdb;
	$sql = "FROM {$wpdb->users} u JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = %s AND m.meta_value LIKE %s AND m.meta_value NOT LIKE %s WHERE u.ID <> %d AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.post_author = u.ID) AND NOT EXISTS (SELECT 1 FROM {$wpdb->comments} c WHERE c.user_id = u.ID)";
	// Exactly one role, subscriber: a second role (forum moderator, customer) changes the stored text.
	$a = array( $wpdb->get_blog_prefix() . 'capabilities', 'a:1:{s:10:"subscriber"%', '%administrator%', get_current_user_id() );
	return $count ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT u.ID) ' . $sql, $a ) ) : array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT u.ID ' . $sql . ' LIMIT 500', $a ) ) ); // phpcs:ignore WordPress.DB
}

function yw_security_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap yws ysc"><h1>Security</h1>';
	settings_errors( 'yw_security' );
	$held = array_filter( (array) get_option( 'yw_held', array() ) );
	// phpcs:disable WordPress.Security.EscapeOutput -- escaped piece by piece.
	if ( $held ) {
		echo '<section class="yws-card"><header><h2>Texts that were held back</h2></header><table>';
		foreach ( $held as $h ) {
			$k = '<input type="hidden" name="key" value="' . esc_attr( $h['key'] ) . '">';
			echo '<tr><td>' . esc_html( wp_date( 'j M Y, H:i', $h['at'] ) ) . '</td><td><strong>' . esc_html( wp_strip_all_tags( $h['title'] ) ) . '</strong><br>' . esc_html( wp_trim_words( wp_strip_all_tags( $h['content'] ), 30 ) ) . '<br><small>' . ( $h['by'] ? 'By ' . esc_html( $h['by'] ) : 'Nobody was signed in' ) . ', from ' . esc_html( $h['ip'] ) . '</small></td><td>' . yw_security_button( 'allow', 'It is mine, publish it', '', $k ) . yw_security_button( 'drop', 'Remove', '', $k ) . '</td></tr>';
		}
		echo '</table></section>';
	}

	$me = wp_get_current_user();
	$c  = (array) get_option( 'yw_check', array() );
	echo '<section class="yws-card"><header><h2>State</h2></header><ul class="ysc-list">';
	$row = function ( $s, $t, $p = '', $l = array() ) {
		echo '<li class="' . $s . '"><b>' . ( 'ok' === $s ? '✓' : ( 'bad' === $s ? '✕' : '!' ) ) . '</b><div><h3>' . esc_html( $t ) . '</h3>' . ( $p ? '<p>' . $p . '</p>' : '' ) . ( $l ? '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $l ) ) . '</li></ul>' : '' ) . '</div></li>';
	};
	if ( ! empty( $c['bad'] ) ) {
		$row( 'bad', 'The daily check found something', 'On ' . esc_html( wp_date( 'j F Y, H:i', $c['at'] ) ) . '. Run the full check below for details.', $c['bad'] );
	} else {
		$row( isset( $c['at'] ) ? 'ok' : 'warn', isset( $c['at'] ) ? 'The daily check found nothing' : 'The daily check has not run yet', isset( $c['at'] ) ? esc_html( wp_date( 'j F Y, H:i', $c['at'] ) ) : 'It starts by itself within the day.' );
	}
	if ( yw_opt( 'wponly' ) ) {
		$row( ...yw_sso_state() );
	}
	if ( ! yw_wponly() ) {
		yw_2fa( $me->ID ) ? $row( 'ok', 'Two-step sign-in is on for you' ) : $row( 'warn', 'Two-step sign-in is off for you', 'The best single protection: a stolen password is then useless. <a href="' . esc_url( admin_url( 'profile.php#yw-2fa' ) ) . '">Turn it on</a>' );
	}
	$off = array_filter( array( 'limit' => 'login limits', 'spam' => 'spam guard', 'admins' => 'administrator guard', 'apppw' => 'block on application passwords', 'uploads' => 'uploads lock', 'users' => 'hidden user names', 'login' => 'one login message', 'xmlrpc' => 'closed XML-RPC', 'editor' => 'closed code editor', 'headers' => 'browser headers', 'alerts' => 'emails' ), function ( $k ) {
		return ! yw_opt( $k );
	}, ARRAY_FILTER_USE_KEY );
	$row( $off ? 'warn' : 'ok', $off ? 'Switched off: ' . implode( ', ', $off ) : 'All protections are on', '<a href="' . esc_url( admin_url( 'themes.php?page=yoctowiki' ) ) . '">Change them</a>' );
	$n = yw_idle_accounts();
	if ( $n ) {
		$row( 'warn', $n . ' accounts never wrote anything', 'Subscribers without an article or a comment, mostly made by robots.</p><p>' . yw_security_button( 'idle', 'Delete these ' . $n . ' accounts', 'Delete the ' . $n . ' subscriber accounts that never wrote an article or a comment? This cannot be undone. It goes in small steps: press again until none is left.' ) );
	}
	echo '</ul></section>';

	echo '<section class="yws-card"><header><h2>Look for hidden code and spam</h2></header><p>Compares WordPress and your plugins with the originals, looks for programs in the wrong places, reads all articles for spam and fetches the site the way Google does. Nothing is changed. Takes one to three minutes.</p><p><button type="button" class="button button-primary" id="ysc-go" data-nonce="' . esc_attr( wp_create_nonce( 'yw_check' ) ) . '" data-steps="' . esc_attr( wp_json_encode( yw_check_steps() ) ) . '">Run the full check</button> <span id="ysc-say" role="status"></span></p><ul class="ysc-list" id="ysc-out"></ul></section>';

	echo '<section class="yws-card"><header><h2>If someone got in</h2></header><p>1. Sign everyone out. 2. Change your password, and the one of your hosting account. 3. Run the check above. 4. Delete accounts, plugins and files you do not know.</p><p>' . yw_security_button( 'out', 'Sign everyone out', 'Sign out every person and device, you included?' ) . '</p></section>';

	echo '<section class="yws-card"><header><h2>Record</h2><span>last 300 events</span></header>';
	$log = array_filter( (array) get_option( 'yw_log', array() ) );
	echo $log ? '<table>' : '<p class="none">Nothing yet.</p>';
	foreach ( array_slice( $log, 0, 100 ) as $e ) {
		echo '<tr><td>' . esc_html( wp_date( 'j M, H:i', $e[0] ) ) . '</td><td>' . esc_html( $e[2] ) . '</td><td>' . esc_html( $e[3] ) . '</td><td>' . esc_html( $e[4] ) . '</td></tr>';
	}
	echo ( $log ? '</table>' : '' ) . '</section></div>';
	// phpcs:enable
}

add_action( 'admin_post_yw_security', function () {
	$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
	check_admin_referer( 'yw_security_' . $do );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
	}
	$say = '';
	if ( 'out' === $do ) {
		yw_log( 'account', 'Signed everyone out.' );
		WP_Session_Tokens::destroy_all_for_all_users();
		wp_safe_redirect( wp_login_url() );
		exit;
	}
	if ( 'idle' === $do && current_user_can( 'delete_users' ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$n   = 0;
		$end = microtime( true ) + 8; // A few seconds at a time: a small server would give up on hundreds at once.
		foreach ( yw_idle_accounts( false ) as $id ) {
			if ( microtime( true ) > $end ) {
				break;
			}
			$u = get_userdata( $id );
			if ( $u && array( 'subscriber' ) === array_values( $u->roles ) && ! $u->has_cap( 'edit_posts' ) && wp_delete_user( $id ) ) {
				$n++;
			}
		}
		yw_log( 'account', 'Deleted ' . $n . ' subscriber accounts that never wrote anything.' );
		$left = yw_idle_accounts();
		$say  = $n . ' accounts were deleted.' . ( $left ? ' ' . $left . ' are left: press the button again.' : '' );
	}
	if ( in_array( $do, array( 'allow', 'drop' ), true ) ) {
		$key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$held = array_filter( (array) get_option( 'yw_held', array() ) );
		foreach ( $held as $i => $h ) {
			if ( ! hash_equals( $h['key'], $key ) ) {
				continue;
			}
			if ( 'allow' === $do ) {
				$GLOBALS['yw_spam_ok'] = true;
				$id  = $h['post'];
				$new = array( 'post_title' => $h['title'], 'post_content' => $h['content'], 'post_status' => 'publish' );
				if ( ! $id ) {
					// Held on its first save, before it had a number: find the pending copy.
					$q  = get_posts( array( 'post_status' => 'pending', 'post_type' => 'any', 'title' => $h['title'], 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true ) );
					$id = $q ? $q[0] : 0;
				}
				$done = $id && get_post( $id ) ? wp_update_post( wp_slash( array( 'ID' => $id ) + $new ) ) : wp_insert_post( wp_slash( $new ) );
				if ( $done ) {
					update_post_meta( $done, '_yw_spam_ok', 1 );
				}
				$GLOBALS['yw_spam_ok'] = false;
				yw_log( 'spam', 'Allowed: "' . $h['title'] . '".' );
				$say = $done ? 'Published.' : 'It could not be published.';
			} else {
				yw_log( 'spam', 'Removed from the held texts: "' . $h['title'] . '".' );
				$say = 'Removed. If a pending copy is among your articles, delete it there.';
			}
			unset( $held[ $i ] );
		}
		update_option( 'yw_held', array_values( $held ), false );
	}
	add_settings_error( 'yw_security', 'yw', $say, 'success' );
	set_transient( 'settings_errors', get_settings_errors(), 30 );
	wp_safe_redirect( admin_url( 'admin.php?page=yw-security&settings-updated=1' ) );
	exit;
} );
