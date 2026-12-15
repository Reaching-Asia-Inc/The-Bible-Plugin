<?php

namespace Tests\Services;

use CodeZone\Bible\Services\Scripture;
use Tests\TestCase;
use function CodeZone\Bible\container;

/**
 * @group services
 * @group scriptures
 */
class ScriptureTest extends TestCase {
	/**
	 * @test
     * @group debug
	 */
	public function it_can_query_by_reference() {
		$scripture = container()->get( Scripture::class );
		$result    = $scripture->by_reference( "John 3:16" );
		$this->assertEquals( 1, count( $result['media']['text']['content'] ) );
		foreach ( $result['media']['text']['content'] as $verse ) {
			$this->assertEquals( $verse['book_id'], 'JHN' );
		}
	}

	/**
	 * A fresh install has no saved languages: the config's default language
	 * (English, ESV) must still show scripture without any setup.
	 *
	 * @test
	 */
	public function it_shows_scripture_on_a_fresh_install() {
		delete_option( 'bible_plugin_languages' );

		$result = container()->get( Scripture::class )->by_reference( "John 3:16" );

		$this->assertEquals( 'ENGESV', $result['bible']['abbr'] ?? null );
		$this->assertEquals( 1, count( $result['media']['text']['content'] ) );
	}

	/**
	 * @test
	 */
	public function it_can_query_by_language() {
		$scripture = container()->get( Scripture::class );
		$result    = $scripture->by_reference( "John 3:16", [
			"language" => 5160
		] );
		$this->assertEquals( 1, count( $result['media']['text']['content'] ) );
		foreach ( $result['media']['text']['content'] as $verse ) {
			$this->assertEquals( $verse['book_id'], 'JHN' );
		}
	}

	/**
	 * @test
	 */
	public function it_can_query_by_bible() {
		$scripture = container()->get( Scripture::class );
		$result    = $scripture->by_reference( "Haggai 1:1-5", [
			"bible" => "DEUD05"
		] );
		$this->assertEquals( 5, count( $result['media']['text']['content'] ) );
		$this->assertStringContainsString( "zweiten", $result['media']['text']['content'][0]['verse_text'] );
		foreach ( $result['media']['text']['content'] as $verse ) {
			$this->assertEquals( $verse['book_id'], 'HAG' );
		}
	}
}
