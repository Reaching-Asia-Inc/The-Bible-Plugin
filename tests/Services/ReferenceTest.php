<?php

namespace Services;

use CodeZone\Bible\Services\References;
use Tests\TestCase;
use function CodeZone\Bible\container;

/**
 * @group controllers
 * @group services
 */
class ReferenceTest extends TestCase {
	/**
	 * @test
	 */
	public function it_can_parse_book_only() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( 'John' );
		$this->assertEquals( 'JHN', $reference['book'] );
		$this->assertEquals( 1, $reference['chapter'] );
		$this->assertEquals( null, $reference['verse_start'] );
		$this->assertEquals( null, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_parse_chapter_only() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( 'John 3' );
		$this->assertEquals( 'JHN', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( null, $reference['verse_start'] );
		$this->assertEquals( null, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_verse_only() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( 'John 3:16' );
		$this->assertEquals( 'JHN', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( 16, $reference['verse_start'] );
		$this->assertEquals( 16, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_parse_verse_range() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( 'John 3:16-18' );
		$this->assertEquals( 'JHN', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( 16, $reference['verse_start'] );
		$this->assertEquals( 18, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_parse_books_with_number_and_chapter() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( '1 Peter 3' );
		$this->assertEquals( '1PE', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( null, $reference['verse_start'] );
		$this->assertEquals( null, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_parse_books_with_number() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( '1 Peter 3:12' );
		$this->assertEquals( '1PE', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( 12, $reference['verse_start'] );
		$this->assertEquals( 12, $reference['verse_end'] );
	}

	/**
	 * @test
	 */
	public function it_can_parse_books_with_number_and_verse_range() {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( '1 Peter 3:12-13' );
		$this->assertEquals( '1PE', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( 12, $reference['verse_start'] );
		$this->assertEquals( 13, $reference['verse_end'] );
	}
	/**
	 * @test
	 */
	public function it_validates_references() {
		foreach ( [ 'John', 'John 1', '1 John 3:16', 'Romans 8:28-30', 'Psalm 23', 'Jn. 3:16', 'Génesis 1', '约翰福音 3:16', '5. Mose 6:4', '1. Mose 1:1', '5 Mosebok 6:4', "Cantique d'Anne", 'Song-of Songs 2' ] as $valid ) {
			$this->assertTrue( References::is_valid( $valid ), $valid );
		}

		foreach ( [ '', 'x" onfocus="alert(1)" autofocus="', 'John 1<script>', 'John 1&amp;', "John 1'", null, [ 'John' ] ] as $invalid ) {
			$this->assertFalse( References::is_valid( $invalid ), var_export( $invalid, true ) );
		}
	}
}
