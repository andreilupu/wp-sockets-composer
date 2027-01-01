<?php
/**
 * Fixture plugin that ships the package under test.
 *
 * @package WPSockets
 */

$GLOBALS['fx_main'] = require dirname( __DIR__, 3 ) . '/wp-sockets.php';
require_once dirname( __DIR__ ) . '/pages.php';
