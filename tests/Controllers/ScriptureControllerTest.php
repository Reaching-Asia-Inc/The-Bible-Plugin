<?php

namespace Tests\Controllers;

use CodeZone\Bible\Controllers\ScriptureController;
use CodeZone\Bible\League\Container\Container;
use CodeZone\Bible\Requests\Request;
use CodeZone\Bible\Services\Scripture;
use Tests\TestCase;
use function CodeZone\Bible\container;
use function Patchwork\redefine;

/**
 * @group controllers
 * @group biblebrains
 * @group scripture
 */
class ScriptureControllerTest extends TestCase
{
    /**
     * @test
     */
    public function it_validates_and_returns_error_if_validation_fails()
    {
        // Create a mock Request object
        $request = $this->createMock( Request::class );

        // Configure the mock to return empty reference
        $request->expects( $this->any() )
            ->method( 'all_get' )
            ->willReturn([
                'reference' => null,
                'video' => false
            ]);

        // Create the controller
        $controller = new ScriptureController();

        // Call the index method
        $response = $controller->index( $request );

        // Assert that the response contains error information
        $this->assertArrayHasKey( 'code', $response );
        $this->assertArrayHasKey( 'message', $response );
        $this->assertArrayHasKey( 'errors', $response );
        $this->assertEquals( 400, $response['code'] );
    }

    /**
     * @test
     */
    public function it_returns_scripture_content()
    {
        // Create test data
        $reference = 'John 3:16';

        // Create a mock Request object
        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] ) // or setMethods() for older PHPUnit
            ->getMock();


        // Configure the mock to return the test reference
        $request->expects( $this->any() )
            ->method( 'all_get' )
            ->willReturn([
                'reference' => $reference,
                'video' => false
            ]);

        $controller = new ScriptureController();

        // Call the index method
        $response = $controller->index( $request );

        $this->assertIsArray( $response['media'] );
        $this->assertGreaterThan( 0, count( $response['media'] ) );

        foreach ( $response['media'] as $content ) {
            $this->assertArrayNotHasKey( 'files', $content, 'Unexpected "files" key found in video content.' );
        }
    }

    /**
     * @test
     */
    public function it_handles_exceptions_gracefully()
    {
        // Create test data
        $reference = 'Invalid References';

        // Create a mock Request object
        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] ) // or setMethods() for older PHPUnit
            ->getMock();

        // Configure the mock to return the test reference
        $request->expects( $this->any() )
            ->method( 'all_get' )
            ->willReturn([
                'reference' => $reference,
                'video' => true
            ]);

        // Create the controller
        $controller = new ScriptureController();

        // Call the index method
        $response = $controller->index( $request );

        // Assert that the response contains error information
        $this->assertArrayHasKey( 'code', $response );
        $this->assertArrayHasKey( 'error', $response );
        // A book the Bible doesn't have is reported as such, with a code the
        // verse popover uses to fall back to the default Bible.
        $this->assertEquals( 404, $response['code'] );
        $this->assertEquals( 'book_not_in_bible', $response['error_code'] );
        $this->assertStringContainsString( 'does not contain', $response['error'] );
    }

    /**
     * H2 regression: a failed Bible Brains request must not hand the API key
     * or the upstream URL to the visitor in the REST response.
     *
     * @test
     */
    public function it_never_returns_the_api_key_or_upstream_url_in_errors()
    {
        $scripture = $this->getMockBuilder( Scripture::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'by_reference' ] )
            ->getMock();
        $scripture->method( 'by_reference' )->willThrowException( new \Exception(
            'Client error: `GET https://4.dbt.io/api/bibles/filesets/ENGKJVN_ET/JHN/3?key=secret-test-key-123&v=4` resulted in a `404 Not Found`',
            404
        ) );

        // Serve the failing Scripture service; everything else comes from the
        // real container.
        $real = container();
        $mock = $this->getMockBuilder( Container::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'get' ] )
            ->getMock();
        $mock->method( 'get' )->willReturnCallback( function ( $id ) use ( $real, $scripture ) {
            return $id === Scripture::class ? $scripture : $real->get( $id );
        } );
        redefine( 'CodeZone\Bible\container', function () use ( $mock ) {
            return $mock;
        } );

        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] )
            ->getMock();
        $request->expects( $this->any() )->method( 'all_get' )->willReturn( [
            'reference' => 'John 3:16',
            'video'     => false,
        ] );

        $response = ( new ScriptureController() )->index( $request );
        $json     = wp_json_encode( $response );

        $this->assertEquals( 500, $response['code'] );
        $this->assertStringNotContainsString( 'secret-test-key-123', $json );
        $this->assertStringNotContainsString( 'key=', $json );
        $this->assertStringNotContainsString( 'dbt.io', $json );
    }
}
