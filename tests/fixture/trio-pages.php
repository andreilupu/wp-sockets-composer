<?php
/**
 * Pages that both `middle` and `last` claim: one abilities namespace with an option each, and one
 * option, whose name is the namespace too. Returns what registers them for one of the two.
 *
 * @package WPSockets
 */

return function ( string $plugin ) {
	add_action(
		'init',
		function () use ( $plugin ) {
			$pages = array(
				'fx-trio-name-' . $plugin => array(
					'id'        => 'fx_trio_name_' . $plugin,
					'abilities' => array( 'namespace' => 'fx-trio-name' ),
				),
				'fx-trio-both-' . $plugin => array(
					'id'        => 'fx_trio_both',
					'abilities' => true,
				),
			);
			foreach ( $pages as $slug => $config ) {
				$config += array(
					'page_title' => $slug,
					'menu_title' => $slug,
					'sockets'    => array(
						array(
							'id'      => 'a',
							'type'    => 'text',
							'default' => $plugin,
						),
					),
				);
				$GLOBALS[ 'fx_' . $plugin ]->register_page( $slug, $config );
			}
		}
	);
};
