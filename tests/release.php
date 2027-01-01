<?php
/**
 * Stamping a release with its version, and checking that it was stamped.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';
require dirname( __DIR__ ) . '/scripts/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\Sockets;
use function WPSockets\Dev\{copy_package, is_version, namespace_of, read_version, release_problem, stamp, unstamped};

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
// Run the copy's check-version command, with a stand-in for git that answers with these tags.
$verify = function ( string $at_head = '', string $tags = '', int $git_exit = 0 ) use ( &$tmp ) {
	$bin = $tmp . '/bin';
	if ( ! is_dir( $bin ) ) {
		mkdir( $bin );
		file_put_contents( $bin . '/git', "#!/bin/sh\ncase \"\$*\" in *--points-at*) printf %s \"\$FX_HEAD\";; *) printf %s \"\$FX_TAGS\";; esac\nexit \$FX_EXIT\n" );
		chmod( $bin . '/git', 0755 );
	}
	$env = 'PATH=' . escapeshellarg( $bin . ':' . getenv( 'PATH' ) ) . ' FX_HEAD=' . escapeshellarg( $at_head ) . ' FX_TAGS=' . escapeshellarg( $tags ) . ' FX_EXIT=' . $git_exit . ' ';
	exec( $env . PHP_BINARY . ' ' . escapeshellarg( $tmp . '/scripts/check-version.php' ) . ' 2>&1', $output, $code );
	unlink( $bin . '/git' );
	rmdir( $bin );
	return array( $code, implode( "\n", array_filter( $output ) ) );
};
// The message of the exception that stamping the copy throws, or null when it throws none.
$error = function ( string $version ) use ( &$tmp ) {
	try {
		stamp( $tmp, $version );
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	return null;
};
// Replace text in one file of the copy.
$edit = function ( string $path, string $from, string $to ) use ( &$tmp ) {
	file_put_contents( $tmp . '/' . $path, str_replace( $from, $to, file_get_contents( $tmp . '/' . $path ) ) );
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

// A tree that was not stamped as a whole.
stamp( $tmp, $here );
$shipped = array_values( preg_grep( '/^(src\/.+\.php|wp-sockets\.php|composer\.json)$/', array_keys( $before ) ) );
check( 'a stamped tree has no unstamped file, and passes check-version', $before === $hashes() && array() === unstamped( $tmp ) && array( 0, 'OK: ' . $here ) === $verify() );
check( 'check-version still reads the tags', array( 0, 'OK: ' . $here ) === $verify( 'v' . $here, 'v' . $here ) && 1 === $verify( '', 'v' . $here )[0] && 1 === $verify( 'v0.0.1', 'v0.0.1' )[0] && 1 === $verify( '', '', 1 )[0] );

$edit( 'src/Sockets.php', "VERSION = '{$here}'", "VERSION = '3.1.0'" );
$failed = $verify( 'v3.1.0', 'v3.1.0' );
check( 'a version edited by hand leaves every shipped file unstamped', $shipped === unstamped( $tmp ) );
check( 'check-version then fails, on its tag too, with one line per file', 1 === $failed[0] && count( $shipped ) === count( explode( "\n", $failed[1] ) ) && array() === array_filter( $shipped, function ( $path ) use ( $failed ) { return 1 !== preg_match( '/^' . preg_quote( $path, '/' ) . ' /m', $failed[1] ); } ) );
check( 'set-version repairs it', 0 === $run( '3.1.0' )[0] && array() === unstamped( $tmp ) && '3.1.0' === read_version( $tmp ) && array() === $names( $here ) );
stamp( $tmp, $here );
check( 'and nothing else in the tree changed', $before === $hashes() );

foreach ( array( 'src/Core.php', 'tests/lib.php', 'composer.json' ) as $path ) {
	$own = '.json' === substr( $path, -5 ) ? str_replace( '\\', '\\\\', namespace_of( $here ) ) : namespace_of( $here );
	$edit( $path, $own, str_replace( substr( namespace_of( $here ), 10 ), 'V7_7_7', $own ) );
	$odd = $hashes();
	$why = (string) $error( '3.1.0' );
	check( $path . ' with a third namespace is refused by name, and nothing is written', $odd !== $before && false !== strpos( $why, $path ) && false === strpos( $why, 'src/Values.php' ) && $odd === $hashes() );
	check( 'and the command says so', 1 === $run( '3.1.0' )[0] && false === strpos( $run( '3.1.0' )[1], 'Version is now' ) && $odd === $hashes() );
	$edit( $path, 'V7_7_7', substr( namespace_of( $here ), 10 ) );
}
$edit( 'src/Core.php', 'namespace ' . namespace_of( $here ) . ';', '' );
check( 'a file without a namespace is unstamped, and refused', array( 'src/Core.php' ) === unstamped( $tmp ) && false !== strpos( (string) $error( '3.1.0' ), 'src/Core.php' ) );
copy( dirname( __DIR__ ) . '/src/Core.php', $tmp . '/src/Core.php' );

foreach ( array( 'wp-sockets.php', 'composer.json', 'src/Sockets.php' ) as $path ) {
	rename( $tmp . '/' . $path, $tmp . '-aside' );
	$left = $hashes();
	$why  = $error( '3.1.0' );
	check( 'without ' . $path . ' nothing is written', null !== $why && false !== strpos( $why, $path ) && $left === $hashes() && ! file_exists( $tmp . '/' . $path ) );
	rename( $tmp . '-aside', $tmp . '/' . $path );
}
chmod( $tmp . '/src/Core.php', 0 );
$why = $run( '3.1.0' );
chmod( $tmp . '/src/Core.php', 0644 );
check( 'a file that cannot be read is an error, and nothing is written', array( 1, 'Could not read src/Core.php.' ) === $why && $before === $hashes() );

// The file the old namespace is read from cannot be written: the run stops after all the others.
chmod( $tmp . '/src/Sockets.php', 0444 );
$stopped = $run( '3.1.0' );
chmod( $tmp . '/src/Sockets.php', 0644 );
check( 'src/Sockets.php is written last', 1 === $stopped[0] && $here === read_version( $tmp ) && array( 'src/Sockets.php' ) === $names( $here ) );
check( 'so the same command finishes a run that stopped', 0 === $run( '3.1.0' )[0] && array() === unstamped( $tmp ) && '3.1.0' === read_version( $tmp ) && array() === $names( $here ) );
stamp( $tmp, $here );
check( 'with the result of a run that did not stop', $before === $hashes() );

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
