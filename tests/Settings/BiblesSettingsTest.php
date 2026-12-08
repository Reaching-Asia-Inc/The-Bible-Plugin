<?php

namespace Settings;

use CodeZone\Bible\Settings\LocalBiblesSetting;
use CodeZone\Bible\Sources\Paratext\Paratext;
use Tests\TestCase;
use function CodeZone\Bible\container;

class BiblesSettingsTest extends TestCase
{
    public $service;
    public $test_bibles;
    public $mocked_paratext_instance;
    public $paratext;

    /**
     * Set up the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 1. Create a mock that factory() will return
        $this->mocked_paratext_instance = $this->createMock( Paratext::class );

        // 2. Create a mock Paratext "factory" that returns the mocked instance
        $this->paratext = $this->createMock( Paratext::class );
        $this->paratext->method( 'factory' )->willReturn( $this->mocked_paratext_instance );

        // 3. Inject into the service
        $this->service = container()->get( LocalBiblesSetting::class );

        $this->test_bibles = [
            'KJV' => [
                'id' => 'KJV',
                'name' => 'King James Version',
                'abbreviation' => 'KJV',
                'language' => 'eng',
                'scope' => 'Bible',
                'path' => '/path/to/KJV',
                'added_at' => '2023-01-01 00:00:00'
            ],
            'NIV' => [
                'id' => 'NIV',
                'name' => 'New International Version',
                'abbreviation' => 'NIV',
                'language' => 'eng',
                'scope' => 'Bible',
                'path' => '/path/to/NIV',
                'added_at' => '2023-01-02 00:00:00'
            ]
        ];

        // 4. Start each test from the two test Bibles in real option storage,
        // since save() writes the option directly (with autoload off).
        delete_option( LocalBiblesSetting::option_name() );
        $this->service->save( $this->test_bibles );
    }

    /**
     * The local Bibles as currently stored.
     */
    private function stored_bibles(): array
    {
        return get_option( LocalBiblesSetting::option_name(), [] );
    }

    /**
     * @test
     */
    public function it_can_add_a_new_bible()
    {
        $new_bible = [
            'id' => 'ESV',
            'name' => 'English Standard Version',
            'abbreviation' => 'ESV',
            'language' => 'eng',
            'scope' => 'Bible',
            'path' => '/path/to/esv',
            'added_at' => '2023-01-03 00:00:00'
        ];

        // Add the new bible
        $result = $this->service->add( 'ESV', $new_bible );

        // Verify that the bible was added
        $this->assertTrue( $result );
        $this->assertCount( 3, $this->stored_bibles() );
        $this->assertArrayHasKey( 'ESV', $this->stored_bibles() );
        $this->assertEquals( 'English Standard Version', $this->stored_bibles()['ESV']['name'] );

        // Test adding a bible with an existing key
        $result = $this->service->add( 'ESV', $new_bible );
        $this->assertFalse( $result );
    }

    /**
     * @test
     */
    public function it_can_update_an_existing_bible()
    {
        $updated_data = [
            'name' => 'Updated King James Version',
            'scope' => 'OT'
        ];

        // Update the bible
        $result = $this->service->update( 'KJV', $updated_data );

        // Verify that the bible was updated
        $this->assertTrue( $result );
        $this->assertEquals( 'Updated King James Version', $this->stored_bibles()['KJV']['name'] );
        $this->assertEquals( 'OT', $this->stored_bibles()['KJV']['scope'] );
        $this->assertEquals( 'KJV', $this->stored_bibles()['KJV']['abbreviation'] ); // Unchanged

        // Test updating a non-existent bible
        $result = $this->service->update( 'non_existent', $updated_data );
        $this->assertFalse( $result );
    }

    /**
     * @test
     */
    public function it_can_delete_a_bible()
    {
        // Delete the bible
        $result = $this->service->delete( 'KJV' );

        // Verify that the bible was deleted
        $this->assertTrue( $result );
        $this->assertCount( 1, $this->stored_bibles() );
        $this->assertArrayNotHasKey( 'KJV', $this->stored_bibles() );

        // Test deleting a non-existent bible
        $result = $this->service->delete( 'non_existent' );
        $this->assertFalse( $result );
    }

    /**
     * @test
     */
    public function local_bibles_are_not_autoloaded()
    {
        delete_option( LocalBiblesSetting::option_name() );
        $this->service->save( $this->test_bibles );

        wp_cache_delete( 'alloptions', 'options' );
        $this->assertArrayNotHasKey( LocalBiblesSetting::option_name(), wp_load_alloptions() );
        $this->assertEquals( $this->test_bibles, $this->service->all() );
    }

    /**
     * @test
     */
    public function existing_local_bibles_stop_autoloading_after_the_upgrade()
    {
        delete_option( LocalBiblesSetting::option_name() );
        add_option( LocalBiblesSetting::option_name(), $this->test_bibles, '', true );

        $this->assertTrue( LocalBiblesSetting::disable_autoload() );

        wp_cache_delete( 'alloptions', 'options' );
        $this->assertArrayNotHasKey( LocalBiblesSetting::option_name(), wp_load_alloptions() );
        $this->assertEquals( $this->test_bibles, get_option( LocalBiblesSetting::option_name() ) );
    }
}
