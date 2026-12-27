<?php
/**
 * Two copies of The Bible Plugin side by side: the GitHub release (folder
 * bible-plugin/, 2.0.3 and earlier) and the WordPress.org one (folder
 * tbp-bible-reader/). Uploading the WordPress.org zip installs it next to
 * the old copy rather than replacing it, and both declare the same classes,
 * so loading the second one was a fatal error.
 *
 * WordPress loads active plugins in sorted order, so bible-plugin/ loads
 * before tbp-bible-reader/. bible-plugin.php requires this file before any
 * class: when another copy got there first, it stops loading itself, and in
 * wp-admin replaces an older copy (deactivates it, settings carry over: both
 * use the same bible_plugin_* options and uploads folder).
 *
 * No classes here, and every function is guarded: a newer copy may define
 * them first.
 *
 * @package CodeZone\Bible
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'bible_plugin_is_copy' ) ) {
	/**
	 * Is this get_plugins() entry a copy of The Bible Plugin?
	 *
	 * @param array $data Plugin header data.
	 * @return bool
	 */
	function bible_plugin_is_copy( array $data ): bool {
		// The plugin was called The Bible Plugin (text domains bible-plugin, then
		// scripture-reader) before it became TBP Bible Reader (tbp-bible-reader).
		return in_array( $data['TextDomain'] ?? '', [ 'tbp-bible-reader', 'scripture-reader', 'bible-plugin' ], true )
			&& in_array( $data['Name'] ?? '', [ 'TBP Bible Reader', 'The Bible Plugin' ], true );
	}
}

if ( ! function_exists( 'bible_plugin_other_copies' ) ) {
	/**
	 * The other installed copies of the plugin (plugin basenames), active or not.
	 *
	 * @param string $self This copy's basename.
	 * @return string[]
	 */
	function bible_plugin_other_copies( string $self ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$others = [];
		foreach ( get_plugins() as $file => $data ) {
			if ( $file !== $self && bible_plugin_is_copy( $data ) ) {
				$others[] = $file;
			}
		}

		return $others;
	}
}

if ( ! function_exists( 'bible_plugin_loaded_copy' ) ) {
	/**
	 * The basename of another copy that's already loaded, or null.
	 *
	 * @param string $main_file This copy's main plugin file.
	 * @return string|null
	 */
	function bible_plugin_loaded_copy( string $main_file ): ?string {
		if ( ! class_exists( 'CodeZone\Bible\Services\ErrorHandler', false ) ) {
			return null;
		}

		// src/Services/ErrorHandler.php, three levels below the plugin folder.
		$class = new ReflectionClass( 'CodeZone\Bible\Services\ErrorHandler' );
		$other = plugin_basename( dirname( (string) $class->getFileName(), 3 ) . '/bible-plugin.php' );

		return $other !== plugin_basename( $main_file ) ? $other : null;
	}
}

if ( ! function_exists( 'bible_plugin_defer_to_loaded_copy' ) ) {
	/**
	 * Another copy is already loaded, so this one isn't. In wp-admin, if this
	 * copy is active and the loaded one is older, deactivate the older one so
	 * this copy runs from the next request on, and tell the admin.
	 *
	 * @param string $main_file This copy's main plugin file.
	 * @param string $other     The loaded copy's basename.
	 * @return void
	 */
	function bible_plugin_defer_to_loaded_copy( string $main_file, string $other ): void {
		$self = plugin_basename( $main_file );

		add_action( 'admin_init', static function () use ( $self, $other, $main_file ) {
			if ( ! current_user_can( 'activate_plugins' ) || ! is_plugin_active( $self ) || ! is_plugin_active( $other ) ) {
				return;
			}

			$ours = get_plugin_data( $main_file, false, false )['Version'] ?? '';
			$theirs = get_plugin_data( WP_PLUGIN_DIR . '/' . $other, false, false )['Version'] ?? '';
			// A network-activated old copy covers every site, so only switch it off
			// when this copy is network-activated too and the user runs the network.
			$other_network = is_multisite() && is_plugin_active_for_network( $other );
			$can_switch = ! $other_network
				|| ( is_plugin_active_for_network( $self ) && current_user_can( 'manage_network_plugins' ) );

			if ( ! $can_switch || $ours === '' || $theirs === '' || version_compare( $theirs, $ours, '>=' ) ) {
				// Not clearly older, or not ours to switch off: let the admin choose.
				add_action( 'admin_notices', static function () use ( $other, $self ) {
					// The two rows on the Plugins screen can look alike, so link
					// each copy by folder rather than leave the admin to guess.
					$links = [];
					foreach ( [ $other, $self ] as $file ) {
						$links[] = sprintf(
							'<a href="%s">%s</a>',
							esc_url( wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $file ) ), 'deactivate-plugin_' . $file ) ),
							esc_html(
								sprintf(
									/* translators: %s: plugin folder, e.g. bible-plugin/bible-plugin.php */
									__( 'Deactivate %s', 'tbp-bible-reader' ),
									$file
								)
							)
						);
					}
					printf(
						'<div class="notice notice-warning"><p>%s</p><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: %s: plugin folder, e.g. bible-plugin/bible-plugin.php */
								__( 'Two copies of The Bible Plugin are active. Only %s is running. Deactivate one of them: your settings are shared, so nothing is lost.', 'tbp-bible-reader' ),
								$other
							)
						),
						implode( ' | ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
					);
				} );
				return;
			}

			deactivate_plugins( $other, true, $other_network );

			add_action( 'admin_notices', static function () use ( $other ) {
				printf(
					'<div class="notice notice-success"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %s: plugin folder, e.g. bible-plugin/bible-plugin.php */
							__( 'The Bible Plugin was updated: the old copy (%s) has been deactivated, and your settings, Bibles and key carry over. Reload the page to finish.', 'tbp-bible-reader' ),
							$other
						)
					)
				);
			} );
		} );
	}
}

if ( ! function_exists( 'bible_plugin_notice_inactive_copies' ) ) {
	/**
	 * On the Plugins screen, tell the admin an inactive old copy can be
	 * deleted. (Deleting it doesn't remove settings: copies from 2.0.3 and
	 * earlier have no uninstall.php, and later ones skip the cleanup while
	 * another copy is installed.)
	 *
	 * @param string $main_file This copy's main plugin file.
	 * @return void
	 */
	function bible_plugin_notice_inactive_copies( string $main_file ): void {
		add_action( 'admin_notices', static function () use ( $main_file ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! in_array( $screen->id, [ 'plugins', 'plugins-network' ], true ) || ! current_user_can( 'delete_plugins' ) ) {
				return;
			}

			$inactive = array_filter( bible_plugin_other_copies( plugin_basename( $main_file ) ), static function ( $file ) {
				return ! is_plugin_active( $file );
			} );
			if ( ! $inactive ) {
				return;
			}

			printf(
				'<div class="notice notice-info"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: plugin folder(s), e.g. bible-plugin/bible-plugin.php */
						_n(
							'Another copy of The Bible Plugin (%s) is installed but not active, so it isn\'t needed. You can delete it safely: your settings stay with this copy.',
							'Other copies of The Bible Plugin (%s) are installed but not active, so they aren\'t needed. You can delete them safely: your settings stay with this copy.',
							count( $inactive ),
							'tbp-bible-reader'
						),
						implode( ', ', $inactive )
					)
				)
			);
		} );
	}
}
