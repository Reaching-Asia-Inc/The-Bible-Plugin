<?php
/**
 * Plugin Name: The Bible Plugin
 * Plugin URI: https://github.com/Reaching-Asia-Inc/The-Bible-Plugin
 * Description: A bible plugin for WordPress.
 * Text Domain: scripture-reader
 * Domain Path: /languages
 * Version: 2.0.4
 * Author: Reaching Asia
 * Author URI: https://reachingasia.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * GitHub Plugin URI: https://github.com/Reaching-Asia-Inc/The-Bible-Plugin
 * Requires at least: 6.3
 * Requires PHP: 7.4
 */

use CodeZone\Bible\Dotenv\Dotenv;
use CodeZone\Bible\Plugin;
use CodeZone\Bible\Providers\ConfigProvider;
use CodeZone\Bible\CodeZone\WPSupport\Container\ContainerFactory;
use CodeZone\Bible\Providers\PluginProvider;
use CodeZone\Bible\Services\ErrorHandler;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Another copy of the plugin (e.g. the GitHub release in bible-plugin/) already
// declared these classes: loading them again would be a fatal error. See
// src/other-copies.php.
require_once __DIR__ . '/src/other-copies.php';
$bible_plugin_loaded_copy = bible_plugin_loaded_copy( __FILE__ );
if ( $bible_plugin_loaded_copy !== null ) {
    bible_plugin_defer_to_loaded_copy( __FILE__, $bible_plugin_loaded_copy );
    return;
}
bible_plugin_notice_inactive_copies( __FILE__ );

$boot_providers = [
    ConfigProvider::class,
    PluginProvider::class
];

// A .env file is a development convenience only: it's never loaded on a production site, and the WordPress.org
// build leaves the Dotenv library out (see .distignore).
$bible_plugin_is_dev = getenv( 'APP_ENV' ) === 'testing'
    || ( function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), [ 'local', 'development' ], true ) );
if ( $bible_plugin_is_dev
    && file_exists( plugin_dir_path( __FILE__ ) . '/.env' )
    && is_file( __DIR__ . '/vendor-scoped/vlucas/phpdotenv/src/Dotenv.php' ) ) {
    $dotenv = Dotenv::createImmutable( __DIR__ );
    $dotenv->load();
}
require plugin_dir_path( __FILE__ ) . '/src/Services/ErrorHandler.php';

new ErrorHandler();

require_once plugin_dir_path( __FILE__ ) . 'vendor-scoped/scoper-autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'vendor-scoped/autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'src/helpers.php';

$container = ContainerFactory::singleton();

$container->get( ErrorHandler::class );


// Add any services providers required to init the plugin

foreach ( $boot_providers as $provider ) {
    $container->addServiceProvider( $container->get( $provider ) );
}

// Init the plugin
$tbp_plugin = $container->get( Plugin::class );
$tbp_plugin->init();
