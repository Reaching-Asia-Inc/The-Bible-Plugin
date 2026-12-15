<?php
/**
 * BibleBrainsKeysFailingNotice Class
 */

namespace CodeZone\Bible\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Services\BibleBrainsKeys;
use function CodeZone\Bible\container;

/**
 * Class BibleBrainsKeysFailingNotice
 *
 * Tells site admins when Bible Brains has rejected every available API key,
 * so Scripture can't load, and links them to the key settings tab. It clears
 * by itself as soon as a key works again. Admins can dismiss it; a dismissal
 * lasts until the keys recover and then fail again.
 */
class BibleBrainsKeysFailingNotice
{
    const DISMISS_ACTION = 'bible_plugin_dismiss_bible_brains_keys_failing_notice';
    const USER_META_KEY = 'bible_plugin_dismissed_bible_brains_keys_failing_notice';

    /**
     * Register the hooks.
     */
    public function __construct()
    {
        add_action( 'admin_notices', [ $this, 'render' ] );
        add_action( 'admin_post_' . self::DISMISS_ACTION, [ $this, 'dismiss' ] );
    }

    /**
     * The keys service.
     *
     * @return BibleBrainsKeys
     */
    protected function keys(): BibleBrainsKeys
    {
        return container()->get( BibleBrainsKeys::class );
    }

    /**
     * Whether the notice should show for the current user.
     *
     * @return bool
     */
    public function should_show(): bool
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $since = $this->keys()->failing_since();
        if ( $since === false ) {
            return false;
        }

        return (int) get_user_meta( get_current_user_id(), self::USER_META_KEY, true ) !== $since;
    }

    /**
     * Output the admin notice.
     *
     * @return void
     */
    public function render(): void
    {
        if ( current_user_can( 'manage_options' ) && ! $this->keys()->has_any_key() ) {
            $this->render_no_keys();
            return;
        }

        if ( ! $this->should_show() ) {
            return;
        }

        $settings_url = admin_url( 'admin.php?page=bible-plugin&tab=advanced' );
        $dismiss_url = wp_nonce_url(
            add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
            self::DISMISS_ACTION
        );
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e( 'The Bible Plugin: Scripture can\'t load right now', 'scripture-reader' ); ?></strong>
            </p>
            <p>
                <?php esc_html_e( 'Bible Brains has rejected every API key available to your site, so Scripture won\'t load until a key works. Check your key, or add one of your own, in the plugin settings. This notice goes away by itself once a key works again.', 'scripture-reader' ); ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Check your API key', 'scripture-reader' ); ?></a>
                <a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left: 8px;"><?php esc_html_e( 'Dismiss', 'scripture-reader' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Output the notice for a site with no key at all: no key of its own and
     * an empty shared list (it couldn't be fetched, or it has no keys).
     * Scripture can't load at all, so it isn't dismissible.
     *
     * @return void
     */
    public function render_no_keys(): void
    {
        $settings_url = admin_url( 'admin.php?page=bible-plugin&tab=advanced' );
        $message = $this->keys()->remote_unreachable()
            ? __( 'Couldn\'t reach the shared key list at thebibleplugin.com, and your site has no Bible Brains key of its own, so Scripture can\'t load. Add your own free key: it keeps your site working whatever happens to the shared list.', 'scripture-reader' )
            : __( 'There are no shared Bible Brains keys available, and your site has no key of its own, so Scripture can\'t load. Add your own free key.', 'scripture-reader' );
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e( 'The Bible Plugin: Scripture can\'t load right now', 'scripture-reader' ); ?></strong>
            </p>
            <p><?php echo esc_html( $message ); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( BibleBrainsKeyNotice::REQUEST_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a free key', 'scripture-reader' ); ?></a>
                <a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Add your key', 'scripture-reader' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Remember the current user's dismissal of this failure and send them back.
     *
     * @return void
     */
    public function dismiss(): void
    {
        check_admin_referer( self::DISMISS_ACTION );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do that.', 'scripture-reader' ), 403 );
        }

        $since = $this->keys()->failing_since();
        if ( $since !== false ) {
            update_user_meta( get_current_user_id(), self::USER_META_KEY, $since );
        }

        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }
}
