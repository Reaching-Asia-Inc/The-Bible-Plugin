<?php

namespace CodeZone\Bible\ShortCodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\Resources\Language;
use CodeZone\Bible\Services\Assets;
use CodeZone\Bible\Services\MediaTypes;
use CodeZone\Bible\Services\Scripture as ScriptureService;
use CodeZone\Bible\Services\Video;
use function CodeZone\Bible\cast_bool_values;
use function CodeZone\Bible\is_dev_mode;
use function CodeZone\Bible\public_error_message;
use function CodeZone\Bible\view;

/**
 * Class Scripture
 *
 * This class represents a shortcode for rendering scripture in a WordPress site.
 * It registers the shortcode 'tbp_scripture' and maps it to the `render` method of the current object.
 * The `render` method processes the shortcode attributes, retrieves the scripture data, and renders the output.
 *
 * @package CodeZone\Bible
 */
class Scripture {
	/**
	 * The scripture service.
	 *
	 * @var ScriptureService
	 */
	protected $scripture;

	/**
	 * The assets service.
	 *
	 * @var Assets
	 */
	protected $assets;

	/**
	 * The media types service.
	 *
	 * @var MediaTypes
	 */
	protected $media_types;

    /**
     * The languages service.
     *
     * @var Language
     */
    protected $languages;

    /**
     * the Video Services
     *
     * @var Video
     */
    protected $video;

	/**
	 * The __construct method is the constructor of a class. It is used to initialize an object when it is created.
	 * In this case, the constructor registers a shortcode in WordPress using the `add_shortcode` function.
	 * The registered shortcode is 'tbp_scripture' and it is mapped to the `render` method of the current object.
	 *
	 * @return void
	 */
	public function __construct(
        ScriptureService $scripture,
        Assets $assets,
        MediaTypes $media_types,
        Language $language,
        Video $video
    ) {
		$this->scripture   = $scripture;
		$this->assets      = $assets;
		$this->media_types = $media_types;
        $this->languages   = $language;
        $this->video       = $video;

        add_action( 'init', [ $this, 'init' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

    public function init() {
        add_shortcode( 'tbp-scripture', [ $this, 'render' ] );
    }

	/**
	 * Enqueues the scripts and styles early when the post content uses the
	 * shortcode, so the styles land in the head. Shortcodes elsewhere
	 * (widgets, blocks, page builders) are covered by render().
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( ! has_shortcode( get_the_content(), 'tbp-scripture' ) ) {
			return;
		}

		$this->assets->wp_enqueue_scripts();
	}

	/**
	 * Renders a scripture shortcode.
	 *
	 * @param array $attributes The attributes for the shortcode.
	 *  - language (optional) The language of the scripture.
	 *  - reference (optional) The reference of the scripture.
	 *  - media_type (optional) The media type of the scripture.
	 *
	 * @throws BiblePluginException
	 */
	public function render( $attributes ) {
		if ( ! $attributes ) {
			$attributes = [];
		}

		// Assets is a no-op when the scripts are already enqueued.
		$this->assets->wp_enqueue_scripts();

		$attributes = shortcode_atts( [
			'language'     => '',
			'reference'    => '',
			'media'        => 'text',
			'heading'      => true,
			"heading_text" => "",
			"bible"        => "",
		], cast_bool_values( $attributes ) );

		$error  = false;
		$result = [];

        if ( ! $this->media_types->exists( $attributes['media'] ) ) {
			$error = _x( "Invalid media type", "shortcode", "scripture-reader" );
		} else {
			try {
				$result = $this->scripture->by_reference( $attributes['reference'], [
					'language' => $attributes['language'],
					'bible'    => $attributes['bible'],
				] ) ?? [];
                if ( $attributes['media'] == 'video' ) {
                    $result = $this->video->hydrate_content( $result );
                }
			} catch ( BiblePluginException $e ) {
				// No key: say so to a developer, otherwise show nothing at all.
				if ( $e->getCode() === BiblePluginException::NO_API_KEY ) {
					if ( ! is_dev_mode() ) {
						return '';
					}
					$error = $e->getMessage();
				} else {
					// A missing Bible or book is the author's to fix, so say which.
					$error = in_array( $e->getCode(), [ BiblePluginException::BIBLE_NOT_FOUND, BiblePluginException::BOOK_NOT_IN_BIBLE ], true )
						? $e->getMessage()
						: public_error_message( $e, 'tbp-scripture shortcode' );
				}
			} catch ( \Exception $e ) {
				$error = public_error_message( $e, 'tbp-scripture shortcode' );
			}
		}

		if ( ! $error
		     && (
			     empty( $result['media'] )
			     || empty( $result['media'][ $attributes['media'] ] )
			     || empty( $result['media'][ $attributes['media'] ]['content'] )
			     || empty( $result['media'][ $attributes['media'] ]['fileset'] )
		     )
		) {
			$error = _x( "No results found", "shortcode", "scripture-reader" );
		}

		$media   = $result['media'][ $attributes['media'] ] ?? [];
		$content = $media['content'] ?? [];
		$fileset = $media['fileset'] ?? [];

		$args = [
			'error'        => $error,
			'fileset_type' => $fileset['type'] ?? "",
			'attributes'   => $attributes,
			'content'      => $content,
            'direction'    => $result['bible']['alphabet']['direction'] ?? "ltr",
			"reference"    => [
				"verse_start" => $result["verse_start"] ?? "",
				"verse_end"   => $result["verse_end"] ?? "",
				"chapter"     => $result["chapter"] ?? "",
				"book"        => $result["book"]["name"] ?? "",
			]
		];

		// Error renders never printed the load event, so they don't queue one.
		if ( ! $error ) {
			$this->assets->track_shortcode_load( 'tbp_scripture_shortcode_load', [
				'reference'  => $args['reference'],
				'language'   => $attributes['language'] ?? '',
				'media_type' => $args['fileset_type'],
				'direction'  => $args['direction'],
			] );
		}

		return view( 'shortcodes/scripture', $args );
	}
}
