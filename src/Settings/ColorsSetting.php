<?php
/**
 * ColorsSetting Class
 */

namespace CodeZone\Bible\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use function CodeZone\Bible\config;
use function CodeZone\Bible\get_plugin_option;
use function CodeZone\Bible\set_plugin_option;

/**
 * Class ColorsSetting
 *
 * Manages the colors setting for the plugin.
 */
class ColorsSetting
{
    const OPTION_KEY = 'colors';

    /**
     * Retrieve the colors option.
     *
     * @return array|null The colors data, or null if not set.
     */
    public function get(): ?array {
        return $this->format( get_plugin_option( self::OPTION_KEY, null, true ) );
    }

    /**
     * Save the colors option.
     *
     * @param array $value The colors data to save.
     * @return bool True on success, false on failure.
     */
    public function save( array $value ): bool {
        return set_plugin_option( self::OPTION_KEY, $this->format( $value ) );
    }

    /**
     * Formats and ensures the structure of the colors array.
     *
     * @param mixed $colors The input array containing color configurations.
     * @return array The formatted colors array with all required keys and defaults applied.
     */
    public function format( $colors ): array {
        if ( !is_array( $colors ) ) {
            $colors = [];
        }

        if ( isset( $colors[0] ) && empty( $colors['accent'] ) ) {
            $colors['accent'] = $colors[0];
        }

        if ( isset( $colors[1] ) && empty( $colors['accent_steps'] ) ) {
            $colors['accent_steps'] = $colors[1];
        }

        // These end up in an inline style attribute, so only plain color
        // values are kept; anything else falls back to the defaults.
        if ( !$this->is_color( $colors['accent'] ?? null ) ) {
            $colors['accent'] = null;
        }

        if ( !$this->are_steps( $colors['accent_steps'] ?? null ) ) {
            $colors['accent_steps'] = null;
        }

        if ( empty( $colors['accent_steps'] ) ) {
            $colors['accent_steps'] = config( 'options.defaults.colors.accent_steps' );
        }

        if ( empty( $colors['accent'] ) ) {
            $colors['accent'] = config( 'options.defaults.colors.accent' );
        }

        return [
            'accent'         => $colors['accent'],
            'accent_steps'   => $colors['accent_steps'],
        ];
    }

    /**
     * Whether a value is a hex, rgb() or rgba() color.
     *
     * @param mixed $value The value to check.
     */
    public function is_color( $value ): bool {
        return is_string( $value )
            && (bool) preg_match( '/^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/i', trim( $value ) );
    }

    /**
     * Whether a value is a list of accent steps: numeric step => color.
     *
     * @param mixed $steps The value to check.
     */
    public function are_steps( $steps ): bool {
        if ( !is_array( $steps ) || empty( $steps ) ) {
            return false;
        }

        foreach ( $steps as $step => $color ) {
            if ( !is_numeric( $step ) || !$this->is_color( $color ) ) {
                return false;
            }
        }

        return true;
    }
}
