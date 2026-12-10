<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Settings\LanguagesSetting;
use CodeZone\Bible\Settings\LocalBiblesSetting;
use function CodeZone\Bible\container;
use function CodeZone\Bible\namespace_string;

/**
 * What the public REST routes may serve (M1).
 *
 * Visitors only get the languages and Bibles enabled in the plugin's
 * settings, list sizes are capped, and each IP is rate limited, so the
 * routes can't be used as an open proxy to Bible Brains. Administrators
 * (manage_options) keep full access, because the settings screens use the
 * same routes to find languages and Bibles to enable.
 */
class PublicAccess
{
    /**
     * Largest page a list endpoint returns.
     */
    const MAX_LIMIT = 100;

    /**
     * Requests per IP per window before the public routes answer 429.
     */
    const RATE_LIMIT = 600;
    const RATE_WINDOW = 60; // seconds

    /**
     * The connecting address (a proxy) may make this many times the per-client limit.
     */
    const PEER_MULTIPLIER = 10;

    /**
     * Route permission callback for the public GET routes: true, or a 429
     * WP_Error once this IP is over the rate limit.
     *
     * @return true|\WP_Error
     */
    public static function permit()
    {
        $access = container()->get( self::class );
        if ( $access->is_privileged() || $access->hit() ) {
            return true;
        }

        return new \WP_Error(
            'rate_limited',
            esc_html__( 'Too many requests. Please try again in a minute.', 'scripture-reader' ),
            [ 'status' => 429 ]
        );
    }

    /**
     * Whether the current user may use the routes without restriction.
     */
    public function is_privileged(): bool
    {
        return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
    }

    /**
     * Count a request from this client. False when it is over the limit.
     *
     * Behind a proxy the client address comes from a header, which a visitor
     * can forge when nothing in front of PHP overwrites it, so every request is
     * also counted against the connecting address (the proxy itself) with a
     * higher cap. A forged address then buys nothing past that cap.
     */
    public function hit(): bool
    {
        $limit = (int) apply_filters( namespace_string( 'public_rate_limit' ), self::RATE_LIMIT );
        if ( $limit <= 0 ) {
            return true;
        }

        $client = $this->client_ip();
        $peer = $this->remote_addr();
        if ( $peer !== '' && $peer !== $client && !$this->count( 'p_' . $peer, $limit * self::PEER_MULTIPLIER ) ) {
            return false;
        }

        return $this->count( 'c_' . $client, $limit );
    }

    /**
     * One transient per key: the window's start and the count in it, so rows
     * grow with distinct clients, not client-minutes.
     */
    protected function count( string $who, int $limit ): bool
    {
        $key = 'bible_plugin_rl_' . md5( $who );
        $now = time();
        $state = get_transient( $key );
        if ( !is_array( $state ) || !isset( $state['start'], $state['count'] ) || $now - (int) $state['start'] >= self::RATE_WINDOW ) {
            $state = [ 'start' => $now, 'count' => 0 ];
        }

        if ( (int) $state['count'] >= $limit ) {
            return false;
        }

        $state['count'] = (int) $state['count'] + 1;
        set_transient( $key, $state, self::RATE_WINDOW );
        return true;
    }

    /**
     * The address that connected to PHP.
     */
    protected function remote_addr(): string
    {
        return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    }

    /**
     * The client's IP. REMOTE_ADDR, except behind a proxy on a private or
     * loopback address (nginx, a load balancer), where it is the client address
     * that proxy appended to X-Forwarded-For (the last one). Otherwise every
     * visitor would share the proxy's bucket. hit() caps the proxy itself, so a
     * forged header can't dodge the limit. Filter bible-plugin.client_ip for
     * other setups.
     */
    protected function client_ip(): string
    {
        $ip = $this->remote_addr();

        $public = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if ( $ip !== '' && !filter_var( $ip, FILTER_VALIDATE_IP, $public ) && !empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $forwarded = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
            $last = trim( (string) end( $forwarded ) );
            if ( filter_var( $last, FILTER_VALIDATE_IP ) ) {
                $ip = $last;
            }
        }

        return (string) apply_filters( namespace_string( 'client_ip' ), $ip );
    }

    /**
     * A list limit between 1 and MAX_LIMIT.
     *
     * @param mixed $limit The requested limit.
     */
    public function clamp_limit( $limit, int $default = 50 ): int
    {
        $limit = is_numeric( $limit ) ? (int) $limit : $default;
        return max( 1, min( self::MAX_LIMIT, $limit ) );
    }

    /**
     * The languages enabled in the settings (or the default language when
     * none are configured), in the settings' own shape.
     */
    public function enabled_languages(): array
    {
        $setting = container()->get( LanguagesSetting::class );
        $languages = $setting->all();
        if ( !is_array( $languages ) || !$languages ) {
            $default = $setting->default();
            $languages = $default ? [ $default ] : [];
        }

        return array_values( array_filter( $languages, 'is_array' ) );
    }

    /**
     * Whether a language (its code, ISO or Bible Brains id) is enabled.
     *
     * @param mixed $value
     */
    public function language_enabled( $value ): bool
    {
        return $value !== null && $value !== '' && $this->enabled_language( $value ) !== null;
    }

    /**
     * The enabled language matching $value, or null.
     *
     * @param mixed $value
     */
    public function enabled_language( $value ): ?array
    {
        foreach ( $this->enabled_languages() as $language ) {
            if ( $this->language_matches( $language, $value ) ) {
                return $language;
            }
        }
        return null;
    }

    protected function language_matches( array $language, $value ): bool
    {
        $value = strtolower( (string) $value );
        foreach ( [ 'value', 'id', 'iso', 'code', 'language_id' ] as $field ) {
            if ( isset( $language[ $field ] ) && is_scalar( $language[ $field ] )
                && strtolower( (string) $language[ $field ] ) === $value ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ids of every enabled Bible, as configured: each enabled language's Bibles
     * and default Bible, and the uploaded (Paratext) Bibles.
     *
     * @param mixed $language Only this language's Bibles, when given.
     *
     * @return string[]
     */
    public function enabled_bible_ids( $language = null ): array
    {
        $ids = [];
        foreach ( $this->enabled_languages() as $config ) {
            if ( $language !== null && $language !== '' && !$this->language_matches( $config, $language ) ) {
                continue;
            }
            foreach ( [ 'bibles', 'bible', 'default_bible' ] as $field ) {
                $values = $config[ $field ] ?? [];
                $values = is_string( $values ) ? explode( ',', $values ) : (array) $values;
                foreach ( $values as $id ) {
                    if ( is_scalar( $id ) && trim( (string) $id ) !== '' ) {
                        $ids[ strtolower( trim( (string) $id ) ) ] = trim( (string) $id );
                    }
                }
            }
        }

        if ( $language === null || $language === '' ) {
            $local = container()->get( LocalBiblesSetting::class )->all();
            foreach ( (array) $local as $key => $bible ) {
                $id = (string) ( is_array( $bible ) && isset( $bible['id'] ) ? $bible['id'] : $key );
                $ids[ strtolower( $id ) ] = $id;
            }
        }

        return array_values( $ids );
    }

    /**
     * Whether a Bible id is enabled on the site.
     *
     * @param mixed $id
     */
    public function bible_enabled( $id ): bool
    {
        if ( !is_scalar( $id ) || (string) $id === '' ) {
            return false;
        }
        return in_array( strtolower( (string) $id ), array_map( 'strtolower', $this->enabled_bible_ids() ), true );
    }
}
