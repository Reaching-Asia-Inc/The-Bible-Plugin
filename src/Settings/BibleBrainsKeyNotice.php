<?php
/**
 * BibleBrainsKeyNotice Class
 */

namespace CodeZone\Bible\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use CodeZone\Bible\Services\BibleBrainsKeys;
use function CodeZone\Bible\container;

/**
 * Class BibleBrainsKeyNotice
 *
 * Encourages site admins, without blocking them, to add their own
 * Bible Brains API key instead of relying on the shared key pool.
 * Admins can dismiss the notice, and the dismissal is remembered per user.
 */
class BibleBrainsKeyNotice
{
    const DISMISS_ACTION = 'bible_plugin_dismiss_bible_brains_key_notice';
    const USER_META_KEY = 'bible_plugin_dismissed_bible_brains_key_notice';
    const REQUEST_URL = 'https://4.dbt.io/api_key/request';

    /**
     * Register the hooks.
     */
    public function __construct()
    {
        add_action( 'admin_notices', [ $this, 'render' ] );
        add_action( 'admin_post_' . self::DISMISS_ACTION, [ $this, 'dismiss' ] );
    }

    /**
     * Whether the notice should show for the current user on the current screen.
     *
     * @return bool
     */
    public function should_show(): bool
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        if ( $this->is_dismissed() ) {
            return false;
        }

        // The key tab carries its own callout, so don't repeat it there.
        if ( $this->is_key_tab() ) {
            return false;
        }

        // With no key at all, BibleBrainsKeysFailingNotice shows a stronger notice.
        $keys = container()->get( BibleBrainsKeys::class );
        return $keys->uses_shared_pool() && $keys->has_any_key();
    }

    /**
     * Whether the current user has dismissed the notice.
     *
     * @return bool
     */
    public function is_dismissed(): bool
    {
        return (bool) get_user_meta( get_current_user_id(), self::USER_META_KEY, true );
    }

    /**
     * Output the admin notice.
     *
     * @return void
     */
    public function render(): void
    {
        if ( ! $this->should_show() ) {
            return;
        }

        $settings_url = admin_url( 'admin.php?page=bible-plugin&tab=advanced' );
        $dismiss_url = wp_nonce_url(
            add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
            self::DISMISS_ACTION
        );
        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e( 'The Bible Plugin: add your own Bible Brains API key', 'scripture-reader' ); ?></strong>
            </p>
            <p>
                <?php esc_html_e( 'Your site is using a shared pool of Bible Brains API keys. Shared keys have usage limits that every site using them counts against, so Scripture may load slowly or stop loading when the pool is busy. A free key of your own keeps your site independent.', 'scripture-reader' ); ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( self::REQUEST_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a free key', 'scripture-reader' ); ?></a>
                <a class="button" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Add your key', 'scripture-reader' ); ?></a>
                <a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left: 8px;"><?php esc_html_e( 'Dismiss', 'scripture-reader' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Remember the current user's dismissal and send them back.
     *
     * @return void
     */
    public function dismiss(): void
    {
        check_admin_referer( self::DISMISS_ACTION );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do that.', 'scripture-reader' ), 403 );
        }

        update_user_meta( get_current_user_id(), self::USER_META_KEY, 1 );

        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }

    /**
     * Whether the current request is the plugin's Bible Brains key tab.
     *
     * @return bool
     */
    protected function is_key_tab(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
        $tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';

        return $page === 'bible-plugin' && $tab === 'advanced';
    }
}
