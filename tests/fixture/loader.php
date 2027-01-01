<?php
/**
 * Must-use plugin that loads the package and the fixture pages in the wp-env site.
 *
 * @package WPSockets
 */

$GLOBALS['fx_main'] = require WP_CONTENT_DIR . '/wp-sockets-pkg/wp-sockets.php';
require_once WP_CONTENT_DIR . '/wp-sockets-pkg/tests/fixture/pages.php';
