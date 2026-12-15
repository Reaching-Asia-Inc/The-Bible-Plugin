<?php

namespace Tests\Services;

use CodeZone\Bible\Services\Translations;
use Tests\TestCase;
use function CodeZone\Bible\config;
use function CodeZone\Bible\container;

/**
 * The reader's strings follow the visitor's browser language when the plugin
 * ships it, even on an English site and after other text domains load.
 *
 * @group services
 * @group translations
 */
class BrowserLanguageTranslationsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
        unload_textdomain( 'scripture-reader' );
        container()->get( Translations::class )->init();
        parent::tearDown();
    }

    /** @test */
    public function it_translates_the_reader_for_a_spanish_browser()
    {
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'es';

        container()->get( Translations::class )->init();

        // Any later load (a theme, another plugin) used to hide the strings
        // again, because it resets the translation controller's locale.
        load_textdomain( 'bible-plugin-test-other', \CodeZone\Bible\languages_path( 'scripture-reader-vi.mo' ) );

        $this->assertSame( 'Antiguo Testamento', _x( 'Old Testament', 'reader', 'scripture-reader' ) );

        $globals = config( 'assets.javascript_globals' );
        $globals = is_callable( $globals ) ? $globals() : $globals;
        $this->assertSame( 'Antiguo Testamento', $globals['translations']['Old Testament'] );

        unload_textdomain( 'bible-plugin-test-other' );
    }

    /** @test */
    public function it_ignores_the_browser_when_no_shipped_language_matches()
    {
        $translations = container()->get( Translations::class );

        // The site-locale fallback must not be mistaken for a browser pick,
        // or init() would override a user's own profile language with it.
        unset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] );
        $this->assertNull( $translations->browser_locale() );

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de';
        $this->assertNull( $translations->browser_locale() );

        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'es';
        $this->assertNotNull( $translations->browser_locale() );
    }
}
