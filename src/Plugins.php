<?php
/**
 * Which plugin a file belongs to, and the API object of each plugin.
 *
 * @package WPSockets
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Plugins
 *
 * Two plugins can ship the same version of the package. The owner of the calling file is what
 * tells them apart.
 *
 * @internal
 */
class Plugins {

	/**
	 * API objects, by owner.
	 *
	 * @var Sockets[]
	 */
	private static $apis = array();

	/**
	 * The API object of the plugin a file belongs to, made on first use.
	 *
	 * @param string $file    Calling file, as PHP reports it.
	 * @param string $package Folder of the package copy, the owner when there is no calling file.
	 * @return Sockets
	 */
	public static function api( string $file, string $package ): Sockets {
		$owner = self::owner_of( $file, $package );
		if ( ! isset( self::$apis[ $owner ] ) ) {
			self::$apis[ $owner ] = new Sockets( new Core( basename( $owner ) ) );
		}
		return self::$apis[ $owner ];
	}

	/**
	 * The plugin, must-use plugin or theme a file belongs to.
	 *
	 * @param string        $file         Calling file, as PHP reports it.
	 * @param string        $package      Folder of the package copy, the owner when there is no calling file or no WordPress.
	 * @param string[]|null $plugin_roots Plugin folders. Defaults to those of WordPress.
	 * @return string Absolute path with forward slashes and no trailing slash.
	 */
	public static function owner_of( string $file, string $package, ?array $plugin_roots = null ): string {
		// The entry file can be required without WordPress, which has no plugin folders to look in.
		if ( ! is_file( $file ) || ! function_exists( 'wp_normalize_path' ) || ! defined( 'WP_PLUGIN_DIR' ) ) {
			return str_replace( '\\', '/', $package );
		}
		$file = self::named_path( wp_normalize_path( $file ) );

		foreach ( $plugin_roots ?? array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ) as $root ) {
			$inside = self::inside( $file, $root );
			if ( null !== $inside ) {
				return $inside[0] . '/' . $inside[1][0];
			}
		}

		// Unset while must-use plugins load.
		foreach ( (array) ( $GLOBALS['wp_theme_directories'] ?? array() ) as $root ) {
			$inside = self::inside( $file, $root );
			if ( null === $inside ) {
				continue;
			}
			list( $root, $segments ) = $inside;
			$theme                   = $root . '/' . $segments[0];
			// A folder of themes: the theme is one level further down.
			if ( isset( $segments[1] ) && ! is_file( $theme . '/style.css' ) && is_file( $theme . '/' . $segments[1] . '/style.css' ) ) {
				$theme .= '/' . $segments[1];
			}
			return $theme;
		}

		return dirname( $file );
	}

	/**
	 * A file of a linked plugin folder, under the name WordPress knows the folder by.
	 *
	 * @param string $file Normalised path.
	 * @return string
	 */
	private static function named_path( string $file ): string {
		$paths = (array) ( $GLOBALS['wp_plugin_paths'] ?? array() );
		// Longest real path first, so a link inside a linked folder wins.
		uasort(
			$paths,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $paths as $named => $real ) {
			$real = rtrim( wp_normalize_path( $real ), '/' ) . '/';
			if ( 0 === strpos( $file, $real ) ) {
				return rtrim( wp_normalize_path( $named ), '/' ) . '/' . substr( $file, strlen( $real ) );
			}
		}
		return $file;
	}

	/**
	 * Where a file is below a root, matched against the root as named and against its real path.
	 *
	 * @param string $file Normalised path.
	 * @param string $root Root folder.
	 * @return array|null The root as named, normalised, and the path segments below it. Null if the file is not inside.
	 */
	private static function inside( string $file, string $root ): ?array {
		$named = rtrim( wp_normalize_path( $root ), '/' );
		$real  = realpath( $root );
		foreach ( array( $named, false === $real ? $named : rtrim( wp_normalize_path( $real ), '/' ) ) as $base ) {
			if ( 0 === strpos( $file, $base . '/' ) ) {
				return array( $named, explode( '/', substr( $file, strlen( $base ) + 1 ) ) );
			}
		}
		return null;
	}
}
