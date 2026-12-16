<?php

namespace CodeZone\Bible\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\League\Container\ServiceProvider\AbstractServiceProvider;
use CodeZone\Bible\League\Container\ServiceProvider\BootableServiceProviderInterface;
use CodeZone\Bible\Services\Extractor;
use CodeZone\Bible\Settings\LocalBiblesSetting;
use CodeZone\Bible\Sources\Paratext\Paratext;
use CodeZone\Bible\Sources\Paratext\ParatextExtractor;
use CodeZone\Bible\Sources\Paratext\ParatextBibles;
use function CodeZone\Bible\config;

/**
 *
 */
class ParatextProvider extends AbstractServiceProvider implements BootableServiceProviderInterface
{
    /**
     * Bump to re-run protect_existing_uploads() on every install.
     */
    const STORAGE_VERSION = 1;
    const STORAGE_VERSION_OPTION = 'bible_plugin_storage_version';

    /**
     * Set while remove_stale_temp_dirs() has run in the last day.
     */
    const TEMP_CLEANUP_TRANSIENT = 'bible_plugin_temp_cleanup';

    /**
     * Registers Paratext services into the container.
     *
     * @return void
     */
    public function register(): void
    {
    }

    /**
     * Check if the service provider provides a specific service.
     *
     * @param string $id The identifier of the service to check for.
     * @return bool Returns true if the service ID is provided, otherwise false.
     */
    public function provides( string $id ): bool
    {
        return in_array($id, [
            ParatextBibles::class,
        ]);
    }

    /**
     * Boots or initializes the necessary components or services for the application.
     *
     * @return void This method does not return a value.
     */
    public function boot(): void
    {
        // Register the USXBiblesSetting service which is the main entry point for Paratext functionality
        $this->container->add(ParatextBibles::class, function () {
            return new ParatextBibles(
                $this->container->get( Paratext::class ),
                $this->container->get( LocalBiblesSetting::class ),
                $this->container->get( ParatextExtractor::class )
            );
        });

        add_action( 'admin_init', [ $this, 'protect_existing_uploads' ] );
        add_action( 'admin_init', [ $this, 'remove_stale_temp_dirs' ] );
    }

    /**
     * Versions before 2.0.4 could leave extraction folders (temp_<uniqid>)
     * behind after a failed upload, and nothing removed them. Clear any older
     * than an hour from the folders uploads are extracted into, at most once
     * a day. (uninstall.php removes the whole uploads/bible-plugin folder.)
     *
     * @return void
     */
    public function remove_stale_temp_dirs(): void
    {
        if ( get_transient( self::TEMP_CLEANUP_TRANSIENT ) ) {
            return;
        }
        set_transient( self::TEMP_CLEANUP_TRANSIENT, time(), DAY_IN_SECONDS );

        $extractor = new Extractor();
        $paratext = trim( (string) config( 'services.paratext.uploads_path' ), '/\\' );
        $folders = array_unique( [
            'bible-plugin',
            $paratext !== '' ? dirname( $paratext ) : 'bible-plugin',
            $paratext !== '' ? $paratext : 'bible-plugin',
        ] );

        foreach ( $folders as $folder ) {
            $extractor->discard_stale_temp_dirs( $extractor->scope_directory( $folder ) );
        }
    }

    /**
     * One-time migration: Bibles uploaded before 2.1 sit in a web-readable
     * uploads folder. Add the deny-all files to it, so they can no longer be
     * fetched directly. New uploads get them
     * when they are extracted (Extractor::extract_to()).
     *
     * @return void
     */
    public function protect_existing_uploads(): void
    {
        if ( (int) get_option( self::STORAGE_VERSION_OPTION, 0 ) >= self::STORAGE_VERSION ) {
            return;
        }

        $extractor = new Extractor();
        $root = $extractor->scope_directory( 'bible-plugin' );

        // The .htaccess applies to every folder below it, so the plugin's
        // root uploads folder and the Bibles folder are enough.
        $bibles = $extractor->scope_directory( (string) config( 'services.paratext.uploads_path' ) );

        // Nothing uploaded yet: new uploads are protected as they are
        // extracted. Otherwise retry on a later request until both deny files
        // could be written.
        if ( is_dir( $root ) ) {
            $ok = $extractor->protect_directory( $root );
            if ( is_dir( $bibles ) ) {
                $ok = $extractor->protect_directory( $bibles ) && $ok;
            }
            if ( ! $ok ) {
                return;
            }
        }

        update_option( self::STORAGE_VERSION_OPTION, self::STORAGE_VERSION, false );
    }
}
