<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\CodeZone\WPSupport\Options\OptionsInterface as Options;
use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\League\Fractal\Resource\Item;
use CodeZone\Bible\Resources\Bible;
use CodeZone\Bible\Resources\Book;
use CodeZone\Bible\Resources\Language;
use CodeZone\Bible\Settings\LanguagesSetting;
use function CodeZone\Bible\container;

;

/**
 * The Scripture class is responsible for handling scripture references and retrieving scripture content from a Bible object.
 *
 * @package CodeZone\Bible
 */
class Scripture {
	/**
	 * The Bibles service.
	 *
	 * @var Bible
	 */
	private $bibles;

	/**
	 * The Book service.
	 *
	 * @var Book
	 */
	private $books;

	/**
	 * The FileSets service.
	 *
	 * @var FileSets
	 */
	private $file_sets;

	/**
	 * The References service.
	 *
	 * @var References
	 */
	private $reference;

	/**
	 * The MediaTypes service.
	 *
	 * @var MediaTypes
	 */
	private $media_types;

	/**
	 * The Language service.
	 *
	 * @var Language
	 */
	private $language;

    private $languages_setting;

	/**
	 * The Options service.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Constructs a new instance of the class.
	 *
	 * @param Bible $bibles The BibleBrainsBibles service.
	 * @param Book $books The Book service.
	 * @param FileSets $file_sets The FileSets service.
	 * @param References $reference The References service.
	 * @param MediaTypes $media_types The MediaTypes service.
	 * @param Language $language The Language service.
	 */
	public function __construct(
        Bible $bibles,
        Book $books,
        FileSets $file_sets,
        References $reference,
        MediaTypes $media_types,
        Language $language,
        LanguagesSetting $languages_setting,
        Options $options
	) {
		$this->bibles      = $bibles;
		$this->books       = $books;
		$this->file_sets   = $file_sets;
		$this->reference   = $reference;
		$this->media_types = $media_types;
		$this->language    = $language;
        $this->languages_setting = $languages_setting;
		$this->options     = $options;
	}

	/**
	 * Search for verses in the Bible using various parameters.
	 *
	 * @param array $parameters An associative array of search parameters.
	 *                          - language: The language to search in. Defaults to null.
	 *                          - fileset: The fileset to search in. Defaults to null.
	 *                          - bible: The specific Bible to search in. Defaults to null.
	 *                          - book: The specific book of the Bible to search in. Defaults to null.
	 *                          - chapter: The specific chapter of the Bible to search in. Defaults to null.
	 *                          - media_type: The media type to search for. Defaults to 'text'.
	 *                          - verse_start: The starting verse to search from. Defaults to null.
	 *                          - verse_end: The ending verse to search to. Defaults to null.
	 *
	 * @return array The search results as*@throws BibleBrainsException If an invalid media type is specified.
	 * @throws BiblePluginException
	 */
	public function search( array $parameters = [] ): array {
		$parameters = $this->normalize_query( $parameters );

		return $this->query( $parameters );
	}

    /**
     * Normalizes the query parameters by merging defaults with provided input.
     *
     * @param array $parameters An associative array of query parameters to normalize.
     *                          - language: The language to apply. Defaults to null.
     *                          - bible: The specific Bible to use. Defaults to null.
     *                          - book: The specific book of the Bible. Defaults to null.
     *                          - chapter: The chapter within the book. Defaults to null.
     *                          - verse_start: The starting verse number. Defaults to null.
     *                          - verse_end: The ending verse number. Defaults to null.
     *
     * @return array The normalized array of parameters after merging with defaults
     *               and parsing reference details.
     */
	private function normalize_query( $parameters ): array {
		$parameters = array_merge( [
			'language'    => null,
			'bible'       => null,
			'book'        => null,
			'chapter'     => null,
			'verse_start' => null,
			'verse_end'   => null,
		], $parameters );
;

		return array_merge( $parameters, $this->reference->parse( $parameters ) );
	}

