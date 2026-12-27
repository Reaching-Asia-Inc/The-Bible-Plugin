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
                   "Books"                                                                        => _x( "Books", 'reader', 'tbp-bible-reader' ),
                   'Copy'                                                                         => _x( 'Copy', 'reader', 'tbp-bible-reader' ),
                   "Copied successfully."                                                         => _x( "Copied successfully.", 'reader', 'tbp-bible-reader' ),
                   'Language'                                                                     => _x( 'Language', 'reader', 'tbp-bible-reader' ),
                   "Languages"                                                                    => _x( "Languages", 'reader', 'tbp-bible-reader' ),
                   'Link'                                                                         => _x( 'Link', 'reader', 'tbp-bible-reader' ),
                   'Old Testament'                                                                => _x( 'Old Testament', 'reader', 'tbp-bible-reader' ),
                   'Media Types'                                                                  => _x( 'Media Types', 'reader', 'tbp-bible-reader' ),
                   'New Testament'                                                                => _x( 'New Testament', 'reader', 'tbp-bible-reader' ),
                   "Search"                                                                       => _x( "Search", 'reader', 'tbp-bible-reader' ),
                   'Selection'                                                                    => _x( 'Selection', 'reader', 'tbp-bible-reader' ),
                   'Something went wrong. Please try again.'                                      => _x( 'Something went wrong. Please try again.', 'reader', 'tbp-bible-reader' ),
                   'Translation'                                                                  => _x( 'Translation', 'reader', 'tbp-bible-reader' ),
                   "Loading"                                                                      => _x( "Loading", 'reader', 'tbp-bible-reader' ),
                   'Text'                                                                         => _x( 'Text', 'reader', 'tbp-bible-reader' ),
                   'Selected'                                                                     => _x( 'Selected', 'reader', 'tbp-bible-reader' ),
                   'Share'                                                                        => _x( 'Share', 'reader', 'tbp-bible-reader' ),
                   'Previous chapter'                                                             => _x( 'Previous chapter', 'reader', 'tbp-bible-reader' ),
                   'Next chapter'                                                                 => _x( 'Next chapter', 'reader', 'tbp-bible-reader' ),
                   'Full screen'                                                                  => _x( 'Full screen', 'reader', 'tbp-bible-reader' ),

                   //Admin
                   'Note that some bible versions do not support all media types.'                => __( 'Note that some bible versions do not support all media types.', 'tbp-bible-reader' ),
                   'Select the bible language you would like to make available.'                  => __( 'Select the bible language you would like to make available.', 'tbp-bible-reader' ),
                   'Select the bible version you would like to make available for this language.' => __( 'Select the bible version you would like to make available for this language.', 'tbp-bible-reader' ),
                   'Add Language'                                                                 => __( 'Add Language', 'tbp-bible-reader' ),
                   'Default Language?'                                                            => __( 'Default Language?', 'tbp-bible-reader' ),
                   'Make this the default language.'                                              => __( 'Make this the default language.', 'tbp-bible-reader' ),
                   'Bible Version'                                                                => __( 'Bible Version', 'tbp-bible-reader' ),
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
