<?php

namespace CodeZone\Bible\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\Requests\RequestInterface as Request;
use CodeZone\Bible\Services\PublicAccess;
use CodeZone\Bible\Services\Scripture;
use CodeZone\Bible\Services\Video;
use Exception;
use function CodeZone\Bible\container;
use function CodeZone\Bible\is_dev_mode;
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
                    'message'  => __( 'Invalid request.', 'scripture-reader' ),
                    'errors' => $errors,
				];
			}

            // These values end up in Bible Brains URL paths, so visitors can
            // only send plain ids and numbers (M1/M2), never path pieces such as
            // "../". Shortcodes may name any Bible, so the Bible isn't limited
            // to the enabled ones here.
            if ( !container()->get( PublicAccess::class )->is_privileged() ) {
                foreach ( [ 'bible', 'fileset', 'book', 'chapter', 'verse_start', 'verse_end' ] as $key ) {
                    $value = $request->get( $key );
                    if ( $value !== null && $value !== '' && !( is_scalar( $value ) && preg_match( '/^[A-Za-z0-9_ -]{1,64}$/', (string) $value ) ) ) {
                        return [
                            'code' => 400,
                            'message' => __( 'Invalid request.', 'scripture-reader' ),
                            'errors' => [ $key => [ __( 'Invalid value.', 'scripture-reader' ) ] ],
                        ];
                    }
                }
            }

            $scripture = container()->get( Scripture::class );
            $content = $scripture->by_reference( $request->reference, $request->all() );
            if ( $request->video ) {
                $video = container()->get( Video::class );
                $content = $video->hydrate_content( $content );
            }
            return $content;
        } catch ( BiblePluginException $e ) {
            // A Bible that is missing, or lacks the requested book, is the
            // reader's to know about: the verse popover falls back to the
            // default Bible on 'book_not_in_bible'.
            // No key: only a developer is told why; visitors get the
            // generic message.
            if ( $e->getCode() === BiblePluginException::NO_API_KEY ) {
                return [
                    'code' => 503,
                    'error' => is_dev_mode() ? $e->getMessage() : public_error_message( $e, 'scripture endpoint' ),
                    'error_code' => 'no_api_key',
                ];
            }
            if ( $e->getCode() === BiblePluginException::BOOK_NOT_IN_BIBLE || $e->getCode() === BiblePluginException::BIBLE_NOT_FOUND ) {
                return [
                    'code' => 404,
                    'error' => $e->getMessage(),
                    'error_code' => $e->getCode() === BiblePluginException::BOOK_NOT_IN_BIBLE ? 'book_not_in_bible' : 'bible_not_found',
                ];
            }
            return [
                'code' => 500,
                'error' => public_error_message( $e, 'scripture endpoint' ),
            ];
        } catch ( Exception $e ) {
            return [
                'code' => 500,
                'error' => public_error_message( $e, 'scripture endpoint' ),
            ];
        }
    }
}
