<?php
/**
 * Normal saves through the REST settings endpoint.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';
use WPSockets\Core\Settings;
fx_reset();
function fx_save( $option, $value ) {
	$r = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$r->set_body_params( array( $option => $value ) );
	return rest_do_request( $r );
}
fx_seed( 'fx_basic_settings', array( 'title' => 'Old', 'count' => 4, 'legacy_key' => 'keep me', 'mode' => 'b' ) );
$res = fx_save( 'fx_basic_settings', array( 'title' => ' <i>New</i> ', 'count' => '99', 'enabled' => '1', 'mode' => 'zzz', 'evil' => 'x', 'blob' => array( 'any' => 'thing' ), 'rows' => array( array( 'name' => 'n', 'qty' => '2', 'junk' => 1 ), 'not a row' ) ) );
$o   = get_option( 'fx_basic_settings' );
check( 'save succeeds', 200 === $res->get_status() );
check( 'text sanitized and stored', 'New' === $o['title'] );
check( 'invalid number keeps stored value', 4 === $o['count'] );
check( 'invalid select keeps stored value', 'b' === $o['mode'] );
check( 'string boolean cast', true === $o['enabled'] );
check( 'unknown incoming key dropped', ! isset( $o['evil'] ) );
check( 'legacy stored key kept', 'keep me' === $o['legacy_key'] );
check( 'schema-less custom type stored as received', array( 'any' => 'thing' ) === $o['blob'] );
check( 'bad repeater rows and keys dropped', array( array( 'name' => 'n', 'qty' => 2 ) ) === $o['rows'] );
fx_seed( 'fx_basic_settings', 'corrupted string' );
$res = fx_save( 'fx_basic_settings', array( 'title' => 'Fresh' ) );
check( 'non-array stored option treated as empty', 200 === $res->get_status() && array( 'title' => 'Fresh' ) === get_option( 'fx_basic_settings' ) );
fx_save( 'fx-off', array( 'plain' => 'works', 'stray' => 1 ) );
check( 'page without abilities is sanitized too', array( 'plain' => 'works' ) === get_option( 'fx-off' ) );
fx_save( 'fx_legacy', array( 'flag' => true ) );
check( 'custom sanitizer decides stored shape', array( 'flag' => '1' ) === get_option( 'fx_legacy' ) );

fx_seed( 'fx_basic_settings', array( 'title' => 'Old', 'count' => 'abc' ) );
$res = fx_save( 'fx_basic_settings', array( 'title' => array( 'not', 'text' ) ) );
$o   = get_option( 'fx_basic_settings' );
check( 'array for a text field keeps stored value', 200 === $res->get_status() && 'Old' === $o['title'] );
fx_save( 'fx_basic_settings', array( 'title' => 'Next' ) );
$o = get_option( 'fx_basic_settings' );
check( 'unsent invalid stored value left alone', 'abc' === $o['count'] && 'Next' === $o['title'] );

// Options registered here, for shapes the fixture pages do not have.
$register = function ( $option, $sockets ) {
	delete_option( $option );
	register_setting(
		'general',
		$option,
		array(
			'type'              => 'object',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
			),
			'default'           => array(),
			'sanitize_callback' => function ( $incoming ) use ( $option, $sockets ) {
				return Settings::sanitize_option( $option, array( 'sockets' => $sockets ), $incoming );
			},
		)
	);
};
$register(
	'fx_form',
	array(
		array(
			'type'     => 'dataform',
			'children' => array(
				array(
					'id'   => 'email',
					'type' => 'email',
				),
			),
		),
	)
);
fx_seed( 'fx_form', array( 'email' => 'a@example.test' ) );
$res = fx_save( 'fx_form', array( 'email' => 'nope' ) );
check( 'invalid dataform email keeps stored value', 200 === $res->get_status() && array( 'email' => 'a@example.test' ) === get_option( 'fx_form' ) );

$yes_no = array(
	'id'                => 'flag',
	'type'              => 'checkbox',
	'sanitize_callback' => function ( $value ) {
		return $value ? 'yes' : 'no';
	},
);
$nested = array(
	'id'       => 'outer',
	'type'     => 'repeater',
	'children' => array(
		array(
			'id'       => 'inner',
			'type'     => 'repeater',
			'children' => array( $yes_no ),
		),
	),
);
$register( 'fx_shapes', array( $yes_no, $nested ) );
fx_save(
	'fx_shapes',
	array(
		'flag'  => true,
		'outer' => array( 'junk', array( 'x' => 1, 'inner' => array( array( 'flag' => false, 'x' => 1 ), 2 ) ) ),
	)
);
// The first write of an option runs the sanitizer twice.
check( 'custom shapes survive the first write, nested rows cleaned', array( 'flag' => 'yes', 'outer' => array( array( 'inner' => array( array( 'flag' => 'no' ) ) ) ) ) === get_option( 'fx_shapes' ) );
delete_option( 'fx_form' );
delete_option( 'fx_shapes' );
finish();
