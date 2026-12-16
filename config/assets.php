<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var $config CodeZone\Bible\CodeZone\WPSupport\Config\ConfigInterface
 */

use CodeZone\Bible\Services\MediaTypes;
use function CodeZone\Bible\api_url;
use function CodeZone\Bible\container;
use function CodeZone\Bible\plugin_path;

$config->merge( [
    'assets' => [
        'allowed_styles' => [
            'bible-plugin',
            'bible-plugin-admin',
        ],
        'allowed_scripts' =>[
            'bible-plugin',
            'bible-plugin-admin',
        ],
        'javascript_global_scope' => 'biblePlugin',
        'javascript_globals' => function () {
           return [
               'translations' => [
                   // Reader
                   "Books"                                                                        => _x( "Books", 'reader', 'scripture-reader' ),
                   'Copy'                                                                         => _x( 'Copy', 'reader', 'scripture-reader' ),
                   "Copied successfully."                                                         => _x( "Copied successfully.", 'reader', 'scripture-reader' ),
                   'Language'                                                                     => _x( 'Language', 'reader', 'scripture-reader' ),
                   "Languages"                                                                    => _x( "Languages", 'reader', 'scripture-reader' ),
                   'Link'                                                                         => _x( 'Link', 'reader', 'scripture-reader' ),
                   'Old Testament'                                                                => _x( 'Old Testament', 'reader', 'scripture-reader' ),
                   'Media Types'                                                                  => _x( 'Media Types', 'reader', 'scripture-reader' ),
                   'New Testament'                                                                => _x( 'New Testament', 'reader', 'scripture-reader' ),
                   "Search"                                                                       => _x( "Search", 'reader', 'scripture-reader' ),
                   'Selection'                                                                    => _x( 'Selection', 'reader', 'scripture-reader' ),
                   'Something went wrong. Please try again.'                                      => _x( 'Something went wrong. Please try again.', 'reader', 'scripture-reader' ),
                   'Translation'                                                                  => _x( 'Translation', 'reader', 'scripture-reader' ),
                   "Loading"                                                                      => _x( "Loading", 'reader', 'scripture-reader' ),
                   'Text'                                                                         => _x( 'Text', 'reader', 'scripture-reader' ),
                   'Selected'                                                                     => _x( 'Selected', 'reader', 'scripture-reader' ),
                   'Share'                                                                        => _x( 'Share', 'reader', 'scripture-reader' ),
                   'Previous chapter'                                                             => _x( 'Previous chapter', 'reader', 'scripture-reader' ),
                   'Next chapter'                                                                 => _x( 'Next chapter', 'reader', 'scripture-reader' ),
                   'Full screen'                                                                  => _x( 'Full screen', 'reader', 'scripture-reader' ),

                   //Admin
                   'Note that some bible versions do not support all media types.'                => __( 'Note that some bible versions do not support all media types.', 'scripture-reader' ),
                   'Select the bible language you would like to make available.'                  => __( 'Select the bible language you would like to make available.', 'scripture-reader' ),
                   'Select the bible version you would like to make available for this language.' => __( 'Select the bible version you would like to make available for this language.', 'scripture-reader' ),
                   'Add Language'                                                                 => __( 'Add Language', 'scripture-reader' ),
                   'Default Language?'                                                            => __( 'Default Language?', 'scripture-reader' ),
                   'Make this the default language.'                                              => __( 'Make this the default language.', 'scripture-reader' ),
                   'Bible Version'                                                                => __( 'Bible Version', 'scripture-reader' ),
               ],
               'apiUrl' => api_url(),
               'enabledLanguages' => container()->get( \CodeZone\Bible\Settings\LanguagesSetting::class )->all(),
               // Only the settings screens send a REST nonce. Public pages make
               // GET requests that need no login, and a nonce cached into a
               // public page goes stale and makes those requests fail for
               // logged-in visitors.
               'nonce' => is_admin() ? wp_create_nonce( 'wp_rest' ) : '',
               'mediaTypes' => container()->get( MediaTypes::class )->all(),
           ];
        },
        'manifest_dir' => plugin_path( '/dist' )
    ]
] );
