<?php
/**
 * Where a zone can go in finished HTML, and putting it there.
 *
 * An article's content is read as its outline: the elements at its top level,
 * each with where it starts and ends. A zone goes only between two of them,
 * so it is never inside a list, a table, a quote, a gallery or a column, and
 * the HTML around it stays valid. Content nested in one wrapper, as page
 * builders write it, has no paragraphs at the top level, so there a zone goes
 * before or after the content and nowhere else.
 *
 * Everything here is pure: text in, text out.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Spots\Html;

/**
 * Elements with no closing tag, and those WordPress's reader takes whole.
 */
const WHOLE = [ 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'PARAM', 'SOURCE', 'TRACK', 'WBR', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' ];

/**
 * Elements that end an open paragraph.
 */
const ENDS_P = [ 'ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DETAILS', 'DIALOG', 'DIV', 'DL', 'FIELDSET', 'FIGCAPTION', 'FIGURE', 'FOOTER', 'FORM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HGROUP', 'HR', 'MAIN', 'MENU', 'NAV', 'OL', 'P', 'PRE', 'SEARCH', 'SECTION', 'TABLE', 'UL' ];

/**
 * Headings an article is divided by.
 */
const HEADINGS = [ 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' ];

/**
 * How many words a text has.
 *
 * @param string $text Plain text.
 */
function words( string $text ): int {
	return (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\p{M}\'’-]*/u', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * The elements at the top level of some content, in order: each one's tag,
 * where it starts and ends, and how many words it holds.
 *
 * @param string $html The content.
 * @return list<array{tag: string, start: int, end: int, words: int}>
 */
function outline( string $html ): array {
	$tags  = new Tags( $html );
	$found = [];
	$open  = [];
	$top   = null;

	while ( $tags->next_token() ) {
		$name = (string) $tags->get_token_name();
		if ( '#text' === $name ) {
			if ( null !== $top ) {
				$top['words'] += words( $tags->get_modifiable_text() );
			}
			continue;
		}
		if ( '#tag' !== $tags->get_token_type() ) {
			continue;
		}
		$at = $tags->where();

		if ( $tags->is_tag_closer() ) {
			$level = array_search( $name, array_reverse( $open, true ), true );
			if ( false === $level ) {
				continue;
			}
			$open = array_slice( $open, 0, (int) $level );
			if ( [] === $open && null !== $top ) {
				$found[] = [ 'end' => $at['end'] ] + $top;
				$top     = null;
			}
			continue;
		}

		// A paragraph left open ends where the next block starts.
		if ( 'P' === ( $open[0] ?? '' ) && null !== $top && in_array( $name, ENDS_P, true ) ) {
			$found[] = [ 'end' => $at['start'] ] + $top;
			$open    = [];
			$top     = null;
		}

		// Only drawings and formulas have elements that close themselves.
		$drawn = [] !== array_intersect( [ 'SVG', 'MATH' ], array_merge( $open, [ $name ] ) );
		$whole = in_array( $name, WHOLE, true ) || ( $drawn && $tags->has_self_closing_flag() );
		if ( [] === $open ) {
			$top = [
				'tag'   => $name,
				'start' => $at['start'],
				'end'   => $at['end'],
				'words' => 0,
			];
			if ( $whole ) {
				$found[] = $top;
				$top     = null;
			}
		}
		if ( ! $whole ) {
			$open[] = $name;
		}
	}

	return $found;
}

/**
 * Where in an article a zone goes, in bytes, or null when it has no such
 * place: it is too short, or it hasn't that many paragraphs or headings.
 *
 * @param list<array{tag: string, start: int, end: int, words: int}> $outline From outline().
 * @param string                                                     $where   paragraph, heading, middle, before or after.
 * @param int                                                        $number  Which paragraph or heading.
 * @param int                                                        $length  The content's length in bytes.
 */
function place( array $outline, string $where, int $number, int $length ): ?int {
	if ( 'before' === $where || 'after' === $where ) {
		return 'before' === $where ? 0 : $length;
	}

	if ( 'middle' === $where ) {
		$half  = array_sum( array_column( $outline, 'words' ) ) / 2;
		$read  = 0;
		$best  = null;
		$apart = INF;
		$last  = count( $outline ) - 1;
		foreach ( $outline as $i => $element ) {
			$read += $element['words'];
			// Never straight after a heading, nor at the very end.
			if ( $i < $last && ! in_array( $element['tag'], HEADINGS, true ) && abs( $read - $half ) < $apart ) {
				$apart = abs( $read - $half );
				$best  = $element['end'];
			}
		}

		return $best;
	}

	$seen = 0;
	foreach ( $outline as $element ) {
		$counts = 'heading' === $where ? in_array( $element['tag'], HEADINGS, true ) : 'P' === $element['tag'] && $element['words'] > 0;
		$seen  += $counts ? 1 : 0;
		if ( $counts && $seen === $number ) {
			return 'heading' === $where ? $element['start'] : $element['end'];
		}
	}

	return null;
}

/**
 * An article's content with zones put in. Each goes where the article itself
 * says, whatever other zones are put in.
 *
 * @param string                                                             $html  The content.
 * @param list<array{where: string, number: int, min: int, zone: string}> $zones Where each goes, the fewest words it needs, and what it prints.
 */
function insert( string $html, array $zones ): string {
	$outline = outline( $html );
	$words   = array_sum( array_column( $outline, 'words' ) );
	$places  = [];
	foreach ( $zones as $zone ) {
		$at = $words < $zone['min'] ? null : place( $outline, $zone['where'], $zone['number'], strlen( $html ) );
		if ( null !== $at ) {
			$places[ $at ] = ( $places[ $at ] ?? '' ) . $zone['zone'];
		}
	}
	krsort( $places );
	foreach ( $places as $at => $zone ) {
		$html = substr( $html, 0, $at ) . $zone . substr( $html, $at );
	}

	return $html;
}

/**
 * A page with zones put under the site's header and above its footer: the
 * first <header> and the last <footer> that aren't inside the main content or
 * an article. A page with no such header gets no zone under it; one with no
 * footer gets the zone at its end.
 *
 * @param string $html   The page, from the start of its body.
 * @param string $header What goes under the header, or ''.
 * @param string $footer What goes above the footer, or ''.
 */
function around( string $html, string $header, string $footer ): string {
	$tags  = new Tags( $html );
	$inner = 0;
	$open  = 0;
	$under = null;
	$above = null;
	while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
		$name  = $tags->get_tag();
		$close = $tags->is_tag_closer();
		if ( 'MAIN' === $name || 'ARTICLE' === $name ) {
			$inner = max( 0, $inner + ( $close ? -1 : 1 ) );
		} elseif ( 'HEADER' === $name && 0 === $inner && null === $under ) {
			$open += $close ? -1 : 1;
			if ( $close && $open <= 0 ) {
				$under = $tags->where()['end'];
			}
		} elseif ( 'FOOTER' === $name && 0 === $inner && ! $close ) {
			$above = $tags->where()['start'];
		}
	}

	if ( '' !== $footer ) {
		$above ??= strlen( $html );
		$html    = substr( $html, 0, $above ) . $footer . substr( $html, $above );
	}
	if ( '' !== $header && null !== $under ) {
		$html = substr( $html, 0, $under ) . $header . substr( $html, $under );
	}

	return $html;
}

/**
 * A block theme's list of posts with a zone after every Nth: the list is a
 * <ul> and each post a <li> of it, so the zone is a <li> too.
 *
 * @param string $html  The list, as WordPress prints it.
 * @param int    $every How many posts apart.
 * @param string $first What the first zone prints.
 * @param string $zone  What the others print.
 */
function between( string $html, int $every, string $first, string $zone ): string {
	$tags  = new Tags( $html );
	$depth = 0;
	$posts = 0;
	$ends  = [];
	$ours  = false;
	while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
		$name = $tags->get_tag();
		if ( 'UL' !== $name && 'OL' !== $name && 'LI' !== $name ) {
			continue;
		}
		$depth += $tags->is_tag_closer() ? -1 : 1;
		if ( 'LI' !== $name ) {
			continue;
		}
		if ( ! $tags->is_tag_closer() ) {
			// Another zone put in already is no post.
			$ours = 2 === $depth ? true === $tags->has_class( 'flight-spot-item' ) : $ours;
		} elseif ( 1 === $depth && ! $ours && 0 === ++$posts % $every ) {
			$ends[] = $tags->where()['end'];
		}
	}
	foreach ( array_reverse( $ends, true ) as $i => $at ) {
		$html = substr( $html, 0, $at ) . '<li class="flight-spot-item">' . ( 0 === $i ? $first : $zone ) . '</li>' . substr( $html, $at );
	}

	return $html;
}

/**
 * What a zone prints beside a post of a classic theme's loop, given what the
 * theme prints for it: a list item where each post is one, nothing where each
 * is a table row, else as it is.
 *
 * @param string $post What the theme prints for the post.
 * @param string $zone What the zone prints.
 */
function beside( string $post, string $zone ): string {
	$tags = new Tags( $post );
	$name = $tags->next_tag() ? $tags->get_tag() : '';
	if ( 'LI' === $name ) {
		return '<li class="flight-spot-item">' . $zone . '</li>';
	}

	return 'TR' === $name || 'TBODY' === $name ? '' : $zone;
}
