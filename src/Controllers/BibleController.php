<?php

namespace CodeZone\Bible\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Requests\RequestInterface as Request;
use CodeZone\Bible\Resources\Bible;
use CodeZone\Bible\Services\PublicAccess;
use CodeZone\Bible\Sources\BibleBrains\BibleBrainsBibles;
use function CodeZone\Bible\container;
use function CodeZone\Bible\validate;

/**
 * Class BibleController
 *
 * The BibleController class is responsible for handling requests related to Bible operations.
 *
 * @package CodeZone\Bible
 */
class BibleController {
    /**
     * Retrieve a bible.
     *
     * @param Request $request The request object.
     * @return array Bible data
     */
    public function show( Request $request ): array {
        $bibles = container()->get( BibleBrainsBibles::class );
        $errors = validate($request, [
            'id' => 'required'
        ]);
        if ( $errors !== true ) {
            return [
                'code' => 400,
                'message'  => __( 'Please complete the required fields.', 'scripture-reader' ),
                'errors' => $errors,
            ];
        }
        $access = container()->get( PublicAccess::class );
        if ( !$access->is_privileged() && !$access->bible_enabled( $request->get( 'id' ) ) ) {
            return [
                'code' => 404,
                'error' => __( 'Bible not found.', 'scripture-reader' ),
            ];
        }

        $bible = $bibles->find( $request->get( 'id' ) );
        if ( $bible === null ) {
            return [
                'code' => 404,
                'error' => __( 'Bible not found.', 'scripture-reader' ),
            ];
        }

        return $bible;
    }


    /**
     * Get bibles data as options.
     *
     * @param Request $request The request object.
     * @return array Data transformed into options format
     */
    public function options( Request $request ): array {
        $response = $this->index( $request );
        $bibles = container()->get( Bible::class );
        return $bibles->as_options( $response ?? [] );
    }


    /**
     * Filters the given array of bibles based on a search term.
     *
     * @param array $bibles An array containing bible data, including a 'data' key holding the list to filter.
     * @param string|null $search A string representing the search term to filter the bible names.
     * @return array The filtered array of bibles containing only items where the name matches the search term.
     */
    protected function filter( array $bibles, ?string $search ): array
    {
        if ( empty( $search ) ) {
            return $bibles;
        }

        $bibles = array_filter(
            $bibles,
            fn( $bible ) => stripos( $bible['name'] ?? '', $search ) !== false
        );

        return $bibles;
    }


    /**
     * Handle the index route for bibles.
     *
     * @param Request $request The request data
     * @return array Response data containing filtered bible data
     */
    public function index( Request $request ): array
    {
        $bibles = container()->get( Bible::class );
        $access = container()->get( PublicAccess::class );

        // Visitors only get the Bibles enabled in the settings (for the
        // requested language, when one is given).
        if ( !$access->is_privileged() ) {
            $language = $request->get( 'language' );
            if ( $language && !$access->language_enabled( $language ) ) {
                return [];
            }
            $ids = array_slice( $access->enabled_bible_ids( $language ), 0, PublicAccess::MAX_LIMIT );
            $result = array_filter( $bibles->find_many( $ids ) ?? [] );
            return $this->filter( $result, $request->get( 'search', '' ) );
        }

        $result = array_filter($bibles->all( [
            'page' => $request->get( 'paged', 1 ),
            'limit' => $access->clamp_limit( $request->get( 'limit', 50 ) ),
            'language_id' => $request->get( 'language' ),
        ] ));

        return $this->filter( $result, $request->get( 'search', '' ) );
    }
}
