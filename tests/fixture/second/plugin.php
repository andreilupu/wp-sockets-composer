<?php
/**
 * Fixture plugin on the same version as the main one, from the same package folder.
 *
 * @package WPSockets
 */

$GLOBALS['fx_other'] = require dirname( __DIR__, 3 ) . '/wp-sockets.php';
require_once dirname( __DIR__ ) . '/other-pages.php';
