<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\CodeZone\WPSupport\Options\OptionsInterface as Options;
use CodeZone\Bible\GuzzleHttp\ClientInterface;
use function CodeZone\Bible\plugin_path;

/**
 * Bible Brains API Keys Service
 */
class BibleBrainsKeys {
    protected Options $options;
    const OPTION_KEY = 'bible_brains_key';
    const REMOTE_URL = 'https://thebibleplugin.com/wp-json/bible-plugin/v1/keys';
    const REMOTE_CACHE_KEY = 'bible_brains_remote_keys';
    const REMOTE_TTL = DAY_IN_SECONDS;
    const REMOTE_FAILURE_TTL = HOUR_IN_SECONDS;
    // A site that has never had a good list has no keys at all while the
    // fetch keeps failing, so it retries much sooner.
    const REMOTE_FIRST_FAILURE_TTL = 5 * MINUTE_IN_SECONDS;
    const REMOTE_LAST_GOOD_KEY = 'bible_brains_remote_keys_last_good';
    const BAD_KEY_TTL = DAY_IN_SECONDS;
    const FAILING_CACHE_KEY = 'bible_brains_keys_failing';
    // Refreshing the list after it expires is done in the background (WP-Cron),
    // not during a visitor's page load. Until it runs, the last good list is used.
    const REFRESH_HOOK = 'bible_plugin_refresh_key_list';
    const DEFERRED_TTL = 10 * MINUTE_IN_SECONDS;
    const EMPTY_REMOTE = [
        'keys'    => [],
        'revoked' => [],
        'version' => null,
    ];
    const OVERRIDE_CONSTANT = 'BIBLE_PLUGIN_BIBLE_BRAINS_KEYS';
    const LEGACY_OVERRIDE_CONSTANT = 'TBP_BIBLE_BRAINS_KEYS';
    protected ClientInterface $client;
    protected Cache $cache;
    protected ?string $plugin_key = null;

    /**
     * Constructor method for initializing the class instance
     *
     * @param Options $options The options object used for configuring the class
     * @param ClientInterface $client The API keys object used for accessing the endpoints
     * @param Cache $cache The cache service.
     */
    public function __construct( Options $options, ClientInterface $client, Cache $cache )
    {
        $this->options = $options;
        $this->client = $client;
        $this->cache = $cache;
    }

    /**
     * Fetches the shared key rotation list from thebibleplugin.com.
     *
     * The list is JSON: { "keys": [], "revoked": [], "version": "" }. A bare
     * JSON array of keys is accepted too. The request carries the plugin's
     * bundled key (see plugin_key()) so the endpoint only answers the plugin,
     * not the open web. The Bible Brains keys are never shipped in
     * the plugin itself. A good list is cached for a day and also kept without
     * expiry. Any failure (network, HTTP error, bad JSON) keeps using that last
     * good list, so keys and revocations stay in force while the endpoint is
     * down, and is retried after an hour. With no good list yet, a failure
     * gives an empty list. A well-formed list with no keys is not a failure:
     * it retires every shared key.
     *
     * When the cached list has expired during a visitor's page load and a last
     * good list exists, the request isn't made there: the last good list is
     * used and a background refresh is scheduled (see REFRESH_HOOK). Admin
     * screens, WP-Cron and WP-CLI fetch straight away, as does a site that has
     * never had a good list.
     *
     * @param bool $force Fetch now, ignoring the cached list (the background refresh).
     *
     * @return array{keys: array, revoked: array, version: mixed}
     */
    public function fetch_remote( bool $force = false ): array {
        if ( ! $force ) {
            $cached = $this->cache->get( self::REMOTE_CACHE_KEY );
            if ( is_array( $cached ) && isset( $cached['keys'], $cached['revoked'] ) ) {
                return $cached;
            }
        }

        $last_good = $this->cache->get( self::REMOTE_LAST_GOOD_KEY );
        $fallback = is_array( $last_good ) && isset( $last_good['keys'], $last_good['revoked'] )
            ? $last_good
            : self::EMPTY_REMOTE;

        if ( ! $force && $fallback !== self::EMPTY_REMOTE && $this->should_defer_fetch() ) {
            $this->schedule_refresh();
            $this->cache->set( self::REMOTE_CACHE_KEY, $fallback, self::DEFERRED_TTL );
            return $fallback;
        }
        $result = $fallback;
        $ttl = $fallback === self::EMPTY_REMOTE ? self::REMOTE_FIRST_FAILURE_TTL : self::REMOTE_FAILURE_TTL;

        try {
            // Short timeouts: on a site with no good list yet this runs during a page load.
            $response = $this->client->get( $this->remote_url(), [
                'timeout' => 3,
                'connect_timeout' => 2,
                'headers' => [
                    'Accept'        => 'application/json',
                    'Authorization' => $this->plugin_key(),
                ],
            ] );

            if ( $response->getStatusCode() >= 200 && $response->getStatusCode() < 300 ) {
                $data = json_decode( (string) $response->getBody(), true );

                // Any well-formed list is authoritative, even one with no keys:
                // that is how every shared key gets retired.
                if ( $this->is_well_formed_remote( $data ) ) {
                    $parsed = $this->parse_remote( $data );
                    $result = $parsed;
                    $ttl = self::REMOTE_TTL;
                    $this->cache->set( self::REMOTE_LAST_GOOD_KEY, $parsed, 0 );
                }
            }
        } catch ( \Throwable $e ) {
            $result = $fallback;
        }

        $this->cache->set( self::REMOTE_CACHE_KEY, $result, $ttl );

        return $result;
    }

