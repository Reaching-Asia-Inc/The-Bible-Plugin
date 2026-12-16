<?php

namespace Tests\ShortCodes;

use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\Resources\Language;
use CodeZone\Bible\Services\Assets;
use CodeZone\Bible\Services\MediaTypes;
use CodeZone\Bible\Services\Scripture as ScriptureService;
use CodeZone\Bible\Services\Video;
use CodeZone\Bible\ShortCodes\Scripture;
use Tests\TestCase;
use function CodeZone\Bible\namespace_string;
use function Patchwork\redefine;

/**
 * @group shortcodes
 * @group scriptures
 */
class ScriptureTest extends TestCase
{
    /**
     * @test
     */
    public function it_renders_scripture_shortcode()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Configure the media_types mock
        $media_types->method( 'exists' )
            ->with( 'text' )
            ->willReturn( true );

        // Configure the scripture_service mock
        $scripture_service->method( 'by_reference' )
            ->with( 'John 3:16', [ 'language' => '', 'bible' => '' ] )
            ->willReturn([
                'media' => [
                    'text' => [
                        'content' => [
                            'data' => [
                                [
                                    'verse_text' => 'For God so loved the world...',
                                    'verse_number' => '16'
                                ]
                            ]
                        ],
                        'fileset' => [
                            'type' => 'text_plain'
                        ]
                    ]
                ],
                'bible' => [
                    'alphabet' => [
                        'direction' => 'ltr'
                    ]
                ],
                'verse_start' => '16',
                'verse_end' => '16',
                'chapter' => '3',
                'book' => [
                    'name' => 'John'
                ]
            ]);

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Call the render method with default attributes
        $result = $scripture->render([
            'reference' => 'John 3:16'
        ]);

        // Assert that the result is a string
        $this->assertIsString( $result );

