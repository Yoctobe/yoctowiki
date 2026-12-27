<?php
/**
 * Visitor statistics kept on this site: views, visitors, pages, origins, countries, devices and outside clicks.
 *
 * No cookie, nothing stored in the browser, no IP address kept, nothing sent to another company. The page
 * reports its own view after loading, so counting is right when pages come from a cache, and robots that do
 * not run scripts are left out. Only daily totals are stored.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_stats_on() {
	return (bool) yw_opt( 'stats' );
}

/* ---------- Tables ---------- */
function yw_stats_table( $t = 'stats' ) {
	global $wpdb;
	return $wpdb->prefix . 'yw_' . $t;
}

add_action( 'init', function () {
	if ( ! yw_stats_on() || '1' === get_option( 'yw_stats_db' ) ) {
		return;
	}
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	$a = yw_stats_table();
	$b = yw_stats_table( 'seen' );
	// phpcs:disable WordPress.DB -- table names are built above.
	$wpdb->query( "CREATE TABLE IF NOT EXISTS $a (day date NOT NULL, k char(32) NOT NULL, kind varchar(10) NOT NULL, item varchar(190) NOT NULL DEFAULT '', n int unsigned NOT NULL DEFAULT 0, u int unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (day,k), KEY kind (kind,day)) $c" );
	$wpdb->query( "CREATE TABLE IF NOT EXISTS $b (h char(32) NOT NULL, n int unsigned NOT NULL DEFAULT 1, seen_at int unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (h), KEY seen_at (seen_at)) $c" );
	// phpcs:enable
	update_option( 'yw_stats_db', '1' );
}, 5 );

