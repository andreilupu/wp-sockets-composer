<?php
/**
 * WP Sockets Helper Functions
 *
 * @package WPSockets\Core
 * @since   1.0.0
 */

namespace WPSockets\Core;

use WPSockets\Core\Core;

/**
 * Register a new WP Socket (Admin Page).
 *
 * @since 1.0.0
 *
 * @param string $slug   The slug of the page.
 * @param array  $config {
 *     The configuration for the page.
 *
 *     @type string $page_title Page title.
 *     @type string $menu_title Menu title.
 *     @type string $capability Optional. Capability required. Default 'manage_options'.
 *     @type string $mode       Optional. View mode. Default 'panel'.
 *     @type string $store      Optional. Where the values are kept. Default 'option'. With any
 *                              other value saving is up to you: the page gets no setting, no
 *                              sanitizer and no abilities.
 *     @type array  $sockets    Array of socket definitions.
 * }
 */
function wp_sockets_register_page( $slug, $config ) {
	Core::instance()->register_socket( $slug, $config );
}

/**
 * Get the current value of every field of a page, typed, with defaults applied.
 *
 * Secrets are included. Stored keys that no field declares are not. Call it after the page
 * is registered.
 *
 * @since 0.1.0
 *
 * @param string $slug The slug of the page.
 * @return array Field id to value. Empty if there is no such page or it has a store of its own.
 */
function wp_sockets_get_settings( string $slug ): array {
	$config = wp_sockets_readable_page( $slug, __FUNCTION__ );

	return null === $config ? array() : Settings::read( Fields::from_page( $config ), get_option( Fields::option_name( $slug, $config ) ) );
}

/**
 * Get the current value of one field of a page, typed, with its default applied.
 *
 * @since 0.1.0
 *
 * @param string $slug     The slug of the page.
 * @param string $field_id The id of the field.
 * @param mixed  $fallback Optional. Returned if the page or the field does not exist, or the page
 *                         has a store of its own. Default null.
 * @return mixed
 */
function wp_sockets_get_setting( string $slug, string $field_id, $fallback = null ) {
	$config = wp_sockets_readable_page( $slug, __FUNCTION__ );
	if ( null === $config ) {
		return $fallback;
	}

	// Only this field, so that a prepare_callback may read another one.
	$field = array_intersect_key( Fields::from_page( $config ), array( $field_id => true ) );

	return $field ? current( Settings::read( $field, get_option( Fields::option_name( $slug, $config ) ) ) ) : $fallback;
}

/**
 * The config of a page whose values the package can read.
 *
 * @since 0.1.0
 * @access private
 *
 * @param string $slug   The slug of the page.
 * @param string $caller The function to name in the notice.
 * @return array|null Null if there is no such page, or it has a store of its own.
 */
function wp_sockets_readable_page( string $slug, string $caller ) {
	$config = Core::instance()->get_pages()[ $slug ] ?? null;

	if ( null !== $config && 'option' !== Fields::store( $config ) ) {
		_doing_it_wrong( esc_html( $caller ), sprintf( 'Page "%s" has a store of its own, which the package cannot read.', esc_html( $slug ) ), '0.1.0' );
		return null;
	}

	return $config;
}

/**
 * Check values for a page against its fields, all or nothing. For a store of your own.
 *
 * Strict, like abilities: an invalid value is refused, and so is a key that no field declares.
 * A field's `sanitize_callback` runs, as it may refuse the value.
 *
 * @since 0.1.0
 *
 * @param string $slug     The slug of the page, whatever its store.
 * @param array  $incoming Field id to value.
 * @return true|\WP_Error The error's data has `fields`: field id to the reason it was refused.
 */
function wp_sockets_validate_settings( string $slug, array $incoming ) {
	$config = Core::instance()->get_pages()[ $slug ] ?? null;
	if ( null === $config ) {
		return new \WP_Error( 'wp_sockets_page_unknown', sprintf( 'There is no page "%s".', $slug ), array( 'status' => 400 ) );
	}

	$refused = Settings::refused( Fields::from_page( $config ), Settings::to_arrays( $incoming ) );
	if ( ! $refused ) {
		return true;
	}

	return new \WP_Error(
		'wp_sockets_invalid_value',
		sprintf( 'Invalid values for: %s.', implode( ', ', array_keys( $refused ) ) ),
		array(
			'status' => 400,
			'fields' => $refused,
		)
	);
}

/**
 * Clean values for a page the way a save from the settings screen does. For a store of your own.
 *
 * Valid fields are cleaned, an invalid one keeps its value from `$stored`, and keys that no
 * field declares are dropped. What else `$stored` holds is kept. Nothing is saved.
 *
 * @since 0.1.0
 *
 * @param string $slug     The slug of the page, whatever its store.
 * @param array  $incoming Field id to value.
 * @param array  $stored   Optional. The values stored now. Default empty.
 * @return array The values to store. `$stored` if there is no such page.
 */
function wp_sockets_sanitize_settings( string $slug, array $incoming, array $stored = array() ): array {
	$config = Core::instance()->get_pages()[ $slug ] ?? array();

	return Settings::merge( Fields::from_page( $config ), Settings::to_arrays( $incoming ), $stored, true );
}

/**
 * Initialize the WP Sockets library.
 *
 * OPTIONAL: The framework auto-initializes when you call wp_sockets_register_page().
 * Only call this if you need to set a custom assets URL before registering pages.
 *
 * @since 1.0.0
 *
 * @param string|null $assets_url Optional. Custom URL for the assets directory.
 *                                Useful if the library is installed in a non-standard location
 *                                or symlinked (e.g. local composer package).
 */
function wp_sockets_init( $assets_url = null ) {
	$core = Core::instance();

	if ( $assets_url ) {
		$core->set_assets_url( $assets_url );
	}

	$core->init();
}
