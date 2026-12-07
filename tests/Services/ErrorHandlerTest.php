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
    /** @test */
    public function it_does_not_turn_off_wordpress_deprecation_notices()
    {
        foreach ( [ 'constructor', 'function', 'file', 'argument', 'hook' ] as $kind ) {
            $this->assertFalse(
                has_filter( "deprecated_{$kind}_trigger_error", '__return_false' ),
                "deprecated_{$kind}_trigger_error should not be switched off"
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
