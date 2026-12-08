<?php

namespace CodeZone\Bible\Settings;

use CodeZone\Bible\Services\Extractor;
use function CodeZone\Bible\get_plugin_option;
use function CodeZone\Bible\set_plugin_option;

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
     * Set the option data
     */
    public function save( array $data ) {
        return set_plugin_option( self::OPTION_KEY, $data );
    }
}
