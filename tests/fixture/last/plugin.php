<?php
/**
 * Fixture plugin of the trio, on the same version as `main`. Registers its first page last.
 *
 * @package WPSockets
 */

$GLOBALS['fx_last'] = require dirname( __DIR__, 3 ) . '/wp-sockets.php';
$fx_register        = require dirname( __DIR__ ) . '/trio-pages.php';
$fx_register( 'last' );
unset( $fx_register );
