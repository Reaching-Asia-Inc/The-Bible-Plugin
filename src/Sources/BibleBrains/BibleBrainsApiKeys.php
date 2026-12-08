<?php

namespace CodeZone\Bible\Sources\BibleBrains;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BibleBrainsApiKeys extends BibleBrainsSource
{
    protected string $endpoint = 'keys';
}