        // Assert that the result contains expected content
        $this->assertStringContainsString( 'tbp-content', $result );
        $this->assertStringContainsString( 'tbp__shortcode', $result );
        $this->assertStringContainsString( 'For God so loved the world', $result );
    }

    /**
     * @test
     */
    public function it_handles_invalid_media_type()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );


        // Configure the media_types mock to return false for invalid media type
        $media_types->method( 'exists' )
            ->with( 'invalid_media' )
            ->willReturn( false );

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Call the render method with invalid media type
        $result = $scripture->render([
            'reference' => 'John 3:16',
            'media' => 'invalid_media'
        ]);

        // Assert that the result is a string
        $this->assertIsString( $result );

        // Assert that the result contains error message
        $this->assertStringContainsString( 'Invalid media type', $result );
    }

    /**
     * @test
     */
    public function it_handles_scripture_service_exception()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Configure the media_types mock
        $media_types->method( 'exists' )
            ->with( 'text' )
            ->willReturn( true );

        // Configure the scripture_service mock to throw an exception
        $scripture_service->method( 'by_reference' )
            ->willThrowException( new BiblePluginException( 'Invalid reference' ) );

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Call the render method
        $result = $scripture->render([
            'reference' => 'Invalid References'
        ]);

        // Assert that the result is a string
        $this->assertIsString( $result );

        // Assert that the result contains error message
        // Visitors get a generic message rather than the exception's own,
        // which can carry the upstream URL and API key.
        $this->assertStringContainsString( 'Scripture could not be loaded', $result );
        $this->assertStringNotContainsString( 'Invalid reference', $result );
    }

    /**
     * Render the shortcode with the Scripture service reporting no API key.
     *
     * @param bool $dev_mode Whether WordPress is in dev mode.
     * @return string
     */
    protected function render_without_a_key( bool $dev_mode ): string
    {
        $scripture_service = $this->createMock( ScriptureService::class );
        $media_types = $this->createMock( MediaTypes::class );
        $media_types->method( 'exists' )->willReturn( true );
        $scripture_service->method( 'by_reference' )
            ->willThrowException( new BiblePluginException( 'No Bible Brains API key is set.', BiblePluginException::NO_API_KEY ) );

        $scripture = new Scripture(
            $scripture_service,
            $this->createMock( Assets::class ),
            $media_types,
            $this->createMock( Language::class ),
            $this->createMock( Video::class )
        );

        $filter = $dev_mode ? '__return_true' : '__return_false';
        add_filter( namespace_string( 'dev_mode' ), $filter );
        try {
            return (string) $scripture->render( [ 'reference' => 'John 3:16' ] );
        } finally {
            remove_filter( namespace_string( 'dev_mode' ), $filter );
        }
    }

    /**
     * @test
     */
    public function it_renders_nothing_without_an_api_key_outside_dev_mode()
    {
        $this->assertSame( '', $this->render_without_a_key( false ) );
    }

    /**
     * @test
     */
    public function it_says_there_is_no_api_key_in_dev_mode()
    {
        $result = $this->render_without_a_key( true );

        $this->assertStringContainsString( 'No Bible Brains API key is set.', $result );
        $this->assertStringNotContainsString( 'thebibleplugin.com', $result );
    }

    /**
     * @test
     */
    public function it_handles_empty_results()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Configure the media_types mock
        $media_types->method( 'exists' )
            ->with( 'text' )
            ->willReturn( true );

        // Configure the scripture_service mock to return empty results
        $scripture_service->method( 'by_reference' )
            ->willReturn([
                'media' => []
            ]);

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Call the render method
        $result = $scripture->render([
            'reference' => 'John 3:16'
        ]);

        // Assert that the result is a string
        $this->assertIsString( $result );

        // Assert that the result contains error message
        $this->assertStringContainsString( 'No results found', $result );
    }

    /**
     * @test
     */
    public function it_enqueues_scripts_when_shortcode_is_used()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Configure the assets mock to expect wp_enqueue_scripts call
        $assets->expects( $this->once() )
            ->method( 'wp_enqueue_scripts' );

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Mock has_shortcode to return true
        redefine('has_shortcode', function () {
            return true;
        });

        // Mock get_the_content to return content with shortcode
        redefine('get_the_content', function () {
            return 'Some content with [tbp-scripture] shortcode';
        });

        // Call the enqueue_scripts method
        $scripture->enqueue_scripts();
    }

    /**
     * @test
     */
    public function it_does_not_enqueue_scripts_when_shortcode_is_not_used()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Configure the assets mock to expect wp_enqueue_scripts NOT to be called
        $assets->expects( $this->never() )
            ->method( 'wp_enqueue_scripts' );

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Mock has_shortcode to return false
        redefine('has_shortcode', function () {
            return false;
        });

        // Mock get_the_content to return content without shortcode
        redefine('get_the_content', function () {
            return 'Some content without shortcode';
        });

        // Call the enqueue_scripts method
        $scripture->enqueue_scripts();
    }

    /**
     * @test
     */
    public function it_registers_shortcode_on_init()
    {
        // Create mock dependencies
        $scripture_service = $this->createMock( ScriptureService::class );
        $assets = $this->createMock( Assets::class );
        $media_types = $this->createMock( MediaTypes::class );
        $language = $this->createMock( Language::class );
        $video = $this->createMock( Video::class );

        // Create the Scripture shortcode
        $scripture = new Scripture( $scripture_service, $assets, $media_types, $language, $video );

        // Mock add_shortcode to verify it's called with the right parameters
        $add_shortcode_called = false;
        $shortcode_tag = '';
        $callback = null;

        redefine('add_shortcode', function ( $tag, $func ) use ( &$add_shortcode_called, &$shortcode_tag, &$callback ) {
            $add_shortcode_called = true;
            $shortcode_tag = $tag;
            $callback = $func;
            return true;
        });

        // Call the init method
        $scripture->init();

        // Assert that add_shortcode was called with the right parameters
        $this->assertTrue( $add_shortcode_called );
        $this->assertEquals( 'tbp-scripture', $shortcode_tag );
        $this->assertIsArray( $callback );
        $this->assertSame( $scripture, $callback[0] );
        $this->assertEquals( 'render', $callback[1] );
    }

    /**
     * A Scripture shortcode with mocked dependencies whose by_reference()
     * returns $result (or throws it, when it is an exception).
     *
     * @param array|\Throwable $result
     */
    protected function scripture_shortcode( $result ): Scripture
    {
        $scripture_service = $this->createMock( ScriptureService::class );
        $media_types       = $this->createMock( MediaTypes::class );
        $media_types->method( 'exists' )->willReturn( true );

        if ( $result instanceof \Throwable ) {
            $scripture_service->method( 'by_reference' )->willThrowException( $result );
        } else {
            $scripture_service->method( 'by_reference' )->willReturn( $result );
        }

        return new Scripture(
            $scripture_service,
            $this->createMock( Assets::class ),
            $media_types,
            $this->createMock( Language::class ),
            $this->createMock( Video::class )
        );
    }

    /**
     * C1 regression: attributes and verse text carrying markup must not break
     * out of the tbp-content element's attributes.
     *
     * @test
     */
    public function it_does_not_render_an_xss_payload_from_attributes_or_content()
    {
        $payload  = 'x" onfocus="alert(1)" autofocus="';
        $squote   = "x' onfocus='alert(2)' autofocus='";
        $shortcode = $this->scripture_shortcode( [
            'media'       => [
                'text' => [
                    'content' => [ 'data' => [ [ 'verse_text' => $squote . '</tbp-content><script>alert(3)</script>', 'verse_number' => '16' ] ] ],
                    'fileset' => [ 'type' => $payload ],
                ],
            ],
            'bible'       => [ 'alphabet' => [ 'direction' => $payload ] ],
            'verse_start' => '16',
            'verse_end'   => '16',
            'chapter'     => '3',
            'book'        => [ 'name' => $squote ],
        ] );

        $result = $shortcode->render( [
            'reference'    => 'John 3:16',
            'language'     => $payload,
            'heading_text' => $payload,
        ] );

        $this->assertStringContainsString( '<tbp-content', $result );
        $this->assertStringNotContainsString( 'onfocus="alert(1)"', $result );
        $this->assertStringNotContainsString( "onfocus='alert(2)'", $result );
        $this->assertStringNotContainsString( 'autofocus="', $result );
        $this->assertStringNotContainsString( "autofocus='", $result );
        $this->assertStringNotContainsString( '<script>alert(3)', $result );
        $this->assertStringContainsString( 'language="x&quot; onfocus=&quot;alert(1)&quot;', $result );
    }

    /**
     * H2 regression: when Bible Brains fails, the shortcode shows a generic
     * message and never the API key or the upstream URL from the exception.
     *
     * @test
     */
    public function it_never_shows_the_api_key_or_upstream_url_in_errors()
    {
        $shortcode = $this->scripture_shortcode( new \Exception(
            'Client error: `GET https://4.dbt.io/api/bibles/filesets/ENGKJVN_ET/JHN/3?key=secret-test-key-123&v=4` resulted in a `404 Not Found`',
            404
        ) );

        $result = $shortcode->render( [ 'reference' => 'John 3:16' ] );

        $this->assertStringNotContainsString( 'secret-test-key-123', $result );
        $this->assertStringNotContainsString( 'key=', $result );
        $this->assertStringNotContainsString( 'dbt.io', $result );
        $this->assertStringContainsString( 'Scripture could not be loaded right now.', $result );
    }

    /**
     * L11: a shortcode outside the post content (a widget, a block) still
     * gets its assets, because render() enqueues them.
     *
     * @test
     */
    public function it_enqueues_scripts_when_it_renders()
    {
        $assets = $this->createMock( Assets::class );
        $assets->expects( $this->once() )->method( 'wp_enqueue_scripts' );
        $media_types = $this->createMock( MediaTypes::class );
        $media_types->method( 'exists' )->willReturn( false );

        ( new Scripture(
            $this->createMock( ScriptureService::class ),
            $assets,
            $media_types,
            $this->createMock( Language::class ),
            $this->createMock( Video::class )
        ) )->render( [ 'reference' => 'John 3:16' ] );
    }
}
