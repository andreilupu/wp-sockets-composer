<?php
/**
 * Casting, validating, sanitizing and preparing field values.
 *
 * @package WPSockets\Core
 */

namespace WPSockets\Core;

/**
 * Class Values
 *
 * Works on one value against one definition from Fields::from_page().
 * The "schema form" of a value matches the field's schema; the "stored form"
 * is what the option holds.
 */
class Values {

	/**
	 * Best-effort conversion of a value to the field's schema type.
	 * A value that cannot be converted faithfully is returned as given.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function cast( array $field, $value ) {
		switch ( $field['kind'] ) {
			case 'checkbox':
				return self::cast_boolean( $value );

			case 'number':
			case 'integer':
				return self::cast_number( $field['kind'], $value );

			case 'text':
			case 'textarea':
			case 'string':
				return is_scalar( $value ) ? (string) $value : $value;

			case 'select':
				return self::cast_choice( $field, $value );

			case 'repeater':
				return self::cast_rows( $field['children'], $value );

			default:
				return self::cast_custom( $field, $value );
		}
	}

	/**
	 * Check a value already in schema form. The field's own default and its empty value always pass.
	 *
	 * @param array $field      Field definition.
	 * @param mixed $value      Value.
	 * @param bool  $extra_keys Whether repeater rows may have keys that no child declares.
	 * @return true|\WP_Error
	 */
	public static function validate( array $field, $value, bool $extra_keys = false ) {
		if ( ! $field['known'] || in_array( $value, self::always_valid( $field ), true ) ) {
			return true;
		}

		if ( 'repeater' === $field['kind'] ) {
			return is_array( $value ) && wp_is_numeric_array( $value )
				? self::validate_rows( $field, $value, $extra_keys )
				: self::invalid( $field, sprintf( '%s is not of type array.', $field['id'] ) );
		}

		$result = self::check_schema( $field, $value );
		if ( is_wp_error( $result ) ) {
			return self::invalid( $field, $result->get_error_message() );
		}

		// Sanitizing would silently empty a malformed address.
		if ( 'string' === $field['kind'] && '' !== $value ) {
			if ( ( 'email' === $field['type'] && ! is_email( $value ) ) || ( 'url' === $field['type'] && '' === esc_url_raw( $value ) ) ) {
				return self::invalid( $field, sprintf( '%s is not a valid %s.', $field['id'], $field['type'] ) );
			}
		}

		return true;
	}

	/**
	 * Values a field accepts even where they are outside its schema: its default, and for a
	 * number or a select the value that means nothing is set.
	 *
	 * @param array $field Field definition.
	 * @return array
	 */
	public static function always_valid( array $field ): array {
		$values = array( self::default_of( $field ) );

		if ( in_array( $field['kind'], array( 'number', 'integer' ), true ) ) {
			$values[] = null;
		} elseif ( 'select' === $field['kind'] ) {
			$values[] = '';
		}

		return $values;
	}

