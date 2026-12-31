<?php
/**
 * Casting, validating, sanitizing and preparing field values.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';
use WPSockets\Core\Core;
use WPSockets\Core\Fields;
use WPSockets\Core\Values;
$pages = Core::instance()->get_pages();
$f     = Fields::from_page( $pages['fx-basic'] );
check( 'cast checkbox strings', true === Values::cast( $f['enabled'], '1' ) && true === Values::cast( $f['enabled'], 'on' ) && false === Values::cast( $f['enabled'], '0' ) && false === Values::cast( $f['enabled'], '' ) );
check( 'cast number string', 5 === Values::cast( $f['count'], '5' ) && 2.5 === Values::cast( $f['count'], '2.5' ) );
check( 'cast empty number to null', null === Values::cast( $f['count'], '' ) );
check( 'valid text', true === Values::validate( $f['title'], 'short' ) );
$e = Values::validate( $f['title'], str_repeat( 'x', 21 ) );
check( 'text too long', is_wp_error( $e ) && 'wp_sockets_invalid_value' === $e->get_error_code() && 'title' === $e->get_error_data()['field'] );
check( 'number out of range', is_wp_error( Values::validate( $f['count'], 11 ) ) && is_wp_error( Values::validate( $f['count'], 0 ) ) );
check( 'select not in choices', is_wp_error( Values::validate( $f['mode'], 'z' ) ) && true === Values::validate( $f['mode'], 'c' ) );
check( 'wrong type', is_wp_error( Values::validate( $f['enabled'], 'yes please' ) ) );
check( 'repeater row ok', true === Values::validate( $f['rows'], array( array( 'name' => 'n', 'qty' => 2 ) ) ) );
check( 'repeater row not an object', is_wp_error( Values::validate( $f['rows'], array( 'oops' ) ) ) );
check( 'repeater row with unknown key', is_wp_error( Values::validate( $f['rows'], array( array( 'name' => 'n', 'evil' => 1 ) ) ) ) );
check( 'repeater over limit', is_wp_error( Values::validate( $f['rows'], array_fill( 0, 101, array( 'name' => 'n' ) ) ) ) );
check( 'custom schema validated', true === Values::validate( $f['tags'], array( 'a' ) ) && is_wp_error( Values::validate( $f['tags'], 'a' ) ) );
$raw = " <b>hi</b> 1 < 2\n a%20b ";
check( 'text is cleaned', 'hi 1 &lt; 2 ab' === Values::sanitize( $f['title'], $raw ) );
check( 'textarea is cleaned and keeps its line breaks', "hi 1 &lt; 2\n ab" === Values::sanitize( $f['notes'], $raw ) );
check( 'cleaning twice changes nothing more', 'hi 1 &lt; 2 ab' === Values::sanitize( $f['title'], 'hi 1 &lt; 2 ab' ) && "hi 1 &lt; 2\n ab" === Values::sanitize( $f['notes'], "hi 1 &lt; 2\n ab" ) );
$html                      = $f['notes'];
$html['sanitize_callback'] = 'wp_kses_post';
check( 'a sanitize_callback replaces the cleaning', '<b>hi</b> a%20b' === Values::sanitize( $html, '<b>hi</b> a%20b' ) );
check( 'text in a row is cleaned', array( array( 'name' => 'n', 'qty' => 1 ) ) === Values::sanitize( $f['rows'], array( array( 'name' => ' <i>n</i> ', 'qty' => 1 ) ) ) );
check( 'strings in a custom schema are not altered', array( ' <b>x</b> %20' ) === Values::sanitize( $f['tags'], array( ' <b>x</b> %20' ) ) );
check( 'a select value is not altered', 'a  <b>' === Values::sanitize( $f['mode'], 'a  <b>' ) );
check( 'a number can be null and a select empty, whatever the default', true === Values::validate( $f['count'], null ) && true === Values::validate( $f['mode'], '' ) );
check( 'a cleared number and select read as cleared', null === Values::prepare( $f['count'], '' ) && null === Values::prepare( $f['count'], null ) && '' === Values::prepare( $f['mode'], '' ) );
$legacy = Fields::from_page( $pages['fx-legacy'] );
check( 'custom sanitizer shapes storage', '1' === Values::sanitize( $legacy['flag'], true ) );
check( 'stored legacy shape reads as boolean', true === Values::prepare( $legacy['flag'], '1' ) && false === Values::prepare( $legacy['flag'], '0' ) );
$d = Values::defaults( $f );
check( 'defaults', 'Hello' === $d['title'] && 3 === $d['count'] && false === $d['enabled'] && 'a' === $d['mode'] );
// Validating a field's own default never fails.
$own = true;
foreach ( $f as $id => $field ) {
	$own = $own && true === Values::validate( $field, $field['default'] );
}
$bare = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'      => 'pick',
				'type'    => 'select',
				'choices' => array( 1, 2 ),
			),
			array(
				'id'   => 'amount',
				'type' => 'number',
			),
			array(
				'id'       => 'list',
				'type'     => 'repeater',
				'children' => array(
					array(
						'id'      => 'mode',
						'type'    => 'select',
						'choices' => array( 'a' ),
					),
					array(
						'id'   => 'n',
						'type' => 'number',
					),
				),
			),
		),
	)
);
check( 'own defaults validate', $own && true === Values::validate( $bare['pick'], '' ) && true === Values::validate( $bare['amount'], null ) );
check(
	'child defaults validate inside a row',
	true === Values::validate(
		$bare['list'],
		array(
			array(
				'mode' => '',
				'n'    => null,
			),
		)
	)
);
check( 'select cast to the choice type', 2 === Values::cast( $bare['pick'], '2' ) && true === Values::validate( $bare['pick'], 2 ) );

$form = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'       => 'form',
				'type'     => 'dataform',
				'children' => array(
					array(
						'id'   => 'on',
						'type' => 'toggle',
					),
					array(
						'id'   => 'size',
						'type' => 'integer',
						'min'  => 1,
						'max'  => 5,
					),
					array(
						'id'   => 'mail',
						'type' => 'email',
					),
					array(
						'id'   => 'link',
						'type' => 'url',
					),
					array(
						'id'   => 'tint',
						'type' => 'color',
					),
					array(
						'id'   => 'pass',
						'type' => 'password',
					),
				),
			),
		),
	)
);
check( 'toggle behaves as a checkbox', true === Values::cast( $form['on'], 'on' ) && true === Values::validate( $form['on'], false ) && is_wp_error( Values::validate( $form['on'], 'maybe' ) ) && true === Values::sanitize( $form['on'], true ) && false === Values::prepare( $form['on'], '0' ) );
check( 'integer cast and sanitized to int', 4 === Values::cast( $form['size'], '4' ) && 4 === Values::sanitize( $form['size'], '4' ) && null === Values::cast( $form['size'], '' ) );
check( 'integer limits honoured', true === Values::validate( $form['size'], 5 ) && is_wp_error( Values::validate( $form['size'], 6 ) ) && is_wp_error( Values::validate( $form['size'], 0 ) ) && is_wp_error( Values::validate( $form['size'], '3' ) ) );
check( 'email sanitized and checked', 'a@example.com' === Values::sanitize( $form['mail'], ' a@example.com ' ) && true === Values::validate( $form['mail'], 'a@example.com' ) && is_wp_error( Values::validate( $form['mail'], 'nope' ) ) );
check( 'url sanitized and checked', 'https://example.com/' === Values::sanitize( $form['link'], 'https://example.com/' ) && is_wp_error( Values::validate( $form['link'], 'javascript:alert(1)' ) ) );
check( 'dataform string sanitized', '#fff' === Values::sanitize( $form['tint'], '<b>#fff</b>' ) );

$raw = '  p<ss %41 "q\' <b>x</b>  ';
check( 'password stored unaltered', Values::sanitize( $form['pass'], $raw ) === $raw && Values::cast( $form['pass'], $raw ) === $raw );

$secretive = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'       => 'accounts',
				'type'     => 'repeater',
				'children' => array(
					array(
						'id'   => 'name',
						'type' => 'text',
					),
					array(
						'id'     => 'token',
						'type'   => 'text',
						'secret' => true,
					),
					array(
						'id'       => 'keys',
						'type'     => 'repeater',
						'children' => array(
							array(
								'id'   => 'label',
								'type' => 'text',
							),
							array(
								'id'     => 'key',
								'type'   => 'text',
								'secret' => true,
							),
						),
					),
				),
			),
		),
	)
)['accounts'];
$in        = array(
	array(
		'name'  => 'n',
		'token' => 'T',
		'keys'  => array(
			array(
				'label' => 'l',
				'key'   => 'K',
			),
		),
	),
);
$out       = array( array( 'name' => 'n' ) );
check( 'secret children accepted on the way in', Values::cast( $secretive, $in ) === $in && true === Values::validate( $secretive, $in ) && Values::sanitize( $secretive, $in ) === $in );
check( 'secret children never read back', Values::prepare( $secretive, $in ) === $out );
check( 'secret stripped from object rows', Values::prepare( $secretive, array( (object) $in[0] ) ) === $out );
check( 'corrupted repeater reads as empty', array() === Values::prepare( $secretive, 'x' ) && array() === Values::prepare( $secretive, array( 'x' ) ) );
check( 'nested repeater validated', is_wp_error( Values::validate( $secretive, array( array( 'keys' => array( array( 'evil' => 1 ) ) ) ) ) ) && is_wp_error( Values::validate( $secretive, array( array( 'keys' => 'x' ) ) ) ) );
$whole = $secretive;
// A repeater's own prepare_callback must not bring secrets back.
$whole['prepare_callback'] = function ( $stored ) {
	return $stored;
};
check( 'secrets stripped after a prepare_callback', Values::prepare( $whole, $in ) === $out );
// Values that cannot be converted faithfully stay invalid through cast and sanitize.
$rejected = function ( array $field, $bad ) {
	return is_wp_error( Values::validate( $field, Values::sanitize( $field, Values::cast( $field, $bad ) ) ) );
};
check( 'non-numeric number rejected', 'abc' === Values::cast( $bare['amount'], 'abc' ) && 'abc' === Values::sanitize( $bare['amount'], 'abc' ) && $rejected( $bare['amount'], 'abc' ) );
check( 'unrecognised boolean rejected', 'maybe' === Values::cast( $f['enabled'], 'maybe' ) && 'maybe' === Values::sanitize( $f['enabled'], 'maybe' ) && $rejected( $f['enabled'], 'maybe' ) );
check( 'array for text rejected', array( 'x' ) === Values::cast( $f['title'], array( 'x' ) ) && array( 'x' ) === Values::sanitize( $f['title'], array( 'x' ) ) && $rejected( $f['title'], array( 'x' ) ) && $rejected( $f['notes'], array( 'x' ) ) );
check( 'fraction for integer rejected', '2.5' === Values::cast( $form['size'], '2.5' ) && $rejected( $form['size'], 2.5 ) && 3 === Values::cast( $form['size'], '3.0' ) );
check( 'only the listed booleans are cast', 'no' === Values::cast( $f['enabled'], 'no' ) && false === Values::cast( $f['enabled'], 'off' ) && false === Values::cast( $f['enabled'], null ) && false === Values::cast( $f['enabled'], 'false' ) && true === Values::cast( $f['enabled'], 1 ) );
check( 'null is not an empty string or list', null === Values::cast( $f['title'], null ) && null === Values::cast( $f['mode'], null ) && null === Values::cast( $f['rows'], null ) );
$strings = true;
foreach ( array( 'mail', 'link', 'tint', 'pass' ) as $id ) {
	$strings = $strings && array( 'x' ) === Values::sanitize( $form[ $id ], array( 'x' ) ) && $rejected( $form[ $id ], array( 'x' ) );
}
check( 'array for any string type survives sanitize', $strings );
$object = new stdClass();
check( 'object for a string type survives sanitize', Values::sanitize( $form['mail'], $object ) === $object && Values::sanitize( $form['link'], $object ) === $object );
check( 'malformed address not emptied', $rejected( $form['mail'], 'nope' ) && $rejected( $form['link'], 'javascript:alert(1)' ) );
$mails = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'       => 'form',
				'type'     => 'dataform',
				'children' => array(
					array(
						'id'       => 'list',
						'type'     => 'repeater',
						'children' => array(
							array(
								'id'   => 'mail',
								'type' => 'email',
							),
						),
					),
				),
			),
		),
	)
);
$nested = array( array( 'mail' => array( 'x' ) ) );
check( 'array inside a row survives sanitize', Values::sanitize( $mails['list'], $nested ) === $nested );
check( 'invalid rows survive sanitize', $rejected( $f['rows'], 'x' ) && $rejected( $f['rows'], array( 'x' ) ) && $rejected( $f['rows'], array( array( 'evil' => 1 ) ) ) );
$custom = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'     => 'either',
				'type'   => 'fx_custom',
				'schema' => array(
					'anyOf' => array(
						array( 'type' => 'integer' ),
						array( 'type' => 'boolean' ),
					),
				),
			),
			array(
				'id'     => 'unique',
				'type'   => 'fx_custom',
				'schema' => array(
					'type'        => 'array',
					'uniqueItems' => true,
					'items'       => array( 'type' => 'string' ),
				),
			),
			array(
				'id'     => 'ratio',
				'type'   => 'fx_custom',
				'schema' => array( 'type' => 'number' ),
			),
		),
	)
);
check( 'custom anyOf mismatch not replaced', 'abc' === Values::sanitize( $custom['either'], 'abc' ) && $rejected( $custom['either'], 'abc' ) );
check( 'custom duplicate items not replaced', array( 'a', 'a' ) === Values::sanitize( $custom['unique'], array( 'a', 'a' ) ) && $rejected( $custom['unique'], array( 'a', 'a' ) ) );
check( 'custom number not zeroed', 'abc' === Values::sanitize( $custom['ratio'], 'abc' ) && $rejected( $custom['ratio'], 'abc' ) );
// Reading always yields a value that matches the schema.
$on = $f['enabled'];
// A default unlike false shows which of the two a read returned.
$on['default'] = '1';
check( 'stored off and null read as false', false === Values::prepare( $on, 'off' ) && false === Values::prepare( $on, null ) );
check( 'unreadable checkbox reads as the cast default', true === Values::prepare( $on, 'maybe' ) );
check( 'unreadable number reads as the cast default', 3 === Values::prepare( $f['count'], 'abc' ) && 3 === Values::prepare( $f['count'], 99 ) && null === Values::prepare( $bare['amount'], 'abc' ) );
check( 'unreadable string and select read as the default', 'Hello' === Values::prepare( $f['title'], array( 'x' ) ) && 'a' === Values::prepare( $f['mode'], 'zzz' ) );
$listed            = $f['rows'];
$listed['default'] = array( array( 'name' => 'd' ) );
check( 'unreadable repeater reads as the default', $listed['default'] === Values::prepare( $listed, 'x' ) && $listed['default'] === Values::prepare( $listed, null ) );
check( 'unreadable row value reads as the child default', array( array( 'qty' => null ) ) === Values::prepare( $f['rows'], array( array( 'qty' => 'abc' ) ) ) );
$called                     = $f['count'];
$called['prepare_callback'] = function () {
	return 'abc';
};
$broken                     = $listed;
$broken['prepare_callback'] = $called['prepare_callback'];
check( 'a prepare_callback result is checked too', 3 === Values::prepare( $called, 1 ) && $listed['default'] === Values::prepare( $broken, array() ) );
// A custom value that fails validation is never converted into one that passes.
$shaped = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'     => 'map',
				'type'   => 'fx_custom',
				'schema' => array( 'type' => 'object' ),
			),
			array(
				'id'     => 'size',
				'type'   => 'fx_custom',
				'schema' => array( 'type' => 'integer' ),
			),
		),
	)
);
check( 'custom array not split from a string', $rejected( $f['tags'], 'a,b' ) && 'a,b' === Values::cast( $f['tags'], 'a,b' ) && 'a,b' === Values::sanitize( $f['tags'], 'a,b' ) );
check( 'custom object not made from an empty string', $rejected( $shaped['map'], '' ) && '' === Values::cast( $shaped['map'], '' ) && '' === Values::sanitize( $shaped['map'], '' ) );
check( 'custom integer not made from a string', $rejected( $shaped['size'], '5' ) );
check( 'custom stored shape still read through core', array( 'a', 'b' ) === Values::prepare( $f['tags'], 'a,b' ) && 5 === Values::prepare( $shaped['size'], '5' ) );

$legacy_rows = Fields::from_page(
	array(
		'sockets' => array(
			array(
				'id'      => 'flag',
				'type'    => 'checkbox',
				'default' => '1',
			),
			array(
				'id'      => 'amount',
				'type'    => 'number',
				'default' => '',
			),
			array(
				'id'      => 'pick',
				'type'    => 'select',
				'default' => '',
				'choices' => array( 'a' ),
			),
			array(
				'id'       => 'list',
				'type'     => 'repeater',
				'children' => array(
					array(
						'id'   => 'name',
						'type' => 'text',
					),
					array(
						'id'      => 'qty',
						'type'    => 'number',
						'default' => '',
						'max'     => 10,
					),
					array(
						'id'       => 'inner',
						'type'     => 'repeater',
						'children' => array(
							array(
								'id'      => 'on',
								'type'    => 'checkbox',
								'default' => '1',
							),
							array(
								'id'   => 'label',
								'type' => 'text',
							),
						),
					),
				),
			),
		),
	)
);
$list        = $legacy_rows['list'];
check(
	'a legacy child default keeps both rows',
	array(
		array(
			'name' => 'a',
			'qty'  => null,
		),
		array(
			'name' => 'b',
			'qty'  => 2,
		),
	) === Values::prepare(
		$list,
		array(
			array(
				'name' => 'a',
				'qty'  => '',
			),
			array(
				'name' => 'b',
				'qty'  => '2',
			),
		)
	)
);
$bad_row = array(
	array(
		'name' => 'a',
		'qty'  => 99,
	),
);
$fixed   = array(
	array(
		'name' => 'a',
		'qty'  => null,
	),
);
check( 'one bad child keeps the others', Values::prepare( $list, $bad_row ) === $fixed );
$good = array( 'name' => 'g' );
check( 'a non-array row is dropped alone', array( $good, $good ) === Values::prepare( $list, array( $good, 'x', $good ) ) );
check(
	'nested rows are repaired one by one',
	array(
		array(
			'name'  => 'a',
			'inner' => array(
				array(
					'on'    => true,
					'label' => 'l',
				),
			),
		),
	) === Values::prepare(
		$list,
		array(
			array(
				'name'  => 'a',
				'inner' => array(
					array(
						'on'    => 'maybe',
						'label' => 'l',
					),
					7,
				),
			),
		)
	)
);
check( 'rows over the limit are kept', 101 === count( Values::prepare( $list, array_fill( 0, 101, $good ) ) ) );
check( 'a value that is not a list reads as the default', array() === Values::prepare( $list, $good ) );
$returns                     = $list;
$returns['prepare_callback'] = function ( $stored ) {
	return $stored;
};
check( 'a prepare_callback result is repaired row by row', Values::prepare( $returns, $bad_row ) === $fixed );
$cast_defaults = Values::defaults( $legacy_rows );
check( 'defaults are in schema form', true === $cast_defaults['flag'] && null === $cast_defaults['amount'] && '' === $cast_defaults['pick'] && array() === $cast_defaults['list'] );
$own = true;
foreach ( array( 'flag', 'amount', 'pick' ) as $id ) {
	$field = $legacy_rows[ $id ];
	$own   = $own && true === Values::validate( $field, Values::cast( $field, $field['default'] ) );
}
check( 'cast own default validates', $own && true === Values::validate( $legacy_rows['amount'], Values::cast( $legacy_rows['amount'], '' ) ) );
check( 'cast child default validates in a row', true === Values::validate( $list, Values::cast( $list, array( array( 'qty' => '' ) ) ) ) );
finish();
