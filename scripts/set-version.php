<?php
/**
 * Stamps this copy of the package with a version: composer set-version -- <version>
 *
 * @package WPSockets
 */

namespace WPSockets\Dev;

require __DIR__ . '/lib.php';

try {
	$version = $argv[1] ?? '';
	foreach ( stamp( dirname( __DIR__ ), $version ) as $rewritten ) {
		echo $rewritten . "\n";
	}
	echo "Version is now {$version}. Run: composer dump-autoload\n";
} catch ( \Exception $e ) {
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}
