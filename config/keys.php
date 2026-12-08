<?php

/**
 * Bundled Bible Brains API keys.
 *
 * The shared key pool the plugin falls back to when a site has no key of its
 * own (see BibleBrainsKeys::all()). These keys ship inside a public plugin, so
 * they are public: anyone can read them. They are a fallback, not a secret.
 *
 * The plugin also fetches a rotation list from thebibleplugin.com at most once
 * a day. Keys it lists are added to these, and keys it marks revoked are
 * dropped from both, so a leaked or rate-limited key can be retired without a
 * plugin release. Refresh this list on each release so the fallback stays
 * current for sites that cannot reach thebibleplugin.com.
 *
 * @var $config CodeZone\Bible\CodeZone\WPSupport\Config\ConfigInterface
 */

$config->merge( [
    'bible_brains' => [
        'keys' => [
            'bundled' => [
                '92cac009-0da2-4634-8558-6b9c2bc1a0fd',
                '0550cf3d-9f93-44d9-9a94-f3b5c7942a01',
                '093ab5bb-3fb9-43a6-b26d-dcd68c53effa',
                'd0c0e68a-3392-4864-9319-00b23cd6bbd5',
                '5cb08ea6-0c7a-495f-9a26-a27cf3e696b2',
            ],
            'remote_url' => 'https://thebibleplugin.com/wp-json/bible-plugin/v1/keys',
        ],
    ],
] );
