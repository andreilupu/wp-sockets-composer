<?php
/**
 * Normal saves through the REST settings endpoint.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';
use WPSockets\Core\Core;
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
// Only a save through the settings endpoint is sanitized.
$direct    = array(
	'title'   => ' <i>x</i> ',
	'made_up' => 1,
);
$untouched = function () use ( $direct ) {
	update_option( 'fx_basic_settings', $direct );
	$same = get_option( 'fx_basic_settings' ) === $direct;
	delete_option( 'fx_basic_settings' );
	return $same;
};

fx_seed( 'fx_basic_settings', array( 'title' => 'Old' ) );
check( 'direct write stored as given', $untouched() );

update_option( 'fx_basic_settings', array( 'title' => 'Old', 'count' => 4 ) );
update_option( 'fx_basic_settings', array( 'title' => 'Old' ) );
check( 'direct write can remove a key', array( 'title' => 'Old' ) === get_option( 'fx_basic_settings' ) );

$res = fx_save( 'fx_basic_settings', array( 'title' => ' <i>Saved</i> ' ) );
check( 'REST save is still sanitized', 200 === $res->get_status() && array( 'title' => 'Saved' ) === get_option( 'fx_basic_settings' ) );
check( 'direct write after a REST save is untouched', $untouched() );

fx_user( 'subscriber' );
$res = fx_save( 'fx_basic_settings', array( 'title' => 'Nope' ) );
check( 'direct write after a forbidden save is untouched', 403 === $res->get_status() && $untouched() );
fx_user( 'administrator' );

$res = fx_save( 'posts_per_page', 'not a number' );
check( 'direct write after an invalid save is untouched', 400 === $res->get_status() && $untouched() );

// Write from inside another route's request.
$during = null;
$probe  = function ( $response, $handler, $request ) use ( &$during, $untouched ) {
	if ( '/wp/v2/posts' === $request->get_route() ) {
		$during = $untouched();
	}
	return $response;
};
add_filter( 'rest_request_before_callbacks', $probe, 20, 3 );
rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
remove_filter( 'rest_request_before_callbacks', $probe, 20 );
check( 'write during another route is untouched', true === $during );

// Core matches routes without regard to case.
$r = new WP_REST_Request( 'POST', '/WP/V2/Settings' );
$r->set_body_params( array( 'fx-off' => array( 'plain' => 'cased', 'stray' => 1 ) ) );
rest_do_request( $r );
check( 'route in another case is sanitized', array( 'plain' => 'cased' ) === get_option( 'fx-off' ) );

// A settings request made while a save is running must not switch the save's sanitizing off.
$nested = function ( $response, $handler, $request ) {
	if ( 'POST' === $request->get_method() ) {
		rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) );
	}
	return $response;
};
add_filter( 'rest_request_before_callbacks', $nested, 20, 3 );
fx_save( 'fx-off', array( 'plain' => 'nested', 'stray' => 1 ) );
remove_filter( 'rest_request_before_callbacks', $nested, 20 );
check( 'nested settings request keeps the save sanitized', array( 'plain' => 'nested' ) === get_option( 'fx-off' ) );
// A custom sanitizer rejects a value by returning an error or null.
$picky  = array(
	'id'                => 'code',
	'type'              => 'text',
	'sanitize_callback' => function ( $value ) {
		if ( 'bad' === $value ) {
			return new WP_Error( 'fx_bad', 'Bad code.' );
		}
		return 'none' === $value ? null : strtoupper( $value );
	},
);
$choice = array(
	'id'      => 'pick',
	'type'    => 'select',
	// The second choice passes validation but not after sanitizing, which collapses the spaces.
	'choices' => array( 'x', 'a  b' ),
);
$rows   = array(
	'id'       => 'rows',
	'type'     => 'repeater',
	'children' => array( $picky, $choice ),
);
$deep   = array(
	'id'       => 'deep',
	'type'     => 'repeater',
	'children' => array( $rows ),
);
// A repeater's own sanitizer does not excuse its result from the rules.
$register(
	'fx_junk',
	array(
		array(
			'id'                => 'rows',
			'type'              => 'repeater',
			'children'          => array(
				array(
					'id'   => 'name',
					'type' => 'text',
				),
			),
			'sanitize_callback' => function () {
				return 'garbage';
			},
		),
	)
);
$junk_rows = array( 'rows' => array( array( 'name' => 'kept' ) ) );
fx_seed( 'fx_junk', $junk_rows );
$res = fx_save( 'fx_junk', array( 'rows' => array( array( 'name' => 'new' ) ) ) );
check( "a repeater sanitizer's junk keeps the stored rows", 200 === $res->get_status() && get_option( 'fx_junk' ) === $junk_rows );
delete_option( 'fx_junk' );
$register( 'fx_picky', array( $picky, $rows, $deep ) );
$stored = array(
	'code' => 'OLD',
	'rows' => array(
		array(
			'code' => 'KEPT',
			'pick' => 'x',
		),
	),
	'deep' => array( array( 'rows' => array( array( 'pick' => 'x' ) ) ) ),
);
$keeps  = function ( $key, $value ) use ( $stored ) {
	fx_seed( 'fx_picky', $stored );
	$res = fx_save( 'fx_picky', array( $key => $value ) );
	return 200 === $res->get_status() && get_option( 'fx_picky' ) === $stored;
};
check( 'sanitizer error keeps stored value', $keeps( 'code', 'bad' ) );
check( 'sanitizer null keeps stored value', $keeps( 'code', 'none' ) );
check( 'sanitizer error in a row keeps the stored repeater', $keeps( 'rows', array( array( 'code' => 'fine' ), array( 'code' => 'bad' ) ) ) );
check( 'sanitizer null in a row keeps the stored repeater', $keeps( 'rows', array( array( 'code' => 'none' ) ) ) );
check(
	'invalid select beside a custom child keeps the stored repeater',
	$keeps(
		'rows',
		array(
			array(
				'code' => 'new',
				'pick' => 'zzz',
			),
		)
	)
);
check(
	'sibling of a custom child is rechecked after sanitizing',
	$keeps(
		'rows',
		array(
			array(
				'code' => 'new',
				'pick' => 'a  b',
			),
		)
	)
);
check( 'nested rows are rechecked after sanitizing', $keeps( 'deep', array( array( 'rows' => array( array( 'pick' => 'a  b' ) ) ) ) ) );
fx_seed( 'fx_picky', $stored );
fx_save(
	'fx_picky',
	array(
		'deep' => array(
			array(
				'rows' => array(
					array(
						'code' => 'new',
						'pick' => 'x',
					),
				),
			),
		),
	)
);
$o = get_option( 'fx_picky' );
check( 'good nested rows go through their sanitizers', array( array( 'rows' => array( array( 'code' => 'NEW', 'pick' => 'x' ) ) ) ) === $o['deep'] );
delete_option( 'fx_picky' );

$kept = array( array( 'name' => 'kept' ) );
fx_seed( 'fx_basic_settings', array( 'rows' => $kept ) );
$res = fx_save( 'fx_basic_settings', array( 'rows' => array_fill( 0, 101, array( 'name' => 'n' ) ) ) );
$o   = get_option( 'fx_basic_settings' );
check( 'repeater over its row limit keeps stored value', 200 === $res->get_status() && $kept === $o['rows'] );

// Two pages sharing one option. They are registered here, and only for this process.
$field = function ( $id, $type = 'text' ) {
	return array(
		'id'   => $id,
		'type' => $type,
	);
};
$share = array(
	'fx-shared-a' => array( $field( 'a' ), $field( 'both' ) ),
	'fx-shared-b' => array( $field( 'b' ), $field( 'both', 'number' ) ),
);
foreach ( $share as $slug => $sockets ) {
	Core::instance()->register_socket(
		$slug,
		array(
			'id'         => 'fx_shared',
			'page_title' => $slug,
			'menu_title' => $slug,
			'sockets'    => $sockets,
		)
	);
}
$only = function ( $pages ) use ( $share ) {
	return array_intersect_key( $pages, $share );
};
add_filter( 'wp_sockets_pages', $only );
delete_option( 'fx_shared' );
Core::instance()->register_settings();
remove_filter( 'wp_sockets_pages', $only );

$sent = array(
	'a'    => 'newa',
	'b'    => 'newb',
	'both' => 'words',
);
fx_save( 'fx_shared', $sent );
// Loose comparison: keys follow the order of the pages, not of the request.
check( 'first save keeps the fields of both pages', get_option( 'fx_shared' ) == $sent );
fx_seed(
	'fx_shared',
	array(
		'a' => 'olda',
		'b' => 'oldb',
	)
);
fx_save( 'fx_shared', $sent + array( 'stray' => 1 ) );
check( 'later save changes the fields of both pages', get_option( 'fx_shared' ) === $sent );
delete_option( 'fx_shared' );
finish();
