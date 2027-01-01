<?php
/**
 * The version in Sockets::VERSION agrees with every namespace of the package.
 *
 * @package WPSockets
 */

use WPSockets\V0_2_0_alpha_1_dev\Sockets;

require __DIR__ . '/lib.php';

$root    = dirname( __DIR__ );
$version = Sockets::VERSION;
$ns      = 'WPSockets\\V' . preg_replace( '/[^A-Za-z0-9]/', '_', $version );
$named   = '/^namespace ' . preg_quote( $ns, '/' ) . ';$/m';

check( 'the version has the accepted form', 1 === preg_match( '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-(alpha|beta|rc)\.(0|[1-9]\d*))?(-dev)?$/D', $version ) );
check( 'the API class is in the namespace of its version', $ns . '\\Sockets' === Sockets::class && $version === Sockets::instance()->version() );

// Every PHP file of src/, whatever its depth. A file in a subfolder declares the namespace of its folder.
$sources = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$sources[ substr( $file->getPathname(), strlen( $root . '/src/' ) ) ] = $file->getPathname();
	}
}
ksort( $sources );
foreach ( $sources as $name => $file ) {
	$code   = file_get_contents( $file );
	$folder = '.' === dirname( $name ) ? '' : '\\' . str_replace( '/', '\\', dirname( $name ) );
	check( $name . ' declares that namespace', 1 === preg_match( '/^namespace ' . preg_quote( $ns . $folder, '/' ) . ';$/m', $code ) );
	check( $name . ' has the unstamped @package tag', 1 === preg_match( '/^ \* @package WPSockets$/m', $code ) );
}
$composer = json_decode( file_get_contents( $root . '/composer.json' ), true );
check( 'composer.json maps that namespace, and no other, to src/', array( $ns . '\\' => 'src/' ) === $composer['autoload']['psr-4'] );
$map = require $root . '/vendor/composer/autoload_psr4.php';
check( "Composer's generated map agrees (else run composer dump-autoload)", isset( $map[ $ns . '\\' ] ) && 1 === count( preg_grep( '/^WPSockets\\\\/', array_keys( $map ) ) ) );
$stale = array();
foreach ( array_merge( array_values( $sources ), glob( $root . '/tests/*.php' ), glob( $root . '/tests/fixture/*.php' ) ) as $file ) {
	if ( false !== strpos( file_get_contents( $file ), 'WPSockets\\Core' ) ) {
		$stale[] = basename( $file );
	}
}
check( 'no file names the old namespace', array() === $stale );
check( 'wp-sockets.php declares that namespace', 1 === preg_match( $named, file_get_contents( $root . '/wp-sockets.php' ) ) );
check( 'composer.json loads no file at boot', ! isset( $composer['autoload']['files'] ) );

finish();
