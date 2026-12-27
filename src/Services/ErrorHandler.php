<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use function CodeZone\Bible\config;

/**
 * Class ErrorHandler
 *
 * Handles custom error management, specifically for suppressing certain deprecation warnings.
 */
/**
 * Test-only deprecation handler.
 *
 * It used to be installed on every request and hid deprecation notices
 * site-wide. Now it is only installed under PHPUnit, and only for files in
 * this plugin: there it prints deprecation notices instead of letting
 * PHPUnit turn them into failures, and drops the ones listed below.
 * Everything else, and everything in production, goes to the previous
 * handler (or PHP's own) untouched.
 *
 * The dependencies' PHP 8.4 "implicitly nullable" deprecations are fixed
 * when they are scoped (scoper.custom.php), not hidden here.
 */
class ErrorHandler {
    protected array $blacklist = [
        // PHPUnit mocks of plugin services.
        'Creation of dynamic property Mock_Service',
    ];

    protected $previous_handler = null;

    /**
     * Whether this handler is installed.
     *
     * @var bool
     */
    protected bool $installed = false;

    public function add_to_blacklist( string $string ): void
    {
        $this->blacklist[] = $string;
    }

    public function get_previous_error_handler(): ?callable
    {
        return $this->previous_handler;
    }

    public function is_blacklisted( string $string ): bool
    {
        foreach ( $this->blacklist as $blacklisted ) {
            if ( strpos( $string, $blacklisted ) !== false ) {
                return true;
            }
        }
        return false;
    }

    public function __construct()
    {
        if ( getenv( 'PHPUNIT' ) !== '1' ) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- only installed under PHPUnit (see above), never on a site.
        $this->previous_handler = set_error_handler( [ $this, 'handle' ] );
        $this->installed = true;
    }

    /**
     * Whether a file belongs to this plugin (its own code or its scoped
     * dependencies).
     */
    public function is_plugin_file( string $file ): bool
    {
        $root = dirname( __DIR__, 2 );
        $real_root = realpath( $root ) ?: $root;
        $real_file = realpath( $file ) ?: $file;

        return strpos( $real_file, rtrim( $real_root, '/\\' ) . DIRECTORY_SEPARATOR ) === 0;
    }

    public function handle( int $errno, string $errstr, string $errfile, int $errline ): bool
    {
        $is_deprecation = $errno === E_DEPRECATED || $errno === E_USER_DEPRECATED;

        if ( $is_deprecation && $this->is_plugin_file( $errfile ) ) {
            if ( $this->is_blacklisted( $errstr ) ) {
                return true;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            fwrite( STDERR, "Deprecation Notice: $errstr in $errfile on line $errline\n" );
            return true;
        }

        // Not ours: hand it on.
        if ( $this->previous_handler ) {
            return (bool) call_user_func(
                $this->previous_handler,
                $errno,
                $errstr,
                $errfile,
                $errline
            );
        }

        // Let PHP's default error handler deal with it.
        return false;
    }

    public function restore(): void
    {
        if ( $this->installed ) {
            restore_error_handler();
            $this->installed = false;
        }
    }
}
