<?php

namespace Tests\Services;

use CodeZone\Bible\Services\ErrorHandler;
use Tests\TestCase;

/**
 * M4 / W10: the plugin no longer hides deprecation notices for the rest of
 * the site.
 *
 * @group services
 */
class ErrorHandlerTest extends TestCase
{
    /**
     * WordPress's own test case switches these filters off for every test,
     * so has_filter() can't tell whether the plugin did. Check the source.
     *
     * @test
     */
    public function it_does_not_turn_off_wordpress_deprecation_notices()
    {
        $root = dirname( __DIR__, 2 );
        $files = [ $root . '/bible-plugin.php' ];
        foreach ( [ 'src', 'routes', 'config' ] as $dir ) {
            $iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
            foreach ( $iterator as $file ) {
                if ( $file->getExtension() === 'php' ) {
                    $files[] = $file->getPathname();
                }
            }
        }

        foreach ( $files as $file ) {
            $this->assertDoesNotMatchRegularExpression(
                '/deprecated_\w+_trigger_error/',
                file_get_contents( $file ),
                "$file should not touch the deprecated_*_trigger_error filters"
            );
        }
    }

    /** @test */
    public function it_hands_other_files_deprecations_to_the_previous_handler()
    {
        $handler = new ErrorHandler();

        try {
            $this->assertFalse(
                $handler->is_plugin_file( ABSPATH . 'wp-includes/functions.php' ),
                'a WordPress core file is not ours'
            );
            $this->assertTrue( $handler->is_plugin_file( dirname( __DIR__, 2 ) . '/src/Plugin.php' ) );
        } finally {
            $handler->restore();
        }
    }

    /** @test */
    public function it_only_handles_deprecations_in_plugin_files()
    {
        $handler = new class() extends ErrorHandler {
            public function __construct()
            {
                // Not installed: the test calls handle() directly.
            }
        };

        // Another plugin's or theme's deprecation: not handled here.
        $this->assertFalse(
            $handler->handle( E_DEPRECATED, 'Something is deprecated', '/tmp/other-plugin/file.php', 1 )
        );
        // Not a deprecation: not handled here either.
        $this->assertFalse(
            $handler->handle( E_WARNING, 'A warning', dirname( __DIR__, 2 ) . '/src/Plugin.php', 1 )
        );
        // A listed deprecation in a plugin file is dropped.
        $this->assertTrue(
            $handler->handle( E_DEPRECATED, 'Creation of dynamic property Mock_Service_x', dirname( __DIR__, 2 ) . '/src/Plugin.php', 1 )
        );
    }
}
