<?php
/**
 * The storage standard: the `store` page setting.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';

use WPSockets\Core\Core;
use function WPSockets\Core\wp_sockets_register_page;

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

fx_reset();
finish();
