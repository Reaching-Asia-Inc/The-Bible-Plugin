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

                        if ( is_array( $response ) && ( isset( $response['error'] ) || isset( $response['errors'] ) || isset( $response['code'] ) ) ) {
                            $code = isset( $response['code'] ) ? $response['code'] : 400;
                            if ( isset( $response['code'] ) ) {
                                unset( $response['code'] );
                            }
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
