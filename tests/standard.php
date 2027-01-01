<?php
/**
 * The storage standard: the `store` page setting, reading settings, and the helpers for a custom store.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\Core;
use function WPSockets\V0_2_0_alpha_1_dev\{wp_sockets_get_setting, wp_sockets_get_settings, wp_sockets_register_page, wp_sockets_sanitize_settings, wp_sockets_validate_settings};

$reported = array();
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) use ( &$reported ) {
		$reported[] = $message;
	},
	10,
	2
);
// How many notices the callback causes that hold the text.
$notices = function ( string $text, callable $callback ) use ( &$reported ) {
	$before = count( $reported );
	$callback();
	return count( preg_grep( '/' . preg_quote( $text, '/' ) . '/', array_slice( $reported, $before ) ) );
};

fx_reset();

// The `store` page setting.
$registered = get_registered_settings();
check( 'a page with its own store has no setting and no sanitizer', ! isset( $registered['fx_own'] ) && ! isset( $registered['fx-own'] ) && ! has_filter( 'sanitize_option_fx_own' ) );
check( 'a page without `store` still has both', isset( $registered['fx_basic_settings'] ) && has_filter( 'sanitize_option_fx_basic_settings' ) );
$count = $notices(
	'fx-own',
	function () {
		wp_get_abilities();
		wp_get_abilities();
	}
);
$names = array_keys( wp_get_abilities() );
check( 'a page with its own store has no abilities', array() === preg_grep( '/^fx-own/', $names ) && ! wp_has_ability_category( 'fx-own' ) );
check( 'which is reported once', 1 === $count );
check( 'other pages keep their abilities', in_array( 'fx-basic-settings/get-settings', $names, true ) );
$late  = function ( $slug, $extra ) use ( $notices ) {
	return $notices(
		$slug,
		function () use ( $slug, $extra ) {
			wp_sockets_register_page( $slug, $extra + array( 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => array() ) );
		}
	);
};
check( 'a late page with its own store is reported once', 1 === $late( 'fx-own-late', array( 'store' => 'x', 'abilities' => true ) ) );
check( 'without abilities there is nothing to report', 0 === $late( 'fx-own-quiet', array( 'store' => 'x' ) ) && 0 === $late( 'fx-own-off', array( 'store' => 'x', 'abilities' => false ) ) );

$init = function ( $slug ) {
	wp_scripts()->remove( 'wp-sockets-js' );
	Core::instance()->enqueue_scripts( 'toplevel_page_' . $slug );
	return implode( "\n", (array) wp_scripts()->get_data( 'wp-sockets-js', 'after' ) );
};
check( 'the script is told the store', false !== strpos( $init( 'fx-own' ), '"store":"my_table"' ) && false !== strpos( $init( 'fx-off' ), '"store":"option"' ) );

// Reading.
$text = function ( $id, $extra = array() ) {
	return $extra + array( 'id' => $id, 'type' => 'text' );
};
$page = function ( $slug, $sockets, $extra = array() ) {
	wp_sockets_register_page( $slug, $extra + array( 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => $sockets ) );
};
$page(
	'fx-read',
	array(
		$text( 'title', array( 'default' => 'Hello' ) ),
		array( 'id' => 'count', 'type' => 'number', 'default' => '3', 'max' => 10 ),
		array( 'id' => 'on', 'type' => 'checkbox' ),
		$text( 'key', array( 'secret' => true ) ),
		array(
			'id'       => 'accounts',
			'type'     => 'repeater',
			'children' => array(
				$text( 'name' ),
				$text( 'token', array( 'secret' => true ) ),
				array( 'id' => 'keys', 'type' => 'repeater', 'children' => array( $text( 'pin', array( 'secret' => true ) ) ) ),
			),
		),
		array( 'id' => 'blob', 'type' => 'fx_custom' ),
		array(
			'id'                => 'flag',
			'type'              => 'checkbox',
			'sanitize_callback' => function ( $value ) {
				return $value ? 'yes' : 'no';
			},
			'prepare_callback'  => function ( $stored ) {
				return 'yes' === $stored;
			},
		),
		array( 'id' => 7, 'type' => 'number' ),
	),
	array( 'id' => 'fx_read' )
);
delete_option( 'fx_read' );
$defaults = array(
	'title'    => 'Hello',
	'count'    => 3,
	'on'       => false,
	'key'      => '',
	'accounts' => array(),
	'blob'     => null,
	'flag'     => false,
	7          => null,
);
check( 'nothing stored reads as the defaults', wp_sockets_get_settings( 'fx-read' ) === $defaults );
fx_seed( 'fx_read', 'corrupted' );
check( 'so does a corrupted option', wp_sockets_get_settings( 'fx-read' ) === $defaults );
$accounts = array( array( 'name' => 'n', 'token' => 'T', 'keys' => array( array( 'pin' => 'P' ) ) ) );
fx_seed(
	'fx_read',
	array(
		'count'    => '7',
		'on'       => '1',
		'key'      => 'K',
		'accounts' => array( $accounts[0] + array( 'junk' => 1 ) ),
		'blob'     => array( 'any' => 'thing' ),
		'flag'     => 'yes',
		'legacy'   => 'x',
		7          => '2',
	)
);
$expected = array(
	'title'    => 'Hello',
	'count'    => 7,
	'on'       => true,
	'key'      => 'K',
	'accounts' => $accounts,
	'blob'     => array( 'any' => 'thing' ),
	'flag'     => true,
	7          => 2,
);
check( 'values are typed, secrets included, undeclared keys left out', wp_sockets_get_settings( 'fx-read' ) === $expected );
check( 'one field is read', 7 === wp_sockets_get_setting( 'fx-read', 'count', 'fb' ) && 'Hello' === wp_sockets_get_setting( 'fx-read', 'title', 'fb' ) && 2 === wp_sockets_get_setting( 'fx-read', '7' ) && wp_sockets_get_setting( 'fx-read', 'accounts' ) === $accounts );
check( 'an unknown field gives the fallback', 'fb' === wp_sockets_get_setting( 'fx-read', 'legacy', 'fb' ) && null === wp_sockets_get_setting( 'fx-read', 'nope' ) );
check( 'an unknown page gives nothing and the fallback', array() === wp_sockets_get_settings( 'fx-nope' ) && 'fb' === wp_sockets_get_setting( 'fx-nope', 'title', 'fb' ) );
fx_seed( 'fx_read', array( 'count' => null ) );
check( 'a cleared number is null, not the fallback', null === wp_sockets_get_setting( 'fx-read', 'count', 'fb' ) );
delete_option( 'fx_read' );
$got   = array();
$count = $notices(
	'fx-own',
	function () use ( &$got ) {
		$got = array( wp_sockets_get_settings( 'fx-own' ), wp_sockets_get_setting( 'fx-own', 'plain', 'fb' ) );
	}
);
check( 'a page with its own store cannot be read, which is reported', array( array(), 'fb' ) === $got && 2 === $count );

// Helpers for a custom store.
$page(
	'fx-help',
	array(
		$text( 'title', array( 'maxLength' => 20 ) ),
		array( 'id' => 'count', 'type' => 'number', 'min' => 1, 'max' => 10 ),
		array( 'id' => 'on', 'type' => 'checkbox' ),
		array( 'id' => 'rows', 'type' => 'repeater', 'children' => array( $text( 'name' ), array( 'id' => 'qty', 'type' => 'number' ) ) ),
		$text(
			'code',
			array(
				'sanitize_callback' => function ( $value ) {
					return 'bad' === $value ? new WP_Error( 'fx_bad', 'Bad code.' ) : strtoupper( $value );
				},
			)
		),
	),
	array( 'store' => 'x' )
);
check( 'valid values pass', true === wp_sockets_validate_settings( 'fx-help', array( 'title' => 'ok', 'count' => '5', 'on' => '1', 'rows' => array( array( 'name' => 'n' ) ), 'code' => 'a' ) ) && true === wp_sockets_validate_settings( 'fx-help', array() ) );
$e       = wp_sockets_validate_settings( 'fx-help', array( 'title' => 'ok', 'count' => 99, 'on' => 'maybe', 'rows' => array( array( 'evil' => 1 ) ), 'code' => 'bad', 'nope' => 1 ) );
$refused = is_wp_error( $e ) ? $e->get_error_data()['fields'] ?? array() : array();
check( 'every refused field is named', is_wp_error( $e ) && 'wp_sockets_invalid_value' === $e->get_error_code() && 400 === $e->get_error_data()['status'] && array( 'count', 'on', 'rows', 'code', 'nope' ) === array_keys( $refused ) );
check( 'each with its reason', 'Bad code.' === ( $refused['code'] ?? '' ) && array_filter( $refused, 'is_string' ) === $refused && ! in_array( '', $refused, true ) );
check( 'an unknown page never passes', is_wp_error( wp_sockets_validate_settings( 'fx-nope', array() ) ) );
$stored = array( 'count' => 4, 'legacy' => 'keep', 'title' => 'Old' );
$clean  = wp_sockets_sanitize_settings( 'fx-help', array( 'title' => '<b>New</b>', 'count' => 99, 'on' => '1', 'rows' => array( array( 'name' => '<i>n</i>', 'qty' => '2', 'evil' => 1 ), 'x' ), 'code' => 'abc', 'nope' => 1 ), $stored );
check( 'valid fields are taken over in stored form, text as typed, an invalid one keeps its value, unknown keys are dropped', array( 'count' => 4, 'legacy' => 'keep', 'title' => '<b>New</b>', 'on' => true, 'rows' => array( array( 'name' => '<i>n</i>', 'qty' => 2 ) ), 'code' => 'ABC' ) === $clean );
check( 'an invalid field with nothing stored is left out', array( 'on' => false ) === wp_sockets_sanitize_settings( 'fx-help', array( 'count' => 99, 'on' => '' ) ) );
check( 'for an unknown page nothing incoming is let through', $stored === wp_sockets_sanitize_settings( 'fx-nope', array( 'title' => 'x' ), $stored ) );
fx_seed( 'fx_basic_settings', array( 'count' => 9 ) );
check( 'the helpers work for the option store and do not read it', true === wp_sockets_validate_settings( 'fx-basic', array( 'title' => 'T' ) ) && array( 'title' => 'T' ) === wp_sockets_sanitize_settings( 'fx-basic', array( 'title' => 'T', 'count' => 99 ) ) && array( 'count' => 9 ) === get_option( 'fx_basic_settings' ) );
$same = array( 'code' => 'one' );
check( 'two calls in a row clean alike', array( 'code' => 'ONE' ) === wp_sockets_sanitize_settings( 'fx-help', $same ) && array( 'code' => 'ONE' ) === wp_sockets_sanitize_settings( 'fx-help', $same ) );
$rows    = array( 'rows' => array( (object) array( 'name' => 'a', 'qty' => 1 ), array( 'name' => 'b' ) ) );
$as_list = array( 'rows' => array( array( 'name' => 'a', 'qty' => 1 ), array( 'name' => 'b' ) ) );
check( 'an object row is a row for both helpers', true === wp_sockets_validate_settings( 'fx-help', $rows ) && wp_sockets_sanitize_settings( 'fx-help', $rows ) === $as_list );
$page( 'fx-deep', array( array( 'id' => 'outer', 'type' => 'repeater', 'children' => array( array( 'id' => 'inner', 'type' => 'repeater', 'children' => array( $text( 'leaf' ) ) ) ) ) ), array( 'store' => 'x' ) );
$deep = array( 'outer' => array( (object) array( 'inner' => array( (object) array( 'leaf' => 'l' ) ) ) ) );
check( 'at any depth', true === wp_sockets_validate_settings( 'fx-deep', $deep ) && array( 'outer' => array( array( 'inner' => array( array( 'leaf' => 'l' ) ) ) ) ) === wp_sockets_sanitize_settings( 'fx-deep', $deep ) );

// Notices about a page's config.
$page(
	'fx-notes',
	array(
		array( 'type' => 'text' ),
		$text( 'twice' ),
		$text( 'twice' ),
		$text( 'typo', array( 'sanitize_callback' => 'fx_no_such_function' ) ),
		$text( 'gone', array( 'prepare_callback' => array( 'Fx_No_Class', 'read' ) ) ),
		$text( 'fine', array( 'sanitize_callback' => 'trim', 'prepare_callback' => null ) ),
		array( 'id' => 'list', 'type' => 'repeater', 'children' => array( $text( 'deep', array( 'sanitize_callback' => 'fx_no_such_child' ) ) ) ),
	)
);
$before = count( $reported );
for ( $i = 0; $i < 3; $i++ ) {
	wp_sockets_get_setting( 'fx-notes', 'fine' );
	wp_sockets_get_settings( 'fx-notes' );
}
$told = array_slice( $reported, $before );
$told = function ( ...$parts ) use ( $told ) {
	$found = 0;
	foreach ( $told as $message ) {
		$message = html_entity_decode( $message, ENT_QUOTES );
		$has     = array_filter(
			$parts,
			function ( $part ) use ( $message ) {
				return false !== strpos( $message, $part );
			}
		);
		$found  += count( $has ) === count( $parts ) ? 1 : 0;
	}
	return $found;
};
check( 'a missing and a duplicate id are reported once, however often the page is read', 1 === $told( 'fx-notes', 'without an id' ) && 1 === $told( 'fx-notes', '"twice"' ) );
check( 'a callback that cannot be called is reported once, with its field', 1 === $told( 'fx-notes', '"typo"', 'sanitize_callback', 'fx_no_such_function' ) && 1 === $told( '"gone"', 'prepare_callback', 'Fx_No_Class::read' ) && 1 === $told( '"deep"', 'fx_no_such_child' ) );
check( 'a good or absent callback is not', 0 === $told( '"fine"' ) );
$page(
	'fx-limits',
	array(
		$text( 'both', array( 'maxLength' => 2, 'min' => 0, 'schema' => array( 'type' => 'string' ) ) ),
		$text( 'only_schema', array( 'schema' => array( 'type' => 'string' ) ) ),
		$text( 'only_limit', array( 'maxLength' => 2, 'schema' => array() ) ),
		array( 'id' => 'slider', 'type' => 'fx_slider', 'min' => 0, 'max' => 10, 'step' => 2, 'schema' => array( 'type' => 'integer' ) ),
	)
);
$read_limits = function () {
	wp_sockets_get_settings( 'fx-limits' );
	wp_sockets_get_settings( 'fx-limits' );
};
$before = count( $reported );
$read_limits();
$said = array_map( 'html_entity_decode', array_slice( $reported, $before ) );
check( 'a custom type may use those keys for its own control', array() === array_filter( $said, function ( $m ) { return false !== strpos( $m, '"slider"' ); } ) );
check( 'limits beside a schema are reported once, for that field only', 1 === count( $said ) && false !== strpos( $said[0], '"both"' ) && false !== strpos( $said[0], ': min, maxLength.' ) );
check( 'and the schema wins', true === wp_sockets_validate_settings( 'fx-limits', array( 'both' => 'longer' ) ) && is_wp_error( wp_sockets_validate_settings( 'fx-limits', array( 'only_limit' => 'longer' ) ) ) );
$page( 'fx-notes-b', array( array( 'type' => 'text' ), $text( 'twice' ), $text( 'twice' ) ) );
$read_b = function () {
	wp_sockets_get_settings( 'fx-notes-b' );
};
check( 'the same mistake on another page is reported too', 2 === $notices( 'fx-notes-b', $read_b ) && 0 === $notices( 'fx-notes-b', $read_b ) );
$read_own = function () {
	wp_sockets_get_settings( 'fx-own' );
};
check( 'reading a page with its own store again adds no notice', 0 === $notices( 'fx-own', $read_own ) );

// Pages that share an option id but not a store.
$register = function ( $slugs ) {
	$only = function ( $pages ) use ( $slugs ) {
		return array_intersect_key( $pages, array_flip( $slugs ) );
	};
	add_filter( 'wp_sockets_pages', $only );
	Core::instance()->register_settings();
	Core::instance()->register_settings();
	remove_filter( 'wp_sockets_pages', $only );
};
$page( 'fx-mix-a', array( $text( 'a' ) ), array( 'id' => 'fx_mix' ) );
$page( 'fx-mix-b', array( $text( 'b' ) ), array( 'id' => 'fx_mix', 'store' => 'x' ) );
$page( 'fx-mix-c', array( $text( 'c' ) ), array( 'id' => 'fx_mix' ) );
$count = $notices(
	'fx_mix',
	function () use ( $register ) {
		$register( array( 'fx-mix-a', 'fx-mix-b' ) );
	}
);
check( 'pages that share an option but not a store are reported once, and the option stays registered', 1 === $count && isset( get_registered_settings()['fx_mix'] ) );
$count = $notices(
	'fx_mix',
	function () use ( $register ) {
		$register( array( 'fx-mix-a', 'fx-mix-c' ) );
	}
);
check( 'pages that share both are not', 0 === $count );
unregister_setting( 'wp_sockets', 'fx_mix' );
fx_reset();
finish();
