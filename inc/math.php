<?php
/**
 * Maths: LaTeX in articles, drawn with KaTeX.
 *
 * Understands $…$, $$…$$, \(…\), \[…\], $latex …$ and [latex]…[/latex]. Formulas are lifted out before WordPress
 * "improves" quotes and dashes, then put back as plain, escaped text that KaTeX draws. KaTeX is part of the
 * theme (no outside request) and is only loaded on pages that contain a formula. Prices such as $100 stay text.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Clean one formula: line breaks and markup added by editors go, the braces they lose come back. */
function yw_tex_clean( $s ) {
	$s = preg_replace( '#</?em>(?=\s*\{)#i', '_', $s ); // A Markdown editor read _{…}…_{…} as italics.
	$s = preg_replace( '#<br\s*/?>|</?em>#i', ' ', $s );
	$s = html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$s = str_replace( array( '\left{', '\right}', "\xc2\xa0" ), array( '\left\{', '\right\}', ' ' ), $s );
	// Commands that Microsoft Word writes and LaTeX does not know.
	$s = preg_replace( array( '/\\\\funcapply(?![a-z])\s*/', '/\\\\hairsp([A-Za-z]+)/', '/\\\\hairsp(?![A-Za-z])/', '/\\\\(left|right)\s*\\\\parallel(?![a-z])/' ), array( ' ', '\\\\,\\\\operatorname{$1}', '\\\\,', '\\\\$1\\\\|' ), $s );
	$s = trim( preg_replace( '/\s+/', ' ', $s ) );
	// Rows of a matrix or an aligned block whose double backslash was cut to one.
	if ( false === strpos( $s, '\\\\' ) && preg_match( '/\\\\begin\{(?:aligned|align|array|cases|[bpvBV]?matrix|gathered)\*?\}/', $s ) ) {
		$s = preg_replace( '/(?<=[\s}\d])\\\\ (?=\S)/', '\\\\\\\\ ', $s );
	}
	return $s;
}

/** Is the text between two dollar signs a formula, or just two prices in one sentence? */
function yw_is_tex( $s ) {
	$s = yw_tex_clean( $s );
	if ( '' === $s || strlen( $s ) > 6000 || ! preg_match( '/[A-Za-z\\\\]/', $s ) ) {
		return false;
	}
	if ( preg_match( '/\\\\(?:[A-Za-z]+|[{|])/', $s ) ) {
		return ! preg_match( '/^[A-Za-z_]\w*\s*(?:->|::|\.?=\s*[\'"$\\\\]?[A-Z]\w+\\\\)/', $s ); // Not PHP code.
	}
	// Without a LaTeX command: only short expressions made of single letters, such as $x_i + 1$.
	$bare = preg_replace( '/[_^](?:\{[^{}]*\}|.)/', ' ', $s );
	return strlen( $s ) < 200 && preg_match( '/^[\w\s+\-*\/=<>().,|:;\[\]{}^\'!]+$/', $bare ) && ! preg_match( preg_match( '/[=^]/', $s ) && ! preg_match( '/\s[A-Za-z]{2}/', $s ) ? '/[A-Za-z]{3}/' : '/[A-Za-z]{2}/', $bare ); // "E=mc^2", but not "$5 or so = $6".
}

/**
 * Take the formulas out of a piece of HTML.
 *
 * @param string   $html Raw article HTML.
 * @param callable $put  Receives ( formula, own line? ), returns what goes in its place.
 */
function yw_tex_walk( $html, $put ) {
	if ( false === strpos( $html, '$' ) && false === strpos( $html, '\\' ) && false === stripos( $html, '[latex' ) ) {
		return $html;
	}
	// Set aside comments, code and every tag except line breaks and italics: a formula never crosses them.
	$kept = array();
	$text = preg_replace_callback(
		'#<!--.*?-->|<(pre|code|script|style|textarea|kbd|samp|svg|math)\b.*?</\1\s*>|<(?!br\b|/?em>)/?[a-zA-Z][^>]*>|\x01#s',
		function ( $m ) use ( &$kept ) {
			$kept[] = $m[0];
			return "\x01" . ( count( $kept ) - 1 ) . "\x01";
		},
		$html
	);
	if ( null === $text ) {
		return $html;
	}
	$text = yw_tex_scan( $text, $put );
	return preg_replace_callback( "/\x01(\d+)\x01/", function ( $m ) use ( $kept ) {
		return $kept[ (int) $m[1] ];
	}, $text );
}