/** Add to one daily total. Free-form items (addresses other people control) are capped per day. */
function yw_stats_add( $day, $kind, $item, $n = 1, $u = 0 ) {
	global $wpdb;
	$t    = yw_stats_table();
	$item = substr( $item, 0, 190 );
	$k    = md5( $kind . '|' . $item );
	// phpcs:disable WordPress.DB -- table name is fixed; values are prepared.
	if ( in_array( $kind, array( 'ref', 'refurl', 'click', 'campaign' ), true ) ) {
		$done = $wpdb->query( $wpdb->prepare( "UPDATE $t SET n = n + %d, u = u + %d WHERE day = %s AND k = %s", $n, $u, $day, $k ) );
		if ( $done || (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE kind = %s AND day = %s", $kind, $day ) ) >= 400 ) {
			return;
		}
	}
	$wpdb->query( $wpdb->prepare( "INSERT INTO $t (day, k, kind, item, n, u) VALUES (%s, %s, %s, %s, %d, %d) ON DUPLICATE KEY UPDATE n = n + VALUES(n), u = u + VALUES(u)", $day, $k, $kind, $item, $n, $u ) );
	// phpcs:enable
}

/* ---------- The page reports its view ---------- */

/** What this page is, as a short code. The code is signed, so only pages of this site can be counted. */
function yw_stats_item() {
	$l = function_exists( 'yw_lang' ) ? sanitize_key( (string) yw_lang() ) : '';
	if ( is_404() ) {
		return '404';
	}
	if ( is_front_page() || is_home() ) {
		return 'home' . ( $l ? ':' . $l : '' );
	}
	if ( is_singular() ) {
		return 'p' . get_queried_object_id();
	}
	if ( is_category() || is_tag() || is_tax() ) {
		return 't' . get_queried_object_id();
	}
	if ( is_search() ) {
		return 'search';
	}
	if ( is_post_type_archive() ) {
		$pt = get_query_var( 'post_type' );
		return 'a:' . sanitize_key( is_array( $pt ) ? reset( $pt ) : $pt );
	}
	return 'archive';
}

function yw_stats_sign( $item ) {
	return substr( hash_hmac( 'sha256', 'yw-stats|' . $item, wp_salt( 'nonce' ) ), 0, 16 );
}

add_action( 'wp_footer', function () {
	if ( ! yw_stats_on() || is_preview() || is_customize_preview() || is_embed() || current_user_can( 'edit_posts' ) ) {
		return;
	}
	$item = yw_stats_item();
	$cfg  = wp_json_encode( array( 'u' => rest_url( 'yoctowiki/v1/hit' ), 'k' => $item, 's' => yw_stats_sign( $item ) ) );
	$js   = "(function(d,n,c){if(n.webdriver||!n.sendBeacon)return;"
		. "var q=new URLSearchParams(location.search),z='',g=function(k){return q.get(k)||''};try{z=Intl.DateTimeFormat().resolvedOptions().timeZone||''}catch(e){}"
		. "function s(o){o.k=c.k;o.s=c.s;n.sendBeacon(c.u,JSON.stringify(o))}"
		. "function v(){s({r:d.referrer,z:z,w:screen.width,m:[g('utm_source'),g('utm_medium'),g('utm_campaign')]})}"
		. "if(d.prerendering)d.addEventListener('prerenderingchange',v,{once:true});else v();"
		. "function x(e){var a=e.target.closest&&e.target.closest('a[href]');if(a&&/^https?:$/.test(a.protocol)&&a.hostname.replace(/^www\\./,'')!=location.hostname.replace(/^www\\./,''))s({c:a.hostname+a.pathname})}"
		. "d.addEventListener('click',x);d.addEventListener('auxclick',function(e){if(e.button==1)x(e)})})(document,navigator," . $cfg . ')';
	echo '<script data-cfasync="false" data-no-optimize="1">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}, 98 );

add_action( 'rest_api_init', function () {
	register_rest_route( 'yoctowiki/v1', '/hit', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'yw_stats_hit' ) );
} );

function yw_stats_done() {
	$r = new WP_REST_Response( null, 204 );
	$r->header( 'Cache-Control', 'no-store' );
	return $r;
}

function yw_stats_is_bot( $ua ) {
	return strlen( $ua ) < 20 || preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|scan|python|curl|wget|httpclient|java\/|go-http|node-fetch|axios|phantom|selenium|puppeteer|playwright|facebookexternalhit|embedly|whatsapp|validator|archive\.org|chrome\/(?:[1-6]?\d)\./i', $ua );
}

/** One view or one outside click. */
function yw_stats_hit( $req ) {
	$raw = $req->get_body();
	$b   = strlen( $raw ) <= 4000 ? json_decode( $raw, true ) : null;
	$get = function ( $k ) use ( $b ) {
		return isset( $b[ $k ] ) && is_scalar( $b[ $k ] ) ? (string) $b[ $k ] : '';
	};
	$item = $get( 'k' );
	$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) $_SERVER['HTTP_USER_AGENT'], 0, 400 ) : ''; // phpcs:ignore -- matched and hashed only.
	$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? (string) $_SERVER['HTTP_SEC_FETCH_SITE'] : 'same-origin'; // phpcs:ignore -- compared only.
	if ( ! yw_stats_on() || ! is_array( $b ) || ! hash_equals( yw_stats_sign( $item ), $get( 's' ) ) || 'cross-site' === $site || yw_stats_is_bot( $ua ) ) {
		return yw_stats_done();
	}
	// The people who write the site are not visitors.
	$uid = (int) wp_validate_auth_cookie( '', 'logged_in' );
	if ( $uid && user_can( $uid, 'edit_posts' ) ) {
		return yw_stats_done();
	}

	global $wpdb;
	$day  = wp_date( 'Y-m-d' );
	$seen = yw_stats_table( 'seen' );
	// A code that changes every day and cannot be turned back into an address or followed from one day to the next.
	$h = substr( hash_hmac( 'sha256', yw_ip() . '|' . $ua, yw_stats_salt( $day ) ), 0, 32 );
	// phpcs:disable WordPress.DB -- table name is fixed; values are prepared.
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT n FROM $seen WHERE h = %s", $h ) );
	if ( $count > 400 ) {
		return yw_stats_done();
	}
	$new = 0;
	if ( $count ) {
		$wpdb->query( $wpdb->prepare( "UPDATE $seen SET n = n + 1, seen_at = %d WHERE h = %s", time(), $h ) );
	} else {
		$new = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $seen (h, n, seen_at) VALUES (%s, 1, %d)", $h, time() ) ) ? 1 : 0;
	}
	// phpcs:enable

	if ( isset( $b['c'] ) ) {
		$to = strtolower( substr( $get( 'c' ), 0, 180 ) );
		if ( preg_match( '#^[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"\']*)?$#', $to ) ) {
			yw_stats_add( $day, 'click', rtrim( preg_replace( '/^www\./', '', $to ), '/' ) );
		}
		return yw_stats_done();
	}

	yw_stats_add( $day, 'all', '', 1, $new );
	yw_stats_add( $day, 'hour', wp_date( 'H' ), 1, $new );
	yw_stats_add( $day, 'page', $item, 1, $new );
	$cc = yw_stats_country( $get( 'z' ) );
	yw_stats_add( $day, 'country', $cc, 1, $new );
	$w = (int) $get( 'w' );
	yw_stats_add( $day, 'device', preg_match( '/ipad|tablet|android(?!.*mobile)/i', $ua ) ? 'Tablet' : ( preg_match( '/mobi|iphone|android/i', $ua ) || ( $w && $w < 600 ) ? 'Phone' : 'Computer' ), 1, $new );
	yw_stats_add( $day, 'browser', yw_stats_browser( $ua ), 1, $new );

	$utm = isset( $b['m'] ) && is_array( $b['m'] ) ? array_slice( $b['m'], 0, 3 ) : array();
	$utm = array_values( array_filter( array_map( function ( $v ) {
		return is_scalar( $v ) ? trim( preg_replace( '/[^\p{L}\p{N} ._-]+/u', ' ', substr( (string) $v, 0, 60 ) ) ) : '';
	}, $utm ) ) );
	if ( $utm && ! yw_spam_score( implode( ' ', $utm ), '' ) ) {
		yw_stats_add( $day, 'campaign', implode( ' / ', $utm ), 1, $new );
	}

	$ref = yw_stats_origin( $get( 'r' ) );
	if ( $ref ) {
		yw_stats_add( $day, 'ref', $ref[0], 1, $new );
		if ( $ref[1] ) {
			yw_stats_add( $day, 'refurl', $ref[1], 1, $new );
		}
	} elseif ( $new ) {
		yw_stats_add( $day, 'ref', $utm ? 'campaign:' . $utm[0] : 'direct:', 1, 1 );
	}
	return yw_stats_done();
}

/** The secret of the day. Yesterday's is overwritten, and with it any way to recognise yesterday's visitors. */
function yw_stats_salt( $day ) {
	$s = get_option( 'yw_stats_salt' );
	if ( ! is_array( $s ) || $s[0] !== $day ) {
		$s = array( $day, bin2hex( random_bytes( 32 ) ) );
		update_option( 'yw_stats_salt', $s, true );
	}
	return $s[1];
}

