<?php

namespace Tests\Services;

use CodeZone\Bible\CodeZone\WPSupport\Options\OptionsInterface;
use CodeZone\Bible\GuzzleHttp\Client;
use CodeZone\Bible\GuzzleHttp\Psr7\Response;
use CodeZone\Bible\Services\BibleBrainsKeys;
use CodeZone\Bible\Services\Cache;
use Tests\TestCase;

/**
 * @group services
 * @group apikeys
 * @group biblebrains
 */
class BibleBrainsKeysTest extends TestCase {
    /**
     * @var BibleBrainsKeys
     */
    protected $service;

    /**
     * @var OptionsInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $options;

    /**
     * @var ClientInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $client;

    /**
     * @var Cache|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $cache;

    /**
     * Set up the test environment.
     */
    protected function setUp(): void {
        parent::setUp();

        // Mock the dependencies
        $this->options = $this->createMock( OptionsInterface::class );
        $this->client = $this->createMock( Client::class );
        $this->cache = $this->createMock( Cache::class );

        // Create the service
        $this->service = new BibleBrainsKeys( $this->options, $this->client, $this->cache );
    }

    /**
     * @test
     */
    public function it_can_be_instantiated() {
        $this->assertInstanceOf( BibleBrainsKeys::class, $this->service );
    }

