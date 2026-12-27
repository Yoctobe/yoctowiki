<?php
/**
 * Widget areas, the Promotion and Social profiles widgets, and the matching editor blocks.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'widgets_init', function () {
	$areas = array(
		'yw-side' => array( 'Right column', 'Beside articles and lists, on desktop screens.' ),
		'yw-end'  => array( 'After the article', 'Below every article.' ),
		'yw-home' => array( 'Home page', 'Between the topics and the latest articles.' ),
		'yw-foot' => array( 'Footer', 'Above the footer links, on every page.' ),
	);
	foreach ( $areas as $id => $a ) {
		register_sidebar( array( 'id' => $id, 'name' => $a[0], 'description' => $a[1], 'before_widget' => '<div class="wd %2$s">', 'after_widget' => '</div>', 'before_title' => '<p class="wd-t">', 'after_title' => '</p>' ) );
	}
	register_widget( 'YW_Promo_Widget' );
	register_widget( 'YW_Social_Widget' );
} );

function yw_widgets( $id ) {
	if ( is_active_sidebar( $id ) ) {
		echo '<div class="wds wds-' . esc_attr( substr( $id, 3 ) ) . '">';
		dynamic_sidebar( $id );
		echo '</div>';
	}
}

class YW_Promo_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct( 'yw_promo_w', 'Promotion', array( 'description' => 'One of your promotions: banner, card or text.', 'show_instance_in_rest' => true ) );
	}
	public function widget( $args, $in ) {
		$html = yw_promo_by_hand( isset( $in['id'] ) ? (int) $in['id'] : 0 );
		if ( $html ) {
			echo $args['before_widget'] . $html . $args['after_widget']; // phpcs:ignore -- escaped in yw_promo_html().
		}
	}
	public function form( $in ) {
		$cur = isset( $in['id'] ) ? (int) $in['id'] : 0;
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'id' ) ) . '">Promotion</label> <select class="widefat" id="' . esc_attr( $this->get_field_id( 'id' ) ) . '" name="' . esc_attr( $this->get_field_name( 'id' ) ) . '"><option value="0">Take turns</option>';
		foreach ( yw_promos() as $id => $p ) {
			echo '<option value="' . (int) $id . '"' . selected( $cur, $id, false ) . '>' . esc_html( $p['title'] ) . '</option>';
		}
		echo '</select></p>';
	}
	public function update( $new, $old ) {
		return array( 'id' => isset( $new['id'] ) ? absint( $new['id'] ) : 0 );
	}
}

class YW_Social_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct( 'yw_social_w', 'Social profiles', array( 'description' => 'Your profiles with follower counts.', 'show_instance_in_rest' => true ) );
	}
	public function widget( $args, $in ) {
		$html = yw_social_html();
		if ( $html ) {
			echo $args['before_widget'] . ( empty( $in['title'] ) ? '' : $args['before_title'] . esc_html( $in['title'] ) . $args['after_title'] ) . $html . $args['after_widget']; // phpcs:ignore
		}
	}
	public function form( $in ) {
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'title' ) ) . '">Title</label> <input class="widefat" type="text" id="' . esc_attr( $this->get_field_id( 'title' ) ) . '" name="' . esc_attr( $this->get_field_name( 'title' ) ) . '" value="' . esc_attr( isset( $in['title'] ) ? $in['title'] : yw_t( 'Follow us' ) ) . '"></p>';
	}
	public function update( $new, $old ) {
		return array( 'title' => sanitize_text_field( isset( $new['title'] ) ? $new['title'] : '' ) );
	}
}

/* The same two as blocks for the article editor (WordPress 7.0 and later; older versions use the shortcodes). */
add_action( 'init', function () {
	if ( version_compare( get_bloginfo( 'version' ), '7.0', '<' ) ) {
		return;
	}
	register_block_type( 'yoctowiki/promo', array(
		'title'           => 'Promotion',
		'description'     => 'One of your promotions. Enter its number, or 0 to take turns.',
		'category'        => 'widgets',
		'icon'            => 'megaphone',
		'attributes'      => array( 'id' => array( 'type' => 'integer', 'label' => 'Promotion number (0 = take turns)', 'default' => 0 ) ),
		'supports'        => array( 'autoRegister' => true, 'html' => false ),
		'render_callback' => function ( $a ) {
			return yw_promo_by_hand( isset( $a['id'] ) ? (int) $a['id'] : 0 );
		},
	) );
	register_block_type( 'yoctowiki/social', array(
		'title'           => 'Social profiles',
		'description'     => 'Your profiles with follower counts.',
		'category'        => 'widgets',
		'icon'            => 'share',
		'supports'        => array( 'autoRegister' => true, 'html' => false ),
		'render_callback' => function () {
			return yw_social_html();
		},
	) );
} );

/** The right column: contents list, then profiles, promotion and widgets. Built once, '' when empty. */
function yw_rail() {
	static $html = null;
	if ( null !== $html ) {
		return $html;
	}
	if ( is_singular( 'portfolio' ) || yw_pf_is_list() ) {
		$html = ''; // Projects have their own column.
		return $html;
	}
	ob_start();
	if ( is_singular() && ! empty( $GLOBALS['yw_toc_items'] ) ) {
		yw_toc( $GLOBALS['yw_toc_items'] );
	}
	if ( is_singular( 'post' ) ) {
		yw_social( 'side', yw_t( 'Follow us' ) );
		yw_promo( 'side' );
	}
	if ( ! is_home() && ! is_front_page() && ! is_404() ) {
		yw_widgets( 'yw-side' );
	}
	$in   = trim( ob_get_clean() );
	$html = '' === $in ? '' : '<div class="side">' . $in . '</div>';
	return $html;
}