    /**
     * Whether an expired key list should be refreshed in the background rather
     * than now: true on front-end and REST requests, false in wp-admin, WP-Cron
     * and WP-CLI.
     *
     * @return bool
     */
    protected function should_defer_fetch(): bool
    {
        if ( is_admin() || wp_doing_cron() ) {
            return false;
        }

        return ! ( defined( 'WP_CLI' ) && WP_CLI );
    }

    /**
     * Schedule a one-off background refresh of the key list, unless one is
     * already waiting.
     *
     * @return void
     */
    protected function schedule_refresh(): void
    {
        if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
            wp_schedule_single_event( time(), self::REFRESH_HOOK );
        }
    }

    /**
     * Does the site have any key to call Bible Brains with: the override
     * constant, its own key, or the shared pool?
     *
     * @return bool
     */
    public function has_any_key(): bool
    {
        return !empty( $this->all() );
    }

    /**
     * The bundled key the plugin sends to thebibleplugin.com when it fetches
     * the key list, which is what the endpoint checks today.
     *
     * It isn't a secret, since anyone with the plugin can compute it. It is a
     * light check that the request comes from the plugin, so the endpoint
     * doesn't hand the shared Bible Brains keys to any anonymous caller.
     *
     * @return string
     */
    protected function plugin_key(): string
    {
        if ( $this->plugin_key === null ) {
            $contents = file_get_contents( plugin_path( 'bible-plugin.php' ) );
            $this->plugin_key = base64_encode( $contents === false ? '' : $contents );
        }

        return $this->plugin_key;
    }

    /**
     * Has remote keys.
     */
    public function has_remote_keys(): bool
    {
        return ! empty( $this->fetch_remote()['keys'] );
    }

    /**
     * The shared key pool: the remote rotation list, without any key it marks revoked.
     *
     * @return array
     */
    public function shared_pool(): array
    {
        $remote = $this->fetch_remote();

        return array_values( array_diff( $remote['keys'], $remote['revoked'] ) );
    }

    /**
     * Returns all keys, in priority order: the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant
     * (a comma-separated list, for admins who have keys of their own), then
     * the site's own key, then the shared pool.
     *
     * @param bool $override Whether to honour the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant.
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
     * @param bool $override Whether to honour the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant.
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
            $this->cache->set( self::FAILING_CACHE_KEY, time(), self::BAD_KEY_TTL );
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
     * Forget every rejected-key mark and the failing notice.
     *
     * Call it when the key set changes (a key is saved or removed), so keys are
     * tried afresh and the admin notice doesn't outlive the problem.
     *
     * @return void
     */
    public function forget_failures(): void
    {
        foreach ( $this->all() as $key ) {
            $this->cache->delete( $this->bad_key_cache_key( $key ) );
        }

        $this->cache->delete( self::FAILING_CACHE_KEY );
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
        return self::REMOTE_URL;
    }

    /**
     * Whether decoded JSON is a list of keys or an object with a "keys" array.
     *
     * Anything else (bad JSON, an error object) is a failed fetch.
     *
     * @param mixed $data The decoded JSON.
     *
     * @return bool
     */
    protected function is_well_formed_remote( $data ): bool
    {
        if ( ! is_array( $data ) ) {
            return false;
        }

        if ( $data === [] || array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
            return true;
        }

        return isset( $data['keys'] ) && is_array( $data['keys'] );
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
     * Get the override keys from the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant
     * (comma-separated), or from TBP_BIBLE_BRAINS_KEYS, its old name.
     *
     * @return array The override keys as an array.
     */
    public function get_override() {
        $value = '';
        foreach ( [ self::OVERRIDE_CONSTANT, self::LEGACY_OVERRIDE_CONSTANT ] as $name ) {
            if ( defined( $name ) ) {
                $value = (string) constant( $name );
                break;
            }
        }

        return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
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
     * the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant, so requests use the shared keys
     * fetched from thebibleplugin.com.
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
        return $this->is_field_readonly() ? __( 'This field is read-only because the key is set via the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant in your wp-config.php file.', 'scripture-reader' ) : '';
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
