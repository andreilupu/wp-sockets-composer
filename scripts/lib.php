<?php
/**
 * Stamping a release with its version, and checking that it was stamped.
 *
 * Development only: never shipped to a plugin's users, never stamped.
 *
 * @package WPSockets
 */

namespace WPSockets\Dev;

/**
 * Whether the string is a version a release may carry.
 *
 * @param string $version Version to check.
 * @return bool
 */
function is_version( string $version ): bool {
	return 1 === preg_match( '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-(alpha|beta|rc)\.(0|[1-9]\d*))?(-dev)?$/D', $version );
}

/**
 * The namespace of a version of the package.
 *
 * @param string $version Package version.
 * @return string
 */
function namespace_of( string $version ): string {
	return 'WPSockets\\V' . preg_replace( '/[^A-Za-z0-9]/', '_', $version );
}

/**
 * The version a tree of the package carries.
 *
 * @param string $root Folder of the package.
 * @return string
 * @throws \RuntimeException When src/Sockets.php names no version.
 */
function read_version( string $root ): string {
	$file = $root . '/src/Sockets.php';
	$code = is_file( $file ) ? file_get_contents( $file ) : '';
	if ( ! preg_match( "/const VERSION = '([^']*)';/", $code, $found ) ) {
		throw new \RuntimeException( "No version found in {$file}." );
	}
	return $found[1];
}

/**
 * Rewrite a tree of the package to carry another version.
 *
 * Covers the PHP files of src/ and tests/, the entry file and composer.json.
 *
 * @param string $root    Folder of the package.
 * @param string $version New version.
 * @return string[] Relative paths of the files rewritten, sorted.
 * @throws \InvalidArgumentException When the version is not accepted.
 * @throws \RuntimeException         When a file cannot be written.
 */
function stamp( string $root, string $version ): array {
	if ( ! is_version( $version ) ) {
		throw new \InvalidArgumentException( "\"{$version}\" is not an accepted version. Use MAJOR.MINOR.PATCH, optionally followed by -alpha.N, -beta.N or -rc.N, optionally followed by -dev." );
	}

	$current = read_version( $root );
	$old     = substr( namespace_of( $current ), strlen( 'WPSockets\\' ) );
	$new     = substr( namespace_of( $version ), strlen( 'WPSockets\\' ) );

	$paths = array( 'wp-sockets.php', 'composer.json' );
	foreach ( array( 'src', 'tests' ) as $folder ) {
		// A shipped package has no tests.
		if ( ! is_dir( $root . '/' . $folder ) ) {
			continue;
		}
		$inside = new \RecursiveCallbackFilterIterator(
			new \RecursiveDirectoryIterator( $root . '/' . $folder, \FilesystemIterator::SKIP_DOTS ),
			static function ( $item ) {
				return $item->isDir() ? '.copies' !== $item->getFilename() : 'php' === $item->getExtension();
			}
		);
		foreach ( new \RecursiveIteratorIterator( $inside ) as $file ) {
			$paths[] = substr( $file->getPathname(), strlen( $root ) + 1 );
		}
	}

	$changed = array();
	foreach ( $paths as $path ) {
		$text    = file_get_contents( $root . '/' . $path );
		$stamped = preg_replace( '/(WPSockets\\\\{1,2})' . preg_quote( $old, '/' ) . '(?![A-Za-z0-9_])/', '${1}' . $new, $text );
		if ( 'src/Sockets.php' === $path ) {
			$stamped = str_replace( "const VERSION = '{$current}';", "const VERSION = '{$version}';", $stamped );
		}
		if ( $stamped === $text ) {
			continue;
		}
		if ( false === file_put_contents( $root . '/' . $path, $stamped ) ) {
			throw new \RuntimeException( "Could not write {$path}." );
		}
		$changed[] = $path;
	}

	sort( $changed );
	return $changed;
}

/**
 * Copy files and folders of the package, leaving out any folder named .copies.
 *
 * @param string   $from  Folder to copy from.
 * @param string   $to    Folder to copy to, created if missing.
 * @param string[] $parts Names of the files and folders in $from to copy.
 * @throws \RuntimeException When something cannot be copied.
 */
function copy_package( string $from, string $to, array $parts ): void {
	if ( ! is_dir( $to ) && ! mkdir( $to, 0777, true ) ) {
		throw new \RuntimeException( "Could not create {$to}." );
	}
	foreach ( $parts as $part ) {
		$source = $from . '/' . $part;
		if ( is_dir( $source ) ) {
			if ( '.copies' !== basename( $part ) ) {
				copy_package( $source, $to . '/' . $part, array_diff( scandir( $source ), array( '.', '..' ) ) );
			}
		} elseif ( ! copy( $source, $to . '/' . $part ) ) {
			throw new \RuntimeException( "Could not copy {$source}." );
		}
	}
}

/**
 * What is wrong with the version of a commit, given the repository's tags.
 *
 * On a tag, the tag must be "v" and the version. Elsewhere the version must not be tagged yet.
 *
 * @param string   $version      Version the tree carries.
 * @param string[] $tags_at_head Tags that point at HEAD.
 * @param string[] $tags         All tags.
 * @return string The problem, or an empty string when there is none.
 */
function release_problem( string $version, array $tags_at_head, array $tags ): string {
	$tag = 'v' . $version;

	if ( $tags_at_head ) {
		return in_array( $tag, $tags_at_head, true )
			? ''
			: 'HEAD is tagged ' . implode( ', ', $tags_at_head ) . ", but the version is {$version}: the tag must be {$tag}.";
	}
	return in_array( $tag, $tags, true )
		? "The version {$version} is already tagged as {$tag}. Stamp the next version: composer set-version -- <version>"
		: '';
}
