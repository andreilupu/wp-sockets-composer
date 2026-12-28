<?php
/**
 * Field definitions built from the fixture pages.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';
use WPSockets\Core\Core;
use WPSockets\Core\Fields;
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
$d    = Fields::from_page( $form );
$dv   = Fields::visible( $form, $d );
foreach ( $native as $type => $expected ) {
	$field = $d[ 'f_' . $type ];
	check(
		"dataform {$type} is built in",
		true === $field['known'] && $expected[0] === $field['schema'] && $expected[1] === $field['default'] && false === $field['secret'] && isset( $dv[ 'f_' . $type ] )
	);
}
$outside = Fields::from_page( array( 'sockets' => $children ) );
check( 'the same type outside a dataform is custom', false === $outside['f_color']['known'] && false === $outside['f_integer']['known'] );
finish();
