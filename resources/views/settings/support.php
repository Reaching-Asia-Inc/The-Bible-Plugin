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
        width="100%"
        height="100%"
        style="min-height: 1000px;"
></iframe>
