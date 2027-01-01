<?php
/**
 * Field definitions built from the fixture pages.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';
use WPSockets\V0_2_0_alpha_1_dev\Core;
use WPSockets\V0_2_0_alpha_1_dev\Fields;
$pages = Core::instance()->get_pages();
$basic = $pages['fx-basic'];
$f     = Fields::from_page( $basic );
check( 'option name uses id', 'fx_basic_settings' === Fields::option_name( 'fx-basic', $basic ) );
check( 'option name falls back to slug', 'fx-off' === Fields::option_name( 'fx-off', $pages['fx-off'] ) );
check( 'groups are not fields', ! isset( $f['danger_zone'] ) && isset( $f['wipe'] ) );
check( 'group child knows its ancestors', array( 'danger_zone' ) === $f['wipe']['ancestors'] );
check( 'text schema', array( 'type' => 'string', 'maxLength' => 20 ) === $f['title']['schema'] );
check( 'number schema', array( 'type' => 'number', 'minimum' => 1, 'maximum' => 10 ) === $f['count']['schema'] );
check( 'checkbox schema', array( 'type' => 'boolean' ) === $f['enabled']['schema'] );
check( 'select choices flattened', array( 'a', 'b', 'c' ) === $f['mode']['rules']['choices'] );
check( 'select schema is an enum', array( 'a', 'b', 'c' ) === $f['mode']['schema']['enum'] );
check( 'declared default', 'Hello' === $f['title']['default'] && 3 === $f['count']['default'] );
check( 'empty defaults', '' === $f['notes']['default'] && false === $f['enabled']['default'] && array() === $f['rows']['default'] );
check( 'repeater schema', 'array' === $f['rows']['schema']['type'] && 100 === $f['rows']['schema']['maxItems'] && false === $f['rows']['schema']['items']['additionalProperties'] );
check( 'repeater children', array( 'name', 'qty' ) === array_keys( $f['rows']['children'] ) );
check( 'secret flag', true === $f['api_key']['secret'] && false === $f['title']['secret'] );
check( 'custom type without schema is unknown', false === $f['blob']['known'] );
check( 'custom type with schema is known', true === $f['tags']['known'] && 'array' === $f['tags']['schema']['type'] );
$v = Fields::visible( $basic, $f );
check( 'excluded field hidden', ! isset( $v['license_key'] ) );
check( 'excluded group hides its children', ! isset( $v['wipe'] ) );
check( 'schema-less custom type hidden', ! isset( $v['blob'] ) );
check( 'secret stays visible', isset( $v['api_key'] ) );
check( 'typo in exclusions reported', array( 'no_such_field' ) === Fields::unknown_exclusions( $basic ) );
$b = Fields::from_page( $pages['fx-broken'] );
check( 'socket without id skipped, duplicate kept once', array( 'dup' ) === array_keys( $b ) );
$mixed = array(
	'sockets' => array(
		array(
			'id'       => 'loose',
			'type'     => 'repeater',
			'children' => array(
				array(
					'id'   => 'name',
					'type' => 'text',
				),
				array(
					'id'   => 'blob',
					'type' => 'fx_custom',
				),
			),
		),
		array(
			'id'       => 'strict',
			'type'     => 'repeater',
			'children' => array(
				array(
					'id'   => 'name',
					'type' => 'text',
				),
			),
		),
	),
);
$m     = Fields::from_page( $mixed );
$mv    = Fields::visible( $mixed, $m );
check( 'repeater with a schema-less child is still a field', isset( $m['loose'] ) && false === $m['loose']['children']['blob']['known'] );
check( 'repeater with a schema-less child hidden', ! isset( $mv['loose'] ) );
check( 'repeater with known children stays visible', isset( $mv['strict'] ) );
$nested = array(
	'sockets' => array(
		array(
			'id'       => 'outer',
			'type'     => 'repeater',
			'children' => array(
				array(
					'id'       => 'inner',
					'type'     => 'repeater',
					'children' => array(
						array(
							'id'   => 'blob',
							'type' => 'fx_custom',
						),
					),
				),
			),
		),
	),
);
$n      = Fields::from_page( $nested );
check( 'nested repeater is still a field', isset( $n['outer']['children']['inner']['children']['blob'] ) );
check( 'schema-less grandchild hides the outer repeater', ! isset( Fields::visible( $nested, $n )['outer'] ) );

$name     = array(
	'id'   => 'name',
	'type' => 'text',
);
$token    = array(
	'id'     => 'token',
	'type'   => 'text',
	'secret' => true,
);
$repeater = function ( string $id, array $children ) {
	return array(
		'id'       => $id,
		'type'     => 'repeater',
		'children' => $children,
	);
};
$s        = Fields::from_page(
	array(
		'sockets' => array(
			$repeater( 'child', array( $name, $token ) ),
			$repeater( 'grandchild', array( $name, $repeater( 'inner', array( $token ) ) ) ),
			$repeater( 'open', array( $name, $repeater( 'inner', array( $name ) ) ) ),
		),
	)
);
check( 'repeater with a secret child is secret', true === $s['child']['secret'] && false === $s['child']['children']['name']['secret'] );
check( 'repeater with a secret grandchild is secret', true === $s['grandchild']['secret'] && true === $s['grandchild']['children']['inner']['secret'] );
check( 'repeater without a secret is not', false === $s['open']['secret'] );

$string = array( 'type' => 'string' );
$choice = array(
	'type' => 'string',
	'enum' => array( 'a', 'b' ),
);
// Socket type => expected schema and empty default.
$native = array(
	'toggle'      => array( array( 'type' => 'boolean' ), false ),
	'boolean'     => array( array( 'type' => 'boolean' ), false ),
	'radio'       => array( $choice, '' ),
	'toggleGroup' => array( $choice, '' ),
	'integer'     => array(
		array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 5,
		),
		null,
	),
	'email'       => array( $string, '' ),
	'url'         => array( $string, '' ),
	'password'    => array( $string, '' ),
	'color'       => array( $string, '' ),
	'date'        => array( $string, '' ),
	'datetime'    => array( $string, '' ),
);
$children = array();
foreach ( array_keys( $native ) as $type ) {
	$children[] = array(
		'id'      => 'f_' . $type,
		'type'    => $type,
		'choices' => array( 'a', 'b' ),
		'min'     => 1,
		'max'     => 5,
	);
}
$form = array(
	'sockets' => array(
		array(
			'id'       => 'form',
			'type'     => 'dataform',
			'children' => array(
				array(
					'type'     => 'group',
					'children' => $children,
				),
			),
		),
	),
);
// Where the socket sits makes no difference.
$rows   = array( 'sockets' => array( $repeater( 'rows', $children ) ) );
$places = array(
	'in a dataform'       => Fields::from_page( $form ),
	'at the top level'    => Fields::from_page( array( 'sockets' => $children ) ),
	'in a group'          => Fields::from_page( array( 'sockets' => array( array( 'type' => 'group', 'children' => $children ) ) ) ),
	'in a tab'            => Fields::from_page( array( 'sockets' => array( array( 'id' => 'tab', 'children' => $children ) ) ) ),
	'in a repeater'       => Fields::from_page( $rows )['rows']['children'],
);
foreach ( $places as $place => $d ) {
	$dv = Fields::visible( array(), $d );
	foreach ( $native as $type => $expected ) {
		$field = $d[ 'f_' . $type ];
		check(
			"{$type} is built in {$place}",
			true === $field['known'] && $expected[0] === $field['schema'] && $expected[1] === $field['default'] && ( 'password' === $type ) === $field['secret'] && isset( $dv[ 'f_' . $type ] )
		);
	}
}
$whole = Fields::from_page( $rows );
check( 'a password child makes its repeater secret, and abilities may write it', true === $whole['rows']['secret'] && isset( Fields::visible( $rows, $whole )['rows'] ) );

// A schema of its own makes a socket a custom type, whatever the type is called.
$own = array( 'type' => 'object' );
foreach ( array( 'color', 'text', 'select', 'repeater' ) as $type ) {
	$field = Fields::from_page( array( 'sockets' => array( array( 'id' => 'x', 'type' => $type, 'schema' => $own, 'children' => array( $name ) ) ) ) )['x'];
	check( "a {$type} with its own schema is custom", 'custom' === $field['kind'] && $own === $field['schema'] && true === $field['known'] && array() === $field['children'] && array() === $field['default'] );
}
foreach ( array( array(), 'string', null ) as $none ) {
	$field = Fields::from_page( array( 'sockets' => array( array( 'id' => 'x', 'type' => 'text', 'maxLength' => 5, 'schema' => $none ) ) ) )['x'];
	check( 'an empty or malformed schema counts as absent: ' . wp_json_encode( $none ), 'text' === $field['kind'] && array( 'type' => 'string', 'maxLength' => 5 ) === $field['schema'] );
	check( 'also on a custom type: ' . wp_json_encode( $none ), false === Fields::from_page( array( 'sockets' => array( array( 'id' => 'x', 'type' => 'fx_custom', 'schema' => $none ) ) ) )['x']['known'] );
}
check( 'a password with its own schema is still secret by default', true === Fields::from_page( array( 'sockets' => array( array( 'id' => 'x', 'type' => 'password', 'schema' => $own ) ) ) )['x']['secret'] );
check( 'names used internally are still custom types', false === Fields::from_page( array( 'sockets' => array( array( 'id' => 'x', 'type' => 'string' ) ) ) )['x']['known'] );
$children[7]['secret'] = false;
$form['sockets'][0]['children'] = $children;
check( 'a password can opt out of being secret', 'password' === $children[7]['type'] && false === Fields::from_page( $form )['f_password']['secret'] );

// A repeater is excluded with any of its children, at any depth. Ids may be written as integers.
$listed = array(
	'exclude_from_abilities' => array( 'token', 'deep', 'row_box', 12, 34 ),
	'sockets'                => array(
		$repeater( 'creds', array( $name, $token ) ),
		$repeater( 'outer', array( $repeater( 'mid', array( array( 'id' => 'deep', 'type' => 'text' ) ) ) ) ),
		$repeater( 'boxed', array( array( 'id' => 'row_box', 'type' => 'group', 'children' => array( $name ) ) ) ),
		$repeater( 'open', array( $name ) ),
		array( 'id' => '12', 'type' => 'text' ),
	),
);
$l      = Fields::from_page( $listed );
check( 'an excluded child excludes its repeater, at any depth', array( 'open' ) === array_keys( Fields::visible( $listed, $l ) ) );
check( 'the repeaters excluded that way are named', array( 'creds', 'outer', 'boxed' ) === Fields::excluded_by_child( $listed, $l ) );
check( 'only an entry that names nothing is unknown, integer or not', array( '34' ) === Fields::unknown_exclusions( $listed ) );
$listed['exclude_from_abilities'][] = 'creds';
check( 'a repeater named itself is not reported', array( 'outer', 'boxed' ) === Fields::excluded_by_child( $listed, $l ) );

// Only a layout type, or no type, makes a socket a container.
$box   = function ( string $id, array $children, array $extra = array() ) {
	return $extra + array(
		'id'       => $id,
		'type'     => 'fx_box',
		'children' => $children,
	);
};
$boxed = array(
	'sockets' => array(
		array(
			'id'       => 'tab',
			'label'    => 'Tab',
			'children' => array( $name ),
		),
		array(
			'id'       => 'safe',
			'type'     => 'group',
			'secret'   => true,
			'children' => array(
				array(
					'id'   => 'pin',
					'type' => 'text',
				),
				array(
					'id'     => 'hint',
					'type'   => 'text',
					'secret' => false,
				),
			),
		),
		$box( 'custom', array( array( 'id' => 'inner', 'type' => 'number' ) ) ),
		$repeater( 'list', array( $box( 'link', array( $name ) ) ) ),
	),
);
$x     = Fields::from_page( $boxed );
check( 'a tab without a type is a container', ! isset( $x['tab'] ) && 'Tab' === ( $x['name']['group'] ?? null ) && array( 'tab' ) === $x['name']['ancestors'] );
check( 'a secret container makes its children secret unless they opt out', true === ( $x['pin']['secret'] ?? null ) && false === ( $x['hint']['secret'] ?? null ) );
check( 'a custom type is one field, and its children are not fields', isset( $x['custom'] ) && ! isset( $x['inner'] ) && array( 'link' ) === array_keys( $x['list']['children'] ) );

// Its children still count for what abilities may see of it.
$schema = array( 'schema' => array( 'type' => 'array' ) );
$hush   = array(
	'exclude_from_abilities' => array( 'token', 'low' ),
	'sockets'                => array(
		$box( 'named', array( $name, array( 'id' => 'token' ) ), $schema ),
		$box( 'deep', array( array( 'type' => 'group', 'children' => array( array( 'id' => 'low' ) ) ) ), $schema ),
		$box( 'keyed', array( $name, $box( 'in', array( array( 'secret' => true ) ) ) ), $schema ),
		$box( 'form', array( array( 'type' => 'dataform', 'children' => array( array( 'id' => 'pw', 'type' => 'password' ) ) ) ), $schema ),
		$box( 'locked', array( array( 'id' => 'pw2', 'type' => 'password' ) ), $schema ),
		$box( 'plain', array( $name ), $schema ),
	),
);
$q      = Fields::from_page( $hush );
check( 'a child named in the exclusions excludes the custom field, at any depth', array( 'keyed', 'form', 'locked', 'plain' ) === array_keys( Fields::visible( $hush, $q ) ) && array( 'named', 'deep' ) === Fields::excluded_by_child( $hush, $q ) && array() === Fields::unknown_exclusions( $hush ) );
check( 'a secret child makes the custom field secret, at any depth', true === $q['keyed']['secret'] && true === $q['form']['secret'] && true === $q['locked']['secret'] && false === $q['plain']['secret'] );
finish();
