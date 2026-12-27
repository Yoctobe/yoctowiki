<?php
/**
 * Content polish done on the server: code blocks get a copy button and syntax colours,
 * notes become cards, wide tables scroll. No highlighting library is loaded in the browser.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colour a piece of code. Takes raw text, returns safe HTML.
 * One pass, one regular expression; unknown languages are left plain by the caller.
 */
function yw_highlight( $code, $lang ) {
	$esc = function ( $s ) {
		return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
	};
	if ( strlen( $code ) > 60000 || in_array( $lang, array( 'text', 'plain', 'txt', 'none' ), true ) ) {
		return $esc( $code );
	}
	$hash  = array( 'py', 'python', 'sh', 'bash', 'shell', 'zsh', 'rb', 'ruby', 'yml', 'yaml', 'r', 'perl', 'toml', 'ini', 'conf', 'dockerfile', 'docker', 'makefile', 'powershell', 'nginx', 'php' );
	$slash = array( 'js', 'javascript', 'jsx', 'ts', 'typescript', 'tsx', 'java', 'c', 'cpp', 'c++', 'cs', 'csharp', 'go', 'rust', 'kotlin', 'swift', 'php', 'scss', 'less', 'dart', 'scala', 'groovy' );
	$dash  = array( 'sql', 'mysql', 'pgsql', 'plsql', 'lua' );

	if ( 'hl7' === $lang ) {
		$re = '~(?P<n>^[A-Z][A-Z0-9]{2}(?=\|))|(?P<p>[|^\~&]+)~m';
	} elseif ( in_array( $lang, array( 'html', 'xml', 'svg', 'markup' ), true ) ) {
		$re = '~(?P<c><!--.*?-->)|(?P<t></?[a-zA-Z][\w:.-]*|/?>)|(?P<s>"[^"\n]*"|\'[^\'\n]*\')~s';
	} else {
		$com = array();
		if ( in_array( $lang, $slash, true ) || in_array( $lang, $dash, true ) || 'css' === $lang ) {
			$com[] = '/\*.*?\*/';
		}
		if ( in_array( $lang, $slash, true ) ) {
			$com[] = '(?<![:\w\\\\])//[^\n]*';
		}
		if ( in_array( $lang, $hash, true ) ) {
			$com[] = '(?<![\w&$\'"{])#[^\n]*';
		}
		if ( in_array( $lang, $dash, true ) ) {
			$com[] = '--[^\n]*';
		}
		$str = '"(?:\\\\.|[^"\\\\\n])*"|\'(?:\\\\.|[^\'\\\\\n])*\'|`(?:\\\\.|[^`\\\\])*`';
		if ( in_array( $lang, array( 'py', 'python' ), true ) ) {
			$str = '"""[\s\S]*?"""|\'\'\'[\s\S]*?\'\'\'|' . $str;
		}
		$kw = 'abstract|and|as|async|await|break|case|catch|class|const|continue|def|default|del|do|done|echo|elif|else|end|enum|esac|except|export|extends|false|False|fi|final|finally|fn|for|foreach|from|func|function|global|if|implements|import|in|interface|is|lambda|let|match|namespace|new|nil|None|not|null|or|package|pass|private|protected|public|raise|return|self|static|struct|super|switch|then|this|throw|true|True|try|typeof|use|var|void|while|with|yield';
		if ( in_array( $lang, $dash, true ) ) {
			$kw = '(?i:select|from|where|and|or|not|null|insert|into|values|update|set|delete|create|alter|drop|table|index|view|join|inner|left|right|outer|on|group|by|order|having|limit|offset|as|distinct|union|all|case|when|then|else|end|is|in|like|between|exists|primary|key|foreign|references|default|count|sum|avg|min|max|with)';
		}
		$key = in_array( $lang, array( 'yml', 'yaml', 'toml', 'ini', 'conf' ), true ) ? '(?P<t>^[ \t-]*[\w.-]+(?=\s*[:=](?:\s|$)))|' : '';
		$re  = '~(?P<c>' . ( $com ? implode( '|', $com ) : '(?!)' ) . ')|(?P<s>' . $str . ')|' . $key . '(?P<n>\b(?:0x[\da-fA-F]+|\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)\b)|(?P<k>\b(?:' . $kw . ')\b)~sm';
	}

	$out = '';
	$pos = 0;
	if ( ! @preg_match_all( $re, $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) { // phpcs:ignore
		return $esc( $code );
	}
	foreach ( $ms as $m ) {
		$txt = $m[0][0];
		if ( '' === $txt ) {
			continue;
		}
		$cls = 'k';
		foreach ( array( 'c', 's', 'n', 'k', 't', 'p' ) as $g ) {
			if ( isset( $m[ $g ] ) && is_array( $m[ $g ] ) && $m[ $g ][1] >= 0 && '' !== $m[ $g ][0] ) {
				$cls = $g;
				break;
			}
		}
		$out .= $esc( substr( $code, $pos, $m[0][1] - $pos ) ) . '<span class="' . $cls . '">' . $esc( $txt ) . '</span>';
		$pos  = $m[0][1] + strlen( $txt );
	}
	return $out . $esc( substr( $code, $pos ) );
}

function yw_code_block( $m ) {
	$attrs = $m[1];
	$inner = $m[2];
	if ( false !== strpos( $attrs, 'wp-block-verse' ) ) {
		return $m[0];
	}
	$code_attrs = '';
	$body       = $inner;
	$has_code   = false;
	if ( preg_match( '#^\s*<code\b([^>]*)>(.*)</code>\s*$#is', $inner, $c ) ) {
		$code_attrs = $c[1];
		$body       = $c[2];
		$has_code   = true;
	}
	$lang = '';
	if ( preg_match( '/\b(?:language|lang)-([a-z0-9+#_.-]+)/i', $attrs . ' ' . $code_attrs, $l ) ) {
		$lang = strtolower( $l[1] );
	}
	// Only colour plain code; anything already marked up is left exactly as written.
	if ( $lang && false === strpos( $body, '<' ) ) {
		$body = yw_highlight( html_entity_decode( $body, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $lang );
	}
	$GLOBALS['yw_has_code'] = true;
	return '<div class="code"><button type="button" class="copy" aria-label="' . esc_attr( yw_t( 'Copy code' ) ) . '">' . yw_icon( 'copy', false, 'c' ) . yw_icon( 'check', false, 'd' ) . '</button>'
		. '<pre' . $attrs . '>' . ( $has_code ? '<code' . $code_attrs . '>' . $body . '</code>' : $body ) . '</pre></div>';
}

/** Note, tip and warning cards: an icon and title row, then the text. */
function yw_note( $m ) {
	$kind  = $m[2];
	$names = array( 'note' => yw_t( 'Note' ), 'tip' => yw_t( 'Tip' ), 'warning' => yw_t( 'Warning' ) );
	$title = $names[ $kind ];
	$body  = trim( $m[3] );
	// "<strong>Title.</strong> text" gives the card its own title.
	if ( preg_match( '#^<(strong|b)>([^<]{1,60}?)[.:]?\s*</\1>\s*[:.]?\s*#u', $body, $t ) ) {
		$title = $t[2];
		$body  = substr( $body, strlen( $t[0] ) );
	}
	if ( 'p' === strtolower( $m[1] ) ) {
		$body = '<p>' . $body . '</p>';
	}
	return '<div class="' . $kind . '" role="note"><p class="note-t">' . yw_icon( 'warning' === $kind ? 'alert' : 'info', false ) . esc_html( html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</p>' . $body . '</div>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( false !== stripos( $content, '<pre' ) ) {
		$new = preg_replace_callback( '#<pre\b([^>]*)>(.*?)</pre>#is', 'yw_code_block', $content );
		if ( null !== $new ) {
			$content = $new;
		}
	}
	if ( preg_match( '/\b(?:note|tip|warning)\b/', $content ) ) {
		$new = preg_replace_callback( '#<(p|div)\s+class="(?:wp-block-[\w-]+\s+)?(note|tip|warning)"[^>]*>(.*?)</\1>#is', 'yw_note', $content );
		if ( null !== $new ) {
			$content = $new;
		}
	}
	if ( false !== stripos( $content, '<table' ) ) {
		// Wide tables scroll inside their own box instead of widening the page.
		$content = preg_replace( '#<table\b.*?</table>#is', '<div class="tw">$0</div>', $content );
	}
	if ( false !== stripos( $content, '<img' ) ) {
		$GLOBALS['yw_has_img'] = true;
	}
	return $content;
}, 21 );
