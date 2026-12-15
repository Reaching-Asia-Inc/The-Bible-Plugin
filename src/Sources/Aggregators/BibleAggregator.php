<?php

namespace CodeZone\Bible\Sources\Aggregators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Sources\Aggregator;
use CodeZone\Bible\Sources\BibleBrains\BibleBrainsBibles;
use CodeZone\Bible\Sources\BibleBrains\Normalizers\BibleBrainsBibleNormalizer;
use CodeZone\Bible\Sources\Normalizer;
use CodeZone\Bible\Sources\Paratext\Normalizers\ParatextBibleNormalizer;
use CodeZone\Bible\Sources\Paratext\ParatextBibles;
use CodeZone\Bible\Settings\LanguagesSetting;
use function CodeZone\Bible\config;
use function CodeZone\Bible\container;

/**
 * Class BibleAggregator
 *
 * This class is responsible for aggregating Bible data from two different sources:
 * `BibleBrainsBibles` and `USXBiblesSetting`. The aggregated data is normalized using
 * the respective normalizer for each source.
 */
class BibleAggregator extends Aggregator
{
    const COMPARE_KEY = "name";
    private BibleBrainsBibles $bb_bibles;
    private ParatextBibles $paratext_bibles;
    protected Normalizer $bb_normalizer;
    protected Normalizer $paratext_normalizer;

    public function __construct(
        BibleBrainsBibles $bibles,
        ParatextBibles $paratext_bibles,
        BibleBrainsBibleNormalizer $bb_normalizer,
        ParatextBibleNormalizer $paratext_normalizer
    ) {
        $this->bb_bibles = $bibles;
        $this->paratext_bibles = $paratext_bibles;
        $this->bb_normalizer = $bb_normalizer;
        $this->paratext_normalizer = $paratext_normalizer;
    }

    /**
     * Retrieves all data based on the provided parameters.
     *
     * @param array $params Optional parameters to refine the data retrieval.
     * @return array The aggregated results from multiple sources.
     */
    public function all( array $params = [] ): array
    {
        return $this->aggregate(
            $this->paratext_bibles->all(),
            $this->bb_bibles->all( $params )
        );
    }

    /**
     * Retrieves data for the specified language, utilizing additional parameters if provided.
     *
     * @param int|string $language_id The ID or identifier of the language.
     * @param array $params Optional parameters to customize the data retrieval.
     * @return array The aggregated data for the specified language from multiple sources.
     */
    public function for_language( $language_id, $params = [] ): array
    {
        $language_id = $this->resolve_language_id( $language_id );

        $bible_brains_bibles = $this->bb_bibles->for_language( $language_id, $params );
        $language_code = null;
        if ( count( $bible_brains_bibles ) && is_numeric( $language_id ) ) {
           $language_code = $bible_brains_bibles[0]['iso'] ?? null;
        }
        return $this->aggregate(
            $this->paratext_bibles->for_language( $language_code ?? $language_id ),
            $bible_brains_bibles
        );
    }

    /**
     * Searches for data based on the provided query and parameters.
     *
     * @param string $query The search keyword or phrase.
     * @param array $params Additional parameters to refine the search.
     * @return array The aggregated search results from multiple sources.
     */
    public function search( string $query, array $params ): array
    {
        return $this->aggregate(
            $this->paratext_bibles->search( $query ),
            $this->bb_bibles->search( $query, $params )
        );
    }

    /**
     * Retrieves an item based on the provided identifier and parameters.
     *
     * @param mixed $id The identifier of the item to find.
     * @param array $params Additional parameters to refine the retrieval.
     * @return array The aggregated data of the found item from multiple sources.
     */
    public function find( $id, array $params ): ?array
    {
        if ( is_array( $id ) ) {
            $items = [];
            foreach ( $id as $single_id ) {
                $item = $this->find( $single_id, $params );
                if ( $item ) {
                    $items[] = $item;
                }
            }
            return $items;
        }

        return $this->aggregate_item(
            $this->paratext_bibles->find( $id ),
            $this->bb_bibles->find( $id, $params )
        );
    }

    /**
     * Retrieves the default language data for the specified language ID.
     *
     * @param int $language_id The ID of the language for which the default data is requested.
     * @return array An array containing the data with source information.
     */
    public function language_default( $language_id ): ?array {
        $language_id = $this->resolve_language_id( $language_id );
        // Bible Brains finds a language's Bibles by ISO code only: a numeric
        // id (6414 for English) returns none, and it can't look the id up.
        if ( is_numeric( $language_id ) ) {
            $language_id = $this->iso_for_language_id( $language_id ) ?? $language_id;
        }
        $bb_bible = $this->bb_bibles->language_default( $language_id );
        $language_code = null;
        if ( $bb_bible && is_numeric( $language_id ) ) {
            $language_code = $bb_bible['iso'] ?? null;
        }
        $paratext_bibles = array_values( $this->paratext_bibles->for_language( $language_code ?? $language_id ) );

        return $this->aggregate_item( $paratext_bibles[0] ?? null, $bb_bible );
    }

    /**
     * The ISO code for a numeric language id, from the languages the plugin
     * knows: the saved languages, then the default language in the config.
     *
     * @param int|string $language_id
     * @return string|null
     */
    private function iso_for_language_id( $language_id ): ?string {
        $languages = container()->get( LanguagesSetting::class )->all() ?? [];
        $languages[] = config( 'options.defaults.language' );

        foreach ( $languages as $language ) {
            if ( !is_array( $language ) || !isset( $language['id'] ) || (string) $language['id'] !== (string) $language_id ) {
                continue;
            }
            $code = $language['code'] ?? null;
            if ( is_string( $code ) && $code !== '' && !is_numeric( $code ) ) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Resolves a language identifier (ID, code, or name) to a numeric ID or ISO code.
     *
     * @param int|string $language_id The language identifier to resolve.
     * @return int|string The resolved language identifier.
     */
    private function resolve_language_id( $language_id ) {
        if ( !is_numeric( $language_id ) && strlen( $language_id ) > 3 ) {
            $languages = container()->get( LanguageAggregator::class )->search( $language_id );
            if ( !empty( $languages ) ) {
                $found = null;
                foreach ( $languages as $lang ) {
                    if ( strtolower( $lang['name'] ?? '' ) === strtolower( $language_id ) ) {
                        $found = $lang;
                        break;
                    }
                }
                $found = $found ?: $languages[0];
                return $found['id'] ?? $found['code'] ?? $language_id;
            }
        }
        return $language_id;
    }
}
