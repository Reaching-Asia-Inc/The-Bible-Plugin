<?php

namespace CodeZone\Bible\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Can anyone download files from the plugin's uploads folder?
 *
 * Uploaded Bibles are protected by a deny-all .htaccess, which only Apache
 * reads: on nginx (and other servers) they're publicly downloadable unless
 * the site owner adds a rule. To find out, a small probe file with a random
 * token is kept in the folder and fetched over HTTP like a visitor would.
 */
class UploadsExposure
{
    const FOLDER = 'bible-plugin';
    const PROBE_FILE = 'access-check.txt';
    const CACHE_KEY = 'bible_plugin_uploads_public';
    const CACHE_TTL = 12 * HOUR_IN_SECONDS;
    const FAILURE_TTL = HOUR_IN_SECONDS;

    /**
     * Whether the uploads folder is publicly readable. Cached; false when
     * nothing has been uploaded yet or the check can't run.
     *
     * @return bool
     */
    public function is_public(): bool
    {
        $cached = get_transient( self::CACHE_KEY );
        if ( $cached !== false ) {
            return $cached === 'yes';
        }

        // Nothing uploaded yet: nothing to expose. Not cached, so the first
        // upload is checked on the next load instead of after the cache expires.
        if ( ! is_dir( $this->dir() ) ) {
            return false;
        }

        $result = $this->check();
        set_transient( self::CACHE_KEY, $result === null ? 'unknown' : ( $result ? 'yes' : 'no' ), $result === null ? self::FAILURE_TTL : self::CACHE_TTL );

        return $result === true;
    }

    /**
     * The plugin's uploads folder on disk.
     *
     * @return string
     */
    protected function dir(): string
    {
        $uploads = wp_upload_dir( null, false );

        return rtrim( (string) ( $uploads['basedir'] ?? '' ), '/\\' ) . '/' . self::FOLDER;
    }

    /**
     * Forget the cached result, e.g. once the owner says they've added a rule.
     *
     * @return void
     */
    public function forget(): void
    {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * The URL path to deny, e.g. /wp-content/uploads/bible-plugin/.
     *
     * @return string
     */
    public function path(): string
    {
        $uploads = wp_upload_dir( null, false );
        $path = (string) wp_parse_url( (string) ( $uploads['baseurl'] ?? '' ), PHP_URL_PATH );

        return rtrim( $path, '/' ) . '/' . self::FOLDER . '/';
    }

    /**
     * The nginx rule that protects the folder.
     *
     * @return string
     */
    public function nginx_rule(): string
    {
        return 'location ^~ ' . $this->path() . " {\n    deny all;\n}";
    }

    /**
     * Fetch the probe file over HTTP.
     *
     * @return bool|null True when it's publicly readable, false when it's
     *                   blocked, null when the check couldn't be made.
     */
    protected function check(): ?bool
    {
        $uploads = wp_upload_dir( null, false );
        if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
            return null;
        }

        $dir = $this->dir();
        if ( !is_dir( $dir ) ) {
            return false;
        }

        $token = $this->probe_token( $dir );
        if ( $token === null ) {
            return null;
        }

        // A loopback request to this site, like WordPress's own (Site Health,
        // cron): don't verify the certificate by default. Local and internal
        // hosts often use one PHP doesn't trust (cURL error 60), which made
        // the check "unknown" and hid the warning. Only a public token is read.
        $response = wp_remote_get( rtrim( $uploads['baseurl'], '/' ) . '/' . self::FOLDER . '/' . self::PROBE_FILE, [
            'timeout'     => 3,
            'redirection' => 0,
            'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's filter for loopback requests.
        ] );
        if ( is_wp_error( $response ) ) {
            return null;
        }

        // Compare the body too: some hosts answer 200 with a page for any URL.
        return wp_remote_retrieve_response_code( $response ) === 200
            && trim( (string) wp_remote_retrieve_body( $response ) ) === $token;
    }

    /**
     * The probe file's token, creating the file when it's missing.
     *
     * @param string $dir The plugin's uploads folder.
     * @return string|null
     */
    protected function probe_token( string $dir ): ?string
    {
        $file = $dir . '/' . self::PROBE_FILE;
        if ( is_readable( $file ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file the plugin wrote.
            $token = trim( (string) file_get_contents( $file ) );
            if ( $token !== '' ) {
                return $token;
            }
        }

        $token = 'tbp-' . wp_generate_password( 24, false, false );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Same as Extractor::protect_directory().
        return file_put_contents( $file, $token ) !== false ? $token : null;
    }
}
