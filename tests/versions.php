<?php
/**
 * Two versions of the package side by side, in the load order the run asks for.
 *
 * Run it twice: as it is, and with the argument `other-first`.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

$main  = fx_sockets();
$other = $GLOBALS['fx_other'] ?? null;
if ( ! is_object( $other ) ) {
	check( 'the second copy is there (run `php tests/make-copies.php`)', false );
	finish();
}
$boot  = $GLOBALS['fx_log'];
$first = $GLOBALS['fx_other_first'];
$ns    = function ( $api ) {
	return ( new ReflectionClass( $api ) )->getNamespaceName();
};
$core  = function ( $api ) use ( $ns ) {
	return call_user_func( array( $ns( $api ) . '\\Core', 'instance' ) );
};
fx_reset();
delete_option( 'fx_other' );

check( 'nothing was logged while the two copies loaded', array() === $boot );
check( 'the two API objects are different classes, each in the namespace of its version', '9.9.9-rc.1' === $other->version() && 'WPSockets\\' . 'V9_9_9_rc_1' === $ns( $other ) && $ns( $main ) !== $ns( $other ) && ! $other instanceof $main );
$declared = get_declared_classes();
check( 'the switch says which copy loads first', $first === ( array_search( get_class( $other ), $declared, true ) < array_search( get_class( $main ), $declared, true ) ) );

// Each copy has its own pages.
check( 'each sees only its own page', array( 'title' => 'Other' ) === $other->get_settings( 'fx-other' ) && array() === $main->get_settings( 'fx-other' ) && array() === $other->get_settings( 'fx-basic' ) && isset( $core( $other )->get_pages()['fx-other'] ) && ! isset( $core( $main )->get_pages()['fx-other'] ) );
$registered = get_registered_settings();
check( 'both pages have their setting', isset( $registered['fx_basic_settings'], $registered['fx_other'] ) );
check( 'and their abilities', wp_has_ability( 'fx-basic-settings/get-settings' ) && wp_has_ability( 'fx-other/get-settings' ) && array( 'title' => 'Other' ) === wp_get_ability( 'fx-other/get-settings' )->execute( array() )['values'] );

// Each copy serves its own script.
$enqueued = function ( $api, string $slug ) use ( $core, $main, $other ) {
	$handles = array( $main->script_handle(), $other->script_handle() );
	array_map( 'wp_dequeue_script', $handles );
	array_map( 'wp_deregister_script', $handles );
	$core( $api )->enqueue_scripts( 'toplevel_page_' . $slug );
	return array_values( array_filter( $handles, 'wp_script_is' ) );
};
check( 'each copy enqueues its script under its own handle', 'wp-sockets-js-9.9.9-rc.1' === $other->script_handle() && array( $main->script_handle() ) === $enqueued( $main, 'fx-basic' ) && array( $other->script_handle() ) === $enqueued( $other, 'fx-other' ) );
check( 'from its own folder', content_url( 'wp-sockets-pkg/tests/.copies/other/assets/index.js' ) === wp_scripts()->registered[ $other->script_handle() ]->src );
check( "and nothing on the other copy's screen", array() === $enqueued( $main, 'fx-other' ) && array() === $enqueued( $other, 'fx-basic' ) );

// The stored format is shared. The pages are registered late, so neither is a registered setting.
$fields = array( array( 'id' => 'count', 'type' => 'number' ), array( 'id' => 'on', 'type' => 'checkbox' ), array( 'id' => 'rows', 'type' => 'repeater', 'children' => array( array( 'id' => 'name', 'type' => 'text' ) ) ) );
foreach ( array( 'fx-fmt-main' => $main, 'fx-fmt-other' => $other ) as $slug => $api ) {
	$api->register_page( $slug, array( 'id' => 'fx_fmt', 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => $fields ) );
}
$stored = array( 'count' => 7, 'on' => true, 'rows' => array( array( 'name' => 'n' ) ) );
update_option( 'fx_fmt', $stored );
check( 'one stored value is read the same by a page of each copy', $stored === $main->get_settings( 'fx-fmt-main' ) && $stored === $other->get_settings( 'fx-fmt-other' ) );
update_option( 'fx_fmt', $main->sanitize_settings( 'fx-fmt-main', array( 'count' => '8', 'on' => '1', 'rows' => array( array( 'name' => 'm' ) ) ) ) );
check( 'and what one copy cleans, the other reads', array( 'count' => 8, 'on' => true, 'rows' => array( array( 'name' => 'm' ) ) ) === $other->get_settings( 'fx-fmt-other' ) );
delete_option( 'fx_fmt' );

// The same version from another folder.
$classes = get_declared_classes();
$loaders = count( spl_autoload_functions() );
$same    = require __DIR__ . '/.copies/same/wp-sockets.php';
check( 'the same version from another folder gives the same object and declares nothing', $same === $main && get_declared_classes() === $classes && count( spl_autoload_functions() ) === $loaders );

check( 'no warning was logged, and no notice about the second copy', array() === preg_grep( '/^PHP: |fx-other|fx_other|fx-fmt|fx_fmt/', $GLOBALS['fx_log'] ) );

finish();
