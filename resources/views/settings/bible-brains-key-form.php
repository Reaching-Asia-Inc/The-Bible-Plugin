<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var string $nonce
 * @var string $fields
 * @var string $tab
 * @var string $error
 */

use function CodeZone\Bible\api_url;

$this->layout( 'layouts/settings', compact( 'tab' ) );
?>

<form method="post"
      x-data="bible_plugin_bible_brains_key_form(<?php echo esc_attr(
          wp_json_encode(
              array_merge(
                  [
                      'fields'          => $fields,
                      'success_message' => __( 'Settings saved.', 'scripture-reader' ),
                      'url'             => esc_url( '/wp-admin/admin.php?page=bible-plugin&tab=advanced' ),
                      'action'          => esc_url( api_url( 'bible-brains/key' ) ),
                                            'action_delete'   => esc_url( api_url( 'bible-brains/key/delete' ) ),
                      'error'           => $error ?? '',
                      'refresh'         => true
                  ]
              )
          )
      ); ?>)"
>

    <fieldset>

        <?php $this->insert( 'partials/alerts' ); ?>

        <?php if ( ! empty( $fields['bible_brains_key_shared_pool'] ) ) : ?>
            <div class="tbp-form-group">
                <sp-help-text size="m" variant="neutral">
                    <strong><?php esc_html_e( 'Your site is using the shared key pool.', 'scripture-reader' ); ?></strong>
                    <?php esc_html_e( 'Shared keys have usage limits that every site using them counts against, so Scripture may load slowly or stop loading when the pool is busy. A free key of your own keeps your site independent.', 'scripture-reader' ); ?>
                    <sp-link href="https://4.dbt.io/api_key/request" target="_blank">
                        <?php esc_html_e( 'Request a free key, then paste it below.', 'scripture-reader' ); ?>
                    </sp-link>
                </sp-help-text>
            </div>
        <?php endif; ?>

        <div class="tbp-form-group">
            <sp-field-group>
                <sp-field-label
                    for="bible_brains_key"><?php esc_html_e( 'Bible Brain API Key', 'scripture-reader' ); ?></sp-field-label>

                <div>
                    <sp-textfield id="bible_brains_key"
                        <?php if ($fields['bible_brains_key_readonly']):?> readonly <?php endif;?>
                                  name="bible_brains_key"
                                  :value="dirty_bible_brains_key"
                                  :valid="verified"
                                  @input="dirty_bible_brains_key = $event.target.value"
                                  @change="dirty_bible_brains_key = $event.target.value"
                                  placeholder="<?php esc_attr_e( 'Enter key...', 'scripture-reader' ); ?>"
                    ></sp-textfield>

                    <?php if (! $fields['bible_brains_key_readonly']):?>

                        <sp-button
                            x-show="!!dirty_bible_brains_key && !verified"
                            key="bible_brains_button_negative"
                            label="<?php esc_attr_e( 'Validate', 'scripture-reader' ); ?>"
                            variant="secondary"
                            @click="submit"
                            size="m">
                            <?php esc_html_e( 'Validate', 'scripture-reader' ); ?>
                            <sp-icon-key slot="icon"></sp-icon-key>
                        </sp-button>

                        <sp-button
                            x-show="dirty_bible_brains_key && verified"
                            key="bible_brains_button_positive"
                            variant="accent"
                            label="<?php esc_attr_e( 'Valid', 'scripture-reader' ); ?>"
                            @click="submit"
                            size="m">
                            <?php esc_html_e( 'Valid', 'scripture-reader' ); ?>
                            <sp-icon-key slot="icon"></sp-icon-key>
                        </sp-button>
                    <?php endif;?>

                </div>

                <sp-help-text size="s">
                    <span x-show="fields.bible_brains_key_instructions" x-text="fields.bible_brains_key_instructions"></span>
                    <span x-show="!fields.bible_brains_key_instructions"><?php esc_html_e( "You are not required to provide a key unless you want to use your own.", 'scripture-reader' ); ?></span>
                    <sp-link href="https://4.dbt.io/api_key/request" target="_blank">
                        <?php esc_html_e( "Request a key.", 'scripture-reader' ); ?>
                    </sp-link>
                </sp-help-text>
            </sp-field-group>
        </div>

        <?php if (! $fields['bible_brains_key_readonly']):?>
        <div class="tbp-form-group">
            <sp-button
                x-show="!!fields.bible_brains_key"
                key="bible_brains_button_remove"
                variant="negative"
                label="<?php esc_attr_e( 'Remove key', 'scripture-reader' ); ?>"
                @click.prevent="removeKey"
                size="m">
                <?php esc_html_e( 'Remove key', 'scripture-reader' ); ?>
                <sp-icon-delete slot="icon"></sp-icon-delete>
            </sp-button>
        </div>
        <?php endif;?>

    </fieldset>
</form>

