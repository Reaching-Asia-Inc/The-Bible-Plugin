<?php

namespace Tests\Controllers;

use CodeZone\Bible\Controllers\Settings\BibleFormController;
use CodeZone\Bible\Requests\Request;
use CodeZone\Bible\Requests\RequestInterface;
use Tests\TestCase;
use function CodeZone\Bible\set_plugin_option;

/**
 * @group controllers
 * @group settings
 * @group biblebrains
 */
class BibleBrainsFormControllerTest extends TestCase
{
    /**
     * @test
     */
    public function it_validates_and_returns_error_if_validation_fails()
    {
        // Create a mock Request object
        $request = $this->createMock( RequestInterface::class );

        // Configure the mock to return empty array for languages
        $request->expects( $this->any() )
            ->method( 'get' )
            ->willReturnMap([
                [ 'languages', [], [] ]
            ]);

        // Create the controller
        $controller = new BibleFormController();

        // Call the submit method
        $response = $controller->submit( $request );

        // Assert that the response is a WP_Error
        $this->assertInstanceOf( \WP_Error::class, $response );

        // Assert that the error code is 'validation_error'
        $this->assertEquals( 'validation_error', $response->get_error_code() );

        // Assert that the error data contains 'languages'
        $this->assertArrayHasKey( 'languages', $response->get_error_data() );
    }

    /**
     * @test
     */
    public function it_saves_languages_and_returns_success()
    {
        // Create test data
        $languages = [
            [
                'itemText'    => 'English',
                'value'       => 'eng',
                'bibles'      => 'ENGKJV',
                'media_types' => 'audio,video,text',
                'is_default'  => true
            ]
        ];

        // Create a mock Request object
        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] ) // or setMethods() for older PHPUnit
            ->getMock();

        // Configure the mock to return the test languages
        $request->expects( $this->any() )
            ->method( 'all_get' )
            ->willReturn([
                'languages' => $languages
            ]);

        // Create the controller
        $controller = new BibleFormController();

        // Call the submit method
        $response = $controller->submit( $request );

        // Assert that the response is an array with success=true
        $this->assertIsArray( $response );
        $this->assertArrayHasKey( 'success', $response );
        $this->assertTrue( $response['success'] );

        // Assert that the languages were saved to the plugin options
        $saved_languages = \CodeZone\Bible\get_plugin_option( 'languages' );

        $expected_languages = [
            [
                'value'         => 'eng',
                'itemText'      => 'English',
                'bibles'        => [ 'ENGKJV' ],
                'media_types'   => 'audio,video,text',
                'is_default'    => 1,
                'default_bible' => 'ENGKJV',
                // Saving hydrates the language from Bible Brains (M8: hydration
                // moved from read time to save time).
                'id'            => 17045,
                'code'          => 'eng',
                'source'        => 'bible-brains',
                'bible_name'    => 'King James Version',
            ]
        ];

        $this->assertCount( 1, $saved_languages );
        $this->assertArrayHasKey( 'bibles_data', $saved_languages[0] );
        unset( $saved_languages[0]['bibles_data'] );
        $this->assertEquals( $expected_languages, $saved_languages );
    }

    /**
     * M6: saving the languages form without changes is a success, not
     * "Form could not be submitted".
     *
     * @test
     */
    public function it_treats_an_unchanged_save_as_success()
    {
        $languages = [
            [
                'itemText'    => 'English',
                'value'       => 'eng',
                'bibles'      => 'ENGKJV',
                'media_types' => 'audio,video,text',
                'is_default'  => true
            ]
        ];

        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] )
            ->getMock();
        $request->expects( $this->any() )->method( 'all_get' )->willReturn( [ 'languages' => $languages ] );

        $controller = new BibleFormController();
        $first = $controller->submit( $request );
        $second = $controller->submit( $request );

        $this->assertSame( [ 'success' => true ], $first );
        $this->assertSame( [ 'success' => true ], $second, 'saving the same languages again still succeeds' );
    }

    /**
     * M6: set_plugin_option() treats writing the value already stored as
     * success (update_option() returns false for it).
     *
     * @test
     */
    public function set_plugin_option_reports_an_unchanged_value_as_saved()
    {
        $this->assertTrue( set_plugin_option( 'm6_test_option', [ 'a' => 1 ] ) );
        $this->assertTrue( set_plugin_option( 'm6_test_option', [ 'a' => 1 ] ) );
    }
}
