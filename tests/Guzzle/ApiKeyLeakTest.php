<?php

namespace Tests\Guzzle;

use CodeZone\Bible\Guzzle\BibleBrainsMiddleware;
use CodeZone\Bible\GuzzleHttp\Client;
use CodeZone\Bible\GuzzleHttp\Exception\RequestException;
use CodeZone\Bible\GuzzleHttp\Handler\MockHandler;
use CodeZone\Bible\GuzzleHttp\HandlerStack;
use CodeZone\Bible\GuzzleHttp\Middleware;
use CodeZone\Bible\GuzzleHttp\Psr7\Request as Psr7Request;
use CodeZone\Bible\GuzzleHttp\Psr7\Response;
use CodeZone\Bible\Services\BibleBrainsKeys;
use CodeZone\Bible\Services\Video;
use CodeZone\Bible\Sources\BibleBrains\Normalizers\BibleBrainsVideoNormalizer;
use Tests\TestCase;
use function CodeZone\Bible\public_error_message;
use function CodeZone\Bible\redact_secrets;

/**
 * H2 regression: the Bible Brains API key must never reach visitors or
 * hosts other than the Bible Brains API.
 *
 * @group bible-brains
 * @group security
 */
class ApiKeyLeakTest extends TestCase
{
    const KEY = 'secret-test-key-123';

    /**
     * A client running the real middleware against a mock handler, recording
     * every request that would have gone out.
     */
    protected function client( array $responses, array &$history ): Client
    {
        $keys = $this->createMock( BibleBrainsKeys::class );
        $keys->method( 'random' )->willReturn( self::KEY );

        $stack = HandlerStack::create( new MockHandler( $responses ) );
        $stack->push( new BibleBrainsMiddleware( $keys ) );
        $stack->push( Middleware::history( $history ) );

        return new Client( [ 'handler' => $stack ] );
    }

    /** @test */
    public function it_adds_the_key_to_bible_brains_api_requests()
    {
        $history = [];
        $this->client( [ new Response( 200 ) ], $history )->get( 'bibles' );

        $uri = $history[0]['request']->getUri();
        $this->assertSame( '4.dbt.io', $uri->getHost() );
        $this->assertStringContainsString( 'key=' . self::KEY, $uri->getQuery() );
    }

    /** @test */
    public function it_never_sends_the_key_to_other_hosts()
    {
        $history = [];
        $this->client( [ new Response( 200 ) ], $history )
            ->get( 'https://cdn.example.com/video/playlist.m3u8' );

        $uri = $history[0]['request']->getUri();
        $this->assertSame( 'cdn.example.com', $uri->getHost() );
        $this->assertStringNotContainsString( 'key=', $uri->getQuery() );
    }

    /** @test */
    public function it_adds_the_api_version_to_bible_brains_api_requests()
    {
        $history = [];
        $this->client( [ new Response( 200 ) ], $history )->get( 'bibles' );

        $this->assertStringContainsString( 'v=4', $history[0]['request']->getUri()->getQuery() );
    }

    /** @test */
    public function it_leaves_other_hosts_urls_unchanged()
    {
        $history = [];
        $url     = 'https://cdn.example.com/video/playlist.m3u8?Policy=abc&Signature=def';
        $this->client( [ new Response( 200 ) ], $history )->get( $url );

        $this->assertSame( $url, (string) $history[0]['request']->getUri() );
    }

    /** @test */
    public function it_redacts_keys_from_messages()
    {
        $message = 'Client error: `GET https://4.dbt.io/api/bibles?key=' . self::KEY . '&v=4` resulted in a `404 Not Found`';

        $redacted = redact_secrets( $message );

        $this->assertStringNotContainsString( self::KEY, $redacted );
        $this->assertStringContainsString( 'key=[redacted]&v=4', $redacted );
    }

    /** @test */
    public function it_gives_visitors_a_generic_message()
    {
        $message = public_error_message( new \Exception( 'GET https://4.dbt.io/api/x?key=' . self::KEY ) );

        $this->assertStringNotContainsString( self::KEY, $message );
        $this->assertStringNotContainsString( 'key=', $message );
        $this->assertNotEmpty( $message );
    }

    /** @test */
    public function a_failed_video_playlist_fetch_leaves_the_video_unchanged()
    {
        $history = [];
        $request = new Psr7Request( 'GET', 'https://4.dbt.io/api/playlist?key=' . self::KEY );
        $client = $this->client( [ new RequestException( 'GET ' . $request->getUri() . ' 404', $request, new Response( 404 ) ) ], $history );

        $video = new Video( $this->createMock( BibleBrainsVideoNormalizer::class ), $client );
        $input = [ 'path' => 'https://4.dbt.io/api/playlist' ];

        $this->assertSame( $input, $video->hydrate_files( $input ) );
    }
}