	/**
	 * Turn a value in schema form into the form to store.
	 * Text is cleaned with WordPress's own functions; a field that holds markup or code brings
	 * its own sanitizer. A choice is stored as given: it has to match.
	 * A value that validate() rejects for its shape is returned as given, so it stays rejected.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function sanitize( array $field, $value ) {
		if ( $field['sanitize_callback'] ) {
			return call_user_func( $field['sanitize_callback'], $value );
		}

		switch ( $field['kind'] ) {
			case 'checkbox':
			case 'number':
			case 'integer':
				return self::cast( $field, $value );

			case 'text':
				return is_string( $value ) ? sanitize_text_field( $value ) : $value;

			case 'textarea':
				return is_string( $value ) ? sanitize_textarea_field( $value ) : $value;

			case 'select':
				return $value;

			case 'string':
				return is_string( $value ) ? self::sanitize_string( $field['type'], $value ) : $value;

			case 'repeater':
				return self::sanitize_rows( $field['children'], $value );

			default:
				return self::cast_custom( $field, $value );
		}
	}

	/**
	 * Turn a stored value into schema form. Secret repeater children are left out unless asked for.
	 * What cannot be read as the schema gives the default: for a repeater, one row value at a time.
	 *
	 * @param array $field   Field definition.
	 * @param mixed $stored  Stored value.
	 * @param bool  $secrets Whether to keep secret children. For the plugin's own code only.
	 * @return mixed
	 */
	public static function prepare( array $field, $stored, bool $secrets = false ) {
		$callback = $field['prepare_callback'];
		$value    = $callback ? call_user_func( $callback, $stored ) : $stored;

		if ( 'repeater' === $field['kind'] ) {
			if ( ! is_array( $value ) || ! wp_is_numeric_array( $value ) ) {
				$value = self::default_of( $field );
			} elseif ( $callback ) {
				// Already in schema form: preparing the children would convert it twice.
				$value = self::repair_rows( $field['children'], $value );
			} else {
				$value = self::prepare_rows( $field['children'], $value, $secrets );
			}

			return $secrets ? $value : self::strip_secrets( $field['children'], $value );
		}

		if ( ! $callback ) {
			$value = 'custom' === $field['kind'] ? self::coerce_custom( $field, $value ) : self::cast( $field, $value );
		}

		return is_wp_error( self::validate( $field, $value ) ) ? self::default_of( $field ) : $value;
	}

	/**
	 * Default value of each field, in schema form.
	 *
	 * @param array $fields Definitions from Fields::from_page().
	 * @return array Field id to default.
	 */
	public static function defaults( array $fields ): array {
		return array_map( array( self::class, 'default_of' ), $fields );
	}

	/**
	 * A field's default in schema form. The declared one may be in a legacy form.
	 *
	 * @param array $field Field definition.
	 * @return mixed
	 */
	private static function default_of( array $field ) {
		return 'custom' === $field['kind']
			? self::coerce_custom( $field, $field['default'] )
			: self::cast( $field, $field['default'] );
	}