/** Country: from Cloudflare when the site is behind it, else from the time zone of the visitor's device. */
function yw_stats_country( $zone ) {
	$cf = yw_behind_cloudflare() && isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( (string) $_SERVER['HTTP_CF_IPCOUNTRY'] ) : ''; // phpcs:ignore -- checked by the pattern below.
	if ( preg_match( '/^[A-Z]{2}$/', $cf ) && 'XX' !== $cf ) {
		return $cf;
	}
	// Names that browsers still use and PHP lists without a country.
	static $old = array( 'Asia/Calcutta' => 'IN', 'Asia/Saigon' => 'VN', 'Europe/Kiev' => 'UA', 'America/Buenos_Aires' => 'AR', 'America/Cordoba' => 'AR', 'America/Mendoza' => 'AR', 'Asia/Katmandu' => 'NP', 'America/Indianapolis' => 'US', 'America/Louisville' => 'US', 'Asia/Rangoon' => 'MM', 'Atlantic/Faeroe' => 'FO', 'Africa/Asmera' => 'ER', 'America/Godthab' => 'GL', 'Pacific/Truk' => 'FM', 'Pacific/Ponape' => 'FM', 'Pacific/Enderbury' => 'KI', 'America/Coral_Harbour' => 'CA' );
	if ( isset( $old[ $zone ] ) ) {
		return $old[ $zone ];
	}
	if ( preg_match( '#^[A-Za-z_]+/[A-Za-z0-9_+/-]{2,40}$#', $zone ) ) {
		try {
			$l = ( new DateTimeZone( $zone ) )->getLocation();
			if ( $l && preg_match( '/^[A-Z]{2}$/', $l['country_code'] ) ) {
				return $l['country_code'];
			}
		} catch ( Exception $e ) {
			return '??';
		}
	}
	return '??';
}

function yw_stats_browser( $ua ) {
	foreach ( array( 'Edge' => 'Edg', 'Opera' => 'OPR/|Opera', 'Samsung Internet' => 'SamsungBrowser', 'Firefox' => 'Firefox|FxiOS', 'Chrome' => 'Chrome|CriOS', 'Safari' => 'Safari' ) as $name => $re ) {
		if ( preg_match( '#' . $re . '#', $ua ) ) {
			return $name;
		}
	}
	return 'Other';
}

/**
 * Where the visitor came from: array( 'group:Name', 'host/path' ), or null for pages of this site and for no origin.
 */
function yw_stats_origin( $url ) {
	$url  = substr( $url, 0, 600 );
	$p    = wp_parse_url( $url );
	$host = isset( $p['host'] ) ? strtolower( preg_replace( '/^www\./', '', $p['host'] ) ) : '';
	if ( ! $host || ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host ) || preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) === $host || yw_spam_score( str_replace( array( '-', '.' ), ' ', $host ), '' ) ) {
		return null;
	}
	static $map = array(
		'search' => array( 'Google' => '^((images|news)\.)?google\.[a-z.]{2,6}$|googlequicksearchbox', 'Bing' => '(^|\.)bing\.com$', 'DuckDuckGo' => '(^|\.)duckduckgo\.com$', 'Yahoo' => 'search\.yahoo\.', 'Yandex' => '(^|\.)(yandex\.[a-z.]+|ya\.ru)$', 'Ecosia' => 'ecosia\.org$', 'Qwant' => 'qwant\.com$', 'Brave Search' => 'search\.brave\.com$', 'Baidu' => 'baidu\.com$', 'Startpage' => 'startpage\.com$', 'Google Scholar' => '^scholar\.google\.' ),
		'ai'     => array( 'ChatGPT' => '(^|\.)(chatgpt|openai)\.com$', 'Perplexity' => 'perplexity\.ai$', 'Claude' => '(^|\.)claude\.ai$', 'Gemini' => '^gemini\.google\.com$', 'Copilot' => 'copilot\.microsoft\.com$', 'Mistral' => 'mistral\.ai$', 'DeepSeek' => 'deepseek\.com$' ),
		'social' => array( 'Facebook' => '(^|\.)(facebook\.com|fb\.me|fb\.com)$', 'Instagram' => '(^|\.)instagram\.com$', 'LinkedIn' => '(^|\.)(linkedin\.com|lnkd\.in)$|linkedin\.android', 'X (Twitter)' => '^t\.co$|(^|\.)(twitter|x)\.com$', 'YouTube' => '(^|\.)(youtube\.com|youtu\.be)$', 'Reddit' => '(^|\.)reddit\.com$', 'Pinterest' => '(^|\.)(pinterest\.[a-z.]+|pin\.it)$', 'TikTok' => '(^|\.)tiktok\.com$', 'WhatsApp' => '(^|\.)(whatsapp\.com|wa\.me)$', 'Telegram' => '(^|\.)(t\.me|telegram\.org)$', 'Quora' => 'quora\.com$', 'Threads' => 'threads\.(net|com)$', 'Bluesky' => 'bsky\.app$', 'Hacker News' => '^news\.ycombinator\.com$' ),
		'mail'   => array( 'Gmail' => '^mail\.google\.com$|\.gm$', 'Outlook' => '(^|\.)(outlook\.(live|office|office365)\.com|safelinks\.protection\.outlook\.com)$', 'Yahoo Mail' => 'mail\.yahoo\.' ),
	);
	foreach ( array( 'ai', 'mail', 'social', 'search' ) as $g ) {
		foreach ( 'search' === $g ? array_reverse( $map[ $g ], true ) : $map[ $g ] as $name => $re ) {
			if ( preg_match( '#' . $re . '#', $host ) ) {
				return array( $g . ':' . $name, 'social' === $g && isset( $p['path'] ) && strlen( $p['path'] ) > 1 ? yw_stats_clean_url( $host . $p['path'] ) : '' );
			}
		}
	}
	return array( 'site:' . $host, yw_stats_clean_url( $host . ( isset( $p['path'] ) ? $p['path'] : '' ) ) );
}

