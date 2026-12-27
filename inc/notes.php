<?php
/**
 * Footnotes and sources.
 *
 * - [fn]Text of the note[/fn] in an article becomes a small number; the notes are listed at the end.
 * - "[1]" in an article that ends with a numbered "Sources" list becomes a link to that line of the list.
 * - The Footnotes block of WordPress gets the same looks.
 * Pointing at a number (or tapping it on a phone) shows the note on the spot. Every note leads back to its place.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function yw_notes_here() {
	return is_singular() && in_the_loop() && is_main_query();
}

/** [fn]…[/fn]: keep the text aside; the numbers are given when the whole article is there. */
function yw_note_code( $atts, $text = '' ) {
	$text = trim( (string) $text );
	if ( '' === $text || ! yw_notes_here() ) {
		return '';
	}
	// WordPress may have closed a paragraph around the note.
	$text                     = trim( preg_replace( '#^(?:</p>|<br\s*/?>|\s)+|(?:<p[^>]*>|<br\s*/?>|\s)+$#i', '', $text ) );
	$GLOBALS['yw_fn'][]       = do_shortcode( $text );
	return "\x03" . ( count( $GLOBALS['yw_fn'] ) - 1 ) . "\x03";
}
add_action( 'init', function () {
	// The second and third name are those of other footnote plugins, so their articles keep working without them.
	foreach ( array( 'fn', 'footnote', 'efn_note' ) as $code ) {
		if ( ! shortcode_exists( $code ) ) {
			add_shortcode( $code, 'yw_note_code' );
		}
	}
}, 20 );

/** The number in the text. The first mention of a note carries the address that the note leads back to. */
function yw_note_link( $id, $label, &$seen ) {
	$first       = ! isset( $seen[ $id ] );
	$seen[ $id ] = true;
	return '<a class="fnr" href="#' . $id . '"' . ( $first ? ' id="' . $id . '-r"' : '' ) . ' role="doc-noteref" aria-label="' . esc_attr( sprintf( yw_t( 'Note %s' ), $label ) ) . '">' . $label . '</a>';
}

function yw_note_back( $id ) {
	return ' <a class="fnb" href="#' . $id . '-r" role="doc-backlink" aria-label="' . esc_attr( yw_t( 'Back to the text' ) ) . '">↩</a>';
}

add_filter( 'the_content', function ( $html ) {
	$GLOBALS['yw_fn'] = array();
	return $html;
}, 4 );

