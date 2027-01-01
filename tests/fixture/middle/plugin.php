<?php
/**
 * Fixture plugin of the trio, on another version than `main` and `last`, once
 * `php tests/make-copies.php` made it. Registers its first page after `main` and before `last`.
 *
 * @package WPSockets
 */

$fx_entry = dirname( __DIR__, 3 ) . '/tests/.copies/other/wp-sockets.php';
if ( is_file( $fx_entry ) ) {
	$GLOBALS['fx_middle'] = require $fx_entry;
	$fx_register          = require dirname( __DIR__ ) . '/trio-pages.php';
	$fx_register( 'middle' );
}
unset( $fx_entry, $fx_register );
