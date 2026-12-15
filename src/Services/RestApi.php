<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\Requests\RestRequest;
use function CodeZone\Bible\container;
use function CodeZone\Bible\public_error_message;
use function CodeZone\Bible\routes_path;

/**
 * Class RestApi
 *
 * This class handles registration and processing of REST API routes for the Bible plugin.
 */
class RestApi
{
    const PATH = 'bible-plugin/v1';

    /**
     * Constructor to hook into WordPress REST API initialization.
     */
    public function __construct()
    {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    /**
     * Registers REST API routes defined in routes/api.php
     *
     * Loads route definitions from api.php and registers each route with WordPress REST API.
     * Each route is registered with the namespace 'codezone/v1' and includes methods, callback
     * and permission settings.
     *
     * @return void
     */
    public function register_routes(): void
    {
        foreach ( $this->routes() as $route ) {
            register_rest_route(
                self::PATH,
                $route['route'],
                [
                    'methods' => $route['method'],
                    'callback' => function ( \WP_REST_Request $request ) use ( $route ) {
                        $controller = container()->get( $route['callback'][0] );
                        $method = $route['callback'][1];
                        $request = new RestRequest( $request );
                        try {
                            $response = $controller->$method( $request );
                        } catch ( BiblePluginException $e ) {
                            return $this->handle_exception( $e );
                        }

                        if ( $this->is_error_response( $response ) ) {
                            $code = $this->is_status_code( $response['code'] ?? null ) ? $response['code'] : 400;
                            unset( $response['code'] );
                            wp_send_json_error( $response, $code );
                        }

                        return rest_ensure_response(
                            $response
                        );
                    },
                    'permission_callback' => $route['permission_callback'],
                ]
            );
        }
    }

    /**
     * Is a controller's return value an error response?
     *
     * Controllers signal an error by returning an array with `error` or
     * `errors`, or with `code` set to an HTTP error status (400-599). A
     * string `code` is data, not a status: languages, Bibles and books all
     * carry one (e.g. a language's ISO code), and treating it as a status
     * sent a found language as {"success":false} with HTTP 200.
     *
     * @param mixed $response The controller's return value
     * @return bool
     */
    public function is_error_response( $response ): bool
    {
        if ( !is_array( $response ) ) {
            return false;
        }

        return isset( $response['error'] )
            || isset( $response['errors'] )
            || $this->is_status_code( $response['code'] ?? null );
    }

    /**
     * @param mixed $code
     * @return bool Whether $code is an integer HTTP error status.
     */
    private function is_status_code( $code ): bool
    {
        return is_int( $code ) && $code >= 400 && $code <= 599;
    }

    /**
     * Turns an exception thrown by a controller into a REST error response
     * with the exception's status code (500 when it isn't an HTTP error code).
     *
     * @param \Exception $e The exception to handle
     * @return \WP_Error The error for WordPress to send
     */
    public function handle_exception( \Exception $e ): \WP_Error
    {
        // The exception message can carry an upstream URL with the API key in
        // it, so visitors only ever get a generic message; details are logged.
        $message = public_error_message( $e, 'REST API' );
        $status = (int) $e->getCode();
        if ( $status < 400 || $status > 599 ) {
            $status = 500;
        }

        return new \WP_Error( 'bible_plugin_error', $message, [ 'status' => $status ] );
    }

    /**
     * @return mixed
     */
    public function routes()
    {
        return include routes_path( 'api.php' );
    }
}
