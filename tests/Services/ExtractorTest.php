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

    /**
     * @test
     */
    public function it_only_discards_directories_inside_the_given_base()
    {
        $base = $this->make_dir( 'bible-plugin/temp_base_' . uniqid() );
        $inside = $base . '/bible';
        $sibling = $this->make_dir( 'temp_sibling_' . uniqid() );
        mkdir( $inside );

        try {
            // Under uploads, but not under the base: kept.
            $this->assertFalse( $this->extractor->discard( $sibling, $base ) );
            $this->assertDirectoryExists( $sibling );
            // The base itself: kept.
            $this->assertFalse( $this->extractor->discard( $base, $base ) );
            $this->assertTrue( $this->extractor->discard( $inside, $base ) );
            $this->assertDirectoryDoesNotExist( $inside );
        } finally {
            $this->remove( $sibling );
            $this->remove( $base );
        }
    }

    /**
     * @test
     */
    public function it_discards_only_stale_temp_extraction_folders()
    {
        $base = $this->make_dir( 'bible-plugin/stale_' . uniqid() );
        $stale = $this->make_dir( substr( $base, strlen( $this->uploads ) + 1 ) . '/temp_68c3a1b2c3d4e1.12345678' );
        $stale_short = $this->make_dir( substr( $base, strlen( $this->uploads ) + 1 ) . '/temp_68c3a1b2c3d4f' );
        $fresh = $this->make_dir( substr( $base, strlen( $this->uploads ) + 1 ) . '/temp_68c3a1b2c3d502.00000001' );
        $bible = $this->make_dir( substr( $base, strlen( $this->uploads ) + 1 ) . '/temp_bible' );
        $two_hours_ago = time() - 2 * HOUR_IN_SECONDS;
        touch( $stale, $two_hours_ago );
        touch( $stale_short, $two_hours_ago );
        touch( $bible, $two_hours_ago );

        try {
            $this->assertSame( 2, $this->extractor->discard_stale_temp_dirs( $base ) );
            $this->assertDirectoryDoesNotExist( $stale );
            $this->assertDirectoryDoesNotExist( $stale_short );
            // Less than an hour old: an upload may still be using it.
            $this->assertDirectoryExists( $fresh );
            // Not a uniqid() name: an uploaded Bible's own folder.
            $this->assertDirectoryExists( $bible );
            $this->assertSame( 0, $this->extractor->discard_stale_temp_dirs( $base . '/missing' ) );
        } finally {
            $this->remove( $base );
        }
    }

    /**
     * A zip under uploads with the given entries.
     *
     * @param array<string, string> $entries Entry name => contents.
     */
    protected function make_zip( array $entries ): string
    {
        $path = $this->uploads . '/h4-' . uniqid() . '.zip';
        $zip = new \ZipArchive();
        $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
        foreach ( $entries as $name => $contents ) {
            $zip->addFromString( $name, $contents );
        }
        $zip->close();
        return $path;
    }

    /**
     * An Extractor with smaller caps, so the tests stay fast.
     */
    protected function capped_extractor( int $max_files, int $max_bytes ): Extractor
    {
        return new class( $max_files, $max_bytes ) extends Extractor {
            private $caps;

            public function __construct( int $max_files, int $max_bytes )
            {
                $this->caps = [ 'max_files' => $max_files, 'max_uncompressed_bytes' => $max_bytes ];
            }

            public function limits(): array
            {
                return $this->caps;
            }
        };
    }

    protected function temp_dirs(): array
    {
        return glob( $this->uploads . '/bible-plugin/h4/temp_*' ) ?: [];
    }

    /**
     * H4: only Bible text files are extracted; scripts and anything else in
     * the archive never reach the disk.
     *
     * @test
     */
    public function it_extracts_only_allowed_file_types()
    {
        $zip = $this->make_zip( [
            'GEN.usx'           => '<usx/>',
            'metadata.xml'      => '<metadata/>',
            'versification.vrs' => '# vrs',
            'shell.php'         => '<?php echo "pwned";',
            'image.png'         => 'png',
            '.htaccess'         => 'Allow from all',
            'GEN.usx.php'       => '<?php',
        ] );

        $dir = $this->extractor->extract_to( $zip, 'bible-plugin/h4' );

        $this->assertIsString( $dir );
        $this->assertFileExists( $dir . '/GEN.usx' );
        $this->assertFileExists( $dir . '/metadata.xml' );
        $this->assertFileExists( $dir . '/versification.vrs' );
        $this->assertFileDoesNotExist( $dir . '/shell.php' );
        $this->assertFileDoesNotExist( $dir . '/image.png' );
        $this->assertFileDoesNotExist( $dir . '/.htaccess' );
        $this->assertFileDoesNotExist( $dir . '/GEN.usx.php' );

        $this->remove( $dir );
        unlink( $zip );
    }

    /**
     * H4: a small archive that unzips past the size cap is refused, and
     * nothing it wrote is left behind.
     *
     * @test
     */
    public function it_refuses_an_archive_over_the_uncompressed_size_cap()
    {
        $zip = $this->make_zip( [ 'big.usx' => str_repeat( 'A', 2 * 1048576 ) ] );
        $this->assertLessThan( 50000, filesize( $zip ), 'a highly compressible "zip bomb"' );
        $before = $this->temp_dirs();

        try {
            $this->capped_extractor( 100, 1048576 )->extract_to( $zip, 'bible-plugin/h4' );
            $this->fail( 'Expected the archive to be refused' );
        } catch ( \CodeZone\Bible\Exceptions\BiblePluginException $e ) {
            $this->assertStringContainsString( 'too large', $e->getMessage() );
        } finally {
            unlink( $zip );
        }

        $this->assertSame( $before, $this->temp_dirs() );
    }

    /**
     * H4: an archive with more files than the cap is refused.
     *
     * @test
     */
    public function it_refuses_an_archive_with_too_many_files()
    {
        $entries = [];
        for ( $i = 0; $i < 6; $i++ ) {
            $entries[ "BOOK{$i}.usx" ] = '<usx/>';
        }
        $zip = $this->make_zip( $entries );
        $before = $this->temp_dirs();

        try {
            $this->capped_extractor( 5, 1048576 )->extract_to( $zip, 'bible-plugin/h4' );
            $this->fail( 'Expected the archive to be refused' );
        } catch ( \CodeZone\Bible\Exceptions\BiblePluginException $e ) {
            $this->assertStringContainsString( 'more than 5', $e->getMessage() );
        } finally {
            unlink( $zip );
        }

        $this->assertSame( $before, $this->temp_dirs() );
    }

    /**
     * H4: the plugin's uploads folder can't be browsed or served directly.
     *
     * @test
     */
    public function it_protects_the_uploads_folder()
    {
        $zip = $this->make_zip( [ 'GEN.usx' => '<usx/>' ] );
        $dir = $this->extractor->extract_to( $zip, 'bible-plugin/h4' );

        $this->assertStringContainsString( 'Require all denied', file_get_contents( $this->uploads . '/bible-plugin/.htaccess' ) );
        $this->assertFileExists( $this->uploads . '/bible-plugin/index.php' );
        $this->assertFileExists( $this->uploads . '/bible-plugin/h4/index.php' );

        $this->remove( $dir );
        unlink( $zip );
    }

    /**
     * @test
     * @dataProvider entry_names
     */
    public function it_only_accepts_safe_entry_names( string $name, ?string $expected )
    {
        $this->assertSame( $expected, $this->extractor->safe_entry_name( $name ) );
    }

    public function entry_names(): array
    {
        return [
            'plain'           => [ 'GEN.usx', 'GEN.usx' ],
            'nested'          => [ 'USX_1/GEN.USX', 'USX_1/GEN.USX' ],
            'backslashes'     => [ 'USX_1\\GEN.usx', 'USX_1/GEN.usx' ],
            'parent'          => [ '../GEN.usx', null ],
            'parent inside'   => [ 'a/../GEN.usx', null ],
            'absolute'        => [ '/etc/GEN.usx', null ],
            'drive'           => [ 'C:/GEN.usx', null ],
            'directory'       => [ 'USX_1/', null ],
            'dotfile'         => [ '.GEN.usx', null ],
            'resource fork'   => [ '__MACOSX/._GEN.usx', null ],
            'php'             => [ 'GEN.php', null ],
            'double ext'      => [ 'GEN.usx.php', null ],
            'dot prefix'      => [ './release/USX_1/GEN.usx', 'release/USX_1/GEN.usx' ],
            'dot inside'      => [ 'a/./GEN.usx', 'a/GEN.usx' ],
            'double slash'    => [ 'a//GEN.usx', 'a/GEN.usx' ],
            'only dots'       => [ './.', null ],
        ];
    }
}