    /**
     * Executes a query using the provided parameters and processes the results.
     *
     * @param array $params An associative array of query parameters.
     *                      - language: The language to search in. Defaults to null.
     *                      - fileset: The fileset to use for the query. Defaults to null.
     *                      - bible: The specific Bible version to query. Defaults to null.
     *                      - book: The specific book of the Bible to query. Defaults to null.
     *                      - chapter: The chapter to query. Defaults to null.
     *                      - media_type: The media type to filter by. Defaults to 'text'.
     *                      - verse_start: The starting verse range. Defaults to null.
     *                      - verse_end: The ending verse range. Defaults to null.
     *
     * @return array An associative array containing the resolved and processed query result.
     *               - source: The source of the Bible data, e.g., 'bible-brains'.
     *               - media: The processed media types matching the criteria.
     *               - language: The resolved language information.
     *               - bible: Data for the resolved Bible version.
     *               - book: Data for the resolved book, or null if not applicable.
     */
    private function query( array $params ): array
    {
        $parameters = $this->normalize_query( $params );

        // Get language and bible data
        $language = $this->resolve_language( $parameters );
        $bible = $this->resolve_bible( $parameters, $language );
        $book = $this->resolve_book( $parameters, $bible );

        if ( $book ) {
            // Update parameters with resolved book ID
            $parameters['book'] = $book['id'];
        }

        // Process media types
        $media = $this->process_media_types( $parameters, $language, $bible, $book );

        // Determine the source based on the bible data
        $source = isset( $bible['source'] ) ? $bible['source'] : 'bible-brains';

        return array_merge(
            $parameters,
            [
                'source'   => $source,
                'media'    => $media,
                'language' => $language,
                'bible'    => $bible,
                'book'     => $book,
            ]
        );
    }

    /**
     * Resolve language from parameters
     *
     * @param array $parameters
     * @return array
     */
    private function resolve_language( array $parameters ): array
    {
        return $this->languages_setting->search_or_guess( $parameters['language'] ?? null );
    }

    /**
     * Resolve Bible from parameters and language
     *
     * @param array $parameters
     * @param array $language
     * @return array
     */
    private function resolve_bible( array $parameters, array $language ): ?array
    {
        // Prefer explicit bible parameter; otherwise the language's default_bible,
        // or else the first Bible configured for the language.
        $requested_bible = $parameters['bible'] ?? null;
        if ( !$requested_bible && !empty( $language['default_bible'] ) ) {
            $requested_bible = $language['default_bible'];
        }
        if ( !$requested_bible ) {
            $requested_bible = $this->first_bible( $language );
        }

        $bible = $requested_bible
            ? $this->bibles->find( $requested_bible )
            : null;

        if ( !$bible ) {
            // Bible Brains looks a language's Bibles up by ISO code: the
            // numeric id (6414 for English) finds none.
            $bible = $this->bibles->find_or_default( [
                'code' => $requested_bible,
                'language_id' => $language['code'] ?? $language['id'] ?? null
            ] );
        }

        return $bible;
    }

    /**
     * The first Bible configured for a language (bibles may be stored as an
     * array or a comma-separated string), or null.
     *
     * @param array $language
     * @return string|null
     */
    private function first_bible( array $language ): ?string
    {
        $bibles = $language['bibles'] ?? [];
        if ( is_string( $bibles ) ) {
            $bibles = explode( ',', $bibles );
        }
        foreach ( (array) $bibles as $bible ) {
            if ( is_string( $bible ) && trim( $bible ) !== '' ) {
                return trim( $bible );
            }
        }

        return null;
    }

    /**
     * Resolve book from parameters and bible
     *
     * @param array $parameters
     * @param array $bible
     * @return array
     * @throws BiblePluginException
     */
    private function resolve_book( array $parameters, ?array $bible ): array
    {
        if ( !$bible || empty( $bible['books'] ) ) {
            // Without any Bible Brains key every lookup fails: that's a
            // missing key, not a missing Bible.
            if ( !container()->get( BibleBrainsKeys::class )->has_any_key() ) {
                throw new BiblePluginException(
                    esc_html__( 'No Bible Brains API key is set. Add one in the Bible Plugin settings.', 'scripture-reader' ),
                    (int) BiblePluginException::NO_API_KEY
                );
            }
            throw new BiblePluginException(
                esc_html__( 'Bible version not found or contains no books.', 'scripture-reader' ),
                (int) BiblePluginException::BIBLE_NOT_FOUND
            );
        }

        $filtered_books = array_filter($bible['books'], function ( $book ) use ( $parameters ) {
            return strtolower( $book['id'] ?? '' ) == strtolower( $parameters['book'] ?? '' )
                || strtolower( $book['name'] ?? '' ) == strtolower( $parameters['book'] ?? '' );
        });
        $book = !empty( $filtered_books ) ? reset( $filtered_books ) : null;

        if ( !$book ) {
            $bible_name = $bible['name'] ?? $bible['abbr'] ?? 'unknown bible';
            $book_name = $parameters['book'] ?? 'unknown book';
            throw new BiblePluginException(
                esc_attr( "Bible, {$bible_name}, does not contain {$book_name}." ),
                (int) BiblePluginException::BOOK_NOT_IN_BIBLE
            );
        }

        // If book is a Fractal Item, convert it to an array
        if ( $book instanceof Item ) {
            $book = $book->getData();
        }

        // Add source field if not present
        if ( !isset( $book['source'] ) ) {
            // Use the same source as the bible or default to bible-brains
            $book['source'] = $bible['source'] ?? 'bible-brains';
        }

        return $book;
    }

