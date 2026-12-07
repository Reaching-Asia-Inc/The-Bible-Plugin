<?php

namespace Tests\Services;

use CodeZone\Bible\Services\Extractor;
use Tests\TestCase;

/**
 * H3 regression: extracted Paratext uploads can't escape, delete or overwrite
 * folders outside the plugin's own.
 *
 * @group services
 * @group paratext
 */
class ExtractorTest extends TestCase
{
    /**
     * @var string
     */
    protected $uploads;

    /**
     * @var Extractor
     */
    protected $extractor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads   = rtrim( wp_upload_dir()['basedir'], '/\\' );
        $this->extractor = new Extractor();
    }

    /**
     * A fresh directory under uploads with one file in it, like an extraction.
     */
    protected function make_dir( string $relative ): string
    {
        $dir = $this->uploads . '/' . $relative;
        wp_mkdir_p( $dir );
        file_put_contents( $dir . '/marker.txt', $relative );
        return $dir;
    }

    protected function remove( string $dir ): void
    {
        if ( !is_dir( $dir ) ) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ( $it as $file ) {
            $file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
        }
        rmdir( $dir );
    }

    /** @test */
    public function it_sanitizes_folder_names()
    {
        $this->assertSame( 'KJV', Extractor::sanitize_folder_name( 'KJV' ) );
        $this->assertSame( 'my_bible-2', Extractor::sanitize_folder_name( 'my_bible-2' ) );
        $this->assertSame( '2025', Extractor::sanitize_folder_name( '../../../2025' ) );
        $this->assertNull( Extractor::sanitize_folder_name( '.' ) );
        $this->assertNull( Extractor::sanitize_folder_name( '..' ) );
        $this->assertNull( Extractor::sanitize_folder_name( '' ) );
        $this->assertNull( Extractor::sanitize_folder_name( null ) );
        $this->assertSame( 64, strlen( Extractor::sanitize_folder_name( str_repeat( 'a', 200 ) ) ) );
    }

    /** @test */
    public function it_returns_folder_names_that_sanitize_to_themselves()
    {
        foreach ( [ 'La Sainte Écriture', 'Vol. 1', 'KJV.1611', 'A É B', 'a_', '_a_' ] as $name ) {
            $safe = Extractor::sanitize_folder_name( $name );
            $this->assertNotNull( $safe, $name );
            $this->assertSame( $safe, Extractor::sanitize_folder_name( $safe ), $name );
            $this->assertSame( 0, preg_match( '/--|^[-_]|[-_]$/', $safe ), $name );
        }
    }

    /** @test */
    public function it_moves_a_folder_named_from_a_name_with_accents_or_dots()
    {
        $name = Extractor::sanitize_folder_name( 'Vol. 1 É' );
        $from = $this->make_dir( 'bible-plugin/temp_h3_idempotent' );
        $to   = $this->extractor->move( $from, 'bible-plugin/bibles/paratext/' . $name );

        $this->assertDirectoryExists( $to );
        $this->remove( $to );
    }

    /** @test */
    public function it_refuses_a_traversal_destination()
    {
        $from   = $this->make_dir( 'bible-plugin/temp_h3_traversal' );
        $victim = $this->make_dir( 'h3-victim-2025' );

        try {
            $this->extractor->move( $from, $this->uploads . '/bible-plugin/bibles/paratext/../../../h3-victim-2025' );
            $this->fail( 'Expected the traversal destination to be refused' );
        } catch ( \InvalidArgumentException $e ) {
            $this->assertFileExists( $victim . '/marker.txt' );
            $this->assertDirectoryExists( $from );
        } finally {
            $this->remove( $from );
            $this->remove( $victim );
        }
    }

    /** @test */
    public function it_refuses_dot_as_a_destination()
    {
        $from = $this->make_dir( 'bible-plugin/temp_h3_dot' );

        try {
            $this->expectException( \InvalidArgumentException::class );
            $this->extractor->move( $from, $this->uploads . '/bible-plugin/bibles/paratext/.' );
        } finally {
            $this->remove( $from );
        }
    }

    /** @test */
    public function it_refuses_a_sibling_directory_sharing_the_uploads_prefix()
    {
        $sibling = $this->uploads . '-old';
        wp_mkdir_p( $sibling . '/src' );
        file_put_contents( $sibling . '/src/marker.txt', 'sibling' );

        try {
            $this->expectException( \InvalidArgumentException::class );
            $this->extractor->move( $sibling . '/src', $this->uploads . '/bible-plugin/bibles/paratext/SIB' );
        } finally {
            $this->remove( $sibling );
        }
    }

    /** @test */
    public function it_suffixes_instead_of_overwriting_an_existing_folder()
    {
        $existing = $this->make_dir( 'bible-plugin/bibles/paratext/H3COLLIDE' );
        $from     = $this->make_dir( 'bible-plugin/temp_h3_collide' );

        try {
            $result = $this->extractor->move( $from, $this->uploads . '/bible-plugin/bibles/paratext/H3COLLIDE' );

            $this->assertSame( $existing . '-2', $result );
            $this->assertSame( 'bible-plugin/bibles/paratext/H3COLLIDE', file_get_contents( $existing . '/marker.txt' ) );
            $this->assertFileExists( $result . '/marker.txt' );
        } finally {
            $this->remove( $existing );
            $this->remove( $existing . '-2' );
            $this->remove( $from );
        }
    }

    /** @test */
    public function it_only_discards_directories_inside_uploads()
    {
        $inside = $this->make_dir( 'bible-plugin/temp_h3_discard' );
        $outside = sys_get_temp_dir() . '/h3-outside-' . uniqid();
        mkdir( $outside );

        try {
            $this->assertTrue( $this->extractor->discard( $inside ) );
            $this->assertDirectoryDoesNotExist( $inside );
            $this->assertFalse( $this->extractor->discard( $outside ) );
            $this->assertDirectoryExists( $outside );
            $this->assertFalse( $this->extractor->discard( $this->uploads ) );
        } finally {
            $this->remove( $outside );
        }
    }
}
