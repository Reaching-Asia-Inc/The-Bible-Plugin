<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Gettext\Loader\PoLoader;
use CodeZone\Bible\Gettext\Translation;
use CodeZone\Bible\Gettext\Translations as GettextTranslations;
use CodeZone\Bible\WhiteCube\Lingua\Service;
use function CodeZone\Bible\container;
use function CodeZone\Bible\get_plugin_option;
use function CodeZone\Bible\languages_path;

/**
 * Class Translations
 *
 * This class provides methods for translation-related operations.
 */
class Translations
{
    /**
     * @var array $custom_translation_contexts The array of custom translation contexts
     *
     * This array stores the custom translation contexts.
     * @see https://developer.wordpress.org/reference/functions/gettext_with_context/
     */
    protected $custom_translation_contexts = [
        'reader',
        'scripture',
        'shortcode'
    ];


    /**
     * Constructs a new instance of the class.
     *
     * Loads the plugin text domain for "scripture-reader" to enable translation support.
     * Registers the "gettext_with_context" and "plugin_locale" filters.
     */
    public function __construct()
    {
        add_action( 'init', [ $this, 'init' ] );
        add_filter( 'gettext_with_context', [ $this, 'gettext_with_context' ], 10, 4 );
        add_filter( "plugin_locale", [ $this, 'plugin_locale' ], 10, 2 );
    }

    public function init()
    {
        $request_locale = determine_locale();
        $locale = $this->browser_locale();

        // The visitor's browser asks for a language we ship and the site isn't
        // in it. load_textdomain() sets the translation controller's locale to
        // the one it's given, and every later load (another plugin, the theme,
        // just-in-time loading) sets it back to the request's: since WP 6.5
        // our strings, loaded under the browser's locale, then stop applying.
        // Load the visitor's file under the request's locale instead.
        // Only when the browser actually picked a shipped language: the site
        // locale fallback must not override a user's own profile language.
        if ( $locale !== null && $locale !== $request_locale ) {
            $file = $this->mo_file( $locale );
            if ( $file !== null ) {
                if ( is_textdomain_loaded( 'scripture-reader' ) ) {
                    unload_textdomain( 'scripture-reader', true );
                }
                load_textdomain( 'scripture-reader', $file, $request_locale );
                return;
            }
        }

        load_plugin_textdomain( 'scripture-reader', false, basename( dirname( __DIR__, 2 ) ) . '/languages' );
    }