function yw_stats_clean_url( $u ) {
	return rtrim( preg_replace( '/[^\x21\x23-\x26\x28-\x3b\x3d\x3f-\x7e]+/', '', $u ), '/' );
}

/* ---------- Upkeep ---------- */
add_action( 'yw_daily', function () {
	if ( '1' !== get_option( 'yw_stats_db' ) ) {
		return;
	}
	global $wpdb;
	// phpcs:disable WordPress.DB -- table names are fixed; values are prepared.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . yw_stats_table( 'seen' ) . ' WHERE seen_at < %d', time() - 2 * DAY_IN_SECONDS ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . yw_stats_table() . " WHERE kind = 'hour' AND day < %s", wp_date( 'Y-m-d', time() - 14 * DAY_IN_SECONDS ) ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . yw_stats_table() . " WHERE kind IN ('refurl','click') AND day < %s", wp_date( 'Y-m-d', time() - 2 * YEAR_IN_SECONDS ) ) );
	// phpcs:enable
} );

/* ---------- Reading ---------- */
function yw_stats_may() {
	return yw_stats_on() && current_user_can( 'edit_others_posts' );
}

/** Totals per day between two dates: 'Y-m-d' => array( views, visitors ). */
function yw_stats_days( $from, $to, $page = '' ) {
	global $wpdb;
	$out = array();
	for ( $t = strtotime( $from . ' UTC' ); $t <= strtotime( $to . ' UTC' ); $t += DAY_IN_SECONDS ) {
		$out[ gmdate( 'Y-m-d', $t ) ] = array( 0, 0 );
	}
	$k = $page ? md5( 'page|' . $page ) : md5( 'all|' );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, n, u FROM ' . yw_stats_table() . ' WHERE k = %s AND day BETWEEN %s AND %s', $k, $from, $to ) ) as $r ) { // phpcs:ignore WordPress.DB
		$out[ substr( $r->day, 0, 10 ) ] = array( (int) $r->n, (int) $r->u );
	}
	return $out;
}

function yw_stats_top( $kind, $from, $to, $limit = 10 ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT item, SUM(n) AS n, SUM(u) AS u FROM ' . yw_stats_table() . ' WHERE kind = %s AND day BETWEEN %s AND %s GROUP BY item ORDER BY n DESC, item LIMIT %d', $kind, $from, $to, $limit ) ); // phpcs:ignore WordPress.DB
}

function yw_stats_online() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . yw_stats_table( 'seen' ) . ' WHERE seen_at > %d', time() - 5 * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB
}

/** Title and address of a counted page. */
function yw_stats_page( $item ) {
	$fixed = array( '404' => 'Page not found', 'search' => 'Search results', 'archive' => 'Archives' );
	if ( isset( $fixed[ $item ] ) ) {
		return array( $fixed[ $item ], '' );
	}
	if ( 0 === strpos( $item, 'home' ) ) {
		$l = substr( $item, 5 );
		return array( 'Home page' . ( $l && count( yw_langs() ) > 1 ? ' (' . strtoupper( $l ) . ')' : '' ), $l && function_exists( 'pll_home_url' ) ? pll_home_url( $l ) : home_url( '/' ) );
	}
	if ( 0 === strpos( $item, 'a:' ) ) {
		$o = get_post_type_object( substr( $item, 2 ) );
		return array( $o ? $o->labels->name : 'Archives', $o ? (string) get_post_type_archive_link( $o->name ) : '' );
	}
	$id = (int) substr( $item, 1 );
	if ( 't' === $item[0] ) {
		$t = get_term( $id );
		return $t instanceof WP_Term ? array( 'Topic: ' . $t->name, (string) get_term_link( $t ) ) : array( 'A topic that was deleted', '' );
	}
	$t = get_the_title( $id );
	return get_post( $id ) ? array( html_entity_decode( $t ? $t : '(no title)', ENT_QUOTES, 'UTF-8' ), (string) get_permalink( $id ) ) : array( 'A page that was deleted', '' );
}

/* ---------- Chart ---------- */

