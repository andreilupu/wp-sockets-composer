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
 * @throws \RuntimeException When src/Sockets.php cannot be read or names no version.
 */
function read_version( string $root ): string {
	if ( ! preg_match( "/const VERSION = '([^']*)';/", read_file( $root, 'src/Sockets.php' ), $found ) ) {
		throw new \RuntimeException( "No version found in {$root}/src/Sockets.php." );
	}
	return $found[1];
}

/**
 * The text of a file of the package.
 *
 * @param string $root Folder of the package.
 * @param string $path Relative path of the file.
 * @return string
 * @throws \RuntimeException When the file cannot be read.
 */
function read_file( string $root, string $path ): string {
	$file = $root . '/' . $path;
	$text = is_file( $file ) && is_readable( $file ) ? file_get_contents( $file ) : false;
	if ( false === $text ) {
		throw new \RuntimeException( "Could not read {$path}." );
	}
	return $text;
}

/**
 * The PHP files of a folder of the package, subfolders included, without those of .copies.
 *
 * @param string $root   Folder of the package.
 * @param string $folder Folder in it. A missing one has no files.
 * @return string[] Relative paths.
 */
function php_files( string $root, string $folder ): array {
	if ( ! is_dir( $root . '/' . $folder ) ) {
		return array();
	}
	$inside = new \RecursiveCallbackFilterIterator(
		new \RecursiveDirectoryIterator( $root . '/' . $folder, \FilesystemIterator::SKIP_DOTS ),
		static function ( $item ) {
			return $item->isDir() ? '.copies' !== $item->getFilename() : 'php' === $item->getExtension();
		}
	);

	$paths = array();
	foreach ( new \RecursiveIteratorIterator( $inside ) as $file ) {
		$paths[] = substr( $file->getPathname(), strlen( $root ) + 1 );
	}
	return $paths;
}

/**
 * Whether a file carries one of the given namespaces of the package, and names no other.
 *
 * @param string   $path       Relative path of the file. One in tests/ may name none.
 * @param string   $text       Its text.
 * @param string[] $namespaces Namespaces, as namespace_of() gives them.
 * @return bool
 */
function carries( string $path, string $text, array $namespaces ): bool {
	$text = str_replace( '\\\\', '\\', $text );
	preg_match_all( '/WPSockets\\\\V\d\w*/', $text, $named );
	if ( array_diff( $named[0], $namespaces ) ) {
		return false;
	}
	if ( 0 === strpos( $path, 'tests/' ) ) {
		return true;
	}

	$place = 'composer.json' === $path ? '/"(WPSockets\\\\V\d\w*)\\\\"\s*:/' : '/^namespace (WPSockets\\\\V\d\w*)[;\\\\]/m';
	return 1 === preg_match( $place, $text );
}

/**
 * The shipped files that do not carry the namespace of the version the tree carries.
 *
 * Looks at the PHP files of src/, the entry file and the autoload key of composer.json.
 *
 * @param string $root Folder of the package.
 * @return string[] Relative paths, sorted.
 */
function unstamped( string $root ): array {
	$namespace = namespace_of( read_version( $root ) );
	$paths     = array();
	foreach ( array_merge( array( 'wp-sockets.php', 'composer.json' ), php_files( $root, 'src' ) ) as $path ) {
		if ( ! carries( $path, read_file( $root, $path ), array( $namespace ) ) ) {
			$paths[] = $path;
		}
	}

	sort( $paths );
	return $paths;
}

/**
 * Rewrite a tree of the package to carry another version.
 *
 * Covers the PHP files of src/ and tests/, the entry file and composer.json. Every file is read and
 * checked before the first one is written. A file that carries the new namespace already is accepted:
 * the same call finishes a run that stopped partway.
 *
 * @param string $root    Folder of the package.
 * @param string $version New version.
 * @return string[] Relative paths of the files rewritten, sorted.
 * @throws \InvalidArgumentException When the version is not accepted.
 * @throws \RuntimeException         When the files do not all carry one namespace, or one cannot be read or written.
 */
function stamp( string $root, string $version ): array {
	if ( ! is_version( $version ) ) {
		throw new \InvalidArgumentException( "\"{$version}\" is not an accepted version. Use MAJOR.MINOR.PATCH, optionally followed by -alpha.N, -beta.N or -rc.N, optionally followed by -dev." );
	}

	// The old namespace comes from here, not from VERSION, which may have been edited by hand.
	$source = 'src/Sockets.php';
	if ( ! preg_match( '/^namespace (WPSockets\\\\V\d\w*);$/m', read_file( $root, $source ), $found ) ) {
		throw new \RuntimeException( "No namespace of a version found in {$source}." );
	}
	$old     = $found[1];
	$new     = namespace_of( $version );
	$current = read_version( $root );

	// That file goes last, so that a run that stops before it leaves the old namespace to be found.
	$paths   = array_merge( array( 'wp-sockets.php', 'composer.json' ), php_files( $root, 'src' ), php_files( $root, 'tests' ) );
	$paths   = array_diff( $paths, array( $source ) );
	$paths[] = $source;

	$pattern = '/(WPSockets\\\\{1,2})' . preg_quote( substr( $old, strlen( 'WPSockets\\' ) ), '/' ) . '(?![A-Za-z0-9_])/';
	$odd     = array();
	$stamped = array();
	foreach ( $paths as $path ) {
		$text = read_file( $root, $path );
		if ( ! carries( $path, $text, array( $old, $new ) ) ) {
			$odd[] = $path;
			continue;
		}

		$rewritten = preg_replace( $pattern, '${1}' . substr( $new, strlen( 'WPSockets\\' ) ), $text );
		if ( null === $rewritten ) {
			throw new \RuntimeException( "Could not rewrite {$path}." );
		}
		if ( $source === $path ) {
			$rewritten = str_replace( "const VERSION = '{$current}';", "const VERSION = '{$version}';", $rewritten );
		}
		if ( $rewritten !== $text ) {
			$stamped[ $path ] = $rewritten;
		}
	}
	if ( $odd ) {
		sort( $odd );
		throw new \RuntimeException( "Nothing was written. These files do not carry the namespace {$old} of {$source}:\n" . implode( "\n", $odd ) );
	}

	foreach ( $stamped as $path => $text ) {
		if ( false === file_put_contents( $root . '/' . $path, $text ) ) {
			throw new \RuntimeException( "Could not write {$path}." );
		}
	}

	$changed = array_keys( $stamped );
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
