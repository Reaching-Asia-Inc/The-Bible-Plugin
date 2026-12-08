<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Controllers\Settings\AdvancedController;
use CodeZone\Bible\Controllers\Settings\BibleFormController;
use CodeZone\Bible\Controllers\Settings\LocalBiblesController;
use CodeZone\Bible\Controllers\Settings\CustomizationFormController;
use CodeZone\Bible\Controllers\ScriptureController;
use CodeZone\Bible\Controllers\LanguageController;
use CodeZone\Bible\Controllers\MediaTypesController;
use CodeZone\Bible\Controllers\BibleController;
use CodeZone\Bible\Services\PublicAccess;

return [
    // Public GET routes: rate limited per IP, and visitors only get the
    // languages and Bibles enabled in the settings (PublicAccess).
    [
        'method'  => 'GET',
        'route'   => '/languages',
        'callback' => [ LanguageController::class, 'index' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/languages/options',
        'callback' => [ LanguageController::class, 'options' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/languages/(?P<id>[\d]+)',
        'callback' => [ LanguageController::class, 'show' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/bibles',
        'callback' => [ BibleController::class, 'index' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/bibles/options',
        'callback' => [ BibleController::class, 'options' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/bibles/(?P<id>[\w-]+)',
        'callback' => [ BibleController::class, 'show' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/media-types',
        'callback' => [ MediaTypesController::class, 'index' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/media-types/options',
        'callback' => [ MediaTypesController::class, 'options' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'GET',
        'route'   => '/scripture',
        'callback' => [ ScriptureController::class, 'index' ],
        'permission_callback' => [ PublicAccess::class, 'permit' ],
    ],
    [
        'method'  => 'POST',
        'route'   => '/bible-brains/key',
        'callback' => [ AdvancedController::class, 'submit' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method'  => 'POST',
        'route'   => '/bible-brains/key/delete',
        'callback' => [ AdvancedController::class, 'delete' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method'  => 'POST',
        'route'   => '/bible-brains',
        'callback' => [ BibleFormController::class, 'submit' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method'  => 'POST',
        'route'   => '/customization',
        'callback' => [ CustomizationFormController::class, 'submit' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method' => 'POST',
        'route' => '/local-bibles/upload',
        'callback' => [ LocalBiblesController::class, 'upload' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method' => 'POST',
        'route' => '/local-bibles/delete',
        'callback' => [ LocalBiblesController::class, 'delete' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method' => 'POST',
        'route' => '/local-bibles/update',
        'callback' => [ LocalBiblesController::class, 'update' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],
    [
        'method' => 'POST',
        'route' => '/local-bibles/search',
        'callback' => [ LocalBiblesController::class, 'language_search' ],
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ],

];