/** Bars: views in light blue, the visitors among them in dark blue. $rows: array( label, long label, views, visitors ). */
function yw_stats_chart( $rows, $h = 220, $small = false ) {
	$max = 1;
	foreach ( $rows as $r ) {
		$max = max( $max, $r[2] );
	}
	// A round number at the top of the scale.
	$step = pow( 10, floor( log10( $max ) ) );
	foreach ( array( 1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10 ) as $m ) {
		if ( $m * $step >= $max ) {
			$top = (int) ceil( max( 4, $m * $step ) );
			break;
		}
	}
	$n    = count( $rows );
	$out  = '<div class="yws-chart' . ( $small ? ' small' : '' ) . '" style="--h:' . (int) $h . 'px" role="img" aria-label="' . esc_attr( 'Views and visitors, ' . $rows[0][1] . ' to ' . $rows[ $n - 1 ][1] ) . '">';
	foreach ( array( 1, .5, 0 ) as $g ) {
		$out .= '<span class="g" style="bottom:' . ( 100 * $g ) . '%"><b>' . number_format_i18n( $top * $g ) . '</b></span>';
	}
	$out  .= '<div class="b">';
	$every = max( 1, (int) ceil( $n / ( $small ? 4 : 10 ) ) );
	foreach ( $rows as $i => $r ) {
		$tip  = $r[1] . '|' . number_format_i18n( $r[2] ) . '|' . number_format_i18n( $r[3] );
		$out .= '<i tabindex="0" data-t="' . esc_attr( $tip ) . '"><u style="height:' . round( 100 * $r[2] / $top, 2 ) . '%"></u><s style="height:' . round( 100 * min( $r[3], $r[2] ) / $top, 2 ) . '%"></s>'
			. ( 0 === ( $n - 1 - $i ) % $every ? '<em>' . esc_html( $r[0] ) . '</em>' : '' ) . '</i>';
	}
	return $out . '</div></div>';
}

function yw_stats_rows_from_days( $days, $by = '' ) {
	$rows = array();
	foreach ( $days as $d => $v ) {
		$t = strtotime( $d . ' 12:00 UTC' );
		if ( $by ) {
			$m = substr( $d, 0, 'year' === $by ? 4 : 7 );
			if ( ! isset( $rows[ $m ] ) ) {
				$rows[ $m ] = 'year' === $by ? array( $m, $m, 0, 0 ) : array( date_i18n( 'M', $t ), date_i18n( 'F Y', $t ), 0, 0 );
			}
			$rows[ $m ][2] += $v[0];
			$rows[ $m ][3] += $v[1];
		} else {
			$rows[] = array( date_i18n( 'j M', $t ), date_i18n( 'l j F', $t ), $v[0], $v[1] );
		}
	}
	return array_values( $rows );
}

/* ---------- Screens ---------- */
add_action( 'admin_menu', function () {
	if ( yw_stats_on() ) {
		add_menu_page( 'Visitors', 'Visitors', 'edit_others_posts', 'yw-stats', 'yw_stats_screen', 'dashicons-chart-bar', '3.1' );
	}
} );

function yw_stats_assets() {
	$u = get_template_directory_uri() . '/assets/';
	wp_enqueue_style( 'yw-stats', $u . 'admin.css', array(), YW_VER );
	wp_enqueue_script( 'yw-stats', $u . 'admin.js', array(), YW_VER, true );
}
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( in_array( $hook, array( 'toplevel_page_yw-stats', 'toplevel_page_yw-security', 'index.php' ), true ) ) {
		yw_stats_assets();
	}
} );

function yw_stats_delta( $now, $before ) {
	if ( ! $before ) {
		return '';
	}
	$p = (int) round( 100 * ( $now - $before ) / $before );
	return '<small class="' . ( $p >= 0 ? 'up' : 'down' ) . '">' . ( $p >= 0 ? '▲' : '▼' ) . ' ' . abs( $p ) . '%<span> against the period before</span></small>';
}

function yw_stats_tile( $label, $value, $extra = '' ) {
	return '<div class="yws-tile"><p>' . esc_html( $label ) . '</p><strong>' . esc_html( is_numeric( $value ) && (int) $value === $value ? number_format_i18n( $value ) : $value ) . '</strong>' . $extra . '</div>';
}

/** A ranked list with a bar behind each line. $rows: array( html label, number, optional group ). */
function yw_stats_list( $title, $rows, $empty, $head = 'Views' ) {
	$max = $rows ? max( array_column( $rows, 1 ) ) : 0;
	$out = '<section class="yws-card"><header><h2>' . esc_html( $title ) . '</h2><span>' . esc_html( $head ) . '</span></header>';
	if ( ! $rows ) {
		return $out . '<p class="none">' . esc_html( $empty ) . '</p></section>';
	}
	$out .= '<ol>';
	foreach ( $rows as $r ) {
		$out .= '<li style="--w:' . round( 100 * $r[1] / max( 1, $max ), 1 ) . '%"><span>' . $r[0] . ( empty( $r[2] ) ? '' : '<em>' . esc_html( $r[2] ) . '</em>' ) . '</span><b>' . number_format_i18n( $r[1] ) . '</b></li>';
	}
	return $out . '</ol></section>';
}

function yw_stats_ref_rows( $list ) {
	$g   = array( 'search' => 'Search', 'ai' => 'AI assistant', 'social' => 'Social', 'mail' => 'Email', 'site' => 'Website', 'campaign' => 'Campaign', 'direct' => '' );
	$out = array();
	foreach ( $list as $r ) {
		list( $kind, $name ) = array_pad( explode( ':', $r->item, 2 ), 2, '' );
		$label               = 'direct' === $kind ? 'Direct (typed, bookmark or app)' : $name;
		$out[]               = array( 'site' === $kind ? '<a href="' . esc_url( 'https://' . $name ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $label ) . '</a>' : esc_html( $label ), (int) $r->n, isset( $g[ $kind ] ) ? $g[ $kind ] : '' );
	}
	return $out;
}

function yw_stats_page_rows( $list, $args = array() ) {
	$out = array();
	foreach ( $list as $r ) {
		$p     = yw_stats_page( $r->item );
		$out[] = array( '<a href="' . esc_url( add_query_arg( array( 'page' => 'yw-stats', 'p' => $r->item ) + $args, admin_url( 'admin.php' ) ) ) . '">' . esc_html( $p[0] ) . '</a>', (int) $r->n );
	}
	return $out;
}

