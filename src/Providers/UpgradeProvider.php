<?php

namespace CodeZone\Bible\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\League\Container\ServiceProvider\AbstractServiceProvider;
use CodeZone\Bible\Settings\LanguagesSetting;
use CodeZone\Bible\Settings\LocalBiblesSetting;
use function CodeZone\Bible\config;
use function CodeZone\Bible\container;

/**
 * Class UpgradeProvider
 *
 * Runs one-time data upgrades for existing installs. Each step runs once, in
 * the admin, and the last completed step is stored in the
 * bible_plugin_db_version option.
 */
class UpgradeProvider extends AbstractServiceProvider {
    /**
     * The upgrade steps, keyed by the version they bring the data to.
     */
    const STEPS = [
        1 => 'upgrade_to_1',
    ];

    public function __construct()
    {
        add_action( 'admin_init', [ $this, 'run' ] );
    }

    public function provides( string $id ): bool
    {
        return false;
    }

    public function register(): void
    {
    }

    /**
     * The option that records the last completed upgrade step.
     */
    public static function version_option(): string {
        return config( 'options.prefix' ) . '_db_version';
    }

    /**
     * Runs every upgrade step the stored data hasn't had yet.
     *
     * @return void
     */
    public function run() {
        $current = (int) get_option( self::version_option(), 0 );

        foreach ( self::STEPS as $version => $method ) {
            if ( $current >= $version ) {
                continue;
            }

            $this->{$method}();
            update_option( self::version_option(), $version );
            $current = $version;
        }
    }

    /**
     * Performance (M8): stop autoloading the local Bibles list, and hydrate
     * the stored languages once now that reads no longer do it.
     *
     * @return void
     */
    public function upgrade_to_1() {
        LocalBiblesSetting::disable_autoload();
        container()->get( LanguagesSetting::class )->hydrate_stored();
    }
}
