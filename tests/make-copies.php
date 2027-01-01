<?php
/**
 * Makes the copies of the package the tests load beside it: php tests/make-copies.php
 *
 * Run it on the host, and again after a change to the package.
 *
 * @package WPSockets
 */

namespace WPSockets\Dev;

require dirname( __DIR__ ) . '/scripts/lib.php';

$root   = dirname( __DIR__ );
$copies = $root . '/tests/.copies';

if ( is_dir( $copies ) ) {
	$inside = new \RecursiveIteratorIterator(
		new \RecursiveDirectoryIterator( $copies, \FilesystemIterator::SKIP_DOTS ),
		\RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $inside as $item ) {
		$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}
	rmdir( $copies );
}

// Folder name to the version it is stamped with.
foreach ( array( 'other' => '9.9.9-rc.1', 'same' => null ) as $name => $version ) {
	$copy = $copies . '/' . $name;
	copy_package( $root, $copy, array( 'src', 'assets', 'wp-sockets.php', 'composer.json' ) );
	if ( null !== $version ) {
		stamp( $copy, $version );
	}
	echo 'tests/.copies/' . $name . ' ' . read_version( $copy ) . "\n";
}
