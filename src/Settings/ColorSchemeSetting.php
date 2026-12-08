<?php
/**
 * ColorSchemeSetting Class
 */

namespace CodeZone\Bible\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use function CodeZone\Bible\config;
use function CodeZone\Bible\get_plugin_option;
use function CodeZone\Bible\set_plugin_option;

/**
 * Class ColorSchemeSetting
 *
 * Manages the color scheme setting for the plugin.
 */
class ColorSchemeSetting
{
    const OPTION_KEY = 'color_scheme';

    /**
     * The color schemes the settings screen offers.
     */
    const SCHEMES = [ 'light', 'dark' ];

    /**
     * Retrieve the color scheme option.
     *
     * @return string|null The color scheme value, or null if not set.
     */
    public function get(): ?string {
        return get_plugin_option( self::OPTION_KEY, null, true );
    }

    /**
     * Save the color scheme option.
     *
     * @param string $value The color scheme value to save.
     * @return bool True on success, false on failure.
     */
    /**
     * Save the color scheme. Anything other than a known scheme is stored as
     * the default, since the value is printed into every shortcode.
     */
    public function save( string $value ): bool {
        if ( !in_array( $value, self::SCHEMES, true ) ) {
            $value = config( 'options.defaults.color_scheme' );
        }

        return set_plugin_option( self::OPTION_KEY, $value );
    }
}
