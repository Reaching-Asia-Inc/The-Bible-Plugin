<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Exceptions\BiblePluginException;
use ZipArchive;
use function CodeZone\Bible\config;

class Extractor
{
    /**
     * File types a Bible upload may put on disk. Anything else in the archive
     * (scripts, executables, images, ...) is skipped.
     */
    const DEFAULT_ALLOWED_EXTENSIONS = [ 'usx', 'usfm', 'sfm', 'xml', 'vrs', 'ldml', 'txt', 'paratext' ];

    /**
     * Defaults for the extraction caps; config/services.php
     * (services.paratext.limits) overrides them.
     */
    const DEFAULT_MAX_FILES = 1000;
    const DEFAULT_MAX_UNCOMPRESSED_BYTES = 104857600; // 100 MB

    /**
     * Files that stop the web server from serving the Bible folders directly;
     * text is only read by the plugin and served through its REST API.
     */
    const DENY_ALL_HTACCESS = "# Bible Plugin: uploaded Bibles are served through the plugin, not directly.\n"
        . "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
    const SILENT_INDEX = "<?php\n// Silence is golden.\n";

    public function extract( string $path_to_zip ) {
        return $this->extract_to( $path_to_zip );
    }
    public function extract_to( string $path_to_zip, string $to_dir = 'bible-plugin', $folder_name = null )
    {
        if ( !file_exists( $path_to_zip ) ) {
            return false;
        }

        $zip = new ZipArchive();
        $result = $zip->open( $path_to_zip );
        if ( $result !== true ) {
            return false;
        }

        try {
            $base_dir = $this->scope_directory( $to_dir );
            if ( !file_exists( $base_dir ) && !wp_mkdir_p( $base_dir ) ) {
                return false;
            }
            $this->protect_directory( $this->scope_directory( strtok( trim( $to_dir, '/\\' ), '/\\' ) ) );
            $this->protect_directory( $base_dir );

            $temp_dir = $base_dir . '/temp_' . uniqid( '', true );
            if ( !file_exists( $temp_dir ) && !wp_mkdir_p( $temp_dir ) ) {
                return false;
            }

            // The temp folder is removed on every path that doesn't hand it
            // (or the folder it was moved to) back to the caller.
            $output_directory = false;
            try {
                $this->extract_allowed_entries( $zip, $temp_dir );

                $safe_folder_name = $folder_name ? self::sanitize_folder_name( $folder_name ) : null;
                if ( $folder_name && !$safe_folder_name ) {
                    return false;
                }

                $output_directory = $safe_folder_name
                    ? $this->move( $temp_dir, $base_dir . '/' . $safe_folder_name )
                    : $temp_dir;

                return $output_directory;
            } finally {
                if ( $output_directory !== $temp_dir && is_dir( $temp_dir ) ) {
                    $this->recursive_remove_directory( $temp_dir );
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Extract only the entries a Bible needs, one at a time, within the
     * file-count and size caps.
     *
     * Each entry's name is checked (no absolute paths, no "..", an allowed
     * extension) and its bytes are streamed and counted as they are written,
     * so an archive that under-reports its sizes is still stopped at the cap.
     *
     * @param ZipArchive $zip      The open archive.
     * @param string     $temp_dir The directory to extract into.
     *
     * @return int The number of files extracted.
     *
     * @throws BiblePluginException When the archive is over a cap or can't be read.
     */
    protected function extract_allowed_entries( ZipArchive $zip, string $temp_dir ): int
    {
        $limits = $this->limits();
        $files = 0;
        $declared = 0; // sizes the archive claims
        $written = 0;  // bytes actually written

        for ( $index = 0, $count = $zip->count(); $index < $count; $index++ ) {
            $stat = $zip->statIndex( $index );
            if ( $stat === false ) {
                throw new BiblePluginException( 'The ZIP file could not be read.' );
            }

            $name = $this->safe_entry_name( (string) $stat['name'] );
            if ( $name === null ) {
                continue;
            }

            $files++;
            if ( $files > $limits['max_files'] ) {
                throw new BiblePluginException(
                    esc_html( sprintf( 'The ZIP file has more than %d Bible files. Upload a single Bible.', $limits['max_files'] ) )
                );
            }

            // Fail fast on what the archive declares, before writing anything.
            $declared += (int) $stat['size'];
            if ( $declared > $limits['max_uncompressed_bytes'] ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- too_large() escapes its message.
                throw $this->too_large( $limits['max_uncompressed_bytes'] );
            }

            $target = $temp_dir . '/' . $name;
            $target_dir = dirname( $target );
            if ( !is_dir( $target_dir ) && !wp_mkdir_p( $target_dir ) ) {
                throw new BiblePluginException( 'Could not create a folder for the uploaded Bible.' );
            }

            $written = $this->stream_entry( $zip, $index, $target, $written, $limits['max_uncompressed_bytes'] );
        }

        return $files;
    }

    /**
     * Copy one entry to $target, counting bytes against the cap.
     *
     * @return int The running total of bytes written, including this entry.
     */
    protected function stream_entry( ZipArchive $zip, int $index, string $target, int $total, int $max_bytes ): int
    {
        $in = $zip->getStream( $zip->getNameIndex( $index ) );
        if ( !$in ) {
            throw new BiblePluginException( 'The ZIP file could not be read.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $out = fopen( $target, 'wb' );
        if ( !$out ) {
            fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            throw new BiblePluginException( 'Could not write the uploaded Bible.' );
        }

        try {
            while ( !feof( $in ) ) {
                $chunk = fread( $in, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
                if ( $chunk === false ) {
                    throw new BiblePluginException( 'The ZIP file could not be read.' );
                }
                $total += strlen( $chunk );
                if ( $total > $max_bytes ) {
                    throw $this->too_large( $max_bytes );
                }
                fwrite( $out, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            }
        } finally {
            fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        }

        return $total;
    }

    /**
     * The entry's relative path if it is an allowed Bible file, else null.
     * Directories, absolute paths, ".." segments, macOS resource forks
     * and disallowed extensions are all refused.
     */
    public function safe_entry_name( string $name ): ?string
    {
        $name = str_replace( '\\', '/', $name );
        if ( $name === '' || substr( $name, -1 ) === '/' || $name[0] === '/' || preg_match( '#^[A-Za-z]:#', $name ) ) {
            return null;
        }

        // Drop "." and empty segments ("./GEN.usx", "a//b.usx"): some zip tools
        // write them, and they point nowhere new. ".." is still refused.
        $segments = array_values( array_filter( explode( '/', $name ), function ( $segment ) {
            return $segment !== '' && $segment !== '.';
        } ) );
        if ( empty( $segments ) ) {
            return null;
        }
        foreach ( $segments as $segment ) {
            if ( $segment === '..' || $segment === '__MACOSX' || strpos( $segment, "\0" ) !== false ) {
                return null;
            }
        }

        $basename = end( $segments );
        if ( $basename[0] === '.' ) {
            return null;
        }

        $extension = strtolower( pathinfo( $basename, PATHINFO_EXTENSION ) );
        if ( !in_array( $extension, $this->allowed_extensions(), true ) ) {
            return null;
        }

        return implode( '/', $segments );
    }

    /**
     * @return string[] Lower-case extensions a Bible upload may contain.
     */
    public function allowed_extensions(): array
    {
        $configured = $this->config_value( 'services.paratext.limits.allowed_extensions' );
        return is_array( $configured ) && $configured ? array_map( 'strtolower', $configured ) : self::DEFAULT_ALLOWED_EXTENSIONS;
    }

    /**
     * @return array{max_files: int, max_uncompressed_bytes: int}
     */
    public function limits(): array
    {
        $max_files = (int) $this->config_value( 'services.paratext.limits.max_files' );
        $max_bytes = (int) $this->config_value( 'services.paratext.limits.max_uncompressed_bytes' );

        return [
            'max_files' => $max_files > 0 ? $max_files : self::DEFAULT_MAX_FILES,
            'max_uncompressed_bytes' => $max_bytes > 0 ? $max_bytes : self::DEFAULT_MAX_UNCOMPRESSED_BYTES,
        ];
    }

    /**
     * A config value, or null when the config isn't available (e.g. in a
     * unit test without the container).
     */
    protected function config_value( string $key )
    {
        try {
            return function_exists( 'CodeZone\\Bible\\config' ) ? config( $key ) : null;
        } catch ( \Throwable $e ) {
            return null;
        }
    }

    protected function too_large( int $max_bytes ): BiblePluginException
    {
        return new BiblePluginException(
            esc_html( sprintf( 'The ZIP file is too large once unzipped (over %d MB). Upload a single Bible.', (int) ceil( $max_bytes / 1048576 ) ) )
        );
    }

    /**
     * Stop the web server from listing or serving a folder: a deny-all
     * .htaccess (Apache) and an empty index.php. Existing files are left as
     * they are.
     *
     * Nginx ignores .htaccess; there, the folder needs a deny rule in the
     * server config (see README.md, "Uploaded Bibles").
     *
     * @return bool True when both files are in place.
     */
    public function protect_directory( string $dir ): bool
    {
        if ( !is_dir( $dir ) ) {
            return false;
        }

        $ok = true;
        foreach ( [ '.htaccess' => self::DENY_ALL_HTACCESS, 'index.php' => self::SILENT_INDEX ] as $file => $contents ) {
            $path = rtrim( $dir, '/\\' ) . '/' . $file;
            if ( !file_exists( $path ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                $ok = ( file_put_contents( $path, $contents ) !== false ) && $ok;
            }
        }

        return $ok;
    }

    protected function recursive_remove_directory( string $dir ): bool
    {
        if ( !is_dir( $dir ) ) {
            return false;
        }

        $files = array_diff( scandir( $dir ), [ '.', '..' ] );
        foreach ( $files as $file ) {
            $path = $dir . '/' . $file;
            if ( is_dir( $path ) ) {
                $this->recursive_remove_directory( $path );
            } else {
                wp_delete_file( $path );
                if ( file_exists( $path ) ) {
                    $this->log( "Failed to delete file: $path" );
                    return false;
                }
            }
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes the plugin's own temp folder under uploads; WP_Filesystem can need FTP credentials a REST request can't ask for.
        if ( !rmdir( $dir ) ) {
            $this->log( "Failed to remove directory: $dir" );
            return false;
        }

        return true;
    }

    /**
     * Log a cleanup failure, only when the site has debug logging turned on.
     *
     * @param string $message The message.
     *
     * @return void
     */
    protected function log( string $message ): void
    {
        if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG_LOG on.
            error_log( '[bible-plugin] ' . $message );
        }
    }

    public function scope_directory( $dir ): string {
        $uploads_dir = wp_upload_dir();
        return rtrim( $uploads_dir['basedir'], '/\\' ) . '/' . trim( $dir, '/\\' );
    }

    /**
     * Reduce a folder name taken from untrusted input (Paratext metadata, an
     * uploaded file's name) to a single safe path segment: letters, digits,
     * underscores and hyphens, 1-64 characters. Returns null when nothing
     * usable is left, so "../../../2025", "." and ".." are all refused.
     *
     * @param mixed $name The candidate folder name.
     *
     * @return string|null The safe folder name, or null.
     */
    public static function sanitize_folder_name( $name ): ?string
    {
        if ( !is_string( $name ) ) {
            return null;
        }

        // Re-apply until the result stops changing, so the output is always a
        // fixed point: sanitizing a name this function returned gives it back.
        for ( $pass = 0; $pass < 5; $pass++ ) {
            $previous = $name;
            $name = sanitize_file_name( $name );
            $name = preg_replace( '/[^A-Za-z0-9_-]+/', '-', $name );
            $name = preg_replace( '/-{2,}/', '-', (string) $name );
            $name = trim( (string) $name, '-_' );
            $name = substr( $name, 0, 64 );
            $name = rtrim( $name, '-_' );

            if ( $name === $previous ) {
                return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $name ) ? $name : null;
            }
        }

        return null;
    }

    /**
     * Whether $path is $base itself or inside it, compared as canonical paths
     * with a trailing separator so that a sibling such as "uploads-old" does
     * not pass for "uploads".
     */
    protected function is_within( string $path, string $base ): bool
    {
        $real_path = realpath( $path );
        $real_base = realpath( $base );

        if ( $real_path === false || $real_base === false ) {
            return false;
        }

        $real_path = rtrim( $real_path, '/\\' ) . DIRECTORY_SEPARATOR;
        $real_base = rtrim( $real_base, '/\\' ) . DIRECTORY_SEPARATOR;

        return strpos( $real_path, $real_base ) === 0;
    }

    /**
     * The first of $path, $path-2, $path-3, ... that doesn't exist yet.
     */
    protected function unique_path( string $path ): string
    {
        $candidate = $path;
        $suffix = 2;

        while ( file_exists( $candidate ) ) {
            $candidate = $path . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Remove extraction folders (temp_<uniqid>) left in $dir by versions that
     * didn't clean up after a failed or interrupted upload. Only folders
     * older than $max_age are removed, so an upload in progress is left
     * alone, and each goes through discard() with $dir as the base.
     *
     * @param string $dir     A folder extract_to() extracts into.
     * @param int    $max_age Seconds since the folder was last modified.
     *
     * @return int How many folders were removed.
     */
    public function discard_stale_temp_dirs( string $dir, int $max_age = HOUR_IN_SECONDS ): int
    {
        if ( !is_dir( $dir ) ) {
            return 0;
        }

        $removed = 0;
        $cutoff = time() - $max_age;
        foreach ( (array) scandir( $dir ) as $name ) {
            // extract_to() names them 'temp_' . uniqid( '', true ).
            if ( !preg_match( '/^temp_[0-9a-f]{13}([0-9]\.[0-9]{8})?$/', (string) $name ) ) {
                continue;
            }
            $path = rtrim( $dir, '/\\' ) . '/' . $name;
            if ( !is_dir( $path ) || is_link( $path ) ) {
                continue;
            }
            $modified = filemtime( $path );
            if ( $modified === false || $modified > $cutoff ) {
                continue;
            }
            if ( $this->discard( $path, $dir ) ) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Remove a directory this plugin extracted, refusing anything outside the
     * uploads directory (or outside $base, when given) and $base itself.
     *
     * @param string      $dir  The directory to remove.
     * @param string|null $base The folder $dir must be inside; defaults to uploads.
     *
     * @return bool True when it was removed.
     */
    public function discard( string $dir, ?string $base = null ): bool
    {
        if ( $base === null ) {
            $uploads_dir = wp_upload_dir();
            $base = $uploads_dir['basedir'];
        }
        $base = rtrim( $base, '/\\' );

        if ( !$this->is_within( $dir, $base ) || realpath( $dir ) === realpath( $base ) ) {
            return false;
        }

        return $this->recursive_remove_directory( $dir );
    }

    /**
     * Move an extracted directory into place under the uploads directory.
     *
     * The destination's last segment must be a safe folder name (see
     * sanitize_folder_name()), both ends must resolve inside uploads, and an
     * existing directory is never removed or overwritten: a numeric suffix is
     * added instead.
     *
     * @param string $from The extracted directory.
     * @param string $to   The desired destination.
     *
     * @return string The directory the files ended up in.
     */
    public function move( $from, $to ): string {
        $uploads_dir = wp_upload_dir();
        $base = rtrim( $uploads_dir['basedir'], "/\\" );

        // Only scope if the path is not already under uploads base
        $from_norm = $from;
        if ( strpos( $from_norm, $base . '/' ) !== 0 ) {
            $from_norm = $this->scope_directory( $from_norm );
        }

        $to_norm = rtrim( $to, '/\\' );
        if ( strpos( $to_norm, $base . '/' ) !== 0 ) {
            $to_norm = $this->scope_directory( $to_norm );
        }

        $folder_name = basename( $to_norm );
        if ( !preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $folder_name ) ) {
            throw new \InvalidArgumentException( 'Invalid destination folder name' );
        }

        // No ".." anywhere in the destination below uploads, before it is
        // created. The uploads base itself may legitimately contain ".."
        // (e.g. WP_CONTENT_DIR defined as __DIR__ . '/../content').
        if ( preg_match( '#(^|[/\\\\])\.\.([/\\\\]|$)#', substr( $to_norm, strlen( $base ) ) ) ) {
            throw new \InvalidArgumentException( 'Path outside allowed scope' );
        }

        if ( !$this->is_within( $from_norm, $base ) ) {
            throw new \InvalidArgumentException( 'Path outside allowed scope' );
        }

        $to_parent = dirname( $to_norm );
        if ( !is_dir( $to_parent ) && !wp_mkdir_p( $to_parent ) ) {
            throw new \RuntimeException( 'Failed to create destination directory' );
        }

        if ( !$this->is_within( $to_parent, $base ) ) {
            throw new \InvalidArgumentException( 'Path outside allowed scope' );
        }

        // Never delete or overwrite something that is already there.
        $to_norm = $this->unique_path( $to_norm );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moves the plugin's own extracted folder within uploads; WP_Filesystem can need FTP credentials a REST request can't ask for.
        if ( !rename( $from_norm, $to_norm ) ) {
            throw new \RuntimeException( 'Failed to move directory' );
        }

        $local_files = new FileFinder( $to_norm );
        $local_files->write_manifest();

        return $to_norm;
    }
}
