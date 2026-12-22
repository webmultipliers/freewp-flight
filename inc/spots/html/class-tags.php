<?php
/**
 * WordPress's tag reader, with where each tag sits in the text.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Spots\Html;

/**
 * Reads tags and text in order, and says where the current one starts and
 * ends, so a zone can be put between two of them without rewriting either.
 */
final class Tags extends \WP_HTML_Tag_Processor {

	/**
	 * Where the current token starts and ends, in bytes.
	 *
	 * @return array{start: int, end: int}
	 */
	public function where(): array {
		$at = 0;
		$to = 0;
		if ( $this->set_bookmark( 'here' ) ) {
			$span = $this->bookmarks['here'] ?? null;
			if ( $span instanceof \WP_HTML_Span ) {
				$at = $span->start;
				$to = $span->start + $span->length;
			}
			$this->release_bookmark( 'here' );
		}

		return [
			'start' => $at,
			'end'   => $to,
		];
	}
}
