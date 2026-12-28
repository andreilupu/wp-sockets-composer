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
finish();
