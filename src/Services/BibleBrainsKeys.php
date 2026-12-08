<?php

namespace CodeZone\Bible\Services;

use CodeZone\Bible\CodeZone\WPSupport\Options\OptionsInterface as Options;
use CodeZone\Bible\GuzzleHttp\ClientInterface;
use function CodeZone\Bible\config;

/**
 * Bible Brains API Keys Service
 */
class BibleBrainsKeys {
    protected Options $options;
    const OPTION_KEY = 'bible_brains_key';
    const REMOTE_URL = 'https://thebibleplugin.com/wp-json/bible-plugin/v1/keys';
    const REMOTE_CACHE_KEY = 'bible_brains_remote_keys';
    const REMOTE_TTL = DAY_IN_SECONDS;
    const BAD_KEY_TTL = DAY_IN_SECONDS;
    const FAILING_CACHE_KEY = 'bible_brains_keys_failing';
    const EMPTY_REMOTE = [
        'keys'    => [],
        'revoked' => [],
        'version' => null,
    ];
    protected ClientInterface $client;
    protected Cache $cache;

    /**
     * The bundled fallback keys, or null to read them from config/keys.php.
     *
     * @var array|null
     */
    protected ?array $bundled;

    /**
     * Constructor method for initializing the class instance
     *
     * @param Options $options The options object used for configuring the class
     * @param ClientInterface $client The API keys object used for accessing the endpoints
     * @param Cache $cache The cache service.
     * @param array|null $bundled The bundled fallback keys; null reads config/keys.php.
     */
    public function __construct( Options $options, ClientInterface $client, Cache $cache, ?array $bundled = null )
    {
        $this->options = $options;
        $this->client = $client;
        $this->cache = $cache;
        $this->bundled = $bundled;
    }

    /**
     * The bundled fallback keys from config/keys.php.
     *
     * @return array
     */
    public function bundled(): array
    {
        if ( $this->bundled === null ) {
            $this->bundled = (array) config( 'bible_brains.keys.bundled', [] );
        }

        return $this->clean_keys( $this->bundled );
    }

    /**
     * Fetches the shared key rotation list from thebibleplugin.com.
     *
     * The list is public, unauthenticated JSON: { "keys": [], "revoked": [], "version": "" }.
     * A bare JSON array of keys is accepted too. It is fetched at most once a
     * day, whether the fetch works or not, and any failure (network, HTTP
     * error, bad JSON) gives an empty list so the bundled keys are used.
     *
     * @return array{keys: array, revoked: array, version: mixed}
     */
    public function fetch_remote(): array {
        $cached = $this->cache->get( self::REMOTE_CACHE_KEY );
        if ( is_array( $cached ) && isset( $cached['keys'], $cached['revoked'] ) ) {
            return $cached;
        }

        $result = self::EMPTY_REMOTE;

        try {
            $response = $this->client->get( $this->remote_url(), [
                'timeout' => 5,
                'headers' => [ 'Accept' => 'application/json' ],
            ] );

            if ( $response->getStatusCode() >= 200 && $response->getStatusCode() < 300 ) {
                $result = $this->parse_remote( json_decode( (string) $response->getBody(), true ) );
            }
        } catch ( \Throwable $e ) {
            $result = self::EMPTY_REMOTE;
        }

        $this->cache->set( self::REMOTE_CACHE_KEY, $result, self::REMOTE_TTL );

        return $result;
    }

    /**
     * Has remote keys.
     */
    public function has_remote_keys(): bool
    {
        return ! empty( $this->fetch_remote()['keys'] );
    }

    /**
     * The shared key pool: the bundled keys plus the remote rotation list,
     * without any key the remote list marks revoked.
     *
     * @return array
     */
    public function shared_pool(): array
    {
        $remote = $this->fetch_remote();
        $keys = array_unique( array_merge( $this->bundled(), $remote['keys'] ) );

        return array_values( array_diff( $keys, $remote['revoked'] ) );
    }

    /**
     * Returns all keys, in priority order: the TBP_BIBLE_BRAINS_KEYS constant,
     * then the site's own key, then the shared pool.
     *
     * @param bool $override Whether to honour the TBP_BIBLE_BRAINS_KEYS constant.
     *
     * @return array An array of keys.
     */
    public function all( $override = true ) {
        if ( $override && $this->has_override() ) {
            return $this->get_override();
        }

        if ( $this->has_option() ) {
            $option = $this->get_option();

            if ( $option ) {
                return [ $option ];
            }
        }

        return $this->shared_pool();
    }

    /**
     * Returns a random key, skipping keys marked bad in the last 24 hours.
     * When every key is marked bad, any key is returned so requests still try.
     *
     * @param bool $override Whether to honour the TBP_BIBLE_BRAINS_KEYS constant.
     * @param array $except Keys to leave out, such as one that just failed.
     *
     * @return string|null A random key, or null when there are none.
     */
    public function random( $override = true, array $except = [] ) {
        $keys = $this->all( $override );
        if ( ! $keys ) {
            return null;
        }

        $usable = array_values( array_filter( $keys, function ( $key ) use ( $except ) {
            return ! in_array( $key, $except, true ) && ! $this->is_bad( $key );
        } ) );

        if ( $usable ) {
            return $usable[ array_rand( $usable ) ];
        }

        if ( $except ) {
            return null;
        }

        return $keys[ array_rand( $keys ) ];
    }

