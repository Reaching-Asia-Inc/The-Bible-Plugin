<?php

namespace Tests\Services;

use CodeZone\Bible\Services\UploadsExposure;
use Tests\TestCase;

/**
 * @group services
 */
class UploadsExposureTest extends TestCase
{
    protected $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = rtrim( wp_upload_dir()['basedir'], '/\\' ) . '/' . UploadsExposure::FOLDER;
        wp_mkdir_p( $this->dir );
        ( new UploadsExposure() )->forget();
    }

    protected function tearDown(): void
    {
        remove_all_filters( 'pre_http_request' );
        parent::tearDown();
    }

    /**
     * Answer the probe request the way a server would.
     *
     * @param callable $respond fn( string $probe_contents ): array{0: int, 1: string}
     */
    protected function respond_with( callable $respond ): void
    {
        add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $respond ) {
            $probe = (string) @file_get_contents( $this->dir . '/' . UploadsExposure::PROBE_FILE );
            [ $code, $body ] = $respond( $probe );
            return [ 'headers' => [], 'body' => $body, 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [] ];
        }, 10, 3 );
    }

    /** @test */
    public function it_reports_a_publicly_readable_folder()
    {
        $this->respond_with( function ( $probe ) {
            return [ 200, $probe ];
        } );

        $exposure = new UploadsExposure();
        $this->assertTrue( $exposure->is_public() );
        $this->assertStringContainsString( 'deny all;', $exposure->nginx_rule() );
        $this->assertStringContainsString( '/bible-plugin/', $exposure->nginx_rule() );
    }

    /** @test */
    public function it_does_not_verify_the_certificate_on_the_loopback_probe_by_default()
    {
        $seen = [];
        add_filter( 'pre_http_request', function ( $pre, $args ) use ( &$seen ) {
            $seen[] = $args['sslverify'] ?? null;
            return $pre;
        }, 5, 2 );
        $this->respond_with( function ( $probe ) {
            return [ 200, $probe ];
        } );

        ( new UploadsExposure() )->is_public();
        ( new UploadsExposure() )->forget();
        add_filter( 'https_local_ssl_verify', '__return_true' );
        ( new UploadsExposure() )->is_public();
        remove_filter( 'https_local_ssl_verify', '__return_true' );

        // A local or internal certificate PHP doesn't trust made the probe fail
        // (cURL error 60), so the warning never showed. Same default as core's
        // loopback requests, and the same filter to turn verification back on.
        $this->assertSame( [ false, true ], $seen );
    }

    /** @test */
    public function it_reports_a_blocked_folder_as_not_public()
    {
        $this->respond_with( function () {
            return [ 403, 'Forbidden' ];
        } );

        $this->assertFalse( ( new UploadsExposure() )->is_public() );
    }

    /** @test */
    public function it_does_not_trust_a_200_page_without_the_token()
    {
        $this->respond_with( function () {
            return [ 200, '<html>Not found</html>' ];
        } );

        $this->assertFalse( ( new UploadsExposure() )->is_public() );
    }

    /**
     * Delete a folder and everything in it, dotfiles and subfolders included.
     */
    protected function remove_dir( string $dir ): void
    {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ( $items as $item ) {
            $item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
        }
        rmdir( $dir );
    }

    /** @test */
    public function it_checks_again_once_the_first_upload_creates_the_folder()
    {
        $this->remove_dir( $this->dir );
        $this->assertDirectoryDoesNotExist( $this->dir );

        $exposure = new UploadsExposure();
        $this->assertFalse( $exposure->is_public() );
        $this->assertFalse( get_transient( UploadsExposure::CACHE_KEY ) );

        wp_mkdir_p( $this->dir );
        $this->respond_with( function ( $probe ) {
            return [ 200, $probe ];
        } );

        $this->assertTrue( $exposure->is_public() );
    }
}