function yw_stats_plain_rows( $list, $link = false ) {
	$out = array();
	foreach ( $list as $r ) {
		$out[] = array( $link ? '<a href="' . esc_url( 'https://' . $r->item ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $r->item ) . '</a>' : esc_html( $r->item ), (int) $r->n );
	}
	return $out;
}

function yw_stats_country_rows( $list ) {
	$out = array();
	foreach ( $list as $r ) {
		$cc = preg_match( '/^[A-Z]{2}$/', $r->item ) ? $r->item : '';
		// A flag is two letters moved to the "regional indicator" range.
		$flag  = $cc ? '&#' . ( 127397 + ord( $cc[0] ) ) . ';&#' . ( 127397 + ord( $cc[1] ) ) . '; ' : '';
		$out[] = array( $flag . '<span data-cc="' . esc_attr( $cc ) . '">' . esc_html( $cc ? $cc : 'Unknown' ) . '</span>', (int) $r->n );
	}
	return $out;
}

function yw_stats_screen() {
	if ( ! yw_stats_may() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- reading only.
	$ranges = array( 'today' => 'Today', '7' => '7 days', '30' => '30 days', '90' => '90 days', '365' => '12 months', 'all' => 'All time' );
	$range  = isset( $_GET['range'] ) ? sanitize_key( $_GET['range'] ) : '30';
	$range  = isset( $ranges[ $range ] ) ? $range : '30';
	$page   = isset( $_GET['p'] ) ? preg_replace( '/[^a-z0-9:_-]/', '', (string) wp_unslash( $_GET['p'] ) ) : '';
	$all    = isset( $_GET['all'] );
	// phpcs:enable
	$today = wp_date( 'Y-m-d' );
	$base  = strtotime( $today . ' UTC' );
	$n     = 'today' === $range ? 1 : (int) $range;
	if ( 'all' === $range ) {
		global $wpdb;
		$first = (string) $wpdb->get_var( 'SELECT MIN(day) FROM ' . yw_stats_table() . " WHERE kind = 'all'" ); // phpcs:ignore WordPress.DB
		$n     = $first ? max( 1, (int) round( ( $base - strtotime( substr( $first, 0, 10 ) . ' UTC' ) ) / DAY_IN_SECONDS ) + 1 ) : 1;
	}
	$from  = gmdate( 'Y-m-d', $base - ( $n - 1 ) * DAY_IN_SECONDS );
	$days  = yw_stats_days( $from, $today, $page );
	$prev  = 'all' === $range ? array() : yw_stats_days( gmdate( 'Y-m-d', $base - ( 2 * $n - 1 ) * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $base - $n * DAY_IN_SECONDS ), $page );
	$sum   = function ( $d, $i ) {
		return (int) array_sum( array_column( $d, $i ) );
	};
	$views = $sum( $days, 0 );
	$vis   = $sum( $days, 1 );

	if ( 'today' === $range && ! $page ) {
		$hours = array();
		foreach ( yw_stats_top( 'hour', $today, $today, 24 ) as $r ) {
			$hours[ (int) $r->item ] = $r;
		}
		$rows = array();
		for ( $i = 0; $i < 24; $i++ ) {
			$rows[] = array( sprintf( '%02d:00', $i ), sprintf( 'Today, %02d:00 to %02d:59', $i, $i ), isset( $hours[ $i ] ) ? (int) $hours[ $i ]->n : 0, isset( $hours[ $i ] ) ? (int) $hours[ $i ]->u : 0 );
		}
	} else {
		$rows = yw_stats_rows_from_days( $days, $n > 1100 ? 'year' : ( $n > 100 ? 'month' : '' ) );
	}

	$self = function ( $a ) {
		return esc_url( add_query_arg( array( 'page' => 'yw-stats' ) + $a, admin_url( 'admin.php' ) ) );
	};
	echo '<div class="wrap yws"><h1>Visitors</h1>';
	settings_errors( 'yw_stats' );
	if ( $page ) {
		$p = yw_stats_page( $page );
		echo '<p class="yws-one"><a href="' . $self( array( 'range' => $range ) ) . '">← All pages</a> <strong>' . esc_html( $p[0] ) . '</strong> ' . ( $p[1] ? '<a href="' . esc_url( $p[1] ) . '">View</a>' : '' ) . '</p>'; // phpcs:ignore -- escaped above.
	}
	echo '<nav class="yws-range" aria-label="Period">';
	foreach ( $ranges as $k => $l ) {
		echo '<a href="' . $self( array( 'range' => $k ) + ( $page ? array( 'p' => $page ) : array() ) ) . '"' . ( (string) $k === $range ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>'; // phpcs:ignore
	}
	echo '</nav>';
	// phpcs:disable WordPress.Security.EscapeOutput -- built and escaped in the functions above.
	echo '<div class="yws-tiles">' . yw_stats_tile( 'Views', $views, yw_stats_delta( $views, $sum( $prev, 0 ) ) );
	echo yw_stats_tile( $page ? 'Visits that began here' : 'Visitors', $vis, yw_stats_delta( $vis, $sum( $prev, 1 ) ) );
	if ( ! $page ) {
		echo yw_stats_tile( 'Views per visitor', $vis ? number_format_i18n( $views / $vis, 1 ) : '–' ) . yw_stats_tile( 'On the site now', yw_stats_online() );
	}
	echo '</div><section class="yws-card wide"><header><h2>' . ( $n > 1100 ? 'By year' : ( $n > 100 ? 'By month' : ( 'today' === $range && ! $page ? 'By hour' : 'By day' ) ) ) . '</h2><span class="yws-key"><i></i> Views <i class="v"></i> ' . ( $page ? 'Visits that began here' : 'Visitors' ) . '</span></header>' . yw_stats_chart( $rows ) . '</section>';
	if ( ! $page ) {
		$l = $all ? 200 : 10;
		$g = array( 'range' => $range );
		echo '<div class="yws-grid">';
		echo yw_stats_list( 'Where visitors come from', yw_stats_ref_rows( yw_stats_top( 'ref', $from, $today, $l ) ), 'No origin recorded in this period.', 'Visits' );
		echo yw_stats_list( 'Pages', yw_stats_page_rows( yw_stats_top( 'page', $from, $today, $l ), $g ), 'No views in this period.' );
		echo yw_stats_list( 'Countries', yw_stats_country_rows( yw_stats_top( 'country', $from, $today, $l ) ), 'No views in this period.' );
		echo yw_stats_list( 'Pages that link here', yw_stats_plain_rows( yw_stats_top( 'refurl', $from, $today, $l ), true ), 'No visit from a link on another site in this period.', 'Visits' );
		echo yw_stats_list( 'Clicks to other sites', yw_stats_plain_rows( yw_stats_top( 'click', $from, $today, $l ), true ), 'No click to another site in this period.', 'Clicks' );
		echo yw_stats_list( 'Campaigns (UTM)', yw_stats_plain_rows( yw_stats_top( 'campaign', $from, $today, $l ) ), 'No link with campaign tags was used in this period.' );
		echo yw_stats_list( 'Devices', yw_stats_plain_rows( yw_stats_top( 'device', $from, $today, $l ) ), 'No views in this period.' );
		echo yw_stats_list( 'Browsers', yw_stats_plain_rows( yw_stats_top( 'browser', $from, $today, $l ) ), 'No views in this period.' );
		echo '</div><p class="yws-foot">' . ( $all ? '<a href="' . $self( $g ) . '">Show the first 10 of each</a>' : '<a href="' . $self( $g + array( 'all' => 1 ) ) . '">Show all lines</a>' );
		echo ' · <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=yw_stats_csv&range=' . $n ), 'yw_stats_csv' ) ) . '">Download as CSV</a>';
		if ( yw_stats_jetpack() ) {
			echo ' · <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=yw_stats_jetpack' ), 'yw_stats_jetpack' ) ) . '">Bring in past totals from Jetpack</a>';
		}
		echo '</p>';
	}
	// phpcs:enable
	echo '<p class="yws-foot">A visitor is counted once a day. You and other people who write on the site are not counted, nor are known robots. No cookies are used and no IP address is stored.</p></div>';
}

