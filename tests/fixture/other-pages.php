<?php
/**
 * Fixture page of the second copy of the package, and the pages both copies claim.
 *
 * @package WPSockets
 */

add_action(
	'init',
	function () {
		$GLOBALS['fx_other']->register_page(
			'fx-other',
			array(
				'id'         => 'fx_other',
				'page_title' => 'Other',
				'menu_title' => 'Other',
				'abilities'  => true,
				'sockets'    => array(
					array(
						'id'      => 'title',
						'type'    => 'text',
						'label'   => 'Title',
						'default' => 'Other',
					),
				),
			)
		);

		// One option, then one slug, in both copies. The copy loaded first is also the first to hook in.
		$claims = array(
			array( 'other', 'fx-claim-other', 'fx_claim', true ),
			array( 'other', 'fx-twin', 'fx_twin_other', false ),
			array( 'main', 'fx-claim-main', 'fx_claim', true ),
			array( 'main', 'fx-twin', 'fx_twin_main', false ),
		);
		foreach ( $claims as list( $copy, $slug, $option, $abilities ) ) {
			$config = array(
				'id'         => $option,
				'page_title' => $slug,
				'menu_title' => $slug,
				'sockets'    => array(
					array(
						'id'      => 'a',
						'type'    => 'text',
						'default' => $copy,
					),
				),
			);
			if ( $abilities ) {
				$config['abilities'] = array( 'namespace' => $slug );
			}
			$GLOBALS[ 'fx_' . $copy ]->register_page( $slug, $config );
		}
	}
);
