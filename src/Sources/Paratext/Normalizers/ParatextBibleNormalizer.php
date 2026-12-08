<?php

namespace CodeZone\Bible\Sources\Paratext\Normalizers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Sources\Normalizer;

class ParatextBibleNormalizer implements Normalizer
{
    protected Normalizer $fileset_normalizer;
    protected Normalizer $book_normalizer;
    public function __construct( ParatextFilesetNormalizer $fileset_normalizer, ParatextBookNormalizer $books_normalizer )
    {
        $this->fileset_normalizer = $fileset_normalizer;
        $this->book_normalizer = $books_normalizer;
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
        $direction = $data['direction'] ?? '';
        if ( is_string( $direction ) && $direction !== '' ) {
            $normalized['alphabet'] = [ 'direction' => strtolower( $direction ) ];
        }

        return $normalized;
    }
}
