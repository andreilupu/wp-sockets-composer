<?php
/**
 * A plugin whose first page comes on `init` at priority 100, before another plugin registered its
 * settings in that same priority.
 *
 * Run it with the argument `with-late`.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

$main = fx_sockets();
$late = $GLOBALS['fx_late'] ?? null;
if ( ! is_object( $late ) ) {
	check( 'the late plugin is there (give the argument `with-late`)', false );
	finish();
}
$boot = $GLOBALS['fx_log'];
fx_reset();

$said     = function ( string $slug, array $log ) {
	return array_values( preg_grep( '/"' . $slug . '"/', $log ) );
};
$enqueued = function ( $api, string $slug ) {
	wp_dequeue_script( $api->script_handle() );
	wp_deregister_script( $api->script_handle() );
	fx_core( $api )->enqueue_scripts( 'toplevel_page_' . $slug );
	return wp_script_is( $api->script_handle() );
};
$refused  = function ( string $option ) {
	return array( 'Page "fx-window-taken" of "late" was refused: the option "' . $option . '" already belongs to a page of another plugin.' );
};

check( 'the late plugin registered its pages before the other one registered its settings', $main !== $late && true === $GLOBALS['fx_window_open'] && isset( get_registered_settings()['fx_basic_settings'] ) );

fx_core( $main )->register_admin_pages();
fx_core( $late )->register_admin_pages();
$menus = array_count_values( array_column( $GLOBALS['menu'], 2 ) );

check( "its page on the other plugin's option is refused at boot, with one notice", $refused( 'fx_basic_settings' ) === $boot && $refused( 'fx_basic_settings' ) === $said( 'fx-window-taken', $GLOBALS['fx_log'] ) );
check( 'it is no page any more', array() === $late->get_settings( 'fx-window-taken' ) && is_wp_error( $late->validate_settings( 'fx-window-taken', array() ) ) );
check( 'it has no menu entry and no script', ! isset( $menus['fx-window-taken'] ) && ! $enqueued( $late, 'fx-window-taken' ) );
check( 'and no ability', ! wp_has_ability( 'fx-window/get-settings' ) && ! wp_has_ability( 'fx-window/update-settings' ) );
check( 'the other plugin keeps its page and its screen', 'Hello' === $main->get_setting( 'fx-basic', 'title' ) && 1 === $menus['fx-basic'] && $enqueued( $main, 'fx-basic' ) );
check( 'a page registered that late on an option of its own plugin is not refused', array( 'a' => 'main' ) === $main->get_settings( 'fx-window-own' ) && 1 === $menus['fx-window-own'] );
check( "nor is one on an option that is nobody's setting", array( 'a' => 'late' ) === $late->get_settings( 'fx-window-free' ) && 1 === $menus['fx-window-free'] && $enqueued( $late, 'fx-window-free' ) );
check( 'a page with a store of its own stays a page without a screen, with one notice', isset( fx_core( $late )->get_pages()['fx-window-store'] ) && ! isset( $menus['fx-window-store'] ) && ! $enqueued( $late, 'fx-window-store' ) && array( 'Page "fx-window-store" of "late" has no screen: its option id "fx_basic_settings" already belongs to a page of another plugin, and the screen would save into it.' ) === $said( 'fx-window-store', $GLOBALS['fx_log'] ) );

$late->register_page( 'fx-window-taken', array( 'id' => 'fx_window_free', 'page_title' => 'T', 'menu_title' => 'T', 'sockets' => array( array( 'id' => 'a', 'type' => 'text', 'default' => 'again' ) ) ) );
check( 'registered again with a free option it is a page again', array( 'a' => 'again' ) === $late->get_settings( 'fx-window-taken' ) && 1 === count( $said( 'fx-window-taken', $GLOBALS['fx_log'] ) ) );

fx_reset();
finish();
