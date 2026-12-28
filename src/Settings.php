<?php
/**
 * Validation of normal saves.
 *
 * @package WPSockets\Core
 */

namespace WPSockets\Core;

/**
 * Class Settings
 *
 * The sanitize callback of a page's option. A save never fails because of a field:
 * what cannot be stored keeps its stored value.
 */
class Settings {

	/**
	 * Apply an incoming option value onto the stored one, field by field.
	 *
	 * @param string $option_name Option name.
	 * @param array  $config      Page config.
	 * @param mixed  $incoming    Value being saved.
	 * @return array
	 */
	public static function sanitize_option( string $option_name, array $config, $incoming ): array {
		static $results = array();

		// The first write of an option is sanitized twice, and a custom stored shape would not pass again.
		if ( isset( $results[ $option_name ] ) && $results[ $option_name ] === $incoming ) {
			return $incoming;
		}

		$value = get_option( $option_name );
		$value = is_array( $value ) ? $value : array();

		if ( ! is_array( $incoming ) ) {
			return $value;
		}

		foreach ( array_intersect_key( Fields::from_page( $config ), $incoming ) as $id => $field ) {
			$next = $incoming[ $id ];

			if ( ! $field['known'] ) {
				$value[ $id ] = $next;
				continue;
			}

			if ( 'repeater' === $field['kind'] ) {
				$next = self::clean_rows( $field['children'], $next );
			}

			$next = Values::cast( $field, $next );
			if ( is_wp_error( Values::validate( $field, $next ) ) ) {
				continue;
			}

			$next = Values::sanitize( $field, $next );
			// A custom sanitizer returns the stored shape, which the schema does not describe.
			if ( ! self::has_custom_sanitizer( $field ) && is_wp_error( Values::validate( $field, $next ) ) ) {
				continue;
			}

			$value[ $id ] = $next;
		}

		$results[ $option_name ] = $value;

		return $value;
	}

	/**
	 * Drop what is not a row, and row keys that are not children, at any depth.
	 * Anything that is not a list is returned as given, for validation to reject.
	 *
	 * @param array $children Child definitions.
	 * @param mixed $rows     Incoming rows.
	 * @return mixed
	 */
	private static function clean_rows( array $children, $rows ) {
		if ( ! is_array( $rows ) || ! wp_is_numeric_array( $rows ) ) {
			return $rows;
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row = array_intersect_key( $row, $children );
			foreach ( $row as $id => $value ) {
				if ( 'repeater' === $children[ $id ]['kind'] ) {
					$row[ $id ] = self::clean_rows( $children[ $id ]['children'], $value );
				}
			}
			$clean[] = $row;
		}

		return $clean;
	}

	/**
	 * Whether a field, or anything nested in it, has its own sanitizer.
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	private static function has_custom_sanitizer( array $field ): bool {
		foreach ( $field['children'] as $child ) {
			if ( self::has_custom_sanitizer( $child ) ) {
				return true;
			}
		}

		return null !== $field['sanitize_callback'];
	}
}
