<?php

namespace Tests\BibleBrains;

use CodeZone\Bible\CodeZone\WPSupport\Options\OptionsInterface as Options;
use CodeZone\Bible\GuzzleHttp\Client;
use CodeZone\Bible\GuzzleHttp\Exception\ConnectException;
use CodeZone\Bible\GuzzleHttp\Handler\MockHandler;
use CodeZone\Bible\GuzzleHttp\HandlerStack;
use CodeZone\Bible\GuzzleHttp\Psr7\Request;
use CodeZone\Bible\GuzzleHttp\Psr7\Response;
use CodeZone\Bible\Guzzle\BibleBrainsMiddleware;
use CodeZone\Bible\Services\BibleBrainsKeys;
use CodeZone\Bible\Services\Cache;
use Tests\TestCase;

/**
 * @group biblebrains
 * @group apikeys
 */
class BibleBrainsKeysTest extends TestCase
{
    protected $options;
    protected $client;
    protected $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->options = $this->createMock( Options::class );
        $this->client = $this->createMock( Client::class );
        $this->cache = new class() extends Cache {
            public $store = [];
            public $ttls = [];

            public function get( string $key ) {
                return $this->store[ $key ] ?? false;
            }

            public function set( string $key, $value, int $expiration = 3600 ) {
                $this->store[ $key ] = $value;
                $this->ttls[ $key ] = $expiration;
                return true;
            }

            public function delete( string $key ) {
                unset( $this->store[ $key ] );
                return true;
            }
        };
    }

    /**
     * A keys service without the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant (the test
     * environment defines one), unless asked for.
     *
     * @param bool $override Whether the constant is honoured.
     * @param array $override_keys The constant's keys.
     *
     * @return BibleBrainsKeys|\PHPUnit\Framework\MockObject\MockObject
     */
    protected function keys( bool $override = false, array $override_keys = [] )
    {
        $keys = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'get_override' ] )
            ->getMock();
        $keys->method( 'has_override' )->willReturn( $override );
        $keys->method( 'get_override' )->willReturn( $override_keys );

        return $keys;
    }

    protected function remote_returns( $body, int $status = 200 ): void
    {
        $this->client->method( 'get' )->willReturn( new Response( $status, [], is_string( $body ) ? $body : json_encode( $body ) ) );
    }

    /**
     * @test
     */
    public function it_fetches_the_remote_list_with_the_plugin_key_and_caches_it_for_a_day()
    {
        $this->client->expects( $this->once() )
            ->method( 'get' )
            ->with(
                'https://thebibleplugin.com/wp-json/bible-plugin/v1/keys',
                $this->callback( function ( $options ) {
                    return ( $options['headers']['Authorization'] ?? null )
                        === base64_encode( file_get_contents( \CodeZone\Bible\plugin_path( 'bible-plugin.php' ) ) );
                } )
            )
            ->willReturn( new Response( 200, [], json_encode( [
                'keys'    => [ 'remote-1' ],
                'revoked' => [ 'old-1' ],
                'version' => '7',
            ] ) ) );

        $keys = $this->keys();
        $expected = [ 'keys' => [ 'remote-1' ], 'revoked' => [ 'old-1' ], 'version' => '7' ];

        $this->assertEquals( $expected, $keys->fetch_remote() );
        // Second call comes from the cache.
        $this->assertEquals( $expected, $keys->fetch_remote() );
        $this->assertEquals( DAY_IN_SECONDS, $this->cache->ttls[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
    }

    /**
     * @test
     */
    public function it_accepts_a_bare_list_of_keys()
    {
        $this->remote_returns( [ 'remote-1', 'remote-2', '', 7 ] );

        $this->assertEquals(
            [ 'keys' => [ 'remote-1', 'remote-2' ], 'revoked' => [], 'version' => null ],
            $this->keys()->fetch_remote()
        );
    }

    /**
     * @test
     */
    public function it_drops_revoked_keys_from_the_shared_pool()
    {
        $this->remote_returns( [
            'keys'    => [ 'remote-1', 'remote-2', 'remote-3' ],
            'revoked' => [ 'remote-2', 'old-1' ],
            'version' => 3,
        ] );

        $this->assertEquals( [ 'remote-1', 'remote-3' ], $this->keys()->all() );
    }

    /**
     * @test
     */
    public function it_has_no_shared_keys_when_the_fetch_fails_and_retries_within_five_minutes()
    {
        $this->client->method( 'get' )->willThrowException(
            new ConnectException( 'down', new Request( 'GET', BibleBrainsKeys::REMOTE_URL ) )
        );

        $keys = $this->keys();

        $this->assertEquals( [], $keys->all() );
        $this->assertNull( $keys->random() );
        $this->assertEquals( BibleBrainsKeys::EMPTY_REMOTE, $this->cache->store[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        $this->assertEquals( BibleBrainsKeys::REMOTE_FIRST_FAILURE_TTL, $this->cache->ttls[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
    }

    /**
     * @test
     */
    public function it_has_no_shared_keys_on_an_error_status_or_bad_json()
    {
        $this->remote_returns( [ 'code' => 'rest_forbidden' ], 401 );
        $this->assertEquals( [], $this->keys()->all() );

        $this->cache->store = [];
        $this->client = $this->createMock( Client::class );
        $this->remote_returns( 'not-json' );
        $this->assertEquals( [], $this->keys()->all() );
    }

    /**
     * @test
     */
    public function it_keeps_the_last_good_list_when_a_later_fetch_fails()
    {
        $good = [ 'keys' => [ 'remote-1', 'remote-2' ], 'revoked' => [ 'remote-2' ], 'version' => '7' ];
        $this->client->method( 'get' )->willReturnOnConsecutiveCalls(
            new Response( 200, [], json_encode( $good ) ),
            new Response( 503, [], 'down' ),
            new Response( 200, [], 'not-json' ),
            new Response( 200, [], json_encode( [ 'error' => 'oops' ] ) ),
            new Response( 200, [], json_encode( [ 'keys' => [ 'remote-3' ], 'revoked' => [], 'version' => '9' ] ) ),
            new Response( 200, [], json_encode( [ 'keys' => [], 'revoked' => [ 'remote-3' ], 'version' => '10' ] ) )
        );

        // In wp-admin an expired list is fetched straight away. (On the front
        // end it's refreshed in the background instead; see BibleBrainsKeysTest
        // in tests/Services.)
        set_current_screen( 'dashboard' );

        $keys = $this->keys();
        $this->assertEquals( [ 'remote-1' ], $keys->all() );
        $this->assertEquals( 0, $this->cache->ttls[ BibleBrainsKeys::REMOTE_LAST_GOOD_KEY ] );

        // The daily cache expires; each kind of failed fetch keeps the good list.
        for ( $i = 0; $i < 3; $i++ ) {
            unset( $this->cache->store[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
            $this->assertEquals( [ 'remote-1' ], $keys->all() );
            $this->assertEquals( HOUR_IN_SECONDS, $this->cache->ttls[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        }

        // A good fetch replaces it.
        unset( $this->cache->store[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        $this->assertEquals( [ 'remote-3' ], $keys->all() );
        $this->assertEquals( DAY_IN_SECONDS, $this->cache->ttls[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );

        // A well-formed list with no keys retires every shared key.
        unset( $this->cache->store[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        $this->assertEquals( [], $keys->all() );
        $this->assertEquals( DAY_IN_SECONDS, $this->cache->ttls[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );

        // ...and a later failed fetch keeps that empty list, not the old keys.
        unset( $this->cache->store[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        $this->client = $this->createMock( Client::class );
        $this->client->method( 'get' )->willReturn( new Response( 503, [], 'down' ) );
        $this->assertEquals( [], $this->keys()->all() );

        set_current_screen( 'front' );
    }

    /**
     * @test
     */
    public function it_ships_no_keys_of_its_own()
    {
        $this->assertFileDoesNotExist( dirname( __DIR__, 2 ) . '/config/keys.php' );
    }

    /**
     * @test
     */
    public function it_prefers_the_constant_then_the_site_key_then_the_shared_pool()
    {
        $this->remote_returns( [ 'remote-1' ] );
        $this->options->method( 'get' )->willReturn( 'site-key' );

        $this->assertEquals( [ 'constant-1', 'constant-2' ], $this->keys( true, [ 'constant-1', 'constant-2' ] )->all() );
        $this->assertEquals( [ 'site-key' ], $this->keys()->all() );

        $this->options = $this->createMock( Options::class );
        $this->options->method( 'get' )->willReturn( '' );
        $this->assertEquals( [ 'remote-1' ], $this->keys()->all() );
    }

    /**
     * @test
     */
    public function it_skips_bad_keys_and_raises_the_failing_flag_only_when_every_key_is_bad()
    {
        $this->remote_returns( [ 'remote-1', 'remote-2' ] );
        $keys = $this->keys();

        $keys->mark_bad( 'remote-1' );
        $this->assertTrue( $keys->is_bad( 'remote-1' ) );
        $this->assertSame( 'remote-2', $keys->random() );
        $this->assertFalse( $keys->is_failing() );

        $keys->mark_bad( 'remote-2' );
        $this->assertTrue( $keys->is_failing() );
        // Every key is bad: still hand one out so requests keep trying.
        $this->assertContains( $keys->random(), [ 'remote-1', 'remote-2' ] );

        $keys->mark_working( 'remote-2' );
        $this->assertFalse( $keys->is_failing() );
        $this->assertFalse( $keys->is_bad( 'remote-2' ) );
    }

    /**
     * @test
     */
    public function it_forgets_failures_when_the_keys_change_and_lets_the_flag_expire()
    {
        $this->remote_returns( [ 'remote-1', 'remote-2' ] );
        $keys = $this->keys();

        $keys->mark_bad( 'remote-1' );
        $keys->mark_bad( 'remote-2' );
        $this->assertTrue( $keys->is_failing() );
        $this->assertEquals( BibleBrainsKeys::BAD_KEY_TTL, $this->cache->ttls[ BibleBrainsKeys::FAILING_CACHE_KEY ] );

        $keys->forget_failures();

        $this->assertFalse( $keys->is_failing() );
        $this->assertFalse( $keys->is_bad( 'remote-1' ) );
        $this->assertFalse( $keys->is_bad( 'remote-2' ) );
    }

    /**
     * Run one request through the middleware against queued responses.
     *
     * @param BibleBrainsKeys $keys The keys service.
     * @param array $responses The responses to queue.
     * @param array $sent Filled with the key sent on each attempt.
     *
     * @return Response
     */
    protected function send( BibleBrainsKeys $keys, array $responses, array &$sent )
    {
        $mock = new MockHandler( $responses );
        $stack = new HandlerStack( function ( $request, $options ) use ( $mock, &$sent ) {
            parse_str( $request->getUri()->getQuery(), $query );
            $sent[] = $query['key'] ?? null;
            return $mock( $request, $options );
        } );
        $stack->push( new BibleBrainsMiddleware( $keys ) );

        return ( new Client( [ 'handler' => $stack, 'http_errors' => false ] ) )->get( 'bibles' );
    }

    /**
     * @test
     */
    public function it_retries_once_with_another_key_when_a_key_is_rejected()
    {
        $this->remote_returns( [ 'remote-1', 'remote-2' ] );
        $keys = $this->keys();
        $sent = [];

        $response = $this->send( $keys, [ new Response( 401 ), new Response( 200 ) ], $sent );

        $this->assertSame( 200, $response->getStatusCode() );
        $this->assertCount( 2, $sent );
        $this->assertNotSame( $sent[0], $sent[1] );
        $this->assertTrue( $keys->is_bad( $sent[0] ) );
        $this->assertFalse( $keys->is_failing() );
    }

    /**
     * @test
     */
    public function it_raises_the_failing_flag_when_every_key_is_rejected_and_clears_it_when_one_works()
    {
        $this->remote_returns( [ 'remote-1', 'remote-2' ] );
        $keys = $this->keys();
        $sent = [];

        $response = $this->send( $keys, [ new Response( 403 ), new Response( 401 ) ], $sent );

        $this->assertSame( 401, $response->getStatusCode() );
        // Only one retry.
        $this->assertCount( 2, $sent );
        $this->assertTrue( $keys->is_failing() );

        $sent = [];
        $this->send( $keys, [ new Response( 200 ) ], $sent );
        $this->assertFalse( $keys->is_failing() );
    }

    /**
     * @test
     */
    public function it_does_not_retry_when_there_is_no_other_key()
    {
        $this->remote_returns( [ 'only-key' ] );
        $keys = $this->keys();
        $sent = [];

        $response = $this->send( $keys, [ new Response( 401 ), new Response( 200 ) ], $sent );

        $this->assertSame( 401, $response->getStatusCode() );
        $this->assertSame( [ 'only-key' ], $sent );
        $this->assertTrue( $keys->is_failing() );
    }
}
