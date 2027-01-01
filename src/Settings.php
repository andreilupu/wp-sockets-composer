<?php
/**
 * Validation of normal saves, and the standard form of a page's values.
 *
 * @package WPSockets
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Settings
 *
 * The sanitize callback of a page's option. A save never fails because of a field:
 * what cannot be stored keeps its stored value.
 * It acts only on saves through the REST settings endpoint: a plugin's own
 * update_option() calls pass through.
 * The functions a plugin calls itself, in functions.php, use the same rules.
 */
class Settings {

	/**
	 * Number of settings requests being handled. One can run inside another.
	 *
	 * @var int
	 */
	private static $requests = 0;

	/**
	 * Last result per option during the current request.
	 *
	 * @var array
	 */
	private static $results = array();

	/**
	 * Start sanitizing when a settings request is handled.
	 * Hooked on rest_request_before_callbacks.
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public static function open_request( $response, $handler, $request ) {
		if ( self::is_settings_request( $request, $handler ) ) {
			++self::$requests;
		}

		return $response;
	}

	/**
	 * Stop sanitizing once the settings request is done, failed or not.
	 * Hooked on rest_request_after_callbacks.
	 *
	 * @param mixed            $response Response.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public static function close_request( $response, $handler, $request ) {
		if ( self::$requests && self::is_settings_request( $request, $handler ) && ! --self::$requests ) {
			self::$results = array();
		}

		return $response;
	}

	/**
	 * Whether a request is handled by the settings endpoint.
	 * The handler tells, whatever the route was written as. The route is checked as well, with
	 * core's own pattern: it ignores case, and its `$` also matches before a final newline.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param mixed            $handler Route handler.
	 * @return bool
	 */
	private static function is_settings_request( $request, $handler ): bool {
		$callback = is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
		if ( is_array( $callback ) && ( $callback[0] ?? null ) instanceof \WP_REST_Settings_Controller ) {
			return true;
		}

		return 1 === preg_match( '@^/wp/v2/settings$@i', untrailingslashit( (string) $request->get_route() ) );
	}

	/**
	 * Apply an incoming option value onto the stored one, field by field.
	 *
	 * @param string $option_name Option name.
	 * @param array  $config      Page config.
	 * @param mixed  $incoming    Value being saved.
	 * @param array  $sharing     Configs of further pages that store their values in the same option.
	 * @return mixed The incoming value outside a settings request, else an array.
	 */
	public static function sanitize_option( string $option_name, array $config, $incoming, array $sharing = array() ) {
		if ( ! self::$requests ) {
			return $incoming;
		}

		// The first write of an option is sanitized twice, and a custom stored shape would not pass again.
		if ( isset( self::$results[ $option_name ] ) && self::$results[ $option_name ] === $incoming ) {
			return $incoming;
		}

		$value = get_option( $option_name );
		$value = is_array( $value ) ? $value : array();

		if ( ! is_array( $incoming ) ) {
			return $value;
		}

		$fields = Fields::from_page( $config );
		foreach ( $sharing as $other ) {
			// A field id declared by several pages: the first page registered wins.
			$fields += Fields::from_page( $other );
		}

		$value = self::merge( $fields, $incoming, $value );

		// A key no socket declares may be written by a custom socket's script: it is kept as received,
		// here and in rows.
		$value = array_replace( $value, array_diff_key( $incoming, $fields ) );

		self::$results[ $option_name ] = $value;

		return $value;
	}

	/**
	 * Put the valid incoming fields, in stored form, over the stored ones. An invalid one is
	 * skipped, and so is a key that no field declares.
	 *
	 * @param array $fields       Definitions from Fields::from_page().
	 * @param array $incoming     Field id to incoming value.
	 * @param array $stored       Values to start from.
	 * @param bool  $drop_unknown Whether to drop the row keys no child declares, instead of keeping them.
	 * @return array
	 */
	public static function merge( array $fields, array $incoming, array $stored, bool $drop_unknown = false ): array {
		foreach ( array_intersect_key( $fields, $incoming ) as $id => $field ) {
			$next = $incoming[ $id ];

			// Without a schema there is nothing to check, but the field's own sanitizer still runs.
			if ( $field['known'] ) {
				if ( 'repeater' === $field['kind'] ) {
					$next = self::clean_rows( $field['children'], $next, $drop_unknown );
				}

				$next = Values::cast( $field, $next );
				if ( is_wp_error( Values::validate( $field, $next, true ) ) ) {
					continue;
				}
			}

			$next = self::storable( $field, $next, true );
			if ( is_wp_error( $next ) ) {
				continue;
			}

			$stored[ $id ] = $next;
		}

		return $stored;
	}