    /**
     * @test
     */
    public function it_fetches_remote_keys_without_authentication_and_caches_them() {
        // Mock the cache to return false (cache miss)
        $this->cache->method( 'get' )->willReturn( false );

        // Mock the client response
        $response = new Response( 200, [], json_encode( [ 'key1', 'key2' ] ) );

        // The list is requested with the plugin's bundled key
        $this->client->expects( $this->once() )
            ->method( 'get' )
            ->with(
                $this->equalTo( 'https://thebibleplugin.com/wp-json/bible-plugin/v1/keys' ),
                $this->callback( function ( $options ) {
                    return ( $options['headers']['Authorization'] ?? null )
                        === base64_encode( file_get_contents( \CodeZone\Bible\plugin_path( 'bible-plugin.php' ) ) );
                } )
            )
            ->willReturn( $response );

        $expected = [ 'keys' => [ 'key1', 'key2' ], 'revoked' => [], 'version' => null ];

        // Expect the result to be kept without expiry as the last good list,
        // and cached for a day.
        $writes = [];
        $this->cache->expects( $this->exactly( 2 ) )
            ->method( 'set' )
            ->willReturnCallback( function ( $key, $value, $ttl ) use ( &$writes ) {
                $writes[ $key ] = [ $value, $ttl ];
                return true;
            } );

        $this->assertEquals( $expected, $this->service->fetch_remote() );
        $this->assertEquals( [ $expected, 0 ], $writes[ BibleBrainsKeys::REMOTE_LAST_GOOD_KEY ] );
        $this->assertEquals( [ $expected, DAY_IN_SECONDS ], $writes[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
    }

    /**
     * Run fetch_remote() with the client failing, recording the cache writes.
     *
     * @param array|false $last_good The cached last good list.
     * @return array<string, array{0: mixed, 1: int}>
     */
    protected function failing_fetch_writes( $last_good ): array {
        $this->cache->method( 'get' )->willReturnCallback( function ( $key ) use ( $last_good ) {
            return $key === BibleBrainsKeys::REMOTE_LAST_GOOD_KEY ? $last_good : false;
        } );
        $this->client->method( 'get' )->willThrowException( new \RuntimeException( 'cURL error 28: Operation timed out' ) );

        $writes = [];
        $this->cache->method( 'set' )->willReturnCallback( function ( $key, $value, $ttl ) use ( &$writes ) {
            $writes[ $key ] = [ $value, $ttl ];
            return true;
        } );

        // Forced, as the background refresh does: an unforced fetch on the
        // front end defers to it when there's a last good list.
        $this->service->fetch_remote( true );

        return $writes;
    }

    /**
     * @test
     */
    public function it_retries_soon_when_a_site_without_a_good_list_cannot_fetch_it() {
        $writes = $this->failing_fetch_writes( false );

        $this->assertEquals( [ BibleBrainsKeys::EMPTY_REMOTE, BibleBrainsKeys::REMOTE_FIRST_FAILURE_TTL ], $writes[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
    }

    /**
     * @test
     */
    public function it_keeps_the_last_good_list_for_an_hour_when_the_fetch_fails() {
        $last_good = [ 'keys' => [ 'good-key' ], 'revoked' => [], 'version' => 3 ];
        $writes = $this->failing_fetch_writes( $last_good );

        $this->assertEquals( [ $last_good, BibleBrainsKeys::REMOTE_FAILURE_TTL ], $writes[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
    }

    /**
     * @test
     */
    public function it_defers_an_expired_list_to_a_background_refresh_on_the_front_end() {
        wp_clear_scheduled_hook( BibleBrainsKeys::REFRESH_HOOK );
        $last_good = [ 'keys' => [ 'good-key' ], 'revoked' => [], 'version' => 3 ];
        $this->cache->method( 'get' )->willReturnCallback( function ( $key ) use ( $last_good ) {
            return $key === BibleBrainsKeys::REMOTE_LAST_GOOD_KEY ? $last_good : false;
        } );

        // No request during the visitor's page load.
        $this->client->expects( $this->never() )->method( 'get' );

        $writes = [];
        $this->cache->method( 'set' )->willReturnCallback( function ( $key, $value, $ttl ) use ( &$writes ) {
            $writes[ $key ] = [ $value, $ttl ];
            return true;
        } );

        $this->assertEquals( $last_good, $this->service->fetch_remote() );
        $this->assertEquals( [ $last_good, BibleBrainsKeys::DEFERRED_TTL ], $writes[ BibleBrainsKeys::REMOTE_CACHE_KEY ] );
        $this->assertNotFalse( wp_next_scheduled( BibleBrainsKeys::REFRESH_HOOK ) );

        wp_clear_scheduled_hook( BibleBrainsKeys::REFRESH_HOOK );
    }

    /**
     * @test
     */
    public function it_fetches_an_expired_list_straight_away_in_the_admin() {
        set_current_screen( 'dashboard' );
        $last_good = [ 'keys' => [ 'good-key' ], 'revoked' => [], 'version' => 3 ];
        $this->cache->method( 'get' )->willReturnCallback( function ( $key ) use ( $last_good ) {
            return $key === BibleBrainsKeys::REMOTE_LAST_GOOD_KEY ? $last_good : false;
        } );
        $this->client->expects( $this->once() )
            ->method( 'get' )
            ->willReturn( new Response( 200, [], json_encode( [ 'keys' => [ 'new-key' ] ] ) ) );

        $this->assertEquals( [ 'new-key' ], $this->service->fetch_remote()['keys'] );

        set_current_screen( 'front' );
    }

    /**
     * @test
     */
    public function the_background_refresh_fetches_even_when_the_list_is_cached() {
        $this->cache->method( 'get' )->willReturn( [ 'keys' => [ 'old-key' ], 'revoked' => [], 'version' => 1 ] );
        $this->client->expects( $this->once() )
            ->method( 'get' )
            ->willReturn( new Response( 200, [], json_encode( [ 'keys' => [ 'new-key' ] ] ) ) );

        $this->assertEquals( [ 'new-key' ], $this->service->fetch_remote( true )['keys'] );
    }

    /**
     * @test
     */
    public function it_fetches_with_short_timeouts() {
        $this->cache->method( 'get' )->willReturn( false );
        $this->client->expects( $this->once() )
            ->method( 'get' )
            ->with( $this->anything(), $this->callback( function ( $options ) {
                return $options['timeout'] <= 3 && $options['connect_timeout'] <= 2;
            } ) )
            ->willReturn( new Response( 200, [], json_encode( [ 'key1' ] ) ) );

        $this->service->fetch_remote();
    }

    /**
     * @test
     */
    public function it_returns_cached_keys_if_available() {
        $cached = [ 'keys' => [ 'cached-key1', 'cached-key2' ], 'revoked' => [], 'version' => 1 ];
        $this->cache->method( 'get' )->willReturn( $cached );

        // The client should not be called
        $this->client->expects( $this->never() )->method( 'get' );

        $this->assertEquals( $cached, $this->service->fetch_remote() );
    }

    /**
     * @test
     */
    public function it_returns_no_remote_keys_for_invalid_response_format() {
        $this->cache->method( 'get' )->willReturn( false );

        $response = new Response( 200, [], 'not-json' );

        $this->client->method( 'get' )->willReturn( $response );

        $this->assertEquals( BibleBrainsKeys::EMPTY_REMOTE, $this->service->fetch_remote() );
    }

    /**
     * @test
     */
    public function it_checks_if_remote_keys_exist() {
        // Create a partial mock to mock fetch_remote
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'fetch_remote' ] )
            ->getMock();

        // Test with empty remote keys
        $service->method( 'fetch_remote' )->willReturn( BibleBrainsKeys::EMPTY_REMOTE );
        $this->assertFalse( $service->has_remote_keys() );

        // Test with remote keys
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'fetch_remote' ] )
            ->getMock();
        $service->method( 'fetch_remote' )->willReturn( [ 'keys' => [ 'key1' ], 'revoked' => [], 'version' => null ] );
        $this->assertTrue( $service->has_remote_keys() );
    }

    /**
     * @test
     */
    public function it_returns_override_keys_if_available() {
        // Create a partial mock to mock has_override and get_override
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'get_override' ] )
            ->getMock();

        // Mock has_override to return true
        $service->method( 'has_override' )->willReturn( true );

        // Mock get_override to return override keys
        $service->method( 'get_override' )->willReturn( [ 'override-key1', 'override-key2' ] );

        // Call the method
        $result = $service->all();

        // Verify the result is the override keys
        $this->assertEquals( [ 'override-key1', 'override-key2' ], $result );
    }

