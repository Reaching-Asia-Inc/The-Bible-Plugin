<?php

namespace CodeZone\Bible\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Requests\RequestInterface as Request;
use CodeZone\Bible\Resources\Language;
use CodeZone\Bible\Services\PublicAccess;
use function CodeZone\Bible\container;

/**
 * Class LanguageController
 *
 * The LanguageController class is responsible for handling language-related requests
 */
class LanguageController
{
    /**
     * Get a specific language by ID.
     *
     * @param Request $request The request object
     * @return array Language data
     */
    public function show( Request $request ): array
    {
        $languages = container()->get( Language::class );
        $access = container()->get( PublicAccess::class );
        $language = ( $access->is_privileged() || $access->language_enabled( $request->get( 'id' ) ) )
            ? $languages->find( $request->get( 'id' ) )
            : null;
        if ( !$language ) {
            return [
                'code' => 404,
                'error' => 'Language not found.'
            ];
        }
        return $language;
    }

    /**
     * Get languages formatted as select options.
     *
     * @param Request $request The request object
     * @return array BibleBrainsLanguages as select options
     */
    public function options( Request $request ): array
    {
        $languages = container()->get( Language::class );
        $access = container()->get( PublicAccess::class );
        $response = $this->index( $request );

        // Visitors get the enabled languages, in the settings' shape.
        if ( !$access->is_privileged() ) {
            return array_values( array_map( function ( $language ) {
                return [
                    'value'    => $language['value'] ?? '',
                    'itemText' => $language['itemText'] ?? $language['label'] ?? $language['name'] ?? ( $language['value'] ?? '' ),
                ];
            }, $response ) );
        }

        return $languages->as_options( $response ?? [] );
    }


    /**
     * Get list of languages, optionally filtered by search.
     *
     * @param Request $request The request object
     * @return array List of languages with pagination
     */
    public function index( Request $request ): array
    {
        $languages = container()->get( Language::class );
        $access = container()->get( PublicAccess::class );
        $search = $request->get( 'search' );

        // Visitors only get the languages enabled in the settings, which is
        // what the reader's language menu expects.
        if ( !$access->is_privileged() ) {
            $enabled = $access->enabled_languages();
            if ( $search ) {
                $enabled = array_filter( $enabled, function ( $language ) use ( $search ) {
                    foreach ( [ 'value', 'label', 'itemText', 'name' ] as $field ) {
                        if ( isset( $language[ $field ] ) && is_string( $language[ $field ] )
                            && stripos( $language[ $field ], (string) $search ) !== false ) {
                            return true;
                        }
                    }
                    return false;
                } );
            }
            return array_values( $enabled );
        }

        if ( $search ) {
            return $languages->search( $search );
        }

        return $languages->all([
            'page' => $request->get( 'paged', 1 ),
            'limit' => $access->clamp_limit( $request->get( 'limit', 50 ) ),
        ]);
    }
}
