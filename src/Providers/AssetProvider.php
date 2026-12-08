<?php

namespace CodeZone\Bible\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\CodeZone\WPSupport\Assets\AssetQueue;
use CodeZone\Bible\CodeZone\WPSupport\Assets\AssetQueueInterface;
use CodeZone\Bible\League\Container\ServiceProvider\AbstractServiceProvider;
use CodeZone\Bible\Services\Assets;
use CodeZone\Bible\Services\MediaTypes;
use function CodeZone\Bible\config;
use function CodeZone\Bible\namespace_string;

/**
 * Class AssetProvider
 *
 * The AssetProvider class provides asset-related services.
 */
class AssetProvider extends AbstractServiceProvider {
    /**
     * Provide the services that this provider is responsible for.
     *
     * @param string $id The ID to check.
     * @return bool Returns true if the given ID is provided, false otherwise. */
    public function provides( string $id ): bool
    {
        return in_array($id, [
            AssetQueue::class,
            Assets::class
        ]);
    }

    /**
     * Register method.
     *
     * This method is used to register filters and dependencies for the plugin.
     *
     * @return void
     */
    public function register(): void{
        add_filter( namespace_string( 'allowed_styles' ), function ( $allowed_css ) {
            return array_merge( $allowed_css, config( 'assets.allowed_styles' ) );
        } );

        add_filter( namespace_string( 'allowed_scripts' ), function ( $allowed_js ) {
            return array_merge( $allowed_js, config( 'assets.allowed_scripts' ) );
        } );

        // The globals (translations, enabled languages, nonce, media types) are
        // only built when a plugin script is localized, not on every request.
        add_filter( namespace_string( 'javascript_globals' ), function ( $data ) {
            static $globals = null;

            if ( $globals === null ) {
                $globals = config( 'assets.javascript_globals', [] );
                if ( is_callable( $globals ) ) {
                    $globals = $globals();
                }
                if ( !is_array( $globals ) ) {
                    $globals = [];
                }
            }

            return array_merge( $data, $globals );
        });

        $this->getContainer()->add( AssetQueueInterface::class, function () {
            return new AssetQueue();
        } );

        $this->getContainer()->add( Assets::class, function () {
            return new Assets(
                $this->getContainer()->get( MediaTypes::class )
            );
        } );
    }
}