	/**
	 * Check incoming values strictly, the way abilities do: each has to be storable, and declared.
	 *
	 * @param array $fields   Definitions from Fields::from_page().
	 * @param array $incoming Field id to incoming value.
	 * @return array Field id to the reason it is refused. Empty if all are fine.
	 */
	public static function refused( array $fields, array $incoming ): array {
		$reasons = array();
		foreach ( $incoming as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) ) {
				$reasons[ $id ] = self::unknown_field( (string) $id );
				continue;
			}

			$result = self::to_stored( $fields[ $id ], $value );
			if ( is_wp_error( $result ) ) {
				$reasons[ $id ] = $result->get_error_data()['reason'];
			}
		}

		return $reasons;
	}

	/**
	 * Turn stdClass objects into arrays, at any depth: decoded JSON may hold either.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function to_arrays( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( $value instanceof \stdClass ) {
				$value = (array) $value;
			}
			$values[ $key ] = is_array( $value ) ? self::to_arrays( $value ) : $value;
		}

		return $values;
	}

	/**
	 * Values of fields in schema form, for the plugin's own code: secrets are included.
	 *
	 * @param array $fields Definitions from Fields::from_page().
	 * @param mixed $stored The stored option.
	 * @return array Field id to value.
	 */
	public static function read( array $fields, $stored ): array {
		$values = Values::defaults( $fields );
		foreach ( array_intersect_key( $fields, is_array( $stored ) ? $stored : array() ) as $id => $field ) {
			$values[ $id ] = Values::prepare( $field, $stored[ $id ], true );
		}

		return $values;
	}

	/**
	 * Check one value and turn it into the form to store.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value in schema form.
	 * @return mixed|\WP_Error
	 */
	public static function to_stored( array $field, $value ) {
		$value = Values::cast( $field, $value );
		$valid = Values::validate( $field, $value );

		return is_wp_error( $valid ) ? $valid : self::storable( $field, $value );
	}

	/**
	 * What is said about an id that names no field.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	public static function unknown_field( string $id ): string {
		return sprintf( 'There is no field "%s" on this page.', $id );
	}

	/**
	 * Drop what is not a row, at any depth.
	 * Anything that is not a list is returned as given, for validation to reject.
	 *
	 * @param array $children     Child definitions.
	 * @param mixed $rows         Incoming rows.
	 * @param bool  $drop_unknown Whether to drop the keys no child declares as well.
	 * @return mixed
	 */
	private static function clean_rows( array $children, $rows, bool $drop_unknown ) {
		if ( ! is_array( $rows ) || ! wp_is_numeric_array( $rows ) ) {
			return $rows;
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( $drop_unknown ) {
				$row = array_intersect_key( $row, $children );
			}
			foreach ( array_intersect_key( $row, $children ) as $id => $value ) {
				if ( 'repeater' === $children[ $id ]['kind'] ) {
					$row[ $id ] = self::clean_rows( $children[ $id ]['children'], $value, $drop_unknown );
				}
			}
			$clean[] = $row;
		}

		return $clean;
	}

	/**
	 * Sanitize a valid value into the form to store, checking the result.
	 * Ability writes use it too.
	 * Repeater rows are walked here so that each leaf is judged on its own.
	 * Only a leaf with its own sanitizer goes unchecked: its stored shape is its author's.
	 *
	 * @param array $field      Field definition.
	 * @param mixed $value      Value that passed validation.
	 * @param bool  $extra_keys Whether rows may have keys that no child declares.
	 * @return mixed If the value, or anything in its rows, cannot be stored: a
	 *               wp_sockets_invalid_value error naming this field, whatever a sanitizer returned.
	 */
	public static function storable( array $field, $value, bool $extra_keys = false ) {
		$custom   = null !== $field['sanitize_callback'];
		$repeater = 'repeater' === $field['kind'];

		if ( $repeater && ! $custom && is_array( $value ) ) {
			foreach ( $value as $index => $row ) {
				foreach ( array_intersect_key( $field['children'], $row ) as $id => $child ) {
					$next = self::storable( $child, $row[ $id ], $extra_keys );
					// Rows are replaced whole, so one rejected value rejects them all.
					if ( is_wp_error( $next ) ) {
						return Values::invalid( $field, sprintf( 'Row %d: %s', $index + 1, $next->get_error_data()['reason'] ) );
					}
					$value[ $index ][ $id ] = $next;
				}
			}

			return $value;
		}

		$next = Values::sanitize( $field, $value );

		// The callback's own error data is never read: it can have any shape.
		if ( $custom && ( null === $next || is_wp_error( $next ) ) ) {
			$reason = null === $next ? '' : $next->get_error_message();
			return Values::invalid( $field, is_string( $reason ) && '' !== $reason ? $reason : 'The value was rejected.' );
		}

		// A leaf sanitizer returns the stored shape, which the schema does not describe.
		if ( $custom && ! $repeater ) {
			return $next;
		}

		$valid = Values::validate( $field, $next, $extra_keys );

		return is_wp_error( $valid ) ? $valid : $next;
	}
}
