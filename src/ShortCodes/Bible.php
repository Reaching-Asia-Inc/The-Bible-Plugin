<?php

namespace CodeZone\Bible\ShortCodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Requests\Request;
use CodeZone\Bible\Services\Assets;
use CodeZone\Bible\Services\References;
use function CodeZone\Bible\cast_bool_values;
use function CodeZone\Bible\view;

/**
 * Class Bible
 *
 * This class represents a Bible shortcode handler.
 */
class Bible {
	/**
	 * The reference shown when none is given, or the one given is invalid.
	 */
	const DEFAULT_REFERENCE = 'John 1';

	/**
	 * The assets service.
	 *
	 * @var Assets
	 */
	protected $assets;
    protected $request;

	/**
	 * Constructs a new instance of the class.
	 *
	 * Adds a shortcode callback to handle the 'tbp-bible' shortcode.
	 *
	 * @return void
	 */
	public function __construct( Assets $assets, Request $request ) {
		$this->assets = $assets;
        $this->request = $request;

        add_action( 'init', [ $this, 'init' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

    public function init() {
        add_shortcode( 'tbp-bible', [ $this, 'render' ] );
    }

	/**
	 * Enqueues the scripts and styles early when the post content uses the
	 * shortcode, so the styles land in the head. Shortcodes elsewhere
	 * (widgets, blocks, page builders) are covered by render().
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( ! has_shortcode( get_the_content(), 'tbp-bible' ) ) {
			return;
		}

		$this->assets->wp_enqueue_scripts();
	}

	/**
	 * Renders the Bible shortcode.
	 *
	 * @param array $attributes The attributes for the Bible shortcode.
	 *
	 * @return string The rendered Bible shortcode view.
	 */
	public function render( $attributes ) {
		if ( ! $attributes ) {
			$attributes = [];
		}

		// Assets is a no-op when the scripts are already enqueued.
		$this->assets->wp_enqueue_scripts();

		$attributes = shortcode_atts( [
			'reference'        => self::DEFAULT_REFERENCE,
			'language'         => '',
			'bible'            => '',
			'lock_translation' => false,
		], cast_bool_values( $attributes ) );

		// Accept lock_translation="true", "1", "yes" or "on".
		$attributes['lock_translation'] = filter_var( $attributes['lock_translation'], FILTER_VALIDATE_BOOLEAN );

		// The reference comes from the shortcode attribute (any contributor) or
		// the ?reference= query string (anyone), so only a well-formed reference
		// is passed through. An unusable query value keeps the shortcode's own
		// reference; an unusable attribute falls back to the default.
		$reference = self::DEFAULT_REFERENCE;

		if ( References::is_valid( $attributes['reference'] ) ) {
			$reference = References::clean( $attributes['reference'] );
		}

		if ( $this->request->has( 'reference' ) && References::is_valid( $this->request->get( 'reference' ) ) ) {
			$reference = References::clean( $this->request->get( 'reference' ) );
		}

		$attributes['reference'] = $reference;

		$this->assets->track_shortcode_load( 'tbp_bible_shortcode_load', [
			'reference' => $reference,
		] );

		return view( 'shortcodes/bible', [
			'attributes' => $attributes
		] );
	}
}
