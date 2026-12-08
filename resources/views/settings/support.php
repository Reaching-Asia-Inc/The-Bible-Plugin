<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var string $tab
 */
$this->layout( 'layouts/settings', [ 'tab' => $tab, 'right' => false ] );
?>

<iframe src="https://support.thebibleplugin.com/plugin-support-tab/"
        frameborder="0"
        allowtransparency="true"
        title="Support"
        sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
        referrerpolicy="no-referrer"
        loading="lazy"
        width="100%"
        height="100%"
        style="min-height: 1000px;"
></iframe>
