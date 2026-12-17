<?php
/**
 * Finds provider iframes in HTML.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

use WP_HTML_Tag_Processor;

/**
 * Finds the provider iframes in an HTML string and swaps them through a callback,
 * leaving every other byte as it was (SPEC §7, F7, Must never 3).
 */
final class Detector {

	private const SKIP_CLASS = 'perfembed-skip';

	// Elements the tag processor reads as one token, opener through closer: they never get a closer visit.
	private const ATOMIC = array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' );

	/**
	 * The recognised iframes, in document order.
	 *
	 * @param string $html Any HTML.
	 * @return list<array{match: array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}, width: ?int, height: ?int, title: ?string, classes: string}>
	 */
	public static function find( string $html ): array {
		return array_column( self::scan( $html ), 'entry' );
	}

	/**
	 * The HTML with each recognised iframe replaced by what the callback returns; null keeps it.
	 *
	 * @param string   $html     Any HTML.
	 * @param callable $callback Receives one find() entry, returns the replacement markup or null.
	 */
	public static function replace( string $html, callable $callback ): string {
		$out    = '';
		$cursor = 0;
		foreach ( self::scan( $html ) as $found ) {
			$replacement = $callback( $found['entry'] );
			if ( ! is_string( $replacement ) ) {
				continue;
			}
			$out   .= substr( $html, $cursor, $found['start'] - $cursor ) . $replacement;
			$cursor = $found['start'] + $found['length'];
		}
		return 0 === $cursor ? $html : $out . substr( $html, $cursor );
	}

	/**
	 * Each recognised iframe's entry and where its bytes are, or nothing when the HTML can't be read to the end.
	 *
	 * @param string $html Any HTML.
	 * @return list<array{entry: array{match: array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}, width: ?int, height: ?int, title: ?string, classes: string}, start: int, length: int}>
	 */
	private static function scan( string $html ): array {
		// Most content has no iframe: don't parse it.
		if ( false === stripos( $html, '<iframe' ) ) {
			return array();
		}

		// The token of an iframe runs from "<iframe" through "</iframe>": a bookmark on it gives its bytes.
		$processor = new class( $html ) extends WP_HTML_Tag_Processor {
			/**
			 * Where the current token's bytes are.
			 *
			 * @return array{start: int, length: int}
			 */
			public function span(): array {
				$this->set_bookmark( 'perfembed' );
				$span = $this->bookmarks['perfembed'];
				$this->release_bookmark( 'perfembed' );
				return array(
					'start'  => $span->start,
					'length' => $span->length,
				);
			}
		};

		$open  = array();
		$found = array();
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$entry = self::track( $open, $processor ) ? self::entry( $processor ) : null;
			if ( null !== $entry ) {
				$found[] = array_merge( array( 'entry' => $entry ), $processor->span() );
			}
		}

		// A page we can't read to the end is left exactly as it is.
		return $processor->paused_at_incomplete_token() ? array() : $found;
	}

	/**
	 * Keeps the list of open elements up to date; true when the processor is on an iframe opener no skip class covers (F7).
	 *
	 * @param array<int, array{0: string, 1: bool}> $open      Open elements, innermost last: [ tag name, carries the skip class ].
	 * @param WP_HTML_Tag_Processor                 $processor Paused on a tag.
	 */
	private static function track( array &$open, WP_HTML_Tag_Processor $processor ): bool {
		$tag = (string) $processor->get_tag();
		if ( $processor->is_tag_closer() ) {
			self::close( $open, $tag );
			return false;
		}
		$skip = true === $processor->has_class( self::SKIP_CLASS );
		if ( 'IFRAME' === $tag ) {
			return ! $skip && ! in_array( true, array_column( $open, 1 ), true );
		}
		if ( ! in_array( $tag, self::ATOMIC, true ) && ! \WP_HTML_Processor::is_void( $tag ) ) {
			$open[] = array( $tag, $skip );
		}
		return false;
	}

	/**
	 * The entry for the iframe the processor is on, or null when no provider knows its address.
	 *
	 * @param WP_HTML_Tag_Processor $processor Paused on an IFRAME opener.
	 * @return array{match: array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}, width: ?int, height: ?int, title: ?string, classes: string}|null
	 */
	private static function entry( WP_HTML_Tag_Processor $processor ): ?array {
		$match = null;
		// Lazy-load plugins move src to data-src.
		foreach ( array( 'src', 'data-src' ) as $attribute ) {
			$url = $processor->get_attribute( $attribute );
			if ( is_string( $url ) && '' !== trim( $url ) ) {
				$match = Providers::match( trim( $url ) );
			}
			if ( null !== $match ) {
				break;
			}
		}
		if ( null === $match ) {
			return null;
		}

		$title   = $processor->get_attribute( 'title' );
		$classes = $processor->get_attribute( 'class' );
		return array(
			'match'   => $match,
			'width'   => self::dimension( $processor->get_attribute( 'width' ) ),
			'height'  => self::dimension( $processor->get_attribute( 'height' ) ),
			'title'   => is_string( $title ) && '' !== trim( $title ) ? $title : null,
			'classes' => is_string( $classes ) ? $classes : '',
		);
	}

	/**
	 * A width or height attribute as a positive whole number of pixels, or null.
	 *
	 * @param string|true|null $value The attribute value.
	 */
	private static function dimension( $value ): ?int {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\s*(\d{1,5})(?:px)?\s*$/i', $value, $digits ) ) {
			return null;
		}
		$pixels = (int) $digits[1];
		return $pixels > 0 ? $pixels : null;
	}

	/**
	 * Closes the innermost open element with this name, and any left unclosed inside it (a missing </p>).
	 * A stray closer with no opener changes nothing.
	 *
	 * @param array<int, array{0: string, 1: bool}> $open Open elements, innermost last.
	 * @param string                                $tag  The closer's tag name.
	 */
	private static function close( array &$open, string $tag ): void {
		for ( $i = count( $open ) - 1; $i >= 0; $i-- ) {
			if ( $open[ $i ][0] === $tag ) {
				array_splice( $open, $i );
				return;
			}
		}
	}
}
