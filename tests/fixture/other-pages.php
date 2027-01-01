<?php
/**
 * Fixture page of the second copy of the package.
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
	}
);
