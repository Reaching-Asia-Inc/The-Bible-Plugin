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
		foreach ( [ 'John', 'John 1', '1 John 3:16', 'Romans 8:28-30', 'Psalm 23', 'Jn. 3:16', 'Génesis 1', '约翰福音 3:16', '5. Mose 6:4', '1. Mose 1:1', '5 Mosebok 6:4', "Cantique d'Anne", 'Song-of Songs 2', 'John&nbsp;3:16', "John\u{00A0}3:16", "اول\u{200C}قرنتیان 1" ] as $valid ) {
			$this->assertTrue( References::is_valid( $valid ), $valid );
		}

		foreach ( [ '', 'x" onfocus="alert(1)" autofocus="', 'John 1<script>', 'John 1&amp;', "John 1'", null, [ 'John' ] ] as $invalid ) {
			$this->assertFalse( References::is_valid( $invalid ), var_export( $invalid, true ) );
		}
	}

	/**
	 * @test
	 */
	public function it_cleans_entities_and_non_breaking_spaces() {
		$this->assertSame( 'John 3:16', References::clean( ' John&nbsp;3:16 ' ) );
		$this->assertSame( 'John 3:16', References::clean( "John\u{00A0}3:16" ) );
	}

	/**
	 * @test
	 */
	public function it_parses_a_reference_with_an_encoded_non_breaking_space() {
		$reference = References::parse_string( 'John&nbsp;3:16' );
		$this->assertEquals( 'JHN', $reference['book'] );
		$this->assertEquals( 3, $reference['chapter'] );
		$this->assertEquals( 16, $reference['verse_start'] );
	}

	/**
	 * @test
	 */
	public function it_maps_philemon_to_its_book_code() {
		$books = new \CodeZone\Bible\Services\Books();
		$this->assertSame( 'PHM', $books->to_code( 'Philemon' ) );
		$this->assertSame( 'PHM', $books->to_code( 'PHI' ) );
		$this->assertSame( 'PHM', $books->to_code( 'PHM' ) );
	}

	/**
	 * @test
	 * @dataProvider numbered_book_codes
	 */
	public function it_can_parse_numbered_book_codes( $input, $book, $chapter, $verse_start, $verse_end ) {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( $input );
		$this->assertEquals( $book, strtoupper( $reference['book'] ) );
		$this->assertEquals( $chapter, $reference['chapter'] );
		$this->assertEquals( $verse_start, $reference['verse_start'] );
		$this->assertEquals( $verse_end, $reference['verse_end'] );
	}

	public function numbered_book_codes(): array {
		return [
			'1SA 1'      => [ '1SA 1', '1SA', 1, null, null ],
			'2TI 3'      => [ '2TI 3', '2TI', 3, null, null ],
			'3JN 1'      => [ '3JN 1', '3JN', 1, null, null ],
			'1CO 13:4-7' => [ '1CO 13:4-7', '1CO', 13, 4, 7 ],
			'1SA1'       => [ '1SA1', '1SA', 1, null, null ],
			'1sa 2'      => [ '1sa 2', '1SA', 2, null, null ],
		];
	}

	/**
	 * @test
	 * @dataProvider compact_numbered_book_names
	 */
	public function it_can_parse_compact_numbered_book_names( $input, $book, $chapter, $verse_start ) {
		$service   = container()->get( References::class );
		$reference = $service::parse_string( $input );
		$this->assertEquals( $book, $reference['book'] );
		$this->assertEquals( $chapter, $reference['chapter'] );
		$this->assertEquals( $verse_start, $reference['verse_start'] );
	}

	public function compact_numbered_book_names(): array {
		return [
			'1John3'      => [ '1John3', '1JN', 3, null ],
			'1John 3'     => [ '1John 3', '1JN', 3, null ],
			'1Peter3:12'  => [ '1Peter3:12', '1PE', 3, 12 ],
			'2Timothy 3'  => [ '2Timothy 3', '2TI', 3, null ],
		];
	}
}
