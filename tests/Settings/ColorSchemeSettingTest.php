<?php

namespace Tests\Settings;

use CodeZone\Bible\Settings\ColorSchemeSetting;
use Tests\TestCase;
use function CodeZone\Bible\container;

/**
 * @group settings
 */
class ColorSchemeSettingTest extends TestCase
{
    /**
     * L7: only known color schemes are saved; anything else becomes the default.
     *
     * @test
     */
    public function it_only_saves_known_color_schemes() {
        $setting = container()->get( ColorSchemeSetting::class );

        $setting->save( 'dark' );
        $this->assertEquals( 'dark', $setting->get() );

        $setting->save( 'dark" onmouseover="alert(1)' );
        $this->assertEquals( 'light', $setting->get() );
    }
}
