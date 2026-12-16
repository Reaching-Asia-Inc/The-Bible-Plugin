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

	/**
	 * @test
	 */
	public function paratext_reads_the_direction_of_a_bible_stored_without_one() {
		$dir = sys_get_temp_dir() . '/tbp-direction-' . uniqid();
		mkdir( $dir );
		file_put_contents(
			$dir . '/metadata.xml',
			'<?xml version="1.0" encoding="UTF-8"?><metadata><identification><name>Hebrew</name><abbreviation>HEB</abbreviation></identification>'
			. '<language><iso>heb</iso><name>Hebrew</name><scriptDirection>RTL</scriptDirection></language></metadata>'
		);

		try {
			$normalizer = container()->get( ParatextBibleNormalizer::class );
			$bible      = $normalizer->normalize( [ 'id' => 'HEB', 'name' => 'Hebrew', 'path' => $dir ] );
			$this->assertSame( 'rtl', $bible['alphabet']['direction'] );
		} finally {
			// glob('*') skips dotfiles the normalizer may leave, so list everything.
			foreach ( array_diff( scandir( $dir ) ?: [], [ '.', '..' ] ) as $file ) {
				unlink( $dir . '/' . $file );
			}
			rmdir( $dir );
		}
	}
}