    /**
     * Mark a key as rejected by Bible Brains (401/403) for 24 hours.
     *
     * When this leaves no usable key, the "keys failing" admin notice is raised.
     *
     * @param string $key The rejected key.
     *
     * @return void
     */
    public function mark_bad( string $key ): void
    {
        $this->cache->set( $this->bad_key_cache_key( $key ), 1, self::BAD_KEY_TTL );

        foreach ( $this->all() as $candidate ) {
            if ( ! $this->is_bad( $candidate ) ) {
                return;
            }
        }

        if ( ! $this->is_failing() ) {
            $this->cache->set( self::FAILING_CACHE_KEY, time(), 0 );
        }
    }

    /**
     * Whether a key was rejected by Bible Brains in the last 24 hours.
     *
     * @param string $key The key.
     *
     * @return bool
     */
    public function is_bad( string $key ): bool
    {
        return (bool) $this->cache->get( $this->bad_key_cache_key( $key ) );
    }

    /**
     * Record that a key worked: forget it was bad and clear the failing notice.
     *
     * @param string $key The key that worked.
     *
     * @return void
     */
    public function mark_working( string $key ): void
    {
        if ( $this->is_bad( $key ) ) {
            $this->cache->delete( $this->bad_key_cache_key( $key ) );
        }

        if ( $this->is_failing() ) {
            $this->cache->delete( self::FAILING_CACHE_KEY );
        }
    }

    /**
     * Whether every key has been rejected, and since when.
     *
     * @return int|false The Unix time every key was found failing, or false.
     */
    public function failing_since()
    {
        $since = $this->cache->get( self::FAILING_CACHE_KEY );

        return $since ? (int) $since : false;
    }

    /**
     * Whether every key has been rejected.
     *
     * @return bool
     */
    public function is_failing(): bool
    {
        return $this->failing_since() !== false;
    }

    /**
     * The URL of the remote key rotation list.
     *
     * @return string
     */
    protected function remote_url(): string
    {
        return (string) config( 'bible_brains.keys.remote_url', self::REMOTE_URL );
    }

    /**
     * Normalize the remote key list.
     *
     * @param mixed $data The decoded JSON.
     *
     * @return array{keys: array, revoked: array, version: mixed}
     */
    protected function parse_remote( $data ): array
    {
        if ( ! is_array( $data ) ) {
            return self::EMPTY_REMOTE;
        }

        // A bare list of keys.
        if ( $data === [] || array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
            return [
                'keys'    => $this->clean_keys( $data ),
                'revoked' => [],
                'version' => null,
            ];
        }

        return [
            'keys'    => $this->clean_keys( $data['keys'] ?? [] ),
            'revoked' => $this->clean_keys( $data['revoked'] ?? [] ),
            'version' => isset( $data['version'] ) && is_scalar( $data['version'] ) ? $data['version'] : null,
        ];
    }

    /**
     * Keep only non-empty string keys, trimmed and de-duplicated.
     *
     * @param mixed $keys The keys.
     *
     * @return array
     */
    protected function clean_keys( $keys ): array
    {
        if ( ! is_array( $keys ) ) {
            return [];
        }

        $keys = array_map( function ( $key ) {
            return is_string( $key ) ? trim( $key ) : '';
        }, $keys );

        return array_values( array_unique( array_filter( $keys ) ) );
    }

    /**
     * The cache key that flags a key as bad.
     *
     * @param string $key The key.
     *
     * @return string
     */
    protected function bad_key_cache_key( string $key ): string
    {
        return 'bad_bible_brains_key_' . md5( $key );
    }

    /**
     * Check if the option exists.
     *
     * @return bool Whether the option exists or not.
     */
    public function has_option() {
        return $this->options->get( self::OPTION_KEY, false ) !== false;
    }

    /**
     * Get the value of the option.
     *
     * @return mixed The value of the option.
     */
    public function get_option() {
        return $this->options->get( self::OPTION_KEY );
    }

    /**
     * Get the override keys.
     *
     * @return array The override keys as an array.
     */
    public function get_override() {
        return array_filter( explode(
            ',',
            defined( 'TBP_BIBLE_BRAINS_KEYS' ) ? constant( 'TBP_BIBLE_BRAINS_KEYS' ) : ''
        ) );
    }

    /**
     * Check if there is an override.
     *
     * @return bool Whether there is an override or not.
     */
    public function has_override(): bool {
        return ! empty( $this->get_override() );
    }

    /**
     * Whether the site is relying on the shared Bible Brains key pool.
     *
     * True when no key is saved in the plugin settings and none is set with
     * the TBP_BIBLE_BRAINS_KEYS constant, so requests use the shared keys
     * (bundled with the plugin, plus the list from thebibleplugin.com).
     *
     * @return bool
     */
    public function uses_shared_pool(): bool {
        if ( $this->has_override() ) {
            return false;
        }

        return ! ( $this->has_option() && $this->get_option() );
    }

    /**
     * Check if the field is readonly.
     *
     * @return bool Whether the field is readonly or not.
     */
    public function is_field_readonly() {
        return $this->has_override();
    }

    /**
     * Get the instructions for the field.
     *
     * If the field is readonly, returns the message indicating it is readonly.
     * Otherwise, returns an empty string.
     *
     * @return string The instructions for the field.
     */
    public function field_instructions() {
        return $this->is_field_readonly() ? __( 'This field is read-only because the key is set via the TBP_BIBLE_BRAINS_KEYS constant in your wp-config.php file.', 'tbp' ) : '';
    }

    /**
     * Get the field value.
     *
     * If there is an override, return a masked value.
     * Otherwise, return the option value.
     *
     * @return string The field value.
     */
    public function field_value() {
        if ( $this->has_override() ) {
           return "********-****-****-****-************";
        } else {
            return $this->get_option();
        }
    }
}