	/**
	 * Convert the usual stored spellings of a boolean.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function cast_boolean( $value ) {
		// 'on' and 'off' are spellings older settings pages stored.
		if ( in_array( $value, array( true, 1, '1', 'on', 'true' ), true ) ) {
			return true;
		}

		return in_array( $value, array( false, 0, '0', '', 'false', 'off', null ), true ) ? false : $value;
	}

	/**
	 * Convert a number or numeric string. A whole number becomes an int; an integer must have no fraction.
	 *
	 * @param string $kind  Field kind: number or integer.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private static function cast_number( string $kind, $value ) {
		// An empty input means no number.
		if ( '' === $value ) {
			return null;
		}
		if ( ! is_numeric( $value ) ) {
			return $value;
		}

		$number = $value + 0;
		if ( is_int( $number ) ) {
			return $number;
		}
		if ( ! is_finite( $number ) ) {
			return $value;
		}
		// The Abilities API hands numbers over as floats: a whole one is kept as an int,
		// so that 7 and 7.0 do not read as two different values.
		if ( floor( $number ) === $number && abs( $number ) < PHP_INT_MAX ) {
			return (int) $number;
		}

		return 'number' === $kind ? $number : $value;
	}

	/**
	 * Sanitize a string field of a dataform by what it holds.
	 *
	 * @param string $type  Socket type.
	 * @param string $value Value.
	 * @return string
	 */
	private static function sanitize_string( string $type, string $value ): string {
		switch ( $type ) {
			// Any cleaning would change a password.
			case 'password':
				return $value;

			// A malformed address stays as it is: emptying it would make it pass.
			case 'email':
				return is_email( trim( $value ) ) ? sanitize_email( $value ) : $value;

			case 'url':
				$url = esc_url_raw( $value );
				return '' === $url ? $value : $url;

			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Give a select value the type of the choice it names.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function cast_choice( array $field, $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return $value;
		}

		foreach ( $field['rules']['choices'] ?? array() as $choice ) {
			if ( (string) $choice === (string) $value ) {
				return $choice;
			}
		}

		return 'string' === $field['schema']['type'] ? (string) $value : $value;
	}

	/**
	 * Cast the children of each repeater row. Unknown keys stay, so validation can report them.
	 *
	 * @param array $children Child definitions.
	 * @param mixed $value    Rows.
	 * @return mixed
	 */
	private static function cast_rows( array $children, $value ) {
		if ( '' === $value ) {
			return array();
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}

		// Gaps in the keys would turn the list into an object in JSON.
		if ( wp_is_numeric_array( $value ) ) {
			$value = array_values( $value );
		}

		foreach ( $value as $index => $row ) {
			if ( is_object( $row ) ) {
				$row = (array) $row;
			}
			if ( is_array( $row ) ) {
				foreach ( array_intersect_key( $children, $row ) as $id => $child ) {
					$row[ $id ] = self::cast( $child, $row[ $id ] );
				}
			}
			$value[ $index ] = $row;
		}

		return $value;
	}

	/**
	 * Convert a custom value, only if it already passes: core would turn "a,b" into a list.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function cast_custom( array $field, $value ) {
		if ( ! $field['known'] || is_wp_error( self::check_schema( $field, $value ) ) ) {
			return $value;
		}

		return self::coerce_custom( $field, $value );
	}

	/**
	 * Convert a custom value the way the REST API would, for reading what is stored.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function coerce_custom( array $field, $value ) {
		if ( ! $field['known'] || is_wp_error( rest_validate_value_from_schema( $value, $field['schema'], $field['id'] ) ) ) {
			return $value;
		}

		$cast = rest_sanitize_value_from_schema( $value, $field['schema'], $field['id'] );

		return is_wp_error( $cast ) ? $value : $cast;
	}

	/**
	 * Check a value against the field's schema, its type strictly.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return true|\WP_Error
	 */
	private static function check_schema( array $field, $value ) {
		$schema = $field['schema'];

		// Core also accepts "5" as a number and "a" as an array, so check the type first.
		if ( isset( $schema['type'] ) && ! self::has_type( $value, (array) $schema['type'] ) ) {
			return new \WP_Error( 'rest_invalid_type', sprintf( '%s is not of type %s.', $field['id'], implode( ' or ', (array) $schema['type'] ) ) );
		}

		return rest_validate_value_from_schema( $value, $schema, $field['id'] );
	}

	/**
	 * Whether a value is strictly of one of the JSON types.
	 *
	 * @param mixed    $value Value.
	 * @param string[] $types JSON Schema type names.
	 * @return bool
	 */
	private static function has_type( $value, array $types ): bool {
		foreach ( $types as $type ) {
			switch ( $type ) {
				case 'null':
					$matches = null === $value;
					break;
				case 'boolean':
					$matches = is_bool( $value );
					break;
				case 'integer':
					$matches = is_int( $value );
					break;
				case 'number':
					$matches = is_int( $value ) || ( is_float( $value ) && is_finite( $value ) );
					break;
				case 'string':
					$matches = is_string( $value );
					break;
				case 'array':
					$matches = is_array( $value ) && wp_is_numeric_array( $value );
					break;
				case 'object':
					$matches = is_array( $value ) || is_object( $value );
					break;
				default:
					$matches = true;
			}
			if ( $matches ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check a repeater's rows.
	 *
	 * @param array $field      Field definition.
	 * @param array $rows       Rows.
	 * @param bool  $extra_keys Whether rows may have keys that no child declares.
	 * @return true|\WP_Error
	 */
	private static function validate_rows( array $field, array $rows, bool $extra_keys ) {
		$unknown = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return self::invalid( $field, sprintf( 'Every row of %s must be an object.', $field['id'] ) );
			}
			$unknown[] = $extra_keys ? array() : array_diff_key( $row, $field['children'] );
		}

		// The schema sees only the unknown keys: it checks the row limit and rejects them.
		// Known values are checked below, where a child's own default passes.
		$result = rest_validate_value_from_schema( $unknown, $field['schema'], $field['id'] );
		if ( is_wp_error( $result ) ) {
			return self::invalid( $field, $result->get_error_message() );
		}

		foreach ( $rows as $index => $row ) {
			foreach ( array_intersect_key( $field['children'], $row ) as $id => $child ) {
				$result = self::validate( $child, $row[ $id ], $extra_keys );
				if ( is_wp_error( $result ) ) {
					return self::invalid( $field, sprintf( 'Row %d: %s', $index + 1, $result->get_error_data()['reason'] ) );
				}
			}
		}

		return true;
	}

	/**
	 * Sanitize the children of each row. Anything else is left for validate() to reject.
	 *
	 * @param array $children Child definitions.
	 * @param mixed $rows     Rows.
	 * @return mixed
	 */
	private static function sanitize_rows( array $children, $rows ) {
		if ( ! is_array( $rows ) ) {
			return $rows;
		}

		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( array_intersect_key( $children, $row ) as $id => $child ) {
				$row[ $id ] = self::sanitize( $child, $row[ $id ] );
			}
			$rows[ $index ] = $row;
		}

		return $rows;
	}

	/**
	 * Prepare each stored row.
	 *
	 * @param array $children Child definitions.
	 * @param mixed $rows     Stored rows.
	 * @param bool  $secrets  Whether to keep secret children.
	 * @return array
	 */
	private static function prepare_rows( array $children, $rows, bool $secrets ): array {
		$prepared = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) && ! is_object( $row ) ) {
				continue;
			}
			$item = array();
			foreach ( array_intersect_key( (array) $row, $children ) as $id => $value ) {
				$item[ $id ] = self::prepare( $children[ $id ], $value, $secrets );
			}
			$prepared[] = $item;
		}

		return $prepared;
	}

	/**
	 * Replace each invalid row value with the child's default, and drop what is not a row.
	 *
	 * @param array $children Child definitions.
	 * @param array $rows     Rows in schema form.
	 * @return array
	 */
	private static function repair_rows( array $children, array $rows ): array {
		$repaired = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) && ! is_object( $row ) ) {
				continue;
			}
			$item = array_intersect_key( (array) $row, $children );
			foreach ( $item as $id => $value ) {
				$child = $children[ $id ];
				if ( 'repeater' === $child['kind'] && is_array( $value ) && wp_is_numeric_array( $value ) ) {
					$item[ $id ] = self::repair_rows( $child['children'], $value );
				} elseif ( is_wp_error( self::validate( $child, $value ) ) ) {
					$item[ $id ] = self::default_of( $child );
				}
			}
			$repaired[] = $item;
		}

		return $repaired;
	}

	/**
	 * Remove secret children from every row, at any depth.
	 * Anything that is not a list of rows is dropped, as it cannot be checked.
	 *
	 * @param array $children Child definitions.
	 * @param mixed $rows     Rows.
	 * @return array
	 */
	private static function strip_secrets( array $children, $rows ): array {
		$safe = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) && ! is_object( $row ) ) {
				continue;
			}
			$row = (array) $row;
			foreach ( $children as $id => $child ) {
				if ( $child['secret'] ) {
					unset( $row[ $id ] );
				} elseif ( 'repeater' === $child['kind'] && isset( $row[ $id ] ) ) {
					$row[ $id ] = self::strip_secrets( $child['children'], $row[ $id ] );
				}
			}
			$safe[] = $row;
		}

		return $safe;
	}

	/**
	 * Error for a value that breaks a field's rules.
	 *
	 * @param array  $field  Field definition.
	 * @param string $reason What is wrong.
	 * @return \WP_Error
	 */
	public static function invalid( array $field, string $reason ): \WP_Error {
		return new \WP_Error(
			'wp_sockets_invalid_value',
			sprintf( 'Invalid value for "%s": %s', $field['id'], $reason ),
			array(
				'status' => 400,
				'field'  => $field['id'],
				'reason' => $reason,
			)
		);
	}
}