/* On the dashboard, first thing after signing in. */
add_action( 'wp_dashboard_setup', function () {
	if ( yw_stats_may() ) {
		wp_add_dashboard_widget( 'yw_stats_w', 'Visitors', 'yw_stats_widget', null, null, 'normal', 'high' );
	}
}, 1 );

function yw_stats_widget() {
	$today = wp_date( 'Y-m-d' );
	$b     = strtotime( $today . ' UTC' );
	$from  = gmdate( 'Y-m-d', $b - 29 * DAY_IN_SECONDS );
	$days  = yw_stats_days( $from, $today );
	$last  = array_values( $days );
	$week  = array_slice( $last, -7 );
	// phpcs:disable WordPress.Security.EscapeOutput -- built and escaped in the functions above.
	echo '<div class="yws in-box"><div class="yws-tiles">' . yw_stats_tile( 'Visitors today', $last[29][1] ) . yw_stats_tile( 'Views today', $last[29][0] ) . yw_stats_tile( 'Visitors, 7 days', (int) array_sum( array_column( $week, 1 ) ) ) . yw_stats_tile( 'On the site now', yw_stats_online() ) . '</div>';
	echo '<p class="yws-key"><i></i> Views <i class="v"></i> Visitors, last 30 days</p>' . yw_stats_chart( yw_stats_rows_from_days( $days ), 120, true );
	echo '<div class="yws-grid">' . yw_stats_list( 'Where they come from', yw_stats_ref_rows( yw_stats_top( 'ref', $from, $today, 5 ) ), 'Nothing yet.', '30 days' ) . yw_stats_list( 'Pages', yw_stats_page_rows( yw_stats_top( 'page', $from, $today, 5 ) ), 'Nothing yet.', '30 days' ) . '</div>';
	echo '<p class="yws-foot"><a href="' . esc_url( admin_url( 'admin.php?page=yw-stats' ) ) . '">All statistics</a></p></div>';
	// phpcs:enable
}

