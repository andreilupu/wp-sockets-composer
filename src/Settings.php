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
 * It acts only on saves through the REST settings endpoint: a plugin's own
 * update_option() calls pass through.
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
		if ( self::is_settings_request( $request ) ) {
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
		if ( self::$requests && self::is_settings_request( $request ) && ! --self::$requests ) {
			self::$results = array();
		}

		return $response;
	}

	/**
	 * Whether a request is for the settings endpoint. Core matches routes without regard to case.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_settings_request( $request ): bool {
		return 0 === strcasecmp( untrailingslashit( $request->get_route() ), '/wp/v2/settings' );
	}

	/**
	 * Apply an incoming option value onto the stored one, field by field.
	 *
	 * @param string $option_name Option name.
	 * @param array  $config      Page config.
	 * @param mixed  $incoming    Value being saved.
	 * @return mixed The incoming value outside a settings request, else an array.
	 */
	public static function sanitize_option( string $option_name, array $config, $incoming ) {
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

		self::$results[ $option_name ] = $value;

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
