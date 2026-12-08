<?php

namespace CodeZone\Bible\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\League\Container\Exception\NotFoundException;
use CodeZone\Bible\League\Container\ServiceProvider\AbstractServiceProvider;
use CodeZone\Bible\League\Container\ServiceProvider\BootableServiceProviderInterface;
use CodeZone\Bible\Psr\Container\ContainerExceptionInterface;
use CodeZone\Bible\Settings\BibleBrainsKeyNotice;
use CodeZone\Bible\Settings\BibleBrainsKeysFailingNotice;
use CodeZone\Bible\Settings\Settings;

/**
 * Class SettingsProvider
 *
 * This class is responsible for providing the admin settings services.
 */
class SettingsProvider extends AbstractServiceProvider implements BootableServiceProviderInterface {
    /**
     * Provide the services that this provider is responsible for.
     *
     * @param string $id The ID to check.
     * @return bool Returns true if the given ID is provided, false otherwise.
     */
    public function provides( string $id ): bool
    {
        return in_array( $id, [
            Settings::class,
            BibleBrainsKeyNotice::class,
            BibleBrainsKeysFailingNotice::class,
        ] );
    }

    /**
     * Eager load the admin service
     *
     * @return void
     * @throws NotFoundException|ContainerExceptionInterface
     */
    public function boot(): void
    {
        $this->getContainer()->addShared( Settings::class, function () {
            return new Settings();
        } );
        $this->getContainer()->get( Settings::class );

        if ( is_admin() ) {
            $this->getContainer()->addShared( BibleBrainsKeyNotice::class, function () {
                return new BibleBrainsKeyNotice();
            } );
            $this->getContainer()->get( BibleBrainsKeyNotice::class );

            $this->getContainer()->addShared( BibleBrainsKeysFailingNotice::class, function () {
                return new BibleBrainsKeysFailingNotice();
            } );
            $this->getContainer()->get( BibleBrainsKeysFailingNotice::class );
        }
    }

    /**
     * Register any services provided.
     *
     * This method is responsible for registering any services. It will be called
     * when the service is requested from the container.
     */
    public function register(): void
    {
    }
}