/* In the bar at the top: the last 14 days and today's visitors. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! yw_stats_may() || '1' !== get_option( 'yw_stats_db' ) ) {
		return;
	}
	$b    = strtotime( wp_date( 'Y-m-d' ) . ' UTC' );
	$days = array_values( yw_stats_days( gmdate( 'Y-m-d', $b - 13 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $b ) ) );
	$max  = max( 1, max( array_column( $days, 0 ) ) );
	$svg  = '';
	foreach ( $days as $i => $d ) {
		$h    = max( 1, round( 16 * $d[0] / $max, 1 ) );
		$svg .= 'M' . ( $i * 5 ) . ' 16v-' . $h . 'h3.5v' . $h . 'z'; // One path: the bar's own styles reset the height of shapes.
	}
	$bar->add_node( array(
		'id'    => 'yw-stats',
		'title' => '<svg viewBox="0 0 69 16" width="69" height="16" style="vertical-align:middle;fill:#9ec5f4!important;display:inline-block" aria-hidden="true"><path d="' . $svg . '"/></svg> <span class="ab-label">' . number_format_i18n( $days[13][1] ) . '</span><span class="screen-reader-text"> visitors today</span>',
		'href'  => admin_url( 'admin.php?page=yw-stats' ),
		'meta'  => array( 'title' => sprintf( 'Today: %1$s visitors, %2$s views', number_format_i18n( $days[13][1] ), number_format_i18n( $days[13][0] ) ) ),
	) );
}, 90 );

/* ---------- Take it with you ---------- */
add_action( 'admin_post_yw_stats_csv', function () {
	check_admin_referer( 'yw_stats_csv' );
	if ( ! yw_stats_may() ) {
		wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
	}
	$n    = min( 3660, max( 1, isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30 ) );
	$to   = wp_date( 'Y-m-d' );
	$from = gmdate( 'Y-m-d', strtotime( $to . ' UTC' ) - ( $n - 1 ) * DAY_IN_SECONDS );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="visitors-' . $from . '-' . $to . '.csv"' );
	$f   = fopen( 'php://output', 'w' );
	$put = function ( $row ) use ( $f ) {
		// A cell that starts like a formula would run in a spreadsheet.
		fputcsv( $f, array_map( function ( $c ) {
			return preg_match( '/^[=+\-@\t\r]/', (string) $c ) ? "'" . $c : $c;
		}, $row ), ',', '"', '' );
	};
	$put( array( 'What', 'Item', 'Views', 'Visitors' ) );
	foreach ( yw_stats_days( $from, $to ) as $d => $v ) {
		$put( array( 'Day', $d, $v[0], $v[1] ) );
	}
	foreach ( array( 'ref' => 'Origin', 'page' => 'Page', 'country' => 'Country', 'refurl' => 'Link from', 'click' => 'Click to', 'campaign' => 'Campaign', 'device' => 'Device', 'browser' => 'Browser' ) as $k => $l ) {
		foreach ( yw_stats_top( $k, $from, $to, 5000 ) as $r ) {
			$put( array( $l, 'page' === $k ? yw_stats_page( $r->item )[0] : $r->item, $r->n, $r->u ) );
		}
	}
	exit;
} );

/** Jetpack's own reader of its statistics, when Jetpack is here and its totals were not brought in yet. */
function yw_stats_jetpack() {
	return current_user_can( 'manage_options' ) && ! get_option( 'yw_stats_jp' ) && class_exists( '\Automattic\Jetpack\Stats\WPCOM_Stats' );
}

add_action( 'admin_post_yw_stats_jetpack', function () {
	check_admin_referer( 'yw_stats_jetpack' );
	if ( ! yw_stats_jetpack() ) {
		wp_die( 'Not available.', '', array( 'response' => 403 ) );
	}
	global $wpdb;
	$jp    = new \Automattic\Jetpack\Stats\WPCOM_Stats();
	$first = $wpdb->get_var( 'SELECT MIN(day) FROM ' . yw_stats_table() . " WHERE kind = 'all'" ); // phpcs:ignore WordPress.DB
	$end   = strtotime( ( $first ? substr( $first, 0, 10 ) : wp_date( 'Y-m-d' ) ) . ' UTC' ) - DAY_IN_SECONDS;
	$got   = 0;
	$zero  = 0;
	$why   = '';
	for ( $i = 0; $i < 40 && $zero < 4; $i++ ) { // Ten years at most, 90 days at a time.
		$r = $jp->get_visits( array( 'unit' => 'day', 'quantity' => 0 === $i ? 30 : 90, 'date' => gmdate( 'Y-m-d', $end ), 'stat_fields' => 'views,visitors' ) );
		if ( is_wp_error( $r ) || empty( $r['data'] ) ) {
			$why = is_wp_error( $r ) ? $r->get_error_message() : '';
			break;
		}
		$c   = array_flip( isset( $r['fields'] ) ? $r['fields'] : array( 'period', 'views', 'visitors' ) );
		$any = 0;
		$min = $end;
		foreach ( $r['data'] as $row ) {
			$d = (string) $row[ $c['period'] ];
			$n = (int) $row[ $c['views'] ];
			if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', $d ) || strtotime( $d . ' UTC' ) > $end ) {
				continue;
			}
			$min = min( $min, strtotime( $d . ' UTC' ) );
			if ( $n ) {
				yw_stats_add( $d, 'all', '', $n, isset( $c['visitors'] ) ? (int) $row[ $c['visitors'] ] : 0 );
				$any++;
			}
		}
		$got += $any;
		$zero = $any ? 0 : $zero + 1;
		$end  = $min - DAY_IN_SECONDS;
	}
	if ( $got ) {
		update_option( 'yw_stats_jp', time(), false );
	}
	add_settings_error( 'yw_stats', 'jp', $got ? sprintf( 'Daily totals of %d days were brought in from Jetpack.', $got ) : 'Jetpack gave no totals. ' . $why, $got ? 'success' : 'error' );
	set_transient( 'settings_errors', get_settings_errors(), 30 );
	wp_safe_redirect( admin_url( 'admin.php?page=yw-stats&range=all&settings-updated=1' ) );
	exit;
} );
