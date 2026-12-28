<?php
/**
 * Changes made through abilities, kept so they can be undone.
 *
 * @package WPSockets\Core
 */

namespace WPSockets\Core;

/**
 * Class History
 *
 * One list of entries per option, oldest first. An entry holds: time, user,
 * ability (update or reset), changes (field id to before and after, in schema
 * form) and secrets (ids of changed fields whose values are never recorded).
 */
class History {

	/**
	 * Add an entry, dropping the oldest ones over the limit.
	 *
	 * @param string $option_name Option the change was made to.
	 * @param array  $entry       Entry.
	 */
	public static function push( string $option_name, array $entry ): void {
		$entries   = self::entries( $option_name );
		$entries[] = $entry;

		/**
		 * Filters the number of changes kept per option.
		 *
		 * @param int    $limit       Entry limit.
		 * @param string $option_name Option name.
		 */
		$limit = (int) apply_filters( 'wp_sockets_history_limit', 10, $option_name );

		// array_slice() with an offset of -0 would keep everything.
		self::save( $option_name, $limit > 0 ? array_slice( $entries, -$limit ) : array() );
	}

	/**
	 * The newest entry.
	 *
	 * @param string $option_name Option name.
	 * @return array|null
	 */
	public static function latest( string $option_name ): ?array {
		$entries = self::entries( $option_name );

		return $entries ? end( $entries ) : null;
	}

	/**
	 * Remove the newest entry.
	 *
	 * @param string $option_name Option name.
	 */
	public static function pop( string $option_name ): void {
		$entries = self::entries( $option_name );
		if ( $entries ) {
			array_pop( $entries );
			self::save( $option_name, $entries );
		}
	}

	/**
	 * The readable entries.
	 *
	 * @param string $option_name Option name.
	 * @return array
	 */
	private static function entries( string $option_name ): array {
		$stored = get_option( self::key( $option_name ) );

		return array_values(
			array_filter(
				is_array( $stored ) ? $stored : array(),
				function ( $entry ) {
					return is_array( $entry ) && isset( $entry['changes'] ) && is_array( $entry['changes'] );
				}
			)
		);
	}

	/**
	 * Store the entries, not autoloaded.
	 *
	 * @param string $option_name Option name.
	 * @param array  $entries     Entries.
	 */
	private static function save( string $option_name, array $entries ): void {
		update_option( self::key( $option_name ), $entries, false );
	}

	/**
	 * The option that holds the history of an option.
	 *
	 * @param string $option_name Option name.
	 * @return string
	 */
	private static function key( string $option_name ): string {
		return $option_name . '_wp_sockets_history';
	}
}
