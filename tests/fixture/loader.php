<?php
/**
 * Must-use plugin that loads two fixture plugins in the wp-env site, each in a folder of its own:
 * `main`, which ships the package, and a rival.
 *
 * The rival is `other`, which ships another version. When `wp eval-file` gets the extra argument
 * `with-second` it is `second`, on the same version from the same package folder, and with
 * `with-third` it is `third`, on the same version from a package folder of its own. The package
 * folders of `other` and `third` are made by `php tests/make-copies.php`.
 *
 * The rival, whichever it is, loads after `main`, or before it with `other-first`. With
 * `early-abilities` the abilities are listed before the settings are registered, as a plugin that
 * reads them early on `init` does.
 *
 * With `with-trio` there is no rival: after `main` come `middle`, on another version, and `last`, on
 * the version of `main`.
 *
 * With `with-late` the only other plugin is `late`, on the version of `main`, whose first page comes
 * just before `main` registers its settings.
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

$fx_args = $_SERVER['argv'] ?? array();

$GLOBALS['fx_other_first'] = in_array( 'other-first', $fx_args, true );
$GLOBALS['fx_early']       = in_array( 'early-abilities', $fx_args, true );
$GLOBALS['fx_other']       = null;
$GLOBALS['fx_rival']       = 'other';
if ( in_array( 'with-second', $fx_args, true ) ) {
	$GLOBALS['fx_rival'] = 'second';
} elseif ( in_array( 'with-third', $fx_args, true ) ) {
	$GLOBALS['fx_rival'] = 'third';
}

if ( $GLOBALS['fx_early'] ) {
	// No arguments: do_action( 'init' ) passes '', and wp_get_abilities() takes an array.
	add_action( 'init', 'wp_get_abilities', 50, 0 );
}

$fx_plugins = $GLOBALS['fx_other_first'] ? array( $GLOBALS['fx_rival'], 'main' ) : array( 'main', $GLOBALS['fx_rival'] );
if ( in_array( 'with-trio', $fx_args, true ) ) {
	$fx_plugins = array( 'main', 'middle', 'last' );
} elseif ( in_array( 'with-late', $fx_args, true ) ) {
	$fx_plugins = array( 'main', 'late' );
}
foreach ( $fx_plugins as $fx_plugin ) {
	require WP_CONTENT_DIR . '/wp-sockets-pkg/tests/fixture/' . $fx_plugin . '/plugin.php';
}
unset( $fx_args, $fx_plugins, $fx_plugin );
