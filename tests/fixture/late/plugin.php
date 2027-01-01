<?php
/**
 * Fixture plugin on the same version as `main`, whose first page comes on `init` at priority 100,
 * before `main` registers its settings in that same priority. Its own settings are never registered.
 *
 * @package WPSockets
 */

$GLOBALS['fx_late'] = require dirname( __DIR__, 3 ) . '/wp-sockets.php';

// Added while plugins load. `main` adds its callback for the settings when it registers its first
// page, on `init` at priority 10, so that one comes second.
add_action(
	'init',
	function () {
		$GLOBALS['fx_window_open'] = ! isset( get_registered_settings()['fx_basic_settings'] );

		// The plugin, the page's slug, its option, and what else its config has.
		$pages = array(
			array( 'late', 'fx-window-taken', 'fx_basic_settings', array( 'abilities' => array( 'namespace' => 'fx-window' ) ) ),
			array( 'late', 'fx-window-free', 'fx_window_free', array() ),
			array( 'late', 'fx-window-store', 'fx_basic_settings', array( 'store' => 'custom' ) ),
			array( 'main', 'fx-window-own', 'fx_basic_settings', array() ),
		);
		foreach ( $pages as list( $plugin, $slug, $option, $more ) ) {
			$GLOBALS[ 'fx_' . $plugin ]->register_page(
				$slug,
				$more + array(
					'id'         => $option,
					'page_title' => $slug,
					'menu_title' => $slug,
					'sockets'    => array(
						array(
							'id'      => 'a',
							'type'    => 'text',
							'default' => $plugin,
						),
					),
				)
			);
		}
	},
	100
);
