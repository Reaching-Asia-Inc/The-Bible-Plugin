<?php

namespace Tests\Controllers;

use CodeZone\Bible\Controllers\Settings\LocalBiblesController;
use CodeZone\Bible\Requests\Request;
use CodeZone\Bible\Settings\LocalBiblesSetting;
use Tests\TestCase;
use function CodeZone\Bible\config;
use function CodeZone\Bible\container;

/**
 * M7: uploads report what actually happened, and a failed one leaves no
 * temp folders behind.
 *
 * @group controllers
 * @group paratext
 */
class LocalBiblesControllerTest extends TestCase
{
    protected function upload_request( string $file_name, string $binary )
    {
        $request = $this->getMockBuilder( Request::class )
            ->onlyMethods( [ 'all_get' ] )
            ->getMock();
        $request->expects( $this->any() )->method( 'all_get' )->willReturn( [
            'file_name' => $file_name,
            'file_data' => base64_encode( $binary ),
        ] );
        return $request;
    }

    protected function temp_dirs(): array
    {
        $base = rtrim( wp_upload_dir()['basedir'], '/\\' ) . '/' . trim( config( 'services.paratext.uploads_path' ), '/\\' );
        return glob( $base . '/temp_*' ) ?: [];
    }

    /** @test */
    public function a_corrupt_zip_is_reported_as_an_error_and_leaves_no_temp_folder()
    {
        $before = $this->temp_dirs();

        $response = ( new LocalBiblesController() )->upload(
            $this->upload_request( 'bible.zip', "PK\x03\x04" . 'this is not really a zip archive' )
        );

        $this->assertInstanceOf( \WP_Error::class, $response );
        $this->assertSame( 400, $response->get_error_data()['status'] );
        $this->assertSame( $before, $this->temp_dirs() );
    }

    /** @test */
    public function a_file_that_is_not_a_zip_is_refused()
    {
        $response = ( new LocalBiblesController() )->upload(
            $this->upload_request( 'bible.zip', '<?php echo "not a zip";' )
        );

        $this->assertInstanceOf( \WP_Error::class, $response );
        $this->assertSame( 'invalid_type', $response->get_error_code() );
    }

    /** @test */
    public function a_zip_that_is_not_a_bible_is_reported_as_an_error()
    {
        $zip_path = wp_tempnam( 'not-a-bible.zip' );
        $zip = new \ZipArchive();
        $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
        $zip->addFromString( 'notes.txt', 'just some notes' );
        $zip->close();
        $before = $this->temp_dirs();

        $response = ( new LocalBiblesController() )->upload(
            $this->upload_request( 'not-a-bible.zip', file_get_contents( $zip_path ) )
        );
        unlink( $zip_path );

        $this->assertInstanceOf( \WP_Error::class, $response );
        $this->assertSame( $before, $this->temp_dirs() );
    }

    /** @test */
    public function a_good_upload_succeeds()
    {
        $before = $this->temp_dirs();

        $response = ( new LocalBiblesController() )->upload(
            $this->upload_request( 'paratext.zip', file_get_contents( dirname( __DIR__ ) . '/fixtures/paratext.zip' ) )
        );

        $this->assertIsArray( $response );
        $this->assertTrue( $response['success'] );
        $this->assertNotEmpty( $response['bibles'] );
        $this->assertSame( $before, $this->temp_dirs() );

        // Tidy up the installed Bible.
        $setting = container()->get( LocalBiblesSetting::class );
        foreach ( (array) $setting->all() as $bible ) {
            if ( isset( $bible['id'] ) ) {
                $setting->delete( $bible['id'] );
            }
        }
    }
}
