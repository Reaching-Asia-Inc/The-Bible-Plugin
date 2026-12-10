<?php

namespace CodeZone\Bible\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Services\Extractor;
use function CodeZone\Bible\config;
use function CodeZone\Bible\get_plugin_option;

class LocalBiblesSetting
{
    const OPTION_KEY = 'local_bibles';

    /**
     * Retrieve the custom Bibles option.
     *
     * @return array|null The custom Bibles data as an array, or null if not available.
     */
    public function all(): ?array {
        return get_plugin_option( self::OPTION_KEY, [] );
    }

    /**
     * Add a new Paratext Bible.
     *
     * @param string $key The Bible key.
     * @param array $data The Bible data.
     * @return bool True on success, false on failure.
     */
    public function add( $key, array $data ): bool
    {
        $key = Extractor::sanitize_folder_name( (string) $key );
        if ( ! $key ) {
            return false;
        }

        $bibles = $this->all();

        // Check if the Bible already exists
        if ( isset( $bibles[$key] ) ) {
            return false;
        }

        // Add the Bible
        $bibles[$key] = $data;

        // Save the updated list
        return $this->save( $bibles );
    }

    /**
     * Update an existing Paratext Bible.
     *
     * @param string $key The Bible key.
     * @param array $data The updated Bible data.
     * @return bool True on success, false on failure.
     */
    public function update( string $key, array $data ): bool
    {
        $bibles = $this->all();
        $key = $this->find_key( $key );

        // Check if the Bible exists
        if ( !isset( $bibles[$key] ) ) {
            return false;
        }

        // Update the Bible
        $bibles[$key] = array_merge( $bibles[$key], $data );

        // Save the updated list
        return $this->save( $bibles );
    }

    /**
     * Delete a Paratext Bible.
     *
     * @param string $id The Bible key.
     * @return bool True on success, false on failure.
     */
    public function delete( string $id ): bool
    {
        $bibles = $this->all();
        $key = $this->find_key( $id );

        // Check if the Bible exists
        if ( !isset( $bibles[$key] ) ) {
            return false;
        }

        // Remove the Bible
        unset( $bibles[$key] );

        // Save the updated list
        return $this->save( $bibles );
    }

    /**
     * Find a Bible by its id.
     *
     * A plain loop: PHP's own find helpers only exist from 8.4.
     *
     * @param string $id The Bible id.
     * @return array|null The Bible, or null when there is none with that id.
     */
    public function find( string $id ): ?array
    {
        foreach ( (array) $this->all() as $item ) {
            if ( ( $item['id'] ?? null ) === $id ) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Find the option key of a Bible by its id.
     *
     * A plain loop: PHP's own find helpers only exist from 8.4.
     *
     * @param string $id The Bible id.
     * @return string|null The key, or null when there is no Bible with that id.
     */
    public function find_key( string $id ): ?string
    {
        foreach ( (array) $this->all() as $key => $item ) {
            if ( ( $item['id'] ?? null ) === $id ) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * The full option name, with the plugin prefix.
     */
    public static function option_name(): string {
        return config( 'options.prefix' ) . '_' . self::OPTION_KEY;
    }

    /**
     * Set the option data.
     *
     * The list can hold every uploaded Bible's metadata, and it's only needed
     * when a local Bible is requested, so it's stored with autoload off.
     */
    public function save( array $data ) {
        $name = self::option_name();

        if ( get_option( $name ) === false ) {
            return add_option( $name, $data, '', false );
        }

        if ( get_option( $name ) === $data ) {
            return true;
        }

        return update_option( $name, $data, false );
    }

    /**
     * Turns autoload off for an option saved before save() did, so existing
     * installs stop loading the list on every request.
     *
     * @return bool True if the option exists and is no longer autoloaded.
     */
    public static function disable_autoload(): bool {
        $name = self::option_name();
        $value = get_option( $name );

        if ( $value === false ) {
            return false;
        }

        if ( function_exists( 'wp_set_option_autoload' ) ) {
            // Returns false when autoload is already off, which is still a success here.
            wp_set_option_autoload( $name, false );
            return true;
        }

        delete_option( $name );
        return add_option( $name, $value, '', false );
    }
}
