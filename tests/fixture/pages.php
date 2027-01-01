<?php
/**
 * Fixture pages for the test harness.
 *
 * @package WPSockets
 */

use function WPSockets\V0_2_0_alpha_1_dev\wp_sockets_register_page;

add_action(
	'init',
	function () {
		$text = function ( $id ) {
			return array(
				'id'    => $id,
				'type'  => 'text',
				'label' => ucfirst( $id ),
			);
		};

		$page = function ( $slug, $sockets, $extra = array() ) {
			wp_sockets_register_page(
				$slug,
				array_merge(
					array(
						'page_title' => $slug,
						'menu_title' => $slug,
						'sockets'    => $sockets,
					),
					$extra
				)
			);
		};

		$page(
			'fx-basic',
			array(
				array(
					'id'        => 'title',
					'type'      => 'text',
					'label'     => 'Title',
					'default'   => 'Hello',
					'maxLength' => 20,
				),
				array(
					'id'    => 'notes',
					'type'  => 'textarea',
					'label' => 'Notes',
				),
				array(
					'id'      => 'count',
					'type'    => 'number',
					'label'   => 'Count',
					'min'     => 1,
					'max'     => 10,
					'default' => 3,
				),
				array(
					'id'    => 'enabled',
					'type'  => 'checkbox',
					'label' => 'Enabled',
				),
				array(
					'id'      => 'mode',
					'type'    => 'select',
					'label'   => 'Mode',
					'choices' => array(
						'a',
						'b',
						array(
							'value' => 'c',
							'label' => 'C',
						),
					),
					'default' => 'a',
				),
				$text( 'license_key' ),
				array_merge( $text( 'api_key' ), array( 'secret' => true ) ),
				array(
					'id'       => 'danger_zone',
					'type'     => 'group',
					'label'    => 'Danger zone',
					'children' => array(
						array(
							'id'    => 'wipe',
							'type'  => 'checkbox',
							'label' => 'Wipe',
						),
					),
				),
				array(
					'id'       => 'rows',
					'type'     => 'repeater',
					'label'    => 'Rows',
					'children' => array(
						$text( 'name' ),
						array(
							'id'    => 'qty',
							'type'  => 'number',
							'label' => 'Qty',
						),
					),
				),
				array(
					'id'    => 'blob',
					'type'  => 'fx_custom',
					'label' => 'Blob',
				),
				array(
					'id'     => 'tags',
					'type'   => 'fx_tags',
					'label'  => 'Tags',
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			array(
				'id'                     => 'fx_basic_settings',
				'abilities'              => true,
				'exclude_from_abilities' => array( 'license_key', 'danger_zone', 'no_such_field' ),
			)
		);

		$page( 'fx-off', array( $text( 'plain' ) ) );

		$page(
			'fx-multi-a',
			array( $text( 'one' ) ),
			array(
				'id'        => 'fx_multi_a',
				'abilities' => array(
					'namespace' => 'fx-multi',
					'prefix'    => 'a',
				),
			)
		);

		$page(
			'fx-multi-b',
			array( $text( 'two' ) ),
			array(
				'id'        => 'fx_multi_b',
				'abilities' => array(
					'namespace' => 'fx-multi',
					'prefix'    => 'b',
					'only'      => array( 'describe', 'get' ),
				),
			)
		);

		$page(
			'fx-clash',
			array( $text( 'x' ) ),
			array(
				'id'        => 'fx_clash',
				'abilities' => array( 'namespace' => 'fx-basic-settings' ),
			)
		);

		$page(
			'fx-legacy',
			array(
				array(
					'id'                => 'flag',
					'type'              => 'checkbox',
					'label'             => 'Flag',
					'sanitize_callback' => function ( $value ) {
						return $value ? '1' : '0';
					},
				),
			),
			array(
				'id'         => 'fx_legacy',
				'capability' => 'edit_posts',
				'abilities'  => array(
					'enabled' => function () {
						return '1' === get_option( 'fx_legacy_enabled' );
					},
				),
			)
		);

		$page(
			'fx-symbols',
			array( $text( 'y' ) ),
			array(
				'id'        => '___',
				'abilities' => true,
			)
		);

		$page(
			'fx-broken',
			array(
				array(
					'type'  => 'text',
					'label' => 'No ID',
				),
				$text( 'dup' ),
				$text( 'dup' ),
			),
			array(
				'id'        => 'fx_broken',
				'abilities' => true,
			)
		);

		// A page whose developer brings the store.
		$page(
			'fx-own',
			array(
				$text( 'plain' ),
				array(
					'id'      => 'count',
					'type'    => 'number',
					'label'   => 'Count',
					'max'     => 10,
					'default' => 3,
				),
			),
			array(
				'id'        => 'fx_own',
				'store'     => 'my_table',
				'abilities' => true,
			)
		);

		// Fields without a declared default: their empty value is outside their schema.
		$bare = array(
			array(
				'id'      => 'pick',
				'type'    => 'select',
				'label'   => 'Pick',
				'choices' => array( 'a', 'b' ),
			),
			array(
				'id'    => 'amount',
				'type'  => 'number',
				'label' => 'Amount',
				'min'   => 1,
			),
		);
		$page(
			'fx-bare',
			array_merge(
				$bare,
				array(
					array(
						'id'       => 'rows',
						'type'     => 'repeater',
						'label'    => 'Rows',
						'children' => $bare,
					),
					array(
						'id'       => 'nest',
						'type'     => 'repeater',
						'label'    => 'Nest',
						'children' => array(
							array(
								'id'       => 'inner',
								'type'     => 'repeater',
								'label'    => 'Inner',
								'children' => array( $text( 'leaf' ) ),
							),
						),
					),
					array(
						'id'       => 'vault',
						'type'     => 'repeater',
						'label'    => 'Vault',
						'children' => array( array_merge( $text( 'token' ), array( 'secret' => true ) ) ),
					),
				)
			),
			array(
				'id'        => 'fx_bare',
				'abilities' => array( 'namespace' => 'fx-bare' ),
			)
		);
	}
);
