<?php

namespace CodeZone\Bible\Services;

use ZipArchive;

class Extractor
{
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

            $temp_dir = $base_dir . '/temp_' . uniqid( '', true );
            if ( !file_exists( $temp_dir ) && !wp_mkdir_p( $temp_dir ) ) {
                return false;
            }

            if ( !$zip->extractTo( $temp_dir ) ) {
                $this->recursive_remove_directory( $temp_dir );
                return false;
            }

            $safe_folder_name = $folder_name ? self::sanitize_folder_name( $folder_name ) : null;
            if ( $folder_name && !$safe_folder_name ) {
                $this->recursive_remove_directory( $temp_dir );
                return false;
            }

            if ( $safe_folder_name ) {
                $output_directory = $this->move( $temp_dir, $base_dir . '/' . $safe_folder_name );
            } else {
                $output_directory = $temp_dir;
            }

            return $output_directory;
        } finally {
            $zip->close();
        }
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
            } elseif ( !unlink( $path ) ) {
                    error_log( "Failed to delete file: $path" );
                    return false;
            }
        }

        if ( !rmdir( $dir ) ) {
            error_log( "Failed to remove directory: $dir" );
            return false;
        }

        return true;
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
     * Remove a directory this plugin extracted, refusing anything outside the
     * uploads directory.
     *
     * @param string $dir The directory to remove.
     *
     * @return bool True when it was removed.
     */
    public function discard( string $dir ): bool
    {
        $uploads_dir = wp_upload_dir();
        $base = rtrim( $uploads_dir['basedir'], '/\\' );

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

        // No ".." anywhere in the destination, before it is created.
        if ( preg_match( '#(^|[/\\\\])\.\.([/\\\\]|$)#', $to_norm ) ) {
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

        if ( !rename( $from_norm, $to_norm ) ) {
            throw new \RuntimeException( 'Failed to move directory' );
        }

        $local_files = new FileFinder( $to_norm );
        $local_files->write_manifest();

        return $to_norm;
    }
}
