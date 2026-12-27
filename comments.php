<?php
/**
 * Comments.
 */
defined( 'ABSPATH' ) || exit;
if ( post_password_required() || ( ! comments_open() && ! get_comments_number() ) ) {
	return;
}
?>
<section class="comments" id="comments">
<?php if ( have_comments() ) : ?>
<h2><?php echo esc_html( yw_t( 'Comments' ) ); ?> (<?php echo esc_html( get_comments_number() ); ?>)</h2>
<ol><?php wp_list_comments( array( 'style' => 'ol', 'short_ping' => true, 'avatar_size' => 0 ) ); ?></ol>
	<?php the_comments_pagination(); ?>
<?php endif; ?>
<?php
if ( comments_open() ) {
	comment_form( array( 'title_reply_before' => '<h2 id="reply-title">', 'title_reply_after' => '</h2>' ) );
}
?>
</section>
