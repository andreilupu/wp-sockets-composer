<?php
/**
 * Stamping a release with its version, and checking that it was stamped.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';
require dirname( __DIR__ ) . '/scripts/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\Sockets;
use function WPSockets\Dev\{copy_package, is_version, namespace_of, read_version, release_problem, stamp};

// The accepted format and the namespace.
check( 'the namespaces of the design', 'WPSockets\\' . 'V0_2_0_alpha_1' === namespace_of( '0.2.0-alpha.1' ) && 'WPSockets\\' . 'V1_0_0' === namespace_of( '1.0.0' ) && 'WPSockets\\' . 'V1_4_2' === namespace_of( '1.4.2' ) );
foreach ( array( '1.0.0', '0.2.0-alpha.1', '1.2.3-beta.10', '1.2.3-rc.2', '0.2.0-alpha.2-dev', '1.0.0-dev' ) as $v ) {
	check( $v . ' is accepted', is_version( $v ) );
}
foreach ( array( '', '1.0', 'v1.0.0', '1.0.0-RC.1', '1.0.0-alpha', '1.0.0-alpha.1.2', '1.0.0+build', '1.0.0-dev.1', '1.0.0-dev-alpha.1', '01.0.0', "1.0.0\n", ' 1.0.0' ) as $v ) {
	check( wp_json_encode( $v ) . ' is refused', ! is_version( $v ) );
}

// Stamping, in a copy of the tree.
$tmp = sys_get_temp_dir() . '/fx-stamp-' . uniqid();

// Every file of the copy, whatever its depth.
$files = function () use ( &$tmp ) {
	return new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tmp, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY );
};
// Relative path to content hash, sorted by path.
$hashes = function () use ( &$tmp, $files ) {
	$hashes = array();
	foreach ( $files() as $file ) {
		$hashes[ substr( $file->getPathname(), strlen( $tmp ) + 1 ) ] = md5_file( $file->getPathname() );
	}
	ksort( $hashes );
	return $hashes;
};
// The paths whose text names the namespace of that version.
$names = function ( $version ) use ( $hashes, &$tmp ) {
	$pattern = '/' . preg_quote( namespace_of( $version ), '/' ) . '(?![A-Za-z0-9_])/';
	return array_values(
		array_filter(
			array_keys( $hashes() ),
			function ( $path ) use ( $pattern, &$tmp ) {
				return 1 === preg_match( $pattern, str_replace( '\\\\', '\\', file_get_contents( $tmp . '/' . $path ) ) );
			}
		)
	);
};
// Run the copy's set-version command.
$run = function ( $argument ) use ( &$tmp ) {
	exec( PHP_BINARY . ' ' . escapeshellarg( $tmp . '/scripts/set-version.php' ) . ' ' . escapeshellarg( $argument ) . ' 2>&1', $output, $code );
	return array( $code, implode( "\n", $output ) );
};

copy_package( dirname( __DIR__ ), $tmp, array( 'src', 'tests', 'scripts', 'wp-sockets.php', 'composer.json' ) );
$before = $hashes();
$here   = read_version( $tmp );
$there  = '-dev' === substr( $here, -4 ) ? substr( $here, 0, -4 ) : $here . '-dev';
check( 'the version is read from the tree, and no copy of a copy is made', Sockets::VERSION === $here && array() === preg_grep( '/\.copies/', array_keys( $before ) ) );
$changed = stamp( $tmp, $there );
check( 'stamping rewrites src/, tests/, the entry file and composer.json', array() === array_diff( array( 'composer.json', 'src/Core.php', 'src/Sockets.php', 'tests/abilities-read.php', 'tests/lib.php', 'wp-sockets.php' ), $changed ) && array() === preg_grep( '/^scripts\//', $changed ) );
check( 'to the new version, everywhere', $there === read_version( $tmp ) && array() === $names( $here ) && count( $names( $there ) ) === count( $changed ) );
check( 'a grouped import is rewritten too', false !== strpos( file_get_contents( $tmp . '/tests/abilities-read.php' ), 'use ' . namespace_of( $there ) . '\\{Abilities, Core};' ) );
check( 'composer.json still maps one namespace', array( namespace_of( $there ) . '\\' => 'src/' ) === json_decode( file_get_contents( $tmp . '/composer.json' ), true )['autoload']['psr-4'] );
stamp( $tmp, $here );
check( 'a round trip leaves the tree unchanged', $before === $hashes() );
foreach ( array( '1.0.0-alpha.1', '1.0.0-alpha.10', '1.0.0-alpha.1', $here ) as $v ) {
	stamp( $tmp, $v );
}
check( 'so does one through a version that starts like the next', $before === $hashes() );
check( 'stamping the current version rewrites nothing', array() === stamp( $tmp, $here ) );
$refused = false;
try {
	stamp( $tmp, '1.0' );
} catch ( InvalidArgumentException $e ) {
	$refused = true;
}
check( 'an unaccepted version is refused and nothing is written', $refused && $before === $hashes() );

// The command.
$done = $run( '2.0.0-rc.1' );
check( 'the command stamps its own tree and reminds about the autoloader', 0 === $done[0] && '2.0.0-rc.1' === read_version( $tmp ) && false !== strpos( $done[1], 'composer dump-autoload' ) );
check( 'it refuses an unaccepted or missing version with exit code 1', 1 === $run( '2.0' )[0] && 1 === $run( '' )[0] && '2.0.0-rc.1' === read_version( $tmp ) );

// The release check.
check( 'on a tag, the tag is v + the version', '' === release_problem( '1.0.0', array( 'v1.0.0' ), array( 'v0.9.0', 'v1.0.0' ) ) && '' !== release_problem( '1.0.0-dev', array( 'v1.0.0' ), array( 'v1.0.0' ) ) && '' !== release_problem( '1.0.0', array( '1.0.0' ), array( '1.0.0' ) ) );
check( 'on a branch, the version is no tag', '' === release_problem( '1.0.1-dev', array(), array( 'v1.0.0' ) ) && '' !== release_problem( '1.0.0', array(), array( 'v0.9.0', 'v1.0.0' ) ) );
check( 'the problem names the tag', false !== strpos( release_problem( '1.0.0', array(), array( 'v1.0.0' ) ), 'v1.0.0' ) );

// Delete the copy, deepest paths first.
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tmp, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $path ) {
	if ( $path->isDir() ) {
		rmdir( $path->getPathname() );
	} else {
		unlink( $path->getPathname() );
	}
}
rmdir( $tmp );

finish();
