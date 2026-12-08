<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode: Bible
 *
 * @var array $attributes
 */

$this->layout( 'layouts/shortcode', [ 'error' => $error ?? false ] );
?>

<tbp-bible
        reference="<?php echo esc_attr( $attributes['reference'] ); ?>"
        <?php if ( ! empty( $attributes['language'] ) ) : ?>
        language="<?php echo esc_attr( $attributes['language'] ); ?>"
        <?php endif; ?>
        <?php if ( ! empty( $attributes['bible'] ) ) : ?>
        bible="<?php echo esc_attr( $attributes['bible'] ); ?>"
        <?php endif; ?>
        <?php if ( $attributes['lock_translation'] === true ) : ?>
        lock-translation
        <?php endif; ?>
></tbp-bible>
