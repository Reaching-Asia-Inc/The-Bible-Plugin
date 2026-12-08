<?php

namespace Tests\Settings;

use CodeZone\Bible\Settings\ColorsSetting;
use Tests\TestCase;
use function CodeZone\Bible\container;

/**
 * @group settings
 */
class ColorsSettingTest extends TestCase
{
    /**
     * Test that the ColorsSetting formats colors correctly.
     * @test
     */
    public function it_formats_colors_correctly() {
        $setting = container()->get( ColorsSetting::class );

        // Test with empty input
        $result = $setting->format( null );
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'accent', $result );
        $this->assertArrayHasKey( 'accent_steps', $result );

        // Test with legacy format (indexed array)
        $steps = [ 100 => 'rgb(10, 41, 38)', 600 => '#20877b' ];
        $legacy_colors = [ '#3490dc', $steps ];
        $result = $setting->format( $legacy_colors );
        $this->assertEquals( '#3490dc', $result['accent'] );
        $this->assertEquals( $steps, $result['accent_steps'] );

        // Test with complete input
        $complete_colors = [
            'accent' => '#ff0000',
            'accent_steps' => $steps
        ];
        $result = $setting->format( $complete_colors );
        $this->assertEquals( '#ff0000', $result['accent'] );
        $this->assertEquals( $steps, $result['accent_steps'] );
    }

    /**
     * L7: colors are printed into an inline style attribute, so anything but a
     * plain color falls back to the defaults.
     *
     * @test
     */
    public function it_replaces_invalid_colors_with_the_defaults() {
        $setting  = container()->get( ColorsSetting::class );
        $defaults = $setting->format( null );

        $result = $setting->format( [
            'accent'       => 'red;background:url(https://example.com/x)',
            'accent_steps' => [ 100 => 'rgb(1, 2, 3); color: red' ],
        ] );
        $this->assertEquals( $defaults['accent'], $result['accent'] );
        $this->assertEquals( $defaults['accent_steps'], $result['accent_steps'] );

        $result = $setting->format( [
            'accent'       => '#ff0000',
            'accent_steps' => [ 'x;color:red' => '#ff0000' ],
        ] );
        $this->assertEquals( '#ff0000', $result['accent'] );
        $this->assertEquals( $defaults['accent_steps'], $result['accent_steps'] );

        $this->assertTrue( $setting->is_color( 'rgba(1, 2, 3, 0.5)' ) );
        $this->assertFalse( $setting->is_color( 5 ) );
    }
}
