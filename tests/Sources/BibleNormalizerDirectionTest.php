<?php

namespace Tests\Sources;

use CodeZone\Bible\Sources\BibleBrains\Normalizers\BibleBrainsBibleNormalizer;
use CodeZone\Bible\Sources\Paratext\Normalizers\ParatextBibleNormalizer;
use Tests\TestCase;
use function CodeZone\Bible\container;

/**
 * @test
 */
class BibleNormalizerDirectionTest extends TestCase {
	/**
	 * @test
	 */
	public function bible_brains_keeps_the_script_direction() {
		$normalizer = container()->get( BibleBrainsBibleNormalizer::class );

		$rtl = $normalizer->normalize( [ 'abbr' => 'ARBVDV', 'name' => 'Arabic', 'alphabet' => [ 'direction' => 'rtl' ] ] );
		$this->assertSame( 'rtl', $rtl['alphabet']['direction'] );

		$none = $normalizer->normalize( [ 'abbr' => 'ENGKJV', 'name' => 'English' ] );
		$this->assertArrayNotHasKey( 'alphabet', $none );
	}

	/**
	 * @test
	 */
	public function paratext_keeps_the_script_direction() {
		$normalizer = container()->get( ParatextBibleNormalizer::class );

		$rtl = $normalizer->normalize( [ 'id' => 'HEB', 'name' => 'Hebrew', 'direction' => 'rtl' ] );
		$this->assertSame( 'rtl', $rtl['alphabet']['direction'] );

		$none = $normalizer->normalize( [ 'id' => 'KJV', 'name' => 'English', 'direction' => '' ] );
		$this->assertArrayNotHasKey( 'alphabet', $none );
	}
}
