<?php
/**
 * Two versions of the package side by side, in the load order the run asks for.
 *
 * Run it three times: as it is, with the argument `other-first`, and with `early-abilities`.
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

// The same option in both copies: the first copy wins.
$early = $GLOBALS['fx_early'];
$win   = $first ? $other : $main;
$lose  = $first ? $main : $other;
$w     = $win === $main ? 'main' : 'other';
$l     = $lose === $main ? 'main' : 'other';
$mine  = array_values( preg_grep( '/^PHP: |fx-other|fx-claim|fx_claim|fx-twin/', $boot ) );
check( 'at boot the later copy refused its page with one notice, naming the page and the option', 1 === count( $mine ) && false !== strpos( $mine[0], '"fx-claim-' . $l . '"' ) && false !== strpos( $mine[0], '"fx_claim"' ) );
check( 'and nothing else was logged', $early || 1 === count( $boot ) );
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

delete_option( 'fx_claim' );
check( 'the refused page is no page of its copy', array() === $lose->get_settings( 'fx-claim-' . $l ) && is_wp_error( $lose->validate_settings( 'fx-claim-' . $l, array() ) ) && ! isset( $core( $lose )->get_pages()[ 'fx-claim-' . $l ] ) );
check( 'the first copy keeps its page, and the setting has one sanitizer', array( 'a' => $w ) === $win->get_settings( 'fx-claim-' . $w ) && isset( $registered['fx_claim'] ) && 1 === count( $GLOBALS['wp_filter']['sanitize_option_fx_claim']->callbacks[10] ) );
check( 'the refused page has no abilities, or none that run if they were listed before it was refused', $early ? is_wp_error( wp_get_ability( 'fx-claim-' . $l . '/get-settings' )->execute( array() ) ) : ! wp_has_ability( 'fx-claim-' . $l . '/get-settings' ) );
check( 'the first copy has them', array( 'a' => $w ) === wp_get_ability( 'fx-claim-' . $w . '/get-settings' )->execute( array() )['values'] );

// The same slug in both copies. The menu is built in boot order, as WordPress would.
$before = count( $GLOBALS['fx_log'] );
$core( $win )->register_admin_pages();
$core( $lose )->register_admin_pages();
$said  = array_slice( $GLOBALS['fx_log'], $before );
$menus = array_count_values( array_column( $GLOBALS['menu'], 2 ) );
check( 'a slug that is an admin page already is refused with one notice naming it', 1 === count( $said ) && false !== strpos( $said[0], '"fx-twin"' ) && 1 === $menus['fx-twin'] );
check( 'a page refused for its option has no menu entry either', ! isset( $menus[ 'fx-claim-' . $l ] ) && 1 === $menus[ 'fx-claim-' . $w ] );
check( 'only the first copy serves that screen', array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && array() === $enqueued( $lose, 'fx-twin' ) && array() === $enqueued( $lose, 'fx-claim-' . $l ) );
check( 'a page refused for its slug alone keeps its setting', isset( $registered['fx_twin_main'], $registered['fx_twin_other'] ) );
$core( $win )->register_admin_pages();
$core( $win )->register_settings();
$core( $lose )->register_admin_pages();
check( 'a copy never refuses its own pages when its hooks run again', $before + 1 === count( $GLOBALS['fx_log'] ) && array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && isset( $core( $win )->get_pages()[ 'fx-claim-' . $w ] ) );

// A page registered after the settings is checked at once.
$late = function ( $api, string $slug, string $option, array $more = array() ) use ( $core ) {
	$before = count( $GLOBALS['fx_log'] );
	$api->register_page( $slug, $more + array( 'id' => $option, 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => array( array( 'id' => 'a', 'type' => 'text', 'default' => 'late' ) ) ) );
	return array( isset( $core( $api )->get_pages()[ $slug ] ), array_slice( $GLOBALS['fx_log'], $before ) );
};
list( $known, $said ) = $late( $lose, 'fx-late', 'fx_claim', array( 'abilities' => true ) );
check( 'a late page with an option of the first copy is refused with one notice, naming the page and the option', ! $known && 1 === count( $said ) && false !== strpos( $said[0], '"fx-late"' ) && false !== strpos( $said[0], '"fx_claim"' ) );
check( 'and no ability of it can run', is_wp_error( call_user_func( array( $ns( $lose ) . '\\Abilities', 'can' ), 'fx-late' ) ) && ! wp_has_ability( 'fx-claim/update-settings' ) );
check( 'registered again with a free option it is a page again', array( true, array() ) === $late( $lose, 'fx-late', 'fx_late_free' ) && array( 'a' => 'late' ) === $lose->get_settings( 'fx-late' ) );
list( $known, $said ) = $late( $lose, 'fx-late', 'fx_twin_' . $w );
check( 'and with another taken option it is refused again, with a new notice', ! $known && 1 === count( $said ) && false !== strpos( $said[0], '"fx_twin_' . $w . '"' ) );
check( 'a late page on an option of its own copy is not refused', array( true, array() ) === $late( $win, 'fx-late-own', 'fx_claim' ) );
check( 'nor is one with a store of its own', array( true, array() ) === $late( $lose, 'fx-late-store', 'fx_claim', array( 'store' => 'custom' ) ) );
$move = function ( $config ) {
	return array( 'id' => 'fx_claim' ) + $config;
};
add_filter( 'wp_sockets_page_config_fx-late-moved', $move );
check( 'the option that counts is the one the page config filter gives', false === $late( $lose, 'fx-late-moved', 'fx_late_free' )[0] );
remove_filter( 'wp_sockets_page_config_fx-late-moved', $move );

check( 'no warning was logged', array() === preg_grep( '/^PHP: /', $GLOBALS['fx_log'] ) );

finish();
