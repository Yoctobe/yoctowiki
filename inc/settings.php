<?php
/**
 * Appearance > Yoctowiki: who may comment, the portfolio, and the security switches.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_opt_defaults() {
	return array( 'comments' => 'members', 'portfolio' => 'auto', 'intro' => '', 'users' => 1, 'login' => 1, 'xmlrpc' => 1, 'editor' => 1, 'headers' => 1, 'stats' => 1, 'limit' => 1, 'apppw' => 1, 'admins' => 1, 'closed' => 1, 'spam' => 1, 'uploads' => 1, 'alerts' => 1, 'wponly' => 0 );
}

function yw_opt( $key ) {
	$o = wp_parse_args( (array) get_option( 'yw_settings', array() ), yw_opt_defaults() );
	return $o[ $key ];
}

function yw_opt_clean( $v ) {
	$v   = (array) $v;
	$out = array(
		'comments'  => isset( $v['comments'] ) && in_array( $v['comments'], array( 'off', 'members', 'all' ), true ) ? $v['comments'] : 'members',
		'portfolio' => isset( $v['portfolio'] ) && in_array( $v['portfolio'], array( 'auto', 'on', 'off' ), true ) ? $v['portfolio'] : 'auto',
		'intro'     => sanitize_textarea_field( isset( $v['intro'] ) ? $v['intro'] : '' ),
	);
	foreach ( array( 'users', 'login', 'xmlrpc', 'editor', 'headers', 'stats', 'limit', 'apppw', 'admins', 'closed', 'spam', 'uploads', 'alerts', 'wponly' ) as $k ) {
		$out[ $k ] = empty( $v[ $k ] ) ? 0 : 1;
	}
	return $out;
}

add_action( 'admin_init', function () {
	register_setting( 'yw_settings', 'yw_settings', array( 'type' => 'array', 'sanitize_callback' => 'yw_opt_clean' ) );
} );

add_action( 'admin_menu', function () {
	add_theme_page( 'Yoctowiki', 'Yoctowiki', 'manage_options', 'yoctowiki', 'yw_settings_page' );
} );

function yw_settings_page() {
	echo '<div class="wrap"><h1>Yoctowiki</h1>';
	settings_errors();
	echo '<form method="post" action="options.php">';
	settings_fields( 'yw_settings' );

	echo '<h2>Comments</h2><table class="form-table" role="presentation"><tr><th scope="row">Who can comment</th><td><fieldset>';
	foreach ( array( 'off' => 'Nobody: comments are off and existing ones are hidden (not deleted)', 'members' => 'Signed-in users only', 'all' => 'Everyone' ) as $k => $l ) {
		echo '<label style="display:block;margin:.3em 0"><input type="radio" name="yw_settings[comments]" value="' . esc_attr( $k ) . '"' . checked( yw_opt( 'comments' ), $k, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	echo '</fieldset>' . ( yw_opt( 'closed' ) ? '<p class="description"><strong>"Only administrators can post" is on (Security, below), so visitors and other accounts cannot comment, whatever is chosen here.</strong></p>' : '' ) . '<p class="description">One article can still be closed with its own "Allow comments" box.</p>';
	if ( 'members' === yw_opt( 'comments' ) && ! get_option( 'users_can_register' ) ) {
		echo '<p class="description">New visitors cannot create an account on this site at the moment (Settings > General > Membership), so only people who already have one can comment.</p>';
	}
	if ( class_exists( 'Disable_Comments' ) ) {
		echo '<p class="description"><strong>The plugin "Disable Comments" is active and also turns comments off.</strong> Deactivate it to use this setting.</p>';
	}
	echo '</td></tr></table>';

	echo '<h2>Portfolio</h2><table class="form-table" role="presentation"><tr><th scope="row"><label for="yw_pf">Portfolio</label></th><td><select id="yw_pf" name="yw_settings[portfolio]">';
	foreach ( array( 'auto' => 'Automatic (on for ayoubb)', 'on' => 'On', 'off' => 'Off' ) as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( yw_opt( 'portfolio' ), $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select>';
	if ( yw_pf_on() ) {
		echo ' <a href="' . esc_url( (string) get_post_type_archive_link( 'portfolio' ) ) . '">View it</a>';
	}
	echo '</td></tr><tr><th scope="row"><label for="yw_intro">Introduction</label></th><td><textarea id="yw_intro" name="yw_settings[intro]" rows="3" class="large-text">' . esc_textarea( yw_opt( 'intro' ) ) . '</textarea><p class="description">One or two sentences under the title of the portfolio page. Empty shows the site tagline.</p></td></tr></table>';

	echo '<h2>Visitors</h2><table class="form-table" role="presentation"><tr><th scope="row">Statistics</th><td><label><input type="checkbox" name="yw_settings[stats]" value="1"' . checked( (bool) yw_opt( 'stats' ), true, false ) . '> Count visitors and show where they come from</label>' . ( yw_opt( 'stats' ) ? ' <a href="' . esc_url( admin_url( 'admin.php?page=yw-stats' ) ) . '">See them</a>' : '' ) . '<p class="description">Kept on this site. No cookies, no IP addresses, no outside company.</p></td></tr></table>';

	echo '<h2>Security</h2><p>The state of the site, the record of sign-ins and the check for hidden code are on the <a href="' . esc_url( admin_url( 'admin.php?page=yw-security' ) ) . '">Security page</a>.</p><table class="form-table" role="presentation"><tr><th scope="row">Protection</th><td><fieldset>';
	$sec = array(
		'closed'  => array( 'Only administrators can post', 'No new accounts. Nobody but a signed-in administrator can write, change, upload or comment: not authors, not guests, not hidden code. Existing comments stay visible.' ),
		'wponly'  => array( 'Sign in with WordPress.com only', 'Passwords of this site are refused. You sign in with your WordPress.com account and its two-step, through Jetpack (free). Starts after your first successful sign-in that way, so you cannot lock yourself out.' ),
		'limit'   => array( 'Limit wrong logins', 'Five wrong tries and an address has to wait: 15 minutes, then an hour, then a day.' ),
		'spam'    => array( 'Hold back betting and pharmacy spam', 'A text that looks like casino or pharmacy spam is not published, whatever way it comes in. You can allow it on the Security page.' ),
		'admins'  => array( 'Only an administrator can make an administrator', 'Hidden code cannot give itself an administrator account through WordPress.' ),
		'apppw'   => array( 'No application passwords', 'Closes the separate keys that programs can use to write on the site without the login page. Switch this off if one of your tools needs such a key.' ),
		'uploads' => array( 'No programs in the uploads folder', 'The web server refuses to run a program that was hidden among the pictures (Apache and LiteSpeed servers).' ),
		'alerts'  => array( 'Email me about important events', 'New administrator, sign-in from a new device, plugin switched on, spam held back. To ' . get_option( 'admin_email' ) . ', at most one an hour of each kind.' ),
		'users'   => array( 'Hide user names', 'Visitors cannot list the accounts of this site or find a login name by number.' ),
		'login'   => array( 'Same message for every failed login', 'The login page no longer says whether the name or the password was wrong.' ),
		'xmlrpc'  => array( 'Close the old remote door (XML-RPC)', 'Blocks password guessing and pingback abuse through xmlrpc.php. Jetpack keeps working.' ),
		'editor'  => array( 'No code editing in the dashboard', 'Someone who gets into an administrator account cannot paste code into themes or plugins there.' ),
		'headers' => array( 'Browser protection headers', 'Other sites cannot show this one in a frame, and browsers stop guessing file types.' ),
	);
	foreach ( $sec as $k => $l ) {
		echo '<label style="display:block;margin:.5em 0"><input type="checkbox" name="yw_settings[' . esc_attr( $k ) . ']" value="1"' . checked( (bool) yw_opt( $k ), true, false ) . '> <strong>' . esc_html( $l[0] ) . '</strong><br><span class="description" style="margin-left:1.8em">' . esc_html( $l[1] ) . '</span></label>';
	}
	echo '</fieldset></td></tr></table>';
	submit_button();
	echo '</form></div>';
}