    /**
     * @test
     */
    public function it_returns_option_key_if_available_and_no_override() {
        // Create a partial mock to mock has_override, has_option, and get_option
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'has_option', 'get_option' ] )
            ->getMock();

        // Mock has_override to return false
        $service->method( 'has_override' )->willReturn( false );

        // Mock has_option to return true
        $service->method( 'has_option' )->willReturn( true );

        // Mock get_option to return an option key
        $service->method( 'get_option' )->willReturn( 'option-key' );

        // Call the method
        $result = $service->all();

        // Verify the result is an array containing the option key
        $this->assertEquals( [ 'option-key' ], $result );
    }

    /**
     * @test
     */
    public function it_returns_the_shared_pool_if_no_override_or_option() {
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'has_option', 'fetch_remote' ] )
            ->getMock();

        $service->method( 'has_override' )->willReturn( false );
        $service->method( 'has_option' )->willReturn( false );
        $service->method( 'fetch_remote' )->willReturn( [
            'keys'    => [ 'remote-key1', 'remote-key2' ],
            'revoked' => [ 'remote-key2' ],
            'version' => null,
        ] );

        $this->assertEquals( [ 'remote-key1' ], $service->all() );
    }

    /**
     * @test
     */
    public function it_returns_no_keys_if_the_remote_list_is_empty() {
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'has_option', 'fetch_remote' ] )
            ->getMock();

        $service->method( 'has_override' )->willReturn( false );
        $service->method( 'has_option' )->willReturn( false );
        $service->method( 'fetch_remote' )->willReturn( BibleBrainsKeys::EMPTY_REMOTE );

        $this->assertEquals( [], $service->all() );
    }

    /**
     * @test
     */
    public function it_returns_random_key() {
        // Create a partial mock to mock all
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'all' ] )
            ->getMock();

        // Mock all to return keys
        $service->method( 'all' )->willReturn( [ 'key1', 'key2', 'key3' ] );

        // Call the method
        $result = $service->random();

        // Verify the result is one of the keys
        $this->assertContains( $result, [ 'key1', 'key2', 'key3' ] );
    }

    /**
     * @test
     */
    public function it_returns_null_if_no_keys_available_for_random() {
        // Create a partial mock to mock all
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'all' ] )
            ->getMock();

        // Mock all to return empty array
        $service->method( 'all' )->willReturn( [] );

        // Call the method
        $result = $service->random();

        // Verify the result is null
        $this->assertNull( $result );
    }

    /**
     * @test
     */
    public function it_checks_if_option_exists() {
        // Mock the options service
        $this->options->method( 'get' )
            ->with( BibleBrainsKeys::OPTION_KEY, false )
            ->willReturn( 'option-value' );

        // Call the method
        $result = $this->service->has_option();

        // Verify the result
        $this->assertTrue( $result );
    }

    /**
     * @test
     */
    public function it_returns_option_value() {
        // Mock the options service
        $this->options->method( 'get' )
            ->with( BibleBrainsKeys::OPTION_KEY )
            ->willReturn( 'option-value' );

        // Call the method
        $result = $this->service->get_option();

        // Verify the result
        $this->assertEquals( 'option-value', $result );
    }

    /**
     * @test
     */
    public function it_returns_override_keys_from_constant() {
        // Mock defined and constant value
        \Patchwork\redefine('defined', function ( $name ) {
            return $name === 'BIBLE_PLUGIN_BIBLE_BRAINS_KEYS';
        });

        \Patchwork\redefine('constant', function ( $name ) {
            if ( $name === 'BIBLE_PLUGIN_BIBLE_BRAINS_KEYS' ) {
                return 'override-key1,override-key2';
            }
            return constant( $name );
        });

        // Call the method
        $result = $this->service->get_override();

        // Verify the result
        $this->assertEquals( [ 'override-key1', 'override-key2' ], $result );
    }

    /**
     * @test
     */
    public function it_still_reads_the_old_tbp_constant() {
        \Patchwork\redefine('defined', function ( $name ) {
            return $name === 'TBP_BIBLE_BRAINS_KEYS';
        });

        \Patchwork\redefine('constant', function ( $name ) {
            if ( $name === 'TBP_BIBLE_BRAINS_KEYS' ) {
                return 'legacy-key1, legacy-key2';
            }
            return constant( $name );
        });

        $this->assertEquals( [ 'legacy-key1', 'legacy-key2' ], $this->service->get_override() );
    }

    /**
     * @test
     */
    public function it_returns_empty_array_if_constant_not_defined() {
        // Mock defined to return false
        \Patchwork\redefine('defined', function ( $name ) {
            return false;
        });

        // Call the method
        $result = $this->service->get_override();

        // Verify the result
        $this->assertEquals( [], $result );
    }

    /**
     * @test
     */
    public function it_checks_if_override_exists() {
        // Create a partial mock to mock get_override
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'get_override' ] )
            ->getMock();

        // Test with empty override
        $service->method( 'get_override' )->willReturn( [] );
        $this->assertFalse( $service->has_override() );

        // Test with override
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'get_override' ] )
            ->getMock();
        $service->method( 'get_override' )->willReturn( [ 'override-key' ] );
        $this->assertTrue( $service->has_override() );
    }

    /**
     * @test
     */
    public function it_checks_if_field_is_readonly() {
        // Create a partial mock to mock has_override
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override' ] )
            ->getMock();

        // Test with override (field should be readonly)
        $service->method( 'has_override' )->willReturn( true );
        $this->assertTrue( $service->is_field_readonly() );

        // Test without override (field should not be readonly)
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override' ] )
            ->getMock();
        $service->method( 'has_override' )->willReturn( false );
        $this->assertFalse( $service->is_field_readonly() );
    }

    /**
     * @test
     */
    public function it_returns_field_instructions() {
        // Create a partial mock to mock is_field_readonly
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'is_field_readonly' ] )
            ->getMock();

        // Mock __ function
        \Patchwork\redefine('__', function ( $text, $domain ) {
            return $text;
        });

        // Test with readonly field
        $service->method( 'is_field_readonly' )->willReturn( true );
        $this->assertEquals(
            'This field is read-only because the key is set via the BIBLE_PLUGIN_BIBLE_BRAINS_KEYS constant in your wp-config.php file.',
            $service->field_instructions()
        );

        // Test with non-readonly field
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'is_field_readonly' ] )
            ->getMock();
        $service->method( 'is_field_readonly' )->willReturn( false );
        $this->assertEquals( '', $service->field_instructions() );
    }

    /**
     * @test
     */
    public function it_returns_field_value() {
        // Create a partial mock to mock has_override and get_option
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'get_option' ] )
            ->getMock();

        // Test with override (should return masked value)
        $service->method( 'has_override' )->willReturn( true );
        $this->assertEquals(
            "********-****-****-****-************",
            $service->field_value()
        );

        // Test without override (should return option value)
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'get_option' ] )
            ->getMock();
        $service->method( 'has_override' )->willReturn( false );
        $service->method( 'get_option' )->willReturn( 'option-key' );
        $this->assertEquals( 'option-key', $service->field_value() );
    }

    /**
     * Build a partial mock with has_override, has_option and get_option stubbed.
     *
     * @param bool $override Whether BIBLE_PLUGIN_BIBLE_BRAINS_KEYS is set.
     * @param bool $has_option Whether the key option exists.
     * @param mixed $option The stored option value.
     *
     * @return BibleBrainsKeys|\PHPUnit\Framework\MockObject\MockObject
     */
    protected function keys_with( bool $override, bool $has_option, $option ) {
        $service = $this->getMockBuilder( BibleBrainsKeys::class )
            ->setConstructorArgs( [ $this->options, $this->client, $this->cache ] )
            ->onlyMethods( [ 'has_override', 'has_option', 'get_option' ] )
            ->getMock();
        $service->method( 'has_override' )->willReturn( $override );
        $service->method( 'has_option' )->willReturn( $has_option );
        $service->method( 'get_option' )->willReturn( $option );

        return $service;
    }

    /**
     * @test
     */
    public function it_uses_the_shared_pool_without_a_site_key_or_constant() {
        $this->assertTrue( $this->keys_with( false, false, null )->uses_shared_pool() );
        // A saved but empty key (e.g. after "Remove key") still means the shared pool.
        $this->assertTrue( $this->keys_with( false, true, '' )->uses_shared_pool() );
    }

    /**
     * @test
     */
    public function it_does_not_use_the_shared_pool_with_a_saved_key() {
        $this->assertFalse( $this->keys_with( false, true, 'site-key' )->uses_shared_pool() );
    }

    /**
     * @test
     */
    public function it_does_not_use_the_shared_pool_with_the_constant() {
        $this->assertFalse( $this->keys_with( true, false, null )->uses_shared_pool() );
    }
}