add_filter( 'the_content', function ( $html ) {
	if ( ! yw_notes_here() ) {
		return $html;
	}
	$seen    = array();
	$notes   = isset( $GLOBALS['yw_fn'] ) ? $GLOBALS['yw_fn'] : array();
	$sources = 0;

	// The last heading "Sources" (or the like) that is followed at once by a simple numbered list.
	if ( preg_match( '/\[\d{1,3}\b/', $html ) && preg_match_all( '#<(h[2-4]|p)\b[^>]*>\s*(?:<(?:strong|b)>\s*)?(?:Sources?|R[ée]f[ée]rences?|Bibliograph(?:ie|y)|Works cited)\b[^<]{0,60}(?:</(?:strong|b)>\s*:?\s*)?</\1>\s*(<ol\b([^>]*)>)(.*?)</ol>#isu', $html, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		$m    = end( $all );
		$list = $m[4][0];
		$n    = preg_match_all( '/<li\b/i', $list );
		$text = substr( $html, 0, $m[0][1] );
		if ( $n && ! preg_match( '/<[ou]l\b/i', $list ) && false === stripos( $m[3][0], 'start=' ) && false === stripos( $m[3][0], 'reversed' ) ) {
			// Set aside what must stay as written: code, links, formulas and every tag.
			$kept = array();
			$t    = preg_replace_callback( "#<(pre|code|a|script|style|textarea|svg)\b.*?</\\1\s*>|<[^>]+>|\x02\d+\x02|\x01#s", function ( $x ) use ( &$kept ) {
				$kept[] = $x[0];
				return "\x01" . ( count( $kept ) - 1 ) . "\x01";
			}, $text );
			$t = preg_replace_callback( '/(?:\s|&nbsp;|&#160;|\xc2\xa0)*\[(\d{1,3}(?:\s*[,;–-]\s*\d{1,3})*)\](?!\()/', function ( $x ) use ( $n, &$seen ) {
				$nums = preg_split( '/\s*([,;–-])\s*/u', $x[1], -1, PREG_SPLIT_DELIM_CAPTURE );
				$out  = '';
				foreach ( $nums as $i => $v ) {
					if ( $i % 2 ) {
						$out .= in_array( $v, array( ',', ';' ), true ) ? '' : '–';
						continue;
					}
					if ( (int) $v < 1 || (int) $v > $n ) {
						return $x[0]; // Not a number of this list: leave the text alone.
					}
					$out .= yw_note_link( 'source-' . (int) $v, (int) $v, $seen );
				}
				return '<span class="fng">' . $out . '</span>';
			}, null === $t ? $text : $t );
			if ( $seen && null !== $t ) {
				$text = preg_replace_callback( "/\x01(\d+)\x01/", function ( $x ) use ( $kept ) {
					return $kept[ (int) $x[1] ];
				}, $t );
				$i    = 0;
				$list = preg_replace_callback( '#<li\b([^>]*)>(.*?)(</li>|(?=<li\b)|$)#is', function ( $x ) use ( &$i, $seen ) {
					$id   = 'source-' . ( ++$i );
					$attr = preg_replace( '/\sid=("|\').*?\1/i', '', $x[1] );
					return '<li' . $attr . ' id="' . $id . '">' . rtrim( $x[2] ) . ( isset( $seen[ $id ] ) ? yw_note_back( $id ) : '' ) . $x[3];
				}, $list );
				$sources = $n;
				$open    = str_replace( $m[2][0], '<ol' . $m[3][0] . ' data-fnl>', $m[0][0] );
				$head    = substr( $open, 0, strpos( $open, 'data-fnl>' ) + 9 );
				$html    = $text . "\x04" . $head . $list . '</ol>' . substr( $html, $m[0][1] + strlen( $m[0][0] ) );
			}
		}
	}

	if ( $notes ) {
		$order = array();
		$html  = preg_replace_callback( "/(?:\s|&nbsp;|\xc2\xa0)*\x03(\d+)\x03/", function ( $x ) use ( &$order, &$seen, $sources ) {
			$order[] = (int) $x[1];
			$i       = count( $order );
			// Beside numbered sources the notes are a, b, c…
			$label = $i;
			if ( $sources ) {
				$label = '';
				for ( $k = $i; $k > 0; $k = intdiv( $k - 1, 26 ) ) {
					$label = chr( 97 + ( $k - 1 ) % 26 ) . $label;
				}
			}
			return '<span class="fng">' . yw_note_link( 'note-' . $i, $label, $seen ) . '</span>';
		}, $html );
		if ( $order ) {
			$out = '<h2>' . esc_html( yw_t( 'Notes' ) ) . '</h2><ol data-fnl' . ( $sources ? ' style="list-style-type:lower-alpha"' : '' ) . '>';
			foreach ( $order as $i => $k ) {
				$out .= '<li id="note-' . ( $i + 1 ) . '">' . str_replace( array( '%yw-tex-', '-tex%' ), "\x02", wp_kses_post( preg_replace( "/\x02(\d+)\x02/", '%yw-tex-$1-tex%', $notes[ $k ] ) ) ) . yw_note_back( 'note-' . ( $i + 1 ) ) . '</li>';
			}
			$out .= '</ol>';
			$html = false !== strpos( $html, "\x04" ) ? str_replace( "\x04", $out, $html ) : $html . $out;
		}
	}
	$html                    = str_replace( "\x04", '', $html );
	$GLOBALS['yw_has_notes'] = $seen || false !== strpos( $html, 'wp-block-footnotes' );
	return $html;
}, 18 );

/** Numbers have no meaning in a summary. */
add_filter( 'get_the_excerpt', function ( $s ) {
	return preg_replace( '/\s*\[\d{1,3}(?:\s*[,;–-]\s*\d{1,3})*\](?=[\s.,;:)…]|$)/u', '', (string) $s );
}, 20 );

/** The little card with the note. */
function yw_notes_js() {
	if ( empty( $GLOBALS['yw_has_notes'] ) ) {
		return '';
	}
	return "var E=I('yw-entry')||d,C,O,H=matchMedia('(hover:hover)').matches;"
		. "function nx(){clearTimeout(O);if(C){C.remove();C=null}}"
		. "function ns(a){var li=I(decodeURIComponent(a.hash.slice(1)));if(!li||(C&&C.of===a))return;nx();C=d.createElement('div');C.className='fnp';C.of=a;C.setAttribute('role','note');var c=li.cloneNode(true);c.querySelectorAll('.fnb,a[href$=\"-link\"]').forEach(function(x){x.remove()});while(c.firstChild)C.appendChild(c.firstChild);d.body.appendChild(C);"
		. "if(innerWidth>640){var r=a.getBoundingClientRect(),w=C.offsetWidth,q=C.offsetHeight,y=r.top-q-8;C.style.left=Math.max(12,Math.min(innerWidth-w-12,r.left+r.width/2-w/2))+scrollX+'px';C.style.top=(y<72?r.bottom+8:y)+scrollY+'px'}"
		. "C.onmouseenter=function(){clearTimeout(O)};C.onmouseleave=nl}"
		. "function nl(){clearTimeout(O);O=setTimeout(nx,180)}"
		. "function nf(e){return e.target.closest&&e.target.closest('.fnr,sup.fn a')}"
		. "if(H){E.addEventListener('mouseover',function(e){var a=nf(e);if(a){clearTimeout(O);O=setTimeout(function(){ns(a)},90)}});E.addEventListener('mouseout',function(e){if(nf(e))nl()})}"
		. "E.addEventListener('focusin',function(e){var a=nf(e);if(a&&a.matches(':focus-visible'))ns(a)});E.addEventListener('focusout',function(e){if(nf(e))nl()});"
		. "d.addEventListener('click',function(e){var a=nf(e);if(a&&!H){e.preventDefault();C&&C.of===a?nx():ns(a)}else if(C&&!C.contains(e.target))nx()});"
		. "d.addEventListener('keydown',function(e){if(e.key=='Escape')nx()});";
}

/* ---------- A "Footnote" button in both editors ---------- */
add_action( 'enqueue_block_editor_assets', function () {
	$js = "(function(w){var r=w.richText,e=w.element.createElement,B=w.blockEditor;r.registerFormatType('yw/footnote',{title:'Footnote',tagName:'span',className:'yw-fn',edit:function(p){return e(B.RichTextToolbarButton,{icon:'editor-ol',title:'Footnote',onClick:function(){var v=p.value,t=v.text.slice(v.start,v.end);p.onChange(r.insert(v,'[fn]'+(t||'Text of the note')+'[/fn]'));p.onFocus()}})}})})(window.wp)";
	wp_register_script( 'yw-fn', false, array( 'wp-rich-text', 'wp-element', 'wp-block-editor' ), YW_VER, true );
	wp_enqueue_script( 'yw-fn' );
	wp_add_inline_script( 'yw-fn', $js );
} );
add_action( 'admin_print_footer_scripts', function () {
	if ( wp_script_is( 'quicktags' ) ) {
		echo "<script>if(window.QTags)QTags.addButton('yw_fn','footnote','[fn]','[/fn]','','Footnote',130)</script>\n";
	}
}, 100 );
