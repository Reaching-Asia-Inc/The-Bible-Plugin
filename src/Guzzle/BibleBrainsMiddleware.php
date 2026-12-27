<?php

namespace CodeZone\Bible\Guzzle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\GuzzleHttp\Psr7\Uri;
use CodeZone\Bible\GuzzleHttp\Psr7\UriResolver;
use CodeZone\Bible\GuzzleHttp\Promise\PromiseInterface;
use CodeZone\Bible\Psr\Http\Message\RequestInterface;
use CodeZone\Bible\Psr\Http\Message\ResponseInterface;
use CodeZone\Bible\Services\BibleBrainsKeys;

/**
 * Class BibleBrainsMiddleware
 *
 * Represents a middleware for Guzzle requests to the ApiServices API.
 * This middleware handles request URL manipulation and API key management.
 *
 * @package CodeZone\Bible\Services\ApiServices\BibleBrains
 */
class BibleBrainsMiddleware
{
    /**
     * Base URL for the ApiServices API.
     *
     * @var string
     */
    protected string $base_url = 'https://4.dbt.io/api/';

    /**
     * Current API key being used.
     *
     * @var string|null
     */
    protected ?string $key = null;

    /**
     * BibleBrainsApiKeys service for managing API keys.
     *
     * @var BibleBrainsKeys
     */
    protected BibleBrainsKeys $keys;

    /**
     * Constructor.
     *
     * @param BibleBrainsKeys $keys Service for managing API keys
     */
    public function __construct( BibleBrainsKeys $keys )
    {
        $this->keys = $keys;
    }

    /**
     * Gets an API key, either using existing one or fetching a new random key.
     *
     * @return string|null The API key, or null when there is none.
     */
    protected function get_key(): ?string
    {
        if ( $this->key === null ) {
            $this->key = $this->keys->random();
        }
        return $this->key;
    }

    /**
     * Whether the URI points at the Bible Brains API host.
     *
     * @param \CodeZone\Bible\Psr\Http\Message\UriInterface $uri The resolved request URI.
     * @return bool
     */
    protected function is_api_host( $uri ): bool
    {
        $api_host = ( new Uri( $this->base_url ) )->getHost();

        return strtolower( $uri->getHost() ) === strtolower( $api_host );
    }

    /**
     * Invokes the middleware.
     *
     * Resolves the request against the Bible Brains API, adds the key and API
     * version, and handles a rejected key: on a 401 or 403 the key is marked bad
     * for 24 hours and the request is retried once with another key.
     *
     * @param callable $handler Next handler in middleware chain
     * @return callable Returns a function that processes the request
     */
    public function __invoke( callable $handler )
    {
        return function ( RequestInterface $request, array $options ) use ( $handler ) {
            $new_uri = UriResolver::resolve( new Uri( $this->base_url ), $request->getUri() );

            parse_str( $new_uri->getQuery(), $query );

            // Only keys this middleware adds are managed; a caller's own key is left alone.
            // The key goes to the Bible Brains API itself only: absolute URLs from API
            // responses (CDN, playlists) point at other hosts, which must never receive it.
            $managed = empty( $query['key'] ) && $this->is_api_host( $new_uri );
            $key = $managed ? $this->get_key() : null;

            if ( $managed && $key !== null ) {
                $new_uri = Uri::withQueryValue( $new_uri, 'key', $key );
            }
            // The API version parameter is for the Bible Brains API too. Other hosts'
            // URLs (signed CDN and playlist links) are passed through unchanged: an
            // extra query parameter can invalidate a signed URL.
            if ( $this->is_api_host( $new_uri ) && empty( $query['v'] ) ) {
                $new_uri = Uri::withQueryValue( $new_uri, 'v', '4' );
            }

            $request = $request->withUri( $new_uri );

            if ( ! $managed || $key === null ) {
                return $handler( $request, $options );
            }

            return $handler( $request, $options )->then(
                function ( ResponseInterface $response ) use ( $handler, $request, $options, $key ) {
                    return $this->handle_response( $response, $handler, $request, $options, $key );
                }
            );
        };
    }

    /**
     * Mark a rejected key bad and retry once with another; record a working key.
     *
     * @param ResponseInterface $response The response.
     * @param callable $handler The next handler.
     * @param RequestInterface $request The request that was sent.
     * @param array $options The request options.
     * @param string $key The key that was sent.
     *
     * @return ResponseInterface|PromiseInterface
     */
    protected function handle_response( ResponseInterface $response, callable $handler, RequestInterface $request, array $options, string $key )
    {
        if ( ! $this->is_rejected( $response ) ) {
            if ( $response->getStatusCode() < 400 ) {
                $this->keys->mark_working( $key );
            }
            return $response;
        }

        $this->keys->mark_bad( $key );
        $this->key = $this->keys->random( true, [ $key ] );

        if ( $this->key === null ) {
            return $response;
        }

        $retry_key = $this->key;
        $retry = $request->withUri( Uri::withQueryValue( $request->getUri(), 'key', $retry_key ) );

        return $handler( $retry, $options )->then(
            function ( ResponseInterface $response ) use ( $retry_key ) {
                if ( $this->is_rejected( $response ) ) {
                    $this->keys->mark_bad( $retry_key );
                    $this->key = null;
                } elseif ( $response->getStatusCode() < 400 ) {
                    $this->keys->mark_working( $retry_key );
                }
                return $response;
            }
        );
    }

    /**
     * Whether Bible Brains rejected the key.
     *
     * @param ResponseInterface $response The response.
     *
     * @return bool
     */
    protected function is_rejected( ResponseInterface $response ): bool
    {
        return in_array( $response->getStatusCode(), [ 401, 403 ], true );
    }
}
