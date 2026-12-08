<?php

namespace Tests\Settings;

use CodeZone\Bible\Settings\LocalBiblesSetting;
use Tests\TestCase;

/**
 * M5 regression: find() and find_key() must work without PHP 8.4's
 * array_find() / array_find_key().
 *
 * @group settings
 */
class LocalBiblesSettingTest extends TestCase
{
    protected function setting( array $bibles ): LocalBiblesSetting
    {
        $setting = $this->getMockBuilder( LocalBiblesSetting::class )
            ->onlyMethods( [ 'all' ] )
            ->getMock();
        $setting->method( 'all' )->willReturn( $bibles );

        return $setting;
    }

    /** @test */
    public function it_finds_a_bible_by_id()
    {
        $kjv = [ 'id' => 'KJV', 'name' => 'King James' ];
        $setting = $this->setting( [
            'web' => [ 'id' => 'WEB', 'name' => 'World English' ],
            'kjv' => $kjv,
        ] );

        $this->assertSame( $kjv, $setting->find( 'KJV' ) );
        $this->assertSame( 'kjv', $setting->find_key( 'KJV' ) );
    }

    /** @test */
    public function it_returns_null_when_no_bible_matches()
    {
        $setting = $this->setting( [ 'web' => [ 'id' => 'WEB' ] ] );

        $this->assertNull( $setting->find( 'KJV' ) );
        $this->assertNull( $setting->find_key( 'KJV' ) );
    }

    /** @test */
    public function it_handles_no_bibles_and_entries_without_an_id()
    {
        $this->assertNull( $this->setting( [] )->find( 'KJV' ) );
        $this->assertNull( $this->setting( [ 'x' => [ 'name' => 'No id' ] ] )->find_key( 'KJV' ) );
    }

    /** @test */
    public function it_returns_integer_keys_as_strings()
    {
        $setting = $this->setting( [ 0 => [ 'id' => 'KJV' ] ] );

        $this->assertSame( '0', $setting->find_key( 'KJV' ) );
    }
}
