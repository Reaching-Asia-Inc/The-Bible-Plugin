<?php

namespace Tests\Services;

use CodeZone\Bible\Controllers\BibleController;
use CodeZone\Bible\Controllers\LanguageController;
use CodeZone\Bible\Exceptions\BiblePluginException;
use CodeZone\Bible\GuzzleHttp\Client;
use CodeZone\Bible\GuzzleHttp\Handler\MockHandler;
use CodeZone\Bible\GuzzleHttp\HandlerStack;
use CodeZone\Bible\GuzzleHttp\Psr7\Response;
use CodeZone\Bible\Requests\RequestInterface;
use CodeZone\Bible\Services\PublicAccess;
use CodeZone\Bible\Services\Scripture;
use Tests\TestCase;
use function CodeZone\Bible\container;
use function CodeZone\Bible\namespace_string;

/**
 * M1/M2: the public REST routes only serve what the site has enabled, cap
 * list sizes, rate limit visitors and encode search terms.
 *
 * The default settings enable English (6414) with ENGESV only.
 *
 * @group services
 * @group api
 */
class PublicAccessTest extends TestCase
{
    /**
     * @var array<int, array{endpoint: string, params: array}>
     */
    protected $requests = [];

    /**
     * Record every Bible Brains request and answer it with an empty list.
     */
    protected function capture_api_requests(): void
    {
        add_filter( namespace_string( 'api_client' ), function ( $client, $endpoint, $params ) {
            $this->requests[] = [ 'endpoint' => $endpoint, 'params' => $params ];
            return new Client( [
                'handler' => HandlerStack::create( new MockHandler( [ new Response( 200, [], '{"data":[]}' ) ] ) ),
            ] );
        }, 99, 3 );
    }

    protected function request( array $values ): RequestInterface
    {
        $request = $this->createMock( RequestInterface::class );
        $request->method( 'get' )->willReturnCallback( function ( $key, $default = null ) use ( $values ) {
            return $values[ $key ] ?? $default;
        } );
        return $request;
    }

    /** @test */
    public function visitors_get_only_enabled_bibles()
    {
        $access = container()->get( PublicAccess::class );

        $this->assertFalse( $access->is_privileged() );
        $this->assertTrue( $access->bible_enabled( 'ENGESV' ) );
        $this->assertTrue( $access->bible_enabled( 'engesv' ) );
        $this->assertFalse( $access->bible_enabled( 'ENGKJV' ) );
        $this->assertContains( 'ENGESV', $access->enabled_bible_ids(), 'ids keep their case for Bible Brains' );
    }

    /** @test */
    public function a_disabled_bible_is_not_found_for_visitors()
    {
        $response = ( new BibleController() )->show( $this->request( [ 'id' => 'ENGKJV' ] ) );

        $this->assertSame( 404, $response['code'] );
    }

    /** @test */
    public function visitors_get_no_bibles_for_a_language_that_is_not_enabled()
    {
        $this->capture_api_requests();

        $response = ( new BibleController() )->index( $this->request( [ 'language' => 'deu' ] ) );

        $this->assertSame( [], $response );
        $this->assertSame( [], $this->requests, 'nothing is fetched from Bible Brains' );
    }

    /** @test */
    public function visitors_get_the_enabled_languages()
    {
        $languages = ( new LanguageController() )->index( $this->request( [] ) );

        $this->assertNotEmpty( $languages );
        foreach ( $languages as $language ) {
            $this->assertTrue( container()->get( PublicAccess::class )->language_enabled( $language['value'] ) );
        }
    }

    /** @test */
    public function list_limits_are_capped()
    {
        $access = container()->get( PublicAccess::class );

        $this->assertSame( PublicAccess::MAX_LIMIT, $access->clamp_limit( 100000 ) );
        $this->assertSame( 1, $access->clamp_limit( 0 ) );
        $this->assertSame( 50, $access->clamp_limit( 'lots' ) );
    }

    /** @test */
    public function an_over_limit_request_asks_bible_brains_for_at_most_100()
    {
        $this->as_admin();
        $this->capture_api_requests();

        ( new BibleController() )->index( $this->request( [ 'limit' => 100000 ] ) );

        $this->assertNotEmpty( $this->requests );
        foreach ( $this->requests as $request ) {
            if ( isset( $request['params']['limit'] ) ) {
                $this->assertLessThanOrEqual( PublicAccess::MAX_LIMIT, (int) $request['params']['limit'] );
            }
        }
    }

    /** @test */
    public function search_terms_are_encoded_into_the_upstream_path()
    {
        $this->as_admin();
        $this->capture_api_requests();

        ( new LanguageController() )->index( $this->request( [ 'search' => '../bibles?key=x y' ] ) );

        $endpoints = array_column( $this->requests, 'endpoint' );
        $this->assertNotEmpty( $endpoints );
        foreach ( $endpoints as $endpoint ) {
            $this->assertStringNotContainsString( '../', $endpoint );
            $this->assertStringNotContainsString( '?', $endpoint );
        }
        $this->assertStringEndsWith( '/search/..%2Fbibles%3Fkey%3Dx%20y', $endpoints[0] );
    }

    /** @test */
    public function visitors_are_rate_limited()
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 254 );
        $limit = function () {
            return 2;
        };
        add_filter( namespace_string( 'public_rate_limit' ), $limit );

        $this->assertTrue( PublicAccess::permit() );
        $this->assertTrue( PublicAccess::permit() );
        $refused = PublicAccess::permit();

        $this->assertInstanceOf( \WP_Error::class, $refused );
        $this->assertSame( 429, $refused->get_error_data()['status'] );

        remove_filter( namespace_string( 'public_rate_limit' ), $limit );
    }

    /** @test */
    public function administrators_are_not_rate_limited()
    {
        $this->as_admin();
        add_filter( namespace_string( 'public_rate_limit' ), '__return_zero' );

        $this->assertTrue( PublicAccess::permit() );

        remove_filter( namespace_string( 'public_rate_limit' ), '__return_zero' );
    }

    /** @test */
    public function scripture_refuses_a_bible_that_is_not_enabled()
    {
        $this->expectException( BiblePluginException::class );
        $this->expectExceptionMessage( 'Bible version not found' );

        container()->get( Scripture::class )->by_reference( 'John 3:16', [ 'bible' => 'ENGKJV' ] );
    }
}
