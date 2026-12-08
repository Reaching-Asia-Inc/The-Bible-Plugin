<?php
defined( 'ABSPATH' ) || exit;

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
<script>
(function(){
  // Fire GA event for bible shortcode load if GA is present
  var data = <?php echo wp_json_encode( [
      'reference' => $attributes['reference'] ?? '',
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
  function fire() {
    try {
      if (typeof window.gtag === 'function') {
        window.gtag('event', 'tbp_bible_shortcode_load', data);
        return;
      }
      if (Array.isArray(window.dataLayer)) {
        window.dataLayer.push(Object.assign({event:'tbp_bible_shortcode_load'}, data));
        return;
      }
      if (typeof window.ga === 'function') {
        window.ga('send','event','BiblePlugin','tbp_bible_shortcode_load', JSON.stringify(data));
      }
    } catch (e) {}
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fire);
  } else {
    fire();
  }
})();
</script>
