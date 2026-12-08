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
use CodeZone\Bible\Providers\UpgradeProvider;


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
            UpgradeProvider::class,
        ],
        'paratext' => [
            'uploads_path' => 'bible-plugin/bibles/paratext',
            'dirs' => [
                //dirname( __DIR__ ) . '/tests/fixtures/paratext/KJV',
                //dirname( __DIR__ ) . '/tests/fixtures/paratext/SUS',
            ]
        ]
    ]
]);