    /**
     * The translation file for a locale: a WordPress.org language pack when
     * installed, otherwise the one bundled with the plugin.
     *
     * @param string $locale e.g. "es" or "es_MX".
     * @return string|null
     */
    public function mo_file( string $locale ): ?string
    {
        $name = 'scripture-reader-' . $locale . '.mo';
        foreach ( [ WP_LANG_DIR . '/plugins/' . $name, languages_path( $name ) ] as $file ) {
            if ( is_readable( $file ) ) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Retrieves a collection of paths to language files.
     *
     * @return array The array of language file paths.
     */
    public function paths(): array
    {
        return glob( languages_path( '*.po' ) );
    }

    /**
     * Retrieves a collection of files.
     *
     * @return array The array of files.
     */
    public function files(): array
    {
        return array_map(function ( $file ) {
            return ( new PoLoader() )->loadFile( $file );
        }, $this->paths());
    }

    /**
     * Retrieves the languages the plugin ships translations for.
     *
     * This runs on every request (via the plugin_locale filter), so the
     * locales are read from the compiled .mo file names
     * (languages/scripture-reader-{locale}.mo) instead of parsing every .po file.
     *
     * @return array A collection of lower-cased locales, plus 'en-us' and 'en'.
     */
    public function languages(): array
    {
        static $languages = null;

        if ( $languages === null ) {
            $languages = [];
            foreach ( glob( languages_path( 'scripture-reader-*.mo' ) ) ?: [] as $file ) {
                $locale = substr( basename( $file, '.mo' ), strlen( 'scripture-reader-' ) );
                if ( $locale !== '' ) {
                    $languages[] = strtolower( $locale );
                }
            }
            array_push( $languages, 'en-us', 'en' );
        }

        return $languages;
    }

    /**
     * Retrieves the list of browser languages sorted by priority as specified in the HTTP_ACCEPT_LANGUAGE header.
     *
     * @return array An array of language codes sorted by priority, with the highest priority first.
     */
    public function browser_languages(): array
    {
        // phpcs:ignore
        $language_string = wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');

        if ( empty( $language_string ) ) {
            return [];
        }

        // phpcs:ignore
        $lang_parse = explode(',', wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));

        $languages = [];
        // Loop through each item of the array and split it into a separate array where index 0 is the language and index 1 is the priority
        foreach ( $lang_parse as $lang ) {
            $lang_parts = explode( ';', $lang );
            $languages[$lang_parts[0]] = isset( $lang_parts[1] ) ? str_replace( 'q=', '', $lang_parts[1] ) : 1;
        }

        // Sort the languages by priority
        arsort( $languages );

        return array_keys( $languages );
    }

    /**
     * The locale of the first browser language the plugin ships translations for.
     *
     * @return string|null The converted locale, or null when the browser sent
     *                     no language or none of them is supported.
     */
    public function browser_locale(): ?string
    {
        $browser_languages = $this->browser_languages();

        if ( !$browser_languages ) {
            return null;
        }

        $supported_languages = $this->languages();

        // Convert the browser language using Lingua Service
        foreach ( $browser_languages as $browser_lang ) {
            $converted_lang = Service::createFromW3C( $browser_lang )->toISO_639_1();

            // If browser language is supported in plugin, use that locale
            if ( in_array( strtolower( $converted_lang ), $supported_languages ) || in_array( strtolower( $browser_lang ), $supported_languages ) ) {
                return $converted_lang;
            }
        }

        return null;
    }

    /**
     * Resolves the locale based on the browser language and supported languages.
     * If the browser language is supported, the converted language will be used.
     * Otherwise, the site's locale will be used.
     *
     * @return string The resolved locale.
     */
    public function resolve_locale()
    {
        return $this->browser_locale() ?? get_locale();
    }


    /**
     * Filters the plugin locale.
     *
     * This method is used to set the locale of the plugin to the one set in the WordPress
     * settings. This is necessary because the plugin uses the 'scripture-reader' text domain
     * for translations, and the locale of the plugin must be set to the one set in the
     * WordPress settings in order for the translations to work correctly.
     *
     * @param string $locale The locale of the plugin.
     *
     * @return string The locale of the plugin.
     */
    public function plugin_locale( $locale, $domain ): string
    {
        if ( $domain === 'scripture-reader' ) {
            return $this->resolve_locale();
        }

        return $locale;
    }

    /**
     * Translates the given text using the 'bible_plugin' translation domain.
     *
     * @param string $text The text to be translated.
     *
     * @return string The translated text.
     */
    public function translate( $text, $context = [] ) {
        if ( count( $context ) ) {
            // phpcs:ignore
            $default = _x( $text, $context, 'scripture-reader' );
        } else {
            // phpcs:ignore
            $default = __( $text, 'scripture-reader' );
        }

        $translations = $this->custom_translations();
        return $translations[$text] ?? $default;
    }

    /**
     * Retrieves a gettext translation with context.
     *
     * @param string $translation The original translation.
     * @param string $text The text to translate.
     * @param string $context The context of the translation.
     * @param string $domain The translation domain.
     * @return string The translated text with context.
     */
    public function gettext_with_context( $translation, $text, $context, $domain ): string
    {
        if ( 'scripture-reader' === $domain && in_array( $context, $this->custom_translation_contexts ) ) {
            $custom_translation = $this->apply_custom_translation( $text );
            if ( $custom_translation ) {
                return $custom_translation;
            }
        }

        return $translation;
    }

    /**
     * Translates the given text using the 'bible_plugin' translation domain.
     *
     * @param string $text The text to be translated.
     *
     * @return string The translated text.
     */
    private function apply_custom_translation( $text ): string
    {
        return $this->custom_translations()[$text] ?? '';
    }

    /**
     * Retrieves custom translations from the plugin options.
     *
     * @return array The array of custom translations or a default empty array if none are set.
     */
    public function custom_translations(): array
    {
        $translations = get_plugin_option( 'translations', [] );
        if ( !is_array( $translations ) ) {
            return [];
        }
        return $translations;
    }

    /**
     * Retrieves the strings that are available for translation
     * except the ones that are blacklisted.
     *
     * @return array A filtered array of strings.
     */
    public function strings(): array
    {
        $translations = $this->get_text()->getTranslations();

        // Filter by context
        $filtered = array_filter($translations, function ( Translation $translation ) {
            return in_array( $translation->getContext(), $this->custom_translation_contexts );
        });

        // Map to original strings
        $originals = array_map(function ( Translation $translation ) {
            return $translation->getOriginal();
        }, $filtered);

        // Remove duplicates and sort
        $unique = array_unique( $originals );
        sort( $unique );

        return array_values( $unique );
    }


    /**
     * Retrieves an array of options.
     *
     * @return array An array of options with each option having a 'value' and 'itemText' property.
     */
    public function options(): array
    {
        return array_map(function ( $string ) {
            return [
                'value' => $string,
                'itemText' => $string
            ];
        }, $this->strings());
    }

    /**
     * Retrieves the translations from the GettextTranslations instance.
     */
    private function get_text(): GettextTranslations
    {
        return container()->get( GettextTranslations::class );
    }
}
