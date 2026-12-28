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
check( 'text sanitized', 'hi' === Values::sanitize( $f['title'], ' <b>hi</b> ' ) );
check( 'textarea keeps newlines', "a\nb" === Values::sanitize( $f['notes'], "a\nb" ) );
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
finish();