function yw_tex_scan( $text, $put, $depth = 0 ) {
	$ends = array( '$$' => '$$', '\\[' => '\\]', '\\(' => '\\)', '$' => '$' );
	$out  = '';
	$pos  = 0;
	$n    = 0;
	// At most 3000 signs are looked at, and a formula is at most 6000 characters long, so no page can keep the server busy.
	while ( ++$n < 3000 && preg_match( '/\$\$|\\\\[\[(]|\[latex[^\]\x01]{0,60}\]|(?<![\\\\$\w])\$/', $text, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
		list( $open, $at ) = $m[0];
		$from = $at + strlen( $open );
		$end  = isset( $ends[ $open ] ) ? $ends[ $open ] : '[/latex]';
		$in   = substr( $text, $from, 6000 );
		$wall = strpos( $in, "\x01" ); // The next tag: a formula ends before it.
		$in   = false === $wall ? $in : substr( $in, 0, $wall );
		$len  = strpos( $in, $end );
		while ( false !== $len && $len > 0 && '\\' === $in[ $len - 1 ] && '$' === $end[0] && ( $len < 2 || '\\' !== $in[ $len - 2 ] ) ) {
			$len = strpos( $in, $end, $len + 1 ); // "\$" is a written dollar sign.
		}
		$out .= substr( $text, $pos, $at - $pos );
		$pos  = $at;
		$to   = false === $len ? 0 : $from + $len + strlen( $end );
		$in   = false === $len ? '' : substr( $in, 0, $len );
		$own  = '$$' === $open || '\\[' === $open;
		if ( '$' === $open ) {
			$in = preg_replace( '/^latex\s/', '', $in );
			if ( preg_match( '/^[\d$]/', substr( $text, $to, 1 ) ) ) {
				$in = ''; // "$5-$10": the second sign belongs to a price.
			}
			$own = (bool) preg_match( '/^\s*<br\s*\/?>.*<br\s*\/?>\s*$/s', $in );
		}
		if ( '$$' === $open && ! $depth && preg_match( '/(?<!\\\\)\$/', $in ) ) {
			// "$$ $a$ text $b$ $$": the outer pair is decoration around ordinary inline formulas.
			$one  = preg_match( '/^(?:\s|<br\s*\/?>)*\$([^$]+)\$(?:\s|<br\s*\/?>)*$/', $in, $x );
			$out .= $one ? $put( yw_tex_clean( $x[1] ), true ) : yw_tex_scan( $in, $put, 1 );
			$pos  = $to;
		} elseif ( yw_is_tex( $in ) ) {
			$out .= $put( yw_tex_clean( $in ), $own );
			$pos  = $to;
		} else {
			$out .= $open; // Not a formula: step over the sign and go on.
			$pos  = $from;
		}
	}
	return $out . substr( $text, $pos );
}

/** Does this article contain a formula? Decides whether KaTeX is loaded. */
function yw_has_tex( $post = null ) {
	static $seen = array();
	$post = get_post( $post );
	if ( ! $post || post_password_required( $post ) ) {
		return false;
	}
	if ( ! isset( $seen[ $post->ID ] ) ) {
		$n = 0;
		yw_tex_walk( $post->post_content, function () use ( &$n ) {
			++$n;
			return '';
		} );
		$seen[ $post->ID ] = $n > 0;
	}
	return $seen[ $post->ID ];
}

/* Out before WordPress works on the text (blocks 9, quotes 10), back in after it. */
add_filter( 'the_content', function ( $html ) {
	if ( doing_filter( 'get_the_excerpt' ) ) {
		return yw_tex_plain( $html, true ); // An automatic summary is being made from the article.
	}
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $html;
	}
	$GLOBALS['yw_tex'] = array();
	return yw_tex_walk( $html, function ( $tex, $own ) {
		$GLOBALS['yw_tex'][] = array( $tex, $own );
		return "\x02" . ( count( $GLOBALS['yw_tex'] ) - 1 ) . "\x02";
	} );
}, 5 );

add_filter( 'the_content', function ( $html ) {
	if ( empty( $GLOBALS['yw_tex'] ) || ! in_the_loop() || ! is_main_query() ) {
		return $html;
	}
	$tex = $GLOBALS['yw_tex'];
	// A paragraph that holds nothing but formulas: each one gets its own centred line.
	$html = preg_replace_callback( "#<p[^>]*>(?:\s|<br\s*/?>|[\x02\d])+</p>#", function ( $m ) use ( &$tex ) {
		if ( preg_match_all( "/\x02(\d+)\x02/", $m[0], $n ) && '' === trim( wp_strip_all_tags( preg_replace( "/\x02\d+\x02/", '', $m[0] ) ) ) ) {
			foreach ( $n[1] as $i ) {
				$tex[ $i ][1] = true;
			}
		}
		return $m[0];
	}, $html );
	// A line break beside a formula that already has its own line would leave a gap.
	$html = preg_replace_callback( "/(?:<br\s*\/?>\s*)?\x02(\d+)\x02(?:\s*<br\s*\/?>)?/", function ( $m ) use ( $tex ) {
		if ( ! isset( $tex[ $m[1] ] ) ) {
			return '';
		}
		list( $t, $own ) = $tex[ $m[1] ];
		$span = '<span class="tex' . ( $own ? ' tex-d' : '' ) . '">' . htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ) . '</span>';
		return $own ? $span : preg_replace( "/\x02\d+\x02/", addcslashes( $span, '\\$' ), $m[0] );
	}, $html );
	$GLOBALS['yw_tex'] = array();
	return $html;
}, 19 );

