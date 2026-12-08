<?php

namespace CodeZone\Bible\Sources\Paratext\Normalizers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Sources\Normalizer;
use CodeZone\Bible\Sources\Paratext\Paratext;

class ParatextBibleNormalizer implements Normalizer
{
    protected Normalizer $fileset_normalizer;
    protected Normalizer $book_normalizer;
    protected ?Paratext $paratext;
    protected array $directions = [];
    public function __construct( ParatextFilesetNormalizer $fileset_normalizer, ParatextBookNormalizer $books_normalizer, ?Paratext $paratext = null )
    {
        $this->fileset_normalizer = $fileset_normalizer;
        $this->book_normalizer = $books_normalizer;
        $this->paratext = $paratext;
    }

    /**
     * The script direction of a stored Bible.
     *
     * Bibles saved before the direction was stored have none, so it is read
     * from the Bible's own metadata and remembered for the rest of the request.
     *
     * @param array $data The stored Bible.
     * @return string 'ltr', 'rtl' or '' when unknown.
     */
    protected function direction( array $data ): string
    {
        $direction = $data['direction'] ?? '';
        if ( is_string( $direction ) && $direction !== '' ) {
            return strtolower( $direction );
        }

        $path = $data['path'] ?? '';
        if ( ! $this->paratext || ! is_string( $path ) || $path === '' ) {
            return '';
        }

        if ( ! isset( $this->directions[ $path ] ) ) {
            $language = $this->paratext->factory( $path )->get_language();
            $found = $language['direction'] ?? '';
            $this->directions[ $path ] = is_string( $found ) ? strtolower( $found ) : '';
        }

        return $this->directions[ $path ];
    }

    public function normalize( array $data ): array
    {
        $normalized = [
            'source'      => 'paratext',
            'code'     => $data['id'],
            'name'     => $data['name'],
            'filesets' => [
                $this->fileset_normalizer->normalize( $data )
            ],
            'books'    => array_map( fn( $data ) => $this->book_normalizer->normalize( $data ), $data['books'] ?? [] )
        ];

        // Keep the script direction so readers can render right-to-left Bibles.
        $direction = $this->direction( $data );
        if ( $direction !== '' ) {
            $normalized['alphabet'] = [ 'direction' => $direction ];
        }

        return $normalized;
    }
}
