<?php
/**
 * Who may comment: nobody, signed-in users, or everyone (Appearance > Yoctowiki).
 *
 * The rule is applied where comments are stored, not only where the form is shown, so it also holds for
 * direct posts to wp-comments-post.php, the REST API, XML-RPC and forms added by plugins.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** May the current visitor add a comment, as far as the site-wide setting goes? */
function yw_may_comment() {
	if ( yw_opt( 'closed' ) ) {
		return current_user_can( 'manage_options' );
	}
	$who = yw_opt( 'comments' );
	return 'all' === $who || ( 'members' === $who && is_user_logged_in() );
}

/* Off: closed everywhere. Existing comments stay in the database and in the dashboard, but are not shown. */
add_filter( 'comments_open', function ( $open ) {
	return 'off' === yw_opt( 'comments' ) || ( yw_opt( 'closed' ) && ! current_user_can( 'manage_options' ) ) ? false : $open;
}, 50 );
add_filter( 'comments_array', function ( $list ) {
	return 'off' === yw_opt( 'comments' ) ? array() : $list;
}, 50 );
add_filter( 'get_comments_number', function ( $n ) {
	return 'off' === yw_opt( 'comments' ) && ! is_admin() ? 0 : $n;
}, 50 );
add_filter( 'feed_links_show_comments_feed', function ( $show ) {
	return 'off' === yw_opt( 'comments' ) ? false : $show;
} );
add_action( 'template_redirect', function () {
	if ( is_comment_feed() && 'off' === yw_opt( 'comments' ) ) {
		wp_die( 'Comments are closed.', '', array( 'response' => 404 ) );
	}
}, 1 );

/* Signed-in users only: WordPress's own switch, so its form and messages follow. */
add_filter( 'pre_option_comment_registration', function ( $v ) {
	return 'members' === yw_opt( 'comments' ) ? '1' : $v;
} );
add_filter( 'rest_allow_anonymous_comments', function ( $ok ) {
	return 'all' === yw_opt( 'comments' ) ? $ok : false;
}, 50 );

/** The last gate before a comment is stored, whatever way it came in. */
add_filter( 'preprocess_comment', function ( $c ) {
	if ( yw_may_comment() ) {
		return $c;
	}
	$type = isset( $c['comment_type'] ) ? $c['comment_type'] : '';
	if ( ! in_array( $type, array( '', 'comment', 'pingback', 'trackback' ), true ) || ( is_user_logged_in() && current_user_can( 'moderate_comments' ) ) ) {
		return $c; // Orders, notes and other private records that plugins keep as comments; moderators answering.
	}
	wp_die( esc_html( yw_t( 'off' === yw_opt( 'comments' ) ? 'Comments are closed.' : 'Sign in to comment.' ) ), '', array( 'response' => 403, 'back_link' => true ) );
}, 1 );

/** Reading comments through the REST API follows the same switch. */
add_filter( 'rest_pre_dispatch', function ( $out, $server, $req ) {
	if ( null === $out && 'off' === yw_opt( 'comments' ) && 0 === strpos( $req->get_route(), '/wp/v2/comments' ) && ! current_user_can( 'moderate_comments' ) ) {
		return new WP_Error( 'yw_comments_off', 'Comments are closed.', array( 'status' => 403 ) );
	}
	return $out;
}, 10, 3 );

/* Links between sites ("pingbacks") are almost only spam and can be used to attack others. */
add_filter( 'pings_open', '__return_false', 50 );

/** Form: a clear "sign in" line in place of the form for visitors who may not comment. */
add_filter( 'comment_form_defaults', function ( $d ) {
	$d['must_log_in'] = '<p class="must-log-in"><a class="btn" href="' . esc_url( wp_login_url( (string) get_permalink() . '#respond' ) ) . '">' . esc_html( yw_t( 'Sign in to comment' ) ) . '</a></p>';
	return $d;
}, 50 );
