<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use function CodeZone\Bible\config;
use function CodeZone\Bible\CodeZone\WpVite\enqueue_asset;
use function CodeZone\Bible\get_plugin_option;
use function CodeZone\Bible\namespace_string;
use function CodeZone\Bible\plugin_path;
use function CodeZone\Bible\plugin_version;

class Assets {
	private static $enqueued = false;
	private MediaTypes $media_types;

	public function __construct( MediaTypes $media_types ) {
		$this->media_types = $media_types;
	}

	/**
	 * Register method to add necessary actions for enqueueing scripts and adding cloaked styles
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
			add_action( 'admin_enqueue_scripts', [ $this, 'cloak_style' ] );
			add_filter( 'admin_body_class', [ $this, 'admin_body_class' ] );
		} else {
			add_action( 'wp_enqueue_scripts', [ $this, 'wp_enqueue_scripts' ] );
			add_action( 'wp_enqueue_scripts', [ $this, 'cloak_style' ] );
		}
	}


	/**
	 * Enqueues scripts and styles for the frontend.
	 *
	 * This method enqueues the specified asset(s) for the frontend. It uses the "enqueue_asset" function to enqueue
	 * the asset(s) located in the provided plugin directory path with the given filename. The asset(s) can be JavaScript
	 * or CSS files. Optional parameters can be specified to customize the enqueue behavior.
	 *
	 * @return void
	 */
	public function wp_enqueue_scripts() {
        if ( wp_script_is( 'bible-plugin', 'enqueued' ) ) {
            return;
        }

		enqueue_asset(
			plugin_path( '/dist' ),
			'resources/js/plugin.js',
			[
				'handle'    => 'bible-plugin',
				'css-media' => 'all', // Optional.
				'css-only'  => false, // Optional.
				'in-footer' => true, // Optional.
                'strategy'  => 'async'
			]
		);

		wp_localize_script( 'bible-plugin', config( 'assets.javascript_global_scope' ), apply_filters( namespace_string( 'javascript_globals' ), [] ) );
	}

	/**
	 * Enqueues the necessary assets for the admin area.
	 *
	 * This method is responsible for enqueuing the necessary JavaScript and CSS
	 * assets for the admin area. It should be called during the 'admin_enqueue_scripts'
	 * action hook.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		enqueue_asset(
			plugin_path( '/dist' ),
			'resources/js/admin.js',
			[
				'handle'    => 'bible-plugin-admin',
				'css-media' => 'all', // Optional.
				'css-only'  => false, // Optional. Set to true to only load style assets in production mode.
				'in-footer' => false, // Optional. Defaults to false.
			]
		);

		wp_localize_script( 'bible-plugin-admin', config( 'assets.javascript_global_scope' ), apply_filters( namespace_string( 'javascript_globals' ), [] ) );
	}

	/**
	 * Outputs the CSS style for cloaking elements.
	 *
	 * This method outputs the necessary CSS style declaration for cloaking elements
	 * in the HTML markup. The style declaration hides the elements by setting the
	 * "display" property to "none". This method should be called within the HTML
	 * document where cloaking is required.
	 *
	 * @return void
	 */
	/**
	 * Hides cloaked elements until the plugin's scripts reveal them.
	 *
	 * Printed in the head as an inline style on a source-less handle, so it
	 * applies before the (footer, async) plugin script runs.
	 */
	public function cloak_style(): void {
		wp_register_style( 'bible-plugin-cloak', false, [], plugin_version() );
		wp_enqueue_style( 'bible-plugin-cloak' );
		wp_add_inline_style( 'bible-plugin-cloak', '.tbp-cloak { visibility: hidden; }' );
	}

	/**
	 * Marks the admin body when the plugin's dark color scheme is chosen, so
	 * admin.css can darken the page background behind the settings.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function admin_body_class( $classes ): string {
		if ( get_plugin_option( 'color_scheme' ) === 'dark' ) {
			$classes .= ' bible-plugin-dark';
		}

		return $classes;
	}

	/**
	 * Fires an analytics event (GA4, dataLayer or Universal Analytics, if the
	 * site has one) when a shortcode loads.
	 *
	 * The script is attached to a source-less footer handle with
	 * wp_add_inline_script(), so it prints with the footer scripts. Call it
	 * while the shortcode renders.
	 *
	 * @param string $event The event name.
	 * @param array  $data  The event parameters.
	 * @return void
	 */
	public function track_shortcode_load( string $event, array $data ): void {
		$handle = 'bible-plugin-shortcode-events';

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, false, [], plugin_version(), true );
		}
		wp_enqueue_script( $handle );

		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

		$script = sprintf(
            '(function(name, data){
  function fire() {
    try {
      if (typeof window.gtag === "function") {
        window.gtag("event", name, data);
        return;
      }
      if (Array.isArray(window.dataLayer)) {
        window.dataLayer.push(Object.assign({event: name}, data));
        return;
      }
      if (typeof window.ga === "function") {
        window.ga("send", "event", "BiblePlugin", name, JSON.stringify(data));
      }
    } catch (e) {}
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", fire);
  } else {
    fire();
  }
})(%s, %s);',
            wp_json_encode( $event, $flags ),
            wp_json_encode( $data, $flags )
        );

		// Themes and plugins can run the_content / do_shortcode more than once
		// per request (excerpts, SEO descriptions); count each shortcode once.
		$queued = wp_scripts()->get_data( $handle, 'after' );
		if ( is_array( $queued ) && in_array( $script, $queued, true ) ) {
			return;
		}

		wp_add_inline_script( $handle, $script );
	}
}
