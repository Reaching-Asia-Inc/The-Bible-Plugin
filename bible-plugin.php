<?php
/**
 * Plugin Name: The Bible Plugin
 * Plugin URI: https://github.com/Reaching-Asia-Inc/The-Bible-Plugin
 * Description: A bible plugin for WordPress.
 * Text Domain: bible-plugin
 * Domain Path: /languages
 * Version: 2.0.3
 * Author: Reaching Asia
 * Author URI: https://reachingasia.com
 * GitHub Plugin URI: https://github.com/Reaching-Asia-Inc/The-Bible-Plugin
 * Requires at least: 4.7.0
 * Requires PHP: 7.4
 * (Requires 4.7+ because of the integration of the REST API at 4.7 and the security requirements of this milestone version.)
 * Tested up to: 5.6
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

require_once plugin_dir_path( __FILE__ ) . 'includes/class-tgm-plugin-activation.php';
require_once plugin_dir_path( __FILE__ ) . 'vendor-scoped/scoper-autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'vendor-scoped/autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';
require_once plugin_dir_path( __FILE__ ) . 'src/helpers.php';

$container = ContainerFactory::singleton();

require_once plugin_dir_path( __FILE__ ) . 'src/helpers.php';

$container->get( ErrorHandler::class );


// Add any services providers required to init the plugin

foreach ( $boot_providers as $provider ) {
    $container->addServiceProvider( $container->get( $provider ) );
}

// Init the plugin
$dt_plugin = $container->get( Plugin::class );
$dt_plugin->init();