/** A readable version for summaries, lists and search results, where formulas cannot be drawn. */
function yw_tex_plain( $s, $html = false ) {
	if ( false === strpos( (string) $s, '\\' ) && false === strpos( (string) $s, '$' ) ) {
		return $s;
	}
	return yw_tex_walk( $s, function ( $t ) use ( $html ) {
		static $sign = null;
		if ( null === $sign ) {
			$sign = array( 'leq' => '≤', 'le' => '≤', 'geq' => '≥', 'ge' => '≥', 'neq' => '≠', 'cdot' => '·', 'times' => '×', 'in' => '∈', 'sum' => '∑', 'prod' => '∏', 'infty' => '∞', 'partial' => '∂', 'nabla' => '∇', 'approx' => '≈', 'pm' => '±', 'to' => '→', 'rightarrow' => '→', 'gets' => '←', 'mid' => '|', 'ldots' => '…', 'cdots' => '…', 'cup' => '∪', 'cap' => '∩', 'emptyset' => '∅' );
			foreach ( array( 'alpha' => 'α', 'beta' => 'β', 'gamma' => 'γ', 'delta' => 'δ', 'epsilon' => 'ε', 'eta' => 'η', 'theta' => 'θ', 'lambda' => 'λ', 'mu' => 'μ', 'pi' => 'π', 'rho' => 'ρ', 'sigma' => 'σ', 'tau' => 'τ', 'phi' => 'φ', 'chi' => 'χ', 'psi' => 'ψ', 'omega' => 'ω', 'Delta' => 'Δ', 'Sigma' => 'Σ', 'Omega' => 'Ω' ) as $k => $v ) {
				$sign[ $k ] = $v;
			}
		}
		$t = preg_replace( '/\\\\frac\s*\{([^{}]*)\}\s*\{([^{}]*)\}/', '($1)/($2)', $t );
		$t = preg_replace_callback( '/\\\\([A-Za-z]+)\s?/', function ( $m ) use ( $sign ) {
			return isset( $sign[ $m[1] ] ) ? $sign[ $m[1] ] : '';
		}, $t );
		$t = trim( preg_replace( '/\s+/', ' ', str_replace( array( '\\', '{', '}' ), '', $t ) ) );
		return $html ? htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ) : $t;
	} );
}
add_filter( 'get_the_excerpt', function ( $s ) {
	return yw_tex_plain( $s );
}, 5 );

add_action( 'wp_head', function () {
	if ( is_singular() && yw_has_tex( get_queried_object() ) ) {
		$u = get_template_directory_uri() . '/assets/katex/';
		echo '<link rel="preload" href="' . esc_url( $u . 'fonts/KaTeX_Main-Regular.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
		echo '<link rel="stylesheet" id="yw-katex-css" href="' . esc_url( $u . 'katex.min.css?ver=' . YW_VER ) . '">' . "\n";
	}
}, 6 );

/** The part of the page script that draws the formulas. Links and raw HTML inside formulas stay off. */
function yw_tex_js() {
	if ( ! is_singular() || ! yw_has_tex( get_queried_object() ) ) {
		return '';
	}
	return "var K=d.createElement('script');K.src=" . wp_json_encode( get_template_directory_uri() . '/assets/katex/katex.min.js?ver=' . YW_VER ) . ";K.onload=function(){d.querySelectorAll('.tex').forEach(function(x){var s=x.textContent;x.dataset.tex=s;try{katex.render(s,x,{displayMode:x.classList.contains('tex-d'),throwOnError:false,errorColor:'inherit',strict:false,trust:false,maxSize:20,maxExpand:300})}catch(e){x.textContent=s}});var W=function(){d.querySelectorAll('.tex:not(.tex-d):not(.tex-w)').forEach(function(x){if(x.getBoundingClientRect().width>x.closest('p,li,td,th,dd,figcaption,h2,h3,h4,div').clientWidth)x.classList.add('tex-w')})};W();if(d.fonts)d.fonts.ready.then(W);addEventListener('resize',W,{passive:true})};d.head.appendChild(K);";
}
