<?php
/**
 * Fixture plugin that ships another version of the package, once `php tests/make-copies.php` made it.
 *
 * @package WPSockets
 */

$fx_entry = dirname( __DIR__, 3 ) . '/tests/.copies/other/wp-sockets.php';
if ( is_file( $fx_entry ) ) {
	$GLOBALS['fx_other'] = require $fx_entry;
	require_once dirname( __DIR__ ) . '/other-pages.php';
}
unset( $fx_entry );
