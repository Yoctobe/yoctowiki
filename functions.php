<?php
/**
 * Yoctowiki — fast encyclopedia-style theme.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'YW_VER', '2.10.0' );

require get_template_directory() . '/inc/settings.php';
require get_template_directory() . '/inc/security.php';
require get_template_directory() . '/inc/guard.php';
require get_template_directory() . '/inc/sso.php';
require get_template_directory() . '/inc/check.php';
require get_template_directory() . '/inc/stats.php';
require get_template_directory() . '/inc/update.php';
require get_template_directory() . '/inc/i18n.php';
require get_template_directory() . '/inc/presets.php';
require get_template_directory() . '/inc/lang.php';
require get_template_directory() . '/inc/topics.php';
require get_template_directory() . '/inc/toc.php';
require get_template_directory() . '/inc/nav.php';
require get_template_directory() . '/inc/math.php';
require get_template_directory() . '/inc/content.php';
require get_template_directory() . '/inc/notes.php';
require get_template_directory() . '/inc/comments.php';
require get_template_directory() . '/inc/portfolio.php';
require get_template_directory() . '/inc/seo.php';
require get_template_directory() . '/inc/video.php';
require get_template_directory() . '/inc/promo.php';
require get_template_directory() . '/inc/social.php';
require get_template_directory() . '/inc/widgets.php';

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'custom-logo', array( 'height' => 96, 'width' => 400, 'flex-width' => true, 'flex-height' => true ) );
	register_nav_menus( array(
		'primary' => yw_t( 'Main menu' ),
		'footer'  => yw_t( 'Footer menu' ),
	) );
	add_image_size( 'yw-thumb', 288, 192, true );
	$GLOBALS['content_width'] = 881;
} );

/**
 * Colour mode: light, unless the visitor chose dark. Printed as the first thing in the head, before any
 * stylesheet or plugin, so a refresh never paints one mode and then the other. The attributes keep
 * Cloudflare and cache plugins from postponing it.
 */
function yw_mode_first() {
	echo "<script data-cfasync=\"false\" data-no-optimize=\"1\" data-no-defer=\"1\" data-no-minify=\"1\">var ywMode=function(t){var h=document.documentElement;if(t=='dark')h.dataset.theme=t;else delete h.dataset.theme;document.querySelector('meta[name=color-scheme]').content=t=='dark'?t:'light'};try{ywMode(localStorage.getItem('yw-theme'))}catch(e){}</script>\n"
		. "<style>html{background:#fff}html[data-theme=dark]{background:#191d20}</style>\n";
}