    /**
     * Get media types from language or options
     *
     * @param array $language
     * @return array
     */
    private function get_media_types( array $language ): array
    {
        $media_types = $language['media_types'] ?? [];
        if ( is_string( $media_types ) ) {
            return explode( ',', $media_types );
        }
        return $media_types;
    }

    /**
     * Process media types and get content
     *
     * @param array $parameters
     * @param array $language
     * @param array $bible
     * @param array $book
     * @return array
     */
    private function process_media_types( array $parameters, array $language, array $bible, array $book ): array
    {
        $media = [];

        $media_types = $this->get_media_types( $language );

        foreach ( $media_types as $media_type_key ) {
            $media_content = $this->process_media_type(
                $media_type_key,
                $parameters,
                $bible,
                $book
            );
            if ( $media_content ) {
                $media[$media_type_key] = $media_content;
            }
        }

        return $media;
    }

    /**
     * Process individual media type
     *
     * @param string $media_type_key
     * @param array $parameters
     * @param array $bible
     * @param array $book
     * @return array|null
     */
    private function process_media_type(
        string $media_type_key,
        array $parameters,
        array $bible,
        array $book
    ): ?array {
        try {
            $media_type = $this->media_types->find( $media_type_key );
            $fileset = $this->file_sets->pluck( $bible, $book, $media_type['fileset_types'] );
            if ( !$fileset ) {
                return null;
            }

            return array_merge(
                $media_type,
                [
                    'content' => $this->fetch_content(
                        array_merge(
                            $parameters,
                            [ 'fileset' => $fileset['id'] ]
                        )
                    ),
                    'fileset' => $fileset,
                ]
            );
        } catch ( \Exception $e ) {
            return null; // Skip invalid media types
        }
    }


    /**
	 * Search for verses in the Bible using the given reference and additional parameters.
	 *
	 * @param string $reference The reference to search for in the Bible.
	 * @param array $parameters An associative array of additional search parameters.
	 *                          - language: The language to search in. Defaults to null.
	 *                          - fileset: The fileset to search in. Defaults to null.
	 *                          - bible: The specific Bible to search in. Defaults to null.
	 *                          - book: The specific book of the Bible to search in. Defaults to null.
	 *                          - chapter: The specific chapter of the Bible to search in. Defaults to null.
	 *                          - media_types: The media types to search for. Defaults to 'text'.
	 *                          - verse_start: The starting verbiblese to search from. Defaults to null.
	 *                          - verse_end: The ending verse to search to. Defaults to null.
	 *
	 * @return array The search results as an associative array.
	 * @throws BiblePluginException If an invalid media type is specified during the search.
	 */
	public function by_reference( string $reference = "", array $parameters = [] ): array {
		$reference  = $this->reference->parse( $reference );
		$parameters = $this->normalize_query( array_merge( $reference, $parameters ) );
		return $this->query( $parameters );
	}

	/**
	 * Fetches the content of Bible verses based on the specified parameters.
	 *
	 * @param array $parameters An associative array of parameters specifying the content to fetch.
	 *                          - fileset: The fileset from which to fetch the content.
	 *                          - book: The book of the Bible from which to fetch the content.
	 *                          - chapter: The chapter of the Bible from which to fetch the content.
	 *                          - verse_start: The starting verse of the content to fetch.
	 *                          - verse_end: The ending verse of the content to fetch.
	 *
	 * @return array An array containing the fetched content.
	 * @throws BiblePluginException If an error occurs while fetching the content.
	 */
	private function fetch_content( array $parameters = [] ): array {
		try {
			return $this->bibles->content(
				$parameters['fileset'],
				$parameters['book'],
				$parameters['chapter'],
				$parameters['verse_start'],
				$parameters["verse_end"]
			);
		} catch ( \Exception $e ) {
			return [];
		}
	}
}
