<?php
/**
 * Fixture page of the rival plugin, and the pages both plugins claim.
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

		// In both plugins: one option, one slug, one slug and option with a second page on that option,
		// a page with a store of its own on an option of the other plugin, and one abilities namespace.
		// The plugin loaded first is also the first to hook in. In the fourth place: whether the page
		// has abilities, under its slug, or the namespace they get.
		$claims = array(
			array( 'other', 'fx-claim-other', 'fx_claim', true ),
			array( 'other', 'fx-twin', 'fx_twin_other', 'fx-twin-other' ),
			array( 'other', 'fx-both', 'fx_both', false ),
			array( 'other', 'fx-both-too', 'fx_both', false ),
			array( 'other', 'fx-store-other', 'fx_twin_main', false, 'custom' ),
			array( 'other', 'fx-name-other', 'fx_name_other', 'fx-name' ),
			array( 'main', 'fx-claim-main', 'fx_claim', true ),
			array( 'main', 'fx-twin', 'fx_twin_main', 'fx-twin-main' ),
			array( 'main', 'fx-both', 'fx_both', false ),
			array( 'main', 'fx-both-too', 'fx_both', false ),
			array( 'main', 'fx-store-main', 'fx_twin_other', false, 'custom' ),
			array( 'main', 'fx-name-main', 'fx_name_main', 'fx-name' ),
		);
		foreach ( $claims as $claim ) {
			list( $copy, $slug, $option, $abilities ) = $claim;
			$config = array(
				'id'         => $option,
				'page_title' => $slug,
				'menu_title' => $slug,
				'store'      => $claim[4] ?? 'option',
				'sockets'    => array(
					array(
						'id'      => 'a',
						'type'    => 'text',
						'default' => $copy,
					),
				),
			);
			if ( $abilities ) {
				$config['abilities'] = array( 'namespace' => is_string( $abilities ) ? $abilities : $slug );
			}
			$GLOBALS[ 'fx_' . $copy ]->register_page( $slug, $config );
		}
	}
);
