<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use function CodeZone\Bible\container;

/**
 * Class References
 *
 * This class provides methods for parsing and spreading book references.
 */
class References {

    /**
     * Splits the given reference into individual components and returns them as an array.
     *
     * @param mixed $reference The reference to be split.
     *
     * @return array An array containing the book, chapter, verse start, and verse end components of the reference.
     */
    public static function spread( $reference ): array {
        $reference = self::parse( $reference );
        return [
            $reference['book'],
            $reference['chapter'],
            $reference['verse_start'],
            $reference['verse_end']
        ];
    }

	/**
	 * Parses the given reference and returns an array.
	 *
	 * @param mixed $reference The reference to be parsed.
	 *
	 * @return array The parsed result as an array.
	 */
	public static function parse( $reference ): array {
		if ( is_array( $reference ) ) {
			return self::factory( $reference );
		}

		return self::parse_string( $reference );
	}


	/**
	 * Parse the given array by calling the normalize_array method.
	 *
	 * @param array $references The array to be parsed.
	 *
	 * @return array The parsed array.
	 */
	public static function factory( array $references ): array {
        $books = container()->get( Books::class );
        $references['book'] = $books->to_code( $references['book'] );

        return $references;
	}

	/**
	 * Parse the given string reference and return the normalized array representation.
	 *
	 * @param string $reference The string reference to be parsed.
	 *
	 * @return array The normalized array representation of the parsed string reference.
	 */
	public static function parse_string( string $reference ): array {
		$reference = self::normalize( $reference );

		//Extract the verse from the string reference
        if ( str_contains( $reference, ":" ) ) {
            [$reference_without_verses, $verses] = array_pad( explode( ':', $reference ?? "", 2 ), 2, null );
        } else {
            $reference_without_verses = $reference;
            $verses = null;
        }

        $reference_without_verses = explode( ' ', $reference_without_verses ?? "" );

		//Convert to an array
		$verses = array_pad( explode( '-', $verses ?? "", 2 ), 2, null );

        //If there is only one verse, set the end verse to the start verse
		if ( ! $verses[1] ) {
			$verses[1] = $verses[0];
		}

		$chapter = "1";

		//Extract the chapter from the string reference
		foreach ( $reference_without_verses as $i => $part ) {
			if ( $i && is_numeric( $part ) ) {
				$chapter = $part;
				unset( $reference_without_verses[ $i ] );
			}
		}

		//Assume the book is the remaining parts of the string reference are the book
		$book = implode( ' ', $reference_without_verses );

        return self::factory( [
            'book'        => $book,
            'chapter'     => $chapter,
            'verse_start' => $verses[0],
            'verse_end'   => $verses[1],
        ] );
	}

    /**
     * Whether the given string looks like a scripture reference: an optional
     * leading book number (with an optional period), a book name in any script
     * (apostrophes and hyphens allowed), and an optional chapter, verse and
     * verse range (e.g. "John", "1 John 3", "5. Mose 6:4", "Romans 8:28-30",
     * "约翰福音 3:16").
     *
     * This is an allowlist for untrusted input (shortcode attributes and the
     * ?reference= query string). Anything with quotes, angle brackets,
     * ampersands or other markup characters is rejected.
     *
     * @param mixed $reference The candidate reference.
     *
     * @return bool True when the reference matches the pattern.
     */
    /**
     * A reference as typed into a shortcode attribute or query string, with
     * HTML entities decoded (the block editor saves "John&nbsp;3:16") and
     * non-breaking spaces turned into plain ones.
     */
    public static function clean( string $reference ): string
    {
        $reference = html_entity_decode( $reference, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( str_replace( "\u{00A0}", ' ', $reference ) );
    }

    public static function is_valid( $reference ): bool
    {
        if ( ! is_string( $reference ) ) {
            return false;
        }

        $reference = self::clean( $reference );

        if ( $reference === '' || mb_strlen( $reference ) > 100 ) {
            return false;
        }

        return (bool) preg_match(
            '/^(?:\d{1,2}\.?\s*)?[\p{L}\p{M}][\p{L}\p{M}\x{200C}\x{200D}.\s\'’-]*?(?:\s*\d{1,3}(?:\s*[:.]\s*\d{1,3}(?:\s*[-–—]\s*\d{1,3})?)?)?$/u',
            $reference
        );
    }

    /**
     * Normalize the given string reference by replacing double spaces with single space,
     * replacing '–' with '-', removing leading and trailing white spaces, and replacing '—' with '-'.
     *
     * @param string $reference The string reference to be normalized.
     *
     * @return string The normalized string reference.
     */
    private static function normalize( string $reference ): string
    {
        $reference = self::clean( $reference );
        $reference = str_replace( '  ', ' ', $reference );
        $reference = str_replace( '–', '-', $reference );
        $reference = trim( $reference );
        $reference = str_replace( '—', '-', $reference );

        // Add space between letters and digits if missing (e.g. John3 -> John 3)
        $reference = preg_replace( '/([a-zA-Z])(\d)/', '$1 $2', $reference );
        // Add space at start between digit and letters (e.g. 1John -> 1 John),
        // but leave numbered book codes alone (e.g. 1SA, 2TI, 3JN). A code is a
        // digit followed by exactly two letters; splitting it ("1 SA") stops it
        // matching the book's id.
        $reference = preg_replace( '/^(\d)(?![a-zA-Z]{2}(?:\s|$))([a-zA-Z])/', '$1 $2', $reference );

        return $reference;
    }
}
