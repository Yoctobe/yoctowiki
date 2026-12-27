<?php
/**
 * Comments.
 */
if ( post_password_required() ) {
	return;
}
?>
<section class="comments" id="comments">
<?php if ( have_comments() ) : ?>
<h2><?php echo esc_html( yw_t( 'Comments' ) ); ?> (<?php echo esc_html( get_comments_number() ); ?>)</h2>
<ol><?php wp_list_comments( array( 'style' => 'ol', 'short_ping' => true, 'avatar_size' => 0 ) ); ?></ol>
	<?php the_comments_pagination(); ?>
<?php endif; ?>
<?php comment_form(); ?>
</section>
