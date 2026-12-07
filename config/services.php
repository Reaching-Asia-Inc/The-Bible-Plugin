<?php

/**
 * @var $config CodeZone\Bible\CodeZone\WPSupport\Config\ConfigInterface
 */

use CodeZone\Bible\Providers\BibleProvider;
use CodeZone\Bible\Providers\SettingsProvider;
use CodeZone\Bible\Providers\BibleBrainsProvider;
use CodeZone\Bible\Providers\ConfigProvider;
use CodeZone\Bible\Providers\FractalProvider;
use CodeZone\Bible\Providers\OptionsProvider;
use CodeZone\Bible\Providers\ParatextProvider;
use CodeZone\Bible\Providers\RequestServiceProvider;
use CodeZone\Bible\Providers\RestApiProvider;
use CodeZone\Bible\Providers\ShortcodeProvider;
use CodeZone\Bible\Providers\TranslationsProvider;
use CodeZone\Bible\Providers\ViewProvider;
use CodeZone\Bible\Providers\AssetProvider;


$config->merge( [
    'services' => [
        'providers' => [
            TranslationsProvider::class,
            OptionsProvider::class,
            ConfigProvider::class,
            FractalProvider::class,
            BibleBrainsProvider::class,
            ParatextProvider::class,
            AssetProvider::class,
            ShortcodeProvider::class,
            ViewProvider::class,
            RestApiProvider::class,
            RequestServiceProvider::class,
            SettingsProvider::class,
        ],
        'paratext' => [
            'uploads_path' => 'bible-plugin/bibles/paratext',
            // Caps on uploaded Bible ZIPs (Extractor, LocalBiblesController).
            // A whole Paratext Bible is typically a few hundred files and
            // well under 50 MB unzipped.
            'limits' => [
                'max_upload_bytes'       => 50 * 1024 * 1024,
                'max_files'              => 1000,
                'max_uncompressed_bytes' => 100 * 1024 * 1024,
                'allowed_extensions'     => [ 'usx', 'usfm', 'sfm', 'xml', 'vrs', 'ldml', 'txt', 'paratext' ],
            ],
            'dirs' => [
                //dirname( __DIR__ ) . '/tests/fixtures/paratext/KJV',
                //dirname( __DIR__ ) . '/tests/fixtures/paratext/SUS',
            ]
        ],
        'tgmpa' => [
            'plugins' => [
                [
                    'name'     => 'Disciple.Tools Dashboard',
                    'slug'     => 'disciple-tools-dashboard',
                    'source'   => 'https://github.com/DiscipleTools/disciple-tools-dashboard/releases/latest/download/disciple-tools-dashboard.zip',
                    'required' => false,
                ],
                [
                    'name'     => 'Disciple.Tools Genmapper',
                    'slug'     => 'disciple-tools-genmapper',
                    'source'   => 'https://github.com/DiscipleTools/disciple-tools-genmapper/releases/latest/download/disciple-tools-genmapper.zip',
                    'required' => true,
                ],
                [
                    'name'     => 'Disciple.Tools Autolink',
                    'slug'     => 'disciple-tools-autolink',
                    'source'   => 'https://github.com/DiscipleTools/disciple-tools-genmapper/releases/latest/download/disciple-tools-autolink.zip',
                    'required' => true,
                ]
            ],
            'config' => [
                'id'           => 'disciple_tools',
                'default_path' => '/partials/plugins/',
                'menu'         => 'tgmpa-install-plugins',
                'parent_slug'  => 'plugins.php',
                'capability'   => 'manage_options',
                'has_notices'  => true,
                'dismissible'  => true,
                'dismiss_msg'  => 'These are recommended plugins to complement your Disciple.Tools system.',
                'is_automatic' => true,
                'message'      => '',
            ],
        ]
    ]
]);
