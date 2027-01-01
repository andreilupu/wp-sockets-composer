<?php
/**
 * Normal saves through the REST settings endpoint.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';
use WPSockets\V0_2_0_alpha_1_dev\Core;
use WPSockets\V0_2_0_alpha_1_dev\Settings;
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
check( 'text stored as typed', ' <i>New</i> ' === $o['title'] );
check( 'invalid number keeps stored value', 4 === $o['count'] );
check( 'invalid select keeps stored value', 'b' === $o['mode'] );
check( 'string boolean cast', true === $o['enabled'] );
check( 'a key no socket declares is stored as received', 'x' === ( $o['evil'] ?? null ) );
check( 'legacy stored key kept', 'keep me' === $o['legacy_key'] );
check( 'schema-less custom type stored as received', array( 'any' => 'thing' ) === $o['blob'] );
check( 'what is not a row is dropped, a row key no child declares is kept', array( array( 'name' => 'n', 'qty' => 2, 'junk' => 1 ) ) === $o['rows'] );
// Core matches a route that ends in a newline too, so such a save must not skip the checks.
$r = new WP_REST_Request( 'POST', "/wp/v2/settings\n" );
$r->set_body_params( array( 'fx_basic_settings' => array( 'count' => 99, 'mode' => 'zzz', 'title' => 'By newline' ) ) );
$res = rest_do_request( $r );
$o   = get_option( 'fx_basic_settings' );
check( 'a route ending in a newline is sanitized too', 200 === $res->get_status() && 'By newline' === $o['title'] && 4 === $o['count'] && 'b' === $o['mode'] && 'keep me' === $o['legacy_key'] );
fx_seed( 'fx_basic_settings', 'corrupted string' );
$res = fx_save( 'fx_basic_settings', array( 'title' => 'Fresh' ) );
check( 'non-array stored option treated as empty', 200 === $res->get_status() && array( 'title' => 'Fresh' ) === get_option( 'fx_basic_settings' ) );
// A number sent for a text field is stored as a string: the sign that a save was sanitized.
fx_save( 'fx-off', array( 'plain' => 5, 'stray' => 1 ) );
check( 'page without abilities is sanitized too', array( 'plain' => '5', 'stray' => 1 ) === get_option( 'fx-off' ) );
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
check( 'invalid email keeps stored value', 200 === $res->get_status() && array( 'email' => 'a@example.test' ) === get_option( 'fx_form' ) );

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
check( 'custom shapes survive the first write, nested rows cleaned but their keys kept', array( 'flag' => 'yes', 'outer' => array( array( 'x' => 1, 'inner' => array( array( 'flag' => 'no', 'x' => 1 ) ) ) ) ) === get_option( 'fx_shapes' ) );
delete_option( 'fx_form' );
delete_option( 'fx_shapes' );
// Only a save through the settings endpoint is sanitized.
$direct    = array(
	'title'   => 5,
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

$res = fx_save( 'fx_basic_settings', array( 'title' => 5 ) );
check( 'REST save is still sanitized', 200 === $res->get_status() && array( 'title' => '5' ) === get_option( 'fx_basic_settings' ) );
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
$r->set_body_params( array( 'fx-off' => array( 'plain' => 6 ) ) );
rest_do_request( $r );
check( 'route in another case is sanitized', array( 'plain' => '6', 'stray' => 1 ) === get_option( 'fx-off' ) );

// A settings request made while a save is running must not switch the save's sanitizing off.
$nested = function ( $response, $handler, $request ) {
	if ( 'POST' === $request->get_method() ) {
		rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) );
	}
	return $response;
};
add_filter( 'rest_request_before_callbacks', $nested, 20, 3 );
fx_save( 'fx-off', array( 'plain' => 7 ) );
remove_filter( 'rest_request_before_callbacks', $nested, 20 );
check( 'nested settings request keeps the save sanitized', array( 'plain' => '7', 'stray' => 1 ) === get_option( 'fx-off' ) );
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
	// Text cleaning would collapse the spaces of the second choice.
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
$spaced = array( array( 'rows' => array( array( 'pick' => 'a  b' ) ) ) );
fx_save( 'fx_picky', array( 'deep' => $spaced ) );
check( 'a select choice is stored unaltered, in nested rows too', get_option( 'fx_picky' )['deep'] === $spaced );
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
check( 'later save changes the fields of both pages', get_option( 'fx_shared' ) === $sent + array( 'stray' => 1 ) );
delete_option( 'fx_shared' );

// Text is code as often as prose: it must come back byte for byte.
foreach ( array( "if (a<b && c>d) { x = '<div>'; }", "url('a%20b.png')" ) as $code ) {
	fx_save( 'fx_basic_settings', array( 'notes' => $code, 'rows' => array( array( 'name' => $code ) ) ) );
	$o = get_option( 'fx_basic_settings' );
	check( "a textarea and text in a row keep {$code}", $code === $o['notes'] && array( array( 'name' => $code ) ) === $o['rows'] );
}
$register(
	'fx_text',
	array(
		array( 'id' => 'short', 'type' => 'text', 'maxLength' => 5 ),
		array( 'id' => 'key', 'type' => 'text', 'secret' => true ),
		array( 'id' => 'plain', 'type' => 'text', 'sanitize_callback' => 'sanitize_text_field' ),
	)
);
fx_save( 'fx_text', array( 'short' => 'a < b', 'key' => 'k%2Fey<x>1', 'plain' => ' <b>x</b> ' ) );
check( 'text at its length limit and a key are stored as sent, a field with a sanitizer is cleaned', array( 'short' => 'a < b', 'key' => 'k%2Fey<x>1', 'plain' => 'x' ) === get_option( 'fx_text' ) );
delete_option( 'fx_text' );

// Every built-in type is checked wherever it sits.
$trio = array(
	array( 'id' => 'on', 'type' => 'toggle' ),
	array( 'id' => 'mail', 'type' => 'email' ),
	array( 'id' => 'pass', 'type' => 'password' ),
);
$register( 'fx_trio', array_merge( $trio, array( array( 'id' => 'rows', 'type' => 'repeater', 'children' => $trio ), array( 'id' => 'tint', 'type' => 'color', 'schema' => array( 'type' => 'object' ) ) ) ) );
$sent = array( 'on' => '1', 'mail' => 'a@example.test', 'pass' => ' p<b>%41 ' );
$kept = array( 'on' => true, 'mail' => 'a@example.test', 'pass' => ' p<b>%41 ' );
$tint = array( 'r' => '<1>' );
fx_save( 'fx_trio', $sent + array( 'rows' => array( $sent ), 'tint' => $tint ) );
$all = $kept + array( 'rows' => array( $kept ), 'tint' => $tint );
check( 'toggle, email and password are stored by their rules at the top level and in rows', get_option( 'fx_trio' ) === $all );
fx_save( 'fx_trio', array( 'on' => 'maybe', 'mail' => 'nope', 'rows' => array( array( 'mail' => 'nope' ) ), 'tint' => 'red' ) );
check( 'and what breaks a rule, or the schema of a custom color, keeps the stored value', get_option( 'fx_trio' ) === $all );
delete_option( 'fx_trio' );

// A tab needs no type. A custom type may render its children, which the package cannot know.
$inside = array(
	array(
		'id'   => 'amount',
		'type' => 'number',
	),
	array(
		'id'   => 'words',
		'type' => 'text',
	),
);
$register( 'fx_tabs', array( array( 'id' => 'tab', 'children' => $inside ) ) );
fx_seed( 'fx_tabs', array( 'amount' => 1, 'words' => 'old' ) );
fx_save( 'fx_tabs', array( 'amount' => '7', 'words' => 'new' ) );
check( 'a tab without a type saves its children', array( 'amount' => 7, 'words' => 'new' ) === get_option( 'fx_tabs' ) );
fx_save( 'fx_tabs', array( 'amount' => 'many' ) );
check( 'a tab without a type has its children checked', 7 === get_option( 'fx_tabs' )['amount'] );
$register( 'fx_boxes', array( array( 'id' => 'tab', 'type' => 'fx_box', 'children' => $inside ) ) );
fx_seed( 'fx_boxes', array( 'amount' => 1, 'words' => 'old' ) );
fx_save( 'fx_boxes', array( 'amount' => '7', 'words' => 'new' ) );
check( 'what the children of a custom type write is stored as received', array( 'amount' => '7', 'words' => 'new' ) === get_option( 'fx_boxes' ) );
// A custom list describes its rows with children. A page field may have the id of one.
$register(
	'fx_lists',
	array(
		array( 'id' => 'list', 'type' => 'fx_list', 'children' => array( array( 'id' => 'words', 'type' => 'number' ) ) ),
		$inside[1],
	)
);
fx_seed( 'fx_lists', array( 'words' => 'large' ) );
fx_save( 'fx_lists', array( 'words' => 'huge' ) );
check( 'a custom child does not type a page field of the same id', array( 'words' => 'huge' ) === get_option( 'fx_lists' ) );
delete_option( 'fx_tabs' );
delete_option( 'fx_boxes' );
delete_option( 'fx_lists' );

// The callback of a custom type without a schema runs. An error may carry no message.
$loose = array(
	'id'                => 'loose',
	'type'              => 'fx_custom',
	'sanitize_callback' => function ( $value ) {
		if ( 'null' === $value ) {
			return null;
		}
		return 'bad' === $value ? new WP_Error( 'fx_bad', null ) : array( 'made' => $value );
	},
);
$mute  = array(
	'id'                => 'mute',
	'type'              => 'text',
	'sanitize_callback' => function ( $value ) {
		return new WP_Error( 'fx_bad', 'null' === $value ? null : array( 'not', 'text' ) );
	},
);
$register( 'fx_loose', array( $loose, $mute ) );
fx_save( 'fx_loose', array( 'loose' => 'x' ) );
check( 'a schema-less field goes through its sanitizer', array( 'loose' => array( 'made' => 'x' ) ) === get_option( 'fx_loose' ) );
foreach ( array( 'bad', 'null' ) as $value ) {
	fx_save( 'fx_loose', array( 'loose' => $value ) );
	check( "a schema-less field keeps its value when its sanitizer refuses ({$value})", array( 'loose' => array( 'made' => 'x' ) ) === get_option( 'fx_loose' ) );
}
fx_seed( 'fx_loose', array( 'mute' => 'kept' ) );
foreach ( array( 'null', 'array' ) as $value ) {
	try {
		$status = fx_save( 'fx_loose', array( 'mute' => $value ) )->get_status();
	} catch ( Throwable $thrown ) {
		$status = get_class( $thrown );
	}
	check( "an error whose message is {$value} keeps the stored value", 200 === $status && array( 'mute' => 'kept' ) === get_option( 'fx_loose' ) );
}
delete_option( 'fx_loose' );

// A declared default does not stop a number or a select from being cleared.
fx_seed( 'fx_basic_settings', array( 'count' => 4, 'mode' => 'b' ) );
fx_save( 'fx_basic_settings', array( 'count' => '', 'mode' => '' ) );
check( 'a number and a select with defaults can be cleared', array( 'count' => null, 'mode' => '' ) === get_option( 'fx_basic_settings' ) );

// What wp-admin/options.php does when Settings > General is saved: null for each option of the group not posted.
global $new_allowed_options;
$kept = array( 'title' => 'Kept' );
fx_seed( 'fx_basic_settings', $kept );
foreach ( preg_grep( '/^fx/', $new_allowed_options['general'] ?? array() ) as $option ) {
	update_option( $option, null );
}
check( 'saving Settings > General leaves the option alone', get_option( 'fx_basic_settings' ) === $kept );
check( 'options are registered in their own group', in_array( 'fx_basic_settings', $new_allowed_options['wp_sockets'] ?? array(), true ) );
$shown = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();
$res   = fx_save( 'fx_basic_settings', array( 'title' => 'Still saved' ) );
check( 'the settings endpoint still shows and saves the option', $kept === (array) ( $shown['fx_basic_settings'] ?? null ) && 200 === $res->get_status() && 'Still saved' === get_option( 'fx_basic_settings' )['title'] );
finish();
