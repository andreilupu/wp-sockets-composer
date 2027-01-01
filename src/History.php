<?php
/**
 * Changes made through abilities, kept so they can be undone.
 *
 * @package WPSockets
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class History
 *
 * One list of entries per option, oldest first. An entry holds: time, user, page (slug of the
 * page whose ability made it), ability (update or reset), changes (field id to before and
 * after, in schema form) and secrets (ids of changed fields whose values are never recorded).
 * Pages can share an option, so entries are read back, and limited, per page.
 */
class History {

	/**
	 * Add an entry, dropping its page's oldest ones over the limit.
	 *
	 * @param string $option_name Option the change was made to.
	 * @param array  $entry       Entry.
	 */
	public static function push( string $option_name, array $entry ): void {
		$slug      = (string) ( $entry['page'] ?? '' );
		$entries   = self::entries( $option_name );
		$entries[] = $entry;

		/**
		 * Filters the number of changes kept per page.
		 *
		 * @param int    $limit       Entry limit.
		 * @param string $option_name Option name.
		 * @param string $slug        Slug of the page the change was made on.
		 */
		$limit = (int) apply_filters( 'wp_sockets_history_limit', 10, $option_name, $slug );

		$kept = array();
		foreach ( array_reverse( $entries ) as $item ) {
			if ( ( $item['page'] ?? null ) !== $slug || --$limit >= 0 ) {
				$kept[] = $item;
			}
		}

		self::save( $option_name, array_reverse( $kept ) );
	}

	/**
	 * The newest entry of one page.
	 *
	 * @param string $option_name Option name.
	 * @param string $slug        Page slug.
	 * @return array|null
	 */
	public static function latest( string $option_name, string $slug ): ?array {
		$entries = self::entries( $option_name );
		$index   = self::newest( $entries, $slug );

		return null === $index ? null : $entries[ $index ];
	}

	/**
	 * Remove the newest entry of one page.
	 *
	 * @param string $option_name Option name.
	 * @param string $slug        Page slug.
	 */
	public static function pop( string $option_name, string $slug ): void {
		$entries = self::entries( $option_name );
		$index   = self::newest( $entries, $slug );
		if ( null !== $index ) {
			array_splice( $entries, $index, 1 );
			self::save( $option_name, $entries );
		}
	}

	/**
	 * Position of a page's newest entry. An entry that names no page belongs to none.
	 *
	 * @param array  $entries Entries, oldest first.
	 * @param string $slug    Page slug.
	 * @return int|null
	 */
	private static function newest( array $entries, string $slug ): ?int {
		for ( $index = count( $entries ) - 1; $index >= 0; $index-- ) {
			if ( ( $entries[ $index ]['page'] ?? null ) === $slug ) {
				return $index;
			}
		}

		return null;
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
