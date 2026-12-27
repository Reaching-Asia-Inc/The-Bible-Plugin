<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var string $tab
 * @var string $nonce
 * @var array  $local_bibles
 * @var string|null $success_message
 * @var bool        $uploads_public
 * @var string      $uploads_rule
 */
$action_base = admin_url( 'admin.php?page=bible-plugin' );
/**
 * Bible Brains Setup Form
 *
 * @var $action string
 * @var $nonce string
 * @var $tab string
 * @var $language_options array
 * @var $bible_options array
 * @var $media_type_options array
 * @var $fields array
 * @var $key_action string
 * @var $language_options_endpoint string
 * @var $bible_options_endpoint string
 * @var $search_label string
 */

$this->layout( 'layouts/settings', compact( 'tab' ) );
?>
<div class="wrap" x-data="bible_plugin_local_bibles_form(<?php echo esc_attr( wp_json_encode( [
        'bibles'     => $local_bibles ?? [],
        'nonce'      => $nonce,
        'actionBase' => $action_base,
    ] ) ); ?>)" x-init="init()">

    <?php $this->insert( 'partials/alerts' ); ?>

    <div id="local-ajax-notices" x-show="notice.message" :class="'notice is-dismissible notice-' + notice.type" style="display:none;">
        <p x-text="notice.message"></p>
        <button type="button" class="notice-dismiss" @click="notice.message=''" aria-label="<?php echo esc_attr__( 'Dismiss this notice.', 'tbp-bible-reader' ); ?>">
            <span class="screen-reader-text"><?php echo esc_html__( 'Dismiss this notice.', 'tbp-bible-reader' ); ?></span>
        </button>
    </div>
    <?php if ( !empty( $uploads_public ) ) : ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e( 'Uploaded Bibles can be downloaded directly from your site.', 'tbp-bible-reader' ); ?></strong>
                <?php esc_html_e( 'Your web server ignores the .htaccess file that protects them (nginx does). If the Bibles are licensed text you don\'t want copied, ask your host to add this rule to the site\'s nginx server block:', 'tbp-bible-reader' ); ?></p>
            <pre><code><?php echo esc_html( $uploads_rule ); ?></code></pre>
        </div>
    <?php endif; ?>
    <?php
    // Server-side notice rendering (non-AJAX flow)
    if ( !empty( $success_message ) ) {
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html( $success_message )
        );
    } elseif ( !empty( $error_message ) ) {
        printf(
            '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
            esc_html( $error_message )
        );
    }
    ?>
    <h1><?php echo esc_html__( 'Custom Paratext Bibles', 'tbp-bible-reader' ); ?></h1>
    <p><?php echo esc_html__( 'Upload Paratext Bible zip files, associate a language, and manage your custom bibles.', 'tbp-bible-reader' ); ?></p>

    <hr />

    <h2><?php echo esc_html__( 'Add Paratext Bible', 'tbp-bible-reader' ); ?></h2>
    <form id="local-bible-upload-form" x-ref="uploadForm" enctype="multipart/form-data" method="post" @submit.prevent="submit">
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>" />
        <table class="form-table" role="presentation">
            <tbody>
            <tr>
                <th scope="row"><sp-field-label for="local-zip"><?php echo esc_html__( 'Paratext Zip', 'tbp-bible-reader' ); ?></sp-field-label></th>
                <td><input type="file" id="local-zip" name="file" accept=".zip" required /></td>
            </tr>
            <tr>
                <th scope="row"><sp-field-label for="language-id"><?php echo esc_html__( 'Language ID or ISO code', 'tbp-bible-reader' ); ?></sp-field-label></th>
                <td>
                    <sp-textfield
                        id="language-id"
                        placeholder="<?php echo esc_attr__( 'e.g., eng or eng_lc', 'tbp-bible-reader' ); ?>"
                        @input="$refs.languageIdHidden.value = $event.target.value"
                    ></sp-textfield>
                    <input type="hidden" x-ref="languageIdHidden" name="language_id" />
                    <p class="description"><?php echo esc_html__( 'If left blank, the ISO code from Paratext is used.', 'tbp-bible-reader' ); ?></p>
                </td>
            </tr>
            </tbody>
        </table>
        <p>
            <sp-button variant="primary" type="submit"><?php echo esc_html__( 'Add Paratext Bible', 'tbp-bible-reader' ); ?></sp-button>
        </p>
    </form>

    <hr />

    <h2><?php echo esc_html__( 'Custom Bibles', 'tbp-bible-reader' ); ?></h2>
    <div class="br-table-container">
        <table class="widefat striped">
            <thead>
            <tr>
                <th><?php echo esc_html__( 'ID', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'Name', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'ISO', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'Language', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'Language ID', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'Path', 'tbp-bible-reader' ); ?></th>
                <th><?php echo esc_html__( 'Actions', 'tbp-bible-reader' ); ?></th>
            </tr>
            </thead>
            <tbody id="local-bibles-table-body">
            <template x-if="!bibles || Object.keys(bibles).length === 0">
                <tr><td colspan="7"><?php echo esc_html__( 'No custom bibles yet.', 'tbp-bible-reader' ); ?></td></tr>
            </template>
            <template x-for="([id, b], idx) in Object.entries(bibles)" :key="id">
                <tr :data-id="id">
                    <td><code x-text="b?.id"></code></td>
                    <td x-text="b?.name || ''"></td>
                    <td x-text="b?.iso || ''"></td>
                    <td x-text="b?.language || ''"></td>
                    <td>
                        <sp-textfield
                            class="language-id-input"
                            :value="b?.language_id || ''"
                            placeholder="<?php echo esc_attr__( 'e.g., eng', 'tbp-bible-reader' ); ?>"
                            @input="b.language_id = $event.target.value"
                        ></sp-textfield>
                    </td>
                    <td style="max-width: 300px; word-break: break-all;">
                        <sp-textfield
                            :value="b?.path || ''"
                            readonly
                        ></sp-textfield>
                    </td>
                    <td>
                        <sp-button variant="secondary" class="local-bible-save" @click="saveBible(b?.id)"><?php echo esc_html__( 'Save', 'tbp-bible-reader' ); ?></sp-button>
                        <sp-button variant="negative" class="local-bible-delete" @click="deleteBible(b?.id)"><?php echo esc_html__( 'Delete', 'tbp-bible-reader' ); ?></sp-button>
                    </td>
                </tr>
            </template>
            </tbody>
        </table>
    </div>
    <!-- Custom Bibles settings Alpine component is now loaded from the admin bundle -->
</div>
