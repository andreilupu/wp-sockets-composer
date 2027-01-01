<?php
/**
 * Three plugins on two versions: what two of them claim goes to the one that registered a page first.
 *
 * The first pages come in the order `main`, `middle`, `last`. `middle` is on another version than the
 * other two. Run it with the argument `with-trio`, and again with `with-trio early-abilities`.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

$main   = fx_sockets();
$middle = $GLOBALS['fx_middle'] ?? null;
$last   = $GLOBALS['fx_last'] ?? null;
if ( ! is_object( $middle ) || ! is_object( $last ) ) {
	check( 'the trio is there (run `php tests/make-copies.php`, and give the argument `with-trio`)', false );
	finish();
}
$early   = $GLOBALS['fx_early'];
$options = array( 'fx_trio_name_middle', 'fx_trio_name_last', 'fx_trio_both' );
$clean   = function () use ( $options ) {
	fx_reset();
	foreach ( $options as $option ) {
		delete_option( $option );
		delete_option( $option . '_wp_sockets_history' );
	}
};
$clean();

// A plugin whose first page comes while abilities are being registered, after the others had their turn.
$tardy = fx_require_from( sys_get_temp_dir() . '/fx-tardy-' . uniqid() . '/load.php', dirname( __DIR__ ) . '/wp-sockets.php' );
$join  = function () use ( $tardy ) {
	$tardy->register_page( 'fx-trio-tardy', array( 'page_title' => 'T', 'menu_title' => 'T', 'abilities' => true, 'sockets' => array() ) );
};
if ( $early ) {
	$join();
} else {
	add_action( 'wp_abilities_api_init', $join );
}

$page_of = function ( string $name ) {
	$ability = wp_has_ability( $name ) ? wp_get_ability( $name ) : null;
	return $ability ? $ability->get_meta()['wp_sockets_page'] : null;
};
$value   = function ( string $name ) {
	$result = wp_has_ability( $name ) ? wp_get_ability( $name )->execute( array() ) : null;
	return is_array( $result ) ? $result['values'] : null;
};
$said    = function ( string $slug ) {
	return array_values( preg_grep( '/"' . $slug . '"/', $GLOBALS['fx_log'] ) );
};
wp_get_abilities();

check( 'the first and the last plugin are on one version, the middle one on another', get_class( $main ) === get_class( $last ) && $main !== $last && get_class( $main ) !== get_class( $middle ) );
$order = array_keys( get_registered_settings() );
$at    = array();
foreach ( array( 'fx_basic_settings', 'fx_trio_name_middle', 'fx_trio_name_last' ) as $option ) {
	$at[] = array_search( $option, $order, true );
}
$sorted = $at;
sort( $sorted );
check( 'settings are registered in the order of the first pages', ! in_array( false, $at, true ) && $sorted === $at );

// One abilities namespace, an option each.
check( 'contested ability names go to the plugin that registered a page first', 'fx-trio-name-middle' === $page_of( 'fx-trio-name/get-settings' ) && array( 'a' => 'middle' ) === $value( 'fx-trio-name/get-settings' ) );
check( 'the later plugin has one notice for them, and the first none', array( 'Page "fx-trio-name-last" has no abilities: "fx-trio-name/describe-settings" is already registered.' ) === $said( 'fx-trio-name-last' ) && array() === $said( 'fx-trio-name-middle' ) );
check( 'the first page of a namespace names the category', wp_has_ability_category( 'fx-trio-name' ) && 'fx-trio-name-middle' === wp_get_ability_category( 'fx-trio-name' )->get_label() );

// One option, and with it one abilities namespace.
check( 'who gets a contested option gets its ability names, and they work', isset( get_registered_settings()['fx_trio_both'] ) && 'fx-trio-both-middle' === $page_of( 'fx-trio-both/get-settings' ) && array( 'a' => 'middle' ) === $value( 'fx-trio-both/get-settings' ) );
$changed = wp_has_ability( 'fx-trio-both/update-settings' ) ? wp_get_ability( 'fx-trio-both/update-settings' )->execute( array( 'values' => array( 'a' => 'new' ) ) ) : null;
check( 'an update is stored, and read back by its plugin', is_array( $changed ) && array( 'a' => 'new' ) === get_option( 'fx_trio_both' ) && array( 'a' => 'new' ) === $middle->get_settings( 'fx-trio-both-middle' ) );
$refused = array( 'Page "fx-trio-both-last" of "last" was refused: the option "fx_trio_both" already belongs to a page of another plugin.' );
if ( $early ) {
	// Its names were taken before its option was.
	array_unshift( $refused, 'Page "fx-trio-both-last" has no abilities: "fx-trio-both/describe-settings" is already registered.' );
}
check( 'the later plugin is refused, and the first has no notice', array() === $last->get_settings( 'fx-trio-both-last' ) && $refused === $said( 'fx-trio-both-last' ) && array() === $said( 'fx-trio-both-middle' ) );

check( 'a plugin that comes after the abilities were registered has none, and one notice', array( 'Page "fx-trio-tardy" was registered after abilities were initialised, so it has none.' ) === $said( 'fx-trio-tardy' ) && ! wp_has_ability( 'fx-trio-tardy/get-settings' ) );
check( 'PHP complained about nothing', array() === preg_grep( '/^PHP: /', $GLOBALS['fx_log'] ) );

$clean();
finish();