/* ---------- Speed: one inlined stylesheet, no script files, less core bloat ---------- */
add_action( 'wp_head', function () {
	$uri   = get_template_directory_uri();
	echo '<link rel="preload" href="' . esc_url( $uri . '/assets/fonts/inter.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	if ( 'serif' === yw_reading() ) {
		echo '<link rel="preload" href="' . esc_url( $uri . '/assets/fonts/source-serif-vf.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	}
	$css = get_transient( 'yw_css_' . YW_VER );
	if ( false === $css ) {
		$css = (string) file_get_contents( get_template_directory() . '/style.css' );
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = str_replace( 'url(assets/', 'url(' . $uri . '/assets/', $css );
		$css = trim( preg_replace( '/\s*\n\s*/', '', $css ) );
		set_transient( 'yw_css_' . YW_VER, $css, DAY_IN_SECONDS );
	}
	echo '<style id="yw-css">' . $css . yw_preset_css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	$js = yw_promo_js();
	if ( $js ) {
		echo '<script>' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}, 5 );

/**
 * One small inline script, assembled from only the parts this page needs:
 * colour mode always; copy, zoom, video and contents-tracking only when present.
 */
add_action( 'wp_footer', function () {
	$js = "var h=d.documentElement,I=function(i){return d.getElementById(i)},b=I('yw-mode'),t=I('yw-toc'),n=I('yw-nav'),T=I('yw-top'),B=I('yw-burger'),F=I('yw-find'),D;"
		. "if(b)b.onclick=function(){var k=h.dataset.theme=='dark'?'light':'dark';ywMode(k);try{localStorage.setItem('yw-theme',k)}catch(e){}};"
		// Back button, and other open tabs of the site: same mode everywhere.
		. "addEventListener('pageshow',function(e){if(e.persisted)try{ywMode(localStorage.getItem('yw-theme'))}catch(x){}});addEventListener('storage',function(e){if(e.key=='yw-theme')ywMode(e.newValue)});"
		// Keep the current article in view inside the navigation column.
		. "if(n){var c=n.querySelector('[aria-current]');if(c)n.scrollTop=c.offsetTop-n.clientHeight/2}"
		// Phones: the menu button opens one panel with contents, section navigation and main menu.
		. "function dr(o){if(o&&!D){D=d.createElement('div');D.className='drawer';[t,n,T.querySelector('.menu')].forEach(function(x){if(x){x=x.cloneNode(true);x.removeAttribute('id');D.appendChild(x)}});d.body.appendChild(D);D.onclick=function(e){if(e.target.closest('a'))dr(0)}}h.classList.toggle('nav-open',!!o);B.setAttribute('aria-expanded',!!o)}"
		. "B.onclick=function(){sr(0);dr(!h.classList.contains('nav-open'))};"
		. "function sr(o){T.classList.toggle('s-open',!!o);F.setAttribute('aria-expanded',!!o);if(o)T.querySelector('.search input').focus()}"
		. "F.onclick=function(){dr(0);sr(!T.classList.contains('s-open'))};"
		. "d.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key=='k'){e.preventDefault();sr(1)}else if(e.key=='Escape'){dr(0);sr(0)}});"
		. "function cp(s,k){if(navigator.clipboard&&isSecureContext)navigator.clipboard.writeText(s).then(k,function(){});else{var a=d.createElement('textarea');a.value=s;a.style.position='fixed';d.body.appendChild(a);a.select();try{d.execCommand('copy');k()}catch(x){}a.remove()}}";
	if ( is_singular( 'post' ) ) {
		// Page tools: copy the link, or the article as Markdown.
		$js .= "function md(n){var o='';n.childNodes.forEach(function(c){if(c.nodeType==3){o+=c.textContent.replace(/\\s+/g,' ');return}if(c.nodeType!=1||c.matches('.anchor,.fnb,.pick,.soc,button,script,style,iframe,svg'))return;if(c.matches('.fnr')){o+='['+c.textContent+']';return}if(c.matches('.tex')){var q=c.matches('.tex-d')?'$$':'$';o+=q+(c.dataset.tex||c.textContent)+q;return}var g=c.tagName,m=/^H([1-6])$/.exec(g);if(g=='PRE'){o+='\\n\\n```\\n'+c.textContent.trim()+'\\n```\\n\\n';return}if(g=='IMG'){o+='!['+c.alt+']('+c.src+')';return}var i=md(c),x=i.trim();"
			. "o+=m?'\\n\\n'+'#'.repeat(m[1])+' '+x+'\\n\\n':g=='LI'?'\\n'+(c.parentNode.tagName=='OL'?[].indexOf.call(c.parentNode.children,c)+1+'. ':'- ')+x:g=='TR'?'\\n| '+[].map.call(c.cells,function(y){return md(y).trim()}).join(' | ')+' |'+(c.querySelector('th')&&!c.previousElementSibling?'\\n|'+' --- |'.repeat(c.cells.length):''):g=='A'&&c.href?'['+i+']('+c.href+')':/^(STRONG|B)$/.test(g)?'**'+i+'**':/^(EM|I)$/.test(g)?'*'+i+'*':g=='CODE'?'`'+c.textContent+'`':g=='BR'?'\\n':g=='BLOCKQUOTE'?'\\n\\n> '+x.replace(/\\n+/g,'\\n> ')+'\\n\\n':/^(P|DIV|UL|OL|TABLE|FIGURE|FIGCAPTION|SECTION)$/.test(g)?'\\n\\n'+x+'\\n\\n':i});return o}"
			. "d.querySelectorAll('[data-copy]').forEach(function(x){x.onclick=function(){var u=(d.querySelector('link[rel=canonical]')||location).href,q=x.lastElementChild,w=q.textContent,s=x.dataset.copy=='md'?('# '+d.querySelector('h1').textContent.trim()+'\\n\\n'+u+'\\n\\n'+md(I('yw-entry'))).replace(/[ \\t]+\\n/g,'\\n').replace(/\\n{3,}/g,'\\n\\n').trim()+'\\n':u;cp(s,function(){q.textContent=x.dataset.done;x.classList.add('ok');setTimeout(function(){q.textContent=w;x.classList.remove('ok')},1600)})}});";
	}

	if ( ! empty( $GLOBALS['yw_toc_items'] ) && count( $GLOBALS['yw_toc_items'] ) >= 3 ) {
		// Highlight the section being read in the contents list.
		$js .= "if(t&&'IntersectionObserver'in window){var m=[],cur;t.querySelectorAll('a').forEach(function(a){var x=d.getElementById(decodeURIComponent(a.hash.slice(1)));if(x)m.push([x,a])});"
			. "var spy=function(){var n=m[0];m.forEach(function(p){if(p[0].getBoundingClientRect().top<innerHeight*.3)n=p});if(n&&n[1]!==cur){if(cur)cur.classList.remove('on');cur=n[1];cur.classList.add('on')}};"
			. "var o=new IntersectionObserver(spy,{rootMargin:'0px 0px -70% 0px',threshold:[0,1]});m.forEach(function(p){o.observe(p[0])});spy()}";
	}
	if ( ! empty( $GLOBALS['yw_has_code'] ) ) {
		$js .= "d.addEventListener('click',function(e){var c=e.target.closest('.copy');if(c)cp(c.nextElementSibling.innerText,function(){c.classList.add('ok');setTimeout(function(){c.classList.remove('ok')},1600)})});";
	}
	if ( ! empty( $GLOBALS['yw_has_img'] ) ) {
		$js .= 'var L=' . wp_json_encode( array( yw_t( 'View image larger' ), yw_t( 'Close' ) ) ) . ",Z,R=/\\.(jpe?g|png|gif|webp|avif|svg)(\\?|$)/i;"
			. "function zo(i){var a=i.closest('a'),u=i.currentSrc||i.src,w=0;if(a&&R.test(a.href))u=a.href;else(i.getAttribute('srcset')||'').split(',').forEach(function(x){x=x.trim().split(/\\s+/);var n=parseInt(x[1])||0;if(n>w){w=n;u=x[0]}});"
			. "if(!Z){Z=d.createElement('dialog');Z.className='zoom';Z.innerHTML='<img alt=\"\"><p></p><button type=\"button\" aria-label=\"'+L[1]+'\">×</button>';d.body.appendChild(Z);Z.onclick=function(e){if(e.target.tagName=='IMG')Z.classList.toggle('full');else Z.close()};Z.addEventListener('close',function(){Z.classList.remove('full')})}"
			. "var f=i.closest('figure'),c=f&&f.querySelector('figcaption'),g=Z.firstChild;g.src=u;g.alt=i.alt;Z.children[1].textContent=c?c.textContent:i.dataset.n?'':i.alt;Z.showModal()}"
			. "if(window.HTMLDialogElement){d.querySelectorAll('.entry img').forEach(function(i){var a=i.closest('a');if(i.closest('.video,.pick')||i.width<120||(a&&!R.test(a.href)))return;i.classList.add('z');i.tabIndex=0;i.setAttribute('role','button');i.setAttribute('aria-label',L[0]+(i.alt?': '+i.alt:''));if(!i.alt){i.alt=L[0];i.dataset.n=1}});"
			. "d.addEventListener('click',function(e){var i=e.target.closest('img.z');if(i){e.preventDefault();zo(i)}});"
			. "d.addEventListener('keydown',function(e){if(e.key=='Enter'&&e.target.matches('img.z'))zo(e.target)})}";
	}
	if ( ! empty( $GLOBALS['yw_has_video'] ) ) {
		// The player is only created when the visitor presses play.
		$js .= "d.addEventListener('click',function(e){var v=e.target.closest('a.video');if(!v||!/^https:\\/\\/(www\\.youtube-nocookie\\.com\\/embed|player\\.vimeo\\.com\\/video)\\/[\\w-]+\\?/.test(v.dataset.embed))return;e.preventDefault();var f=d.createElement('iframe'),w=d.createElement('div');f.src=v.dataset.embed;f.allow='autoplay; encrypted-media; picture-in-picture; fullscreen';f.allowFullscreen=true;f.referrerPolicy='strict-origin-when-cross-origin';f.title=v.getAttribute('aria-label')||'';w.className='video';w.appendChild(f);v.replaceWith(w)});";
	}
	$js .= yw_notes_js() . yw_tex_js() . yw_pf_js();
	echo '<script>(function(d){' . $js . '})(document)</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}, 99 );

add_action( 'init', function () {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
} );
add_filter( 'emoji_svg_url', '__return_false' );
add_filter( 'should_load_separate_core_block_assets', '__return_true' );
add_action( 'wp_enqueue_scripts', function () {
	wp_dequeue_style( 'global-styles' );
	wp_dequeue_style( 'classic-theme-styles' );
	wp_deregister_script( 'wp-embed' );
	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}, 100 );
add_filter( 'excerpt_length', function () { return 28; } );
add_filter( 'excerpt_more', function () { return '…'; } );

/* ---------- Template helpers ---------- */
function yw_logo() {
	$name = get_bloginfo( 'name' );
	echo '<a class="brand" href="' . esc_url( yw_home() ) . '" rel="home" aria-label="' . esc_attr( $name ) . '">';
	$id   = get_theme_mod( 'custom_logo' );
	$file = get_template_directory() . '/assets/logos/' . yw_preset() . '.svg';
	$img  = $id ? wp_get_attachment_image( $id, 'full', false, array( 'alt' => $name, 'loading' => 'eager', 'decoding' => 'async' ) ) : '';
	if ( $img ) { // Empty when the chosen image was deleted.
		echo $img; // phpcs:ignore -- escaped by WordPress.
	} elseif ( is_readable( $file ) ) {
		echo file_get_contents( $file ); // phpcs:ignore -- bundled, trusted SVG.
	} else {
		echo esc_html( $name );
	}
	echo '</a>';
}

function yw_reading_time( $post = null ) {
	$words = str_word_count( wp_strip_all_tags( get_post_field( 'post_content', $post ) ) );
	return max( 1, (int) round( $words / 220 ) );
}

/** "4 min read", with non-breaking spaces so it never splits across two lines. */
function yw_reading_label( $post = null ) {
	return str_replace( ' ', "\xc2\xa0", sprintf( yw_t( '%d min read' ), yw_reading_time( $post ) ) );
}

function yw_breadcrumb_items() {
	$items = array( array( yw_t( 'Home' ), yw_home() ) );
	if ( is_singular( 'post' ) ) {
		$cat = yw_primary_category( get_queried_object_id() );
		if ( $cat ) {
			foreach ( array_reverse( get_ancestors( $cat->term_id, 'category' ) ) as $aid ) {
				$items[] = array( get_cat_name( $aid ), get_category_link( $aid ) );
			}
			$items[] = array( $cat->name, get_category_link( $cat ) );
		}
		$items[] = array( get_the_title(), '' );
	} elseif ( is_page() ) {
		foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $pid ) {
			$items[] = array( get_the_title( $pid ), get_permalink( $pid ) );
		}
		$items[] = array( get_the_title(), '' );
	} elseif ( is_singular( 'portfolio' ) ) {
		$items[] = array( yw_t( 'Portfolio' ), (string) get_post_type_archive_link( 'portfolio' ) );
		$items[] = array( yw_pf_name( get_queried_object() ), '' );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		if ( is_category() ) {
			foreach ( array_reverse( get_ancestors( get_queried_object_id(), 'category' ) ) as $aid ) {
				$items[] = array( get_cat_name( $aid ), get_category_link( $aid ) );
			}
		}
		$items[] = array( single_term_title( '', false ), '' );
	} elseif ( is_search() ) {
		$items[] = array( yw_t( 'Search' ), '' );
	} elseif ( is_archive() ) {
		$items[] = array( wp_strip_all_tags( get_the_archive_title() ), '' );
	}
	return $items;
}

function yw_breadcrumbs() {
	if ( is_front_page() ) {
		return;
	}
	$items = yw_breadcrumb_items();
	echo '<nav class="crumbs" aria-label="' . esc_attr( yw_t( 'Breadcrumb' ) ) . '"><ol>';
	foreach ( $items as $it ) {
		echo '<li>' . ( $it[1] ? '<a href="' . esc_url( $it[1] ) . '">' . esc_html( $it[0] ) . '</a>' : '<span aria-current="page">' . esc_html( $it[0] ) . '</span>' ) . '</li>';
	}
	echo '</ol></nav>';
}

/** Date, author and reading time under the headline. */
function yw_byline() {
	$author = get_the_author();
	echo '<p class="meta"><time datetime="' . esc_attr( get_the_modified_date( 'c' ) ) . '">' . esc_html( sprintf( yw_t( 'Updated %s' ), get_the_modified_date() ) ) . '</time>';
	if ( $author ) {
		echo '&nbsp;· ' . sprintf( esc_html( yw_t( 'By %s' ) ), '<a href="' . esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ) . '" rel="author">' . esc_html( $author ) . '</a>' ); // phpcs:ignore
	}
	echo '&nbsp;· ' . esc_html( yw_reading_label() ) . '</p>';
}

/** Small inline icons, so no icon font is loaded. */
function yw_icon( $name, $echo = true, $class = '' ) {
	static $p = array(
		'menu'   => '<path d="M3 6h18M3 12h18M3 18h18"/>',
		'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
		'sun'    => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
		'moon'   => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/>',
		'copy'   => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
		'topic'  => '<path d="M4 5.500A1.500 1.500 0 0 1 5.500 4H10l2 2.500h6.500A1.500 1.500 0 0 1 20 8v10.500a1.500 1.500 0 0 1-1.500 1.500h-13A1.500 1.500 0 0 1 4 18.500Z"/><path d="M8 11.500h8M8 15.500h5"/>',
		'check'  => '<path d="m4 12 5 5L20 6"/>',
		'link'   => '<path d="M10 14a4 4 0 0 0 6 .4l3-3a4.2 4.2 0 0 0-6-6l-1.5 1.5M14 10a4 4 0 0 0-6-.4l-3 3a4.2 4.2 0 0 0 6 6l1.500-1.500"/>',
		'info'   => '<circle cx="12" cy="12" r="11" fill="currentColor" stroke="none"/><path d="M12 6.500v7M12 17.300v.2" stroke="var(--bg)" stroke-width="2.600"/>',
		'alert'  => '<path d="M12 2 23 21.500H1Z" fill="currentColor" stroke="currentColor" stroke-linejoin="round"/><path d="M12 9v5.500M12 18v.1" stroke="var(--bg)" stroke-width="2.400"/>',
	);
	$svg = '<svg' . ( $class || in_array( $name, array( 'sun', 'moon' ), true ) ? ' class="' . esc_attr( $class ? $class : $name ) . '"' : '' ) . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[ $name ] . '</svg>';
	if ( $echo ) {
		echo $svg; // phpcs:ignore -- fixed markup.
	}
	return $svg;
}

function yw_item() {
	$v     = yw_video();
	$thumb = '';
	if ( has_post_thumbnail() ) {
		$thumb = get_the_post_thumbnail( null, 'yw-thumb', array( 'alt' => '' ) );
	} elseif ( $v && $v['thumb'] ) {
		$thumb = '<img src="' . esc_url( str_replace( 'hqdefault', 'mqdefault', $v['thumb'] ) ) . '" alt="" width="320" height="180" loading="lazy" decoding="async">';
	}
	echo '<article class="item">';
	if ( $thumb ) {
		echo '<a href="' . esc_url( get_permalink() ) . '" tabindex="-1" aria-hidden="true"' . ( $v ? ' class="v"' : '' ) . '>' . $thumb . '</a>'; // phpcs:ignore
	}
	echo '<div><h2><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h2>';
	echo '<p>' . esc_html( get_the_excerpt() ) . '</p>';
	echo '<p class="meta"><time datetime="' . esc_attr( get_the_modified_date( 'c' ) ) . '">' . esc_html( get_the_modified_date() ) . '</time>&nbsp;· ' . esc_html( yw_reading_label() ) . '</p></div></article>';
}

function yw_pagination() {
	the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => '‹', 'next_text' => '›', 'screen_reader_text' => yw_t( 'Pages' ) ) );
}

/* ---------- Customizer ---------- */
add_action( 'customize_register', function ( $c ) {
	$c->add_section( 'yw', array( 'title' => 'Yoctowiki', 'priority' => 30 ) );
	$c->add_setting( 'yw_preset', array( 'default' => 'auto', 'sanitize_callback' => 'sanitize_key' ) );
	$c->add_control( 'yw_preset', array(
		'section' => 'yw',
		'label'   => yw_t( 'Brand preset' ),
		'type'    => 'select',
		'choices' => array( 'auto' => 'Auto (by domain)', 'default' => 'Default', 'magazinescience' => 'Magazine Science', 'ayoubb' => 'ayoubb', 'analyticaltoxicology' => 'Analytical Toxicology' ),
	) );
	$c->add_setting( 'yw_font', array( 'default' => 'sans', 'sanitize_callback' => 'sanitize_key' ) );
	$c->add_control( 'yw_font', array(
		'section' => 'yw',
		'label'   => yw_t( 'Reading font' ),
		'type'    => 'select',
		'choices' => array( 'sans' => 'Inter (documentation style)', 'serif' => 'Source Serif 4 (newspaper style)' ),
	) );
	$c->add_setting( 'yw_nav_order', array( 'default' => 'title', 'sanitize_callback' => 'sanitize_key' ) );
	$c->add_control( 'yw_nav_order', array(
		'section' => 'yw',
		'label'   => yw_t( 'Section navigation order' ),
		'type'    => 'select',
		'choices' => array( 'title' => 'A–Z', 'date' => 'Newest first', 'old' => 'Oldest first' ),
	) );
	if ( yw_langs() ) {
		$c->add_setting( 'yw_switch', array( 'default' => 1, 'sanitize_callback' => 'absint' ) );
		$c->add_control( 'yw_switch', array( 'section' => 'yw', 'label' => 'Language button in the top bar', 'type' => 'checkbox' ) );
	}
	$c->add_setting( 'yw_accent', array( 'default' => '', 'sanitize_callback' => 'sanitize_hex_color' ) );
	$c->add_control( new WP_Customize_Color_Control( $c, 'yw_accent', array( 'section' => 'yw', 'label' => yw_t( 'Link colour (light mode)' ) ) ) );
} );

/**
 * On activation WordPress rebuilds its address rules before Polylang is ready, which can lose the /en/ or
 * /fr/ addresses. Clear them once the request is over: the next visit builds the complete set.
 */
add_action( 'after_switch_theme', function () {
	add_action( 'shutdown', function () {
		delete_option( 'rewrite_rules' );
	} );
} );

/** Visitors do not see menu links to pages that are drafts or in the trash. */
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	return array_filter( $items, function ( $i ) {
		return 'post_type' !== $i->type || 'publish' === get_post_status( (int) $i->object_id );
	} );
} );
