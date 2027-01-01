<?php
/**
 * Checks that the release steps were followed: composer check-version
 *
 * @package WPSockets
 */

namespace WPSockets\Dev;

require __DIR__ . '/lib.php';

$root = dirname( __DIR__ );
$git  = 'git -C ' . escapeshellarg( $root ) . ' tag ';

exec( $git . '--points-at HEAD', $tags_at_head, $head_status );
exec( $git . '--list', $tags, $list_status );
if ( 0 !== $head_status || 0 !== $list_status ) {
	fwrite( STDERR, "Could not read the git tags.\n" );
	exit( 1 );
}

try {
	$version   = read_version( $root );
	$problem   = release_problem( $version, $tags_at_head, $tags );
	$problems  = '' === $problem ? array() : array( $problem );
	$namespace = namespace_of( $version );
	foreach ( unstamped( $root ) as $unstamped ) {
		$problems[] = "{$unstamped} does not carry the namespace {$namespace} of the version.";
	}
} catch ( \RuntimeException $e ) {
	$problems = array( $e->getMessage() );
}

if ( $problems ) {
	fwrite( STDERR, implode( "\n", $problems ) . "\n" );
	exit( 1 );
}
echo "OK: {$version}\n";
