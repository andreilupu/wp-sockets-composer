<?php
/**
 * Must-use plugin that loads the package, a second version of it, and the fixture pages in the
 * wp-env site.
 *
 * The second version is made by `php tests/make-copies.php`. It loads after the package, or before
 * it when `wp eval-file` gets the extra argument `other-first`. With `early-abilities` the abilities
 * are listed before the settings are registered, as a plugin that reads them early on `init` does.
 *
 * @package WPSockets
 */

// Everything WordPress and PHP complained about since boot.
$GLOBALS['fx_log'] = array();
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) {
		$GLOBALS['fx_log'][] = html_entity_decode( wp_strip_all_tags( $message ), ENT_QUOTES );
	},
	10,
	2
);
set_error_handler(
	function ( $type, $message ) {
		// _doing_it_wrong() raises an E_USER_NOTICE, which the hook above already logged.
		if ( E_USER_NOTICE !== $type && ( error_reporting() & $type ) ) {
			$GLOBALS['fx_log'][] = 'PHP: ' . $message;
		}
		return false;
	}
);

$GLOBALS['fx_other_first'] = in_array( 'other-first', $_SERVER['argv'] ?? array(), true );
$GLOBALS['fx_early']       = in_array( 'early-abilities', $_SERVER['argv'] ?? array(), true );
$GLOBALS['fx_other']       = null;

if ( $GLOBALS['fx_early'] ) {
	// No arguments: do_action( 'init' ) passes '', and wp_get_abilities() takes an array.
	add_action( 'init', 'wp_get_abilities', 50, 0 );
}

$fx_load = array(
	'main'  => function () {
		$GLOBALS['fx_main'] = require WP_CONTENT_DIR . '/wp-sockets-pkg/wp-sockets.php';
		require_once WP_CONTENT_DIR . '/wp-sockets-pkg/tests/fixture/pages.php';
	},
	'other' => function () {
		$entry = WP_CONTENT_DIR . '/wp-sockets-pkg/tests/.copies/other/wp-sockets.php';
		if ( is_file( $entry ) ) {
			$GLOBALS['fx_other'] = require $entry;
			require_once WP_CONTENT_DIR . '/wp-sockets-pkg/tests/fixture/other-pages.php';
		}
	},
);
foreach ( $GLOBALS['fx_other_first'] ? array( 'other', 'main' ) : array( 'main', 'other' ) as $fx_copy ) {
	$fx_load[ $fx_copy ]();
}
unset( $fx_load, $fx_copy );
