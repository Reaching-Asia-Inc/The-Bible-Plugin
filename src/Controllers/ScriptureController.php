<?php

namespace CodeZone\Bible\Controllers;

use CodeZone\Bible\Requests\RequestInterface as Request;
use CodeZone\Bible\Services\Scripture;
use CodeZone\Bible\Services\Video;
use Exception;
use function CodeZone\Bible\container;
use function CodeZone\Bible\public_error_message;
use function CodeZone\Bible\validate;

/**
 * Index method for ScriptureController
 *
 * @param Request $request The request object
 * @param Response $response The response object
 * @param Scripture $scripture The Scripture object
 *
 * @return Response The response object containing the result or error
 *
 * @throws \Exception If an exception occurs while fetching the Scripture by reference
 */
class ScriptureController
{

    /**
     * Get scripture by reference.
     *
     * @param Request $request The request object
     * @return array Scripture data or error response
     */
    public function index( Request $request ): array
    {
        try {
        $errors = validate($request, [
               'reference' => 'required|string',
               'video' => 'boolean'
        ]);

			if ( $errors !== true ) {
				return [
                    'code' => 400,
                    'message'  => __( 'Invalid request.', 'bible-plugin' ),
                    'errors' => $errors,
				];
			}

            $scripture = container()->get( Scripture::class );
            $content = $scripture->by_reference( $request->reference, $request->all() );
            if ( $request->video ) {
                $video = container()->get( Video::class );
                $content = $video->hydrate_content( $content );
            }
            return $content;
        } catch ( Exception $e ) {
            return [
                'code' => 500,
                'error' => public_error_message( $e, 'scripture endpoint' ),
            ];
        }
    }
}
