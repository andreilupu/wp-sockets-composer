<?php
/**
 * WP Sockets API Class
 *
 * @package WPSockets
 * @since   0.2.0
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Sockets
 *
 * The object a plugin reaches the package through. There is one per version of the package.
 *
 * @since 0.2.0
 */
final class Sockets {

	/**
	 * The version of the package. The namespace of every file is derived from it.
	 *
	 * @var string
	 */
	const VERSION = '0.2.0-alpha.1-dev';

	/**
	 * The single instance of the class.
	 *
	 * @var Sockets|null
	 */
	private static $instance = null;

	/**
	 * Use instance().
	 */
	private function __construct() {}

	/**
	 * The single instance of this version.
	 *
	 * @since 0.2.0
	 *
	 * @return Sockets
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register a new WP Socket (Admin Page).
	 *
	 * @since 0.2.0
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
	 *     @type string $assets_url Optional. URL of the package's assets folder, for a symlinked or
	 *                              unusual install. Default: detected.
	 *     @type array  $sockets    Array of socket definitions.
	 * }
	 */
	public function register_page( string $slug, array $config ): void {
		Core::instance()->register_socket( $slug, $config );
	}

	/**
	 * Get the current value of every field of a page, typed, with defaults applied.
	 *
	 * Secrets are included. Stored keys that no field declares are not. Call it after the page
	 * is registered.
	 *
	 * @since 0.2.0
	 *
	 * @param string $slug The slug of the page.
	 * @return array Field id to value. Empty if there is no such page or it has a store of its own.
	 */
	public function get_settings( string $slug ): array {
		$config = $this->readable_page( $slug, __METHOD__ );

		return null === $config ? array() : Settings::read( Fields::from_page( $config ), get_option( Fields::option_name( $slug, $config ) ) );
	}

	/**
	 * Get the current value of one field of a page, typed, with its default applied.
	 *
	 * @since 0.2.0
	 *
	 * @param string $slug     The slug of the page.
	 * @param string $field_id The id of the field.
	 * @param mixed  $fallback Optional. Returned if the page or the field does not exist, or the page
	 *                         has a store of its own. Default null.
	 * @return mixed
	 */
	public function get_setting( string $slug, string $field_id, $fallback = null ) {
		$config = $this->readable_page( $slug, __METHOD__ );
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
	 * @since 0.2.0
	 *
	 * @param string $slug   The slug of the page.
	 * @param string $caller The method to name in the notice.
	 * @return array|null Null if there is no such page, or it has a store of its own.
	 */
	private function readable_page( string $slug, string $caller ): ?array {
		$config = Core::instance()->get_pages()[ $slug ] ?? null;

		if ( null !== $config && 'option' !== Fields::store( $config ) ) {
			Fields::notice( sprintf( 'Page "%s" has a store of its own, which the package cannot read.', $slug ), $caller );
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
	 * @since 0.2.0
	 *
	 * @param string $slug     The slug of the page, whatever its store.
	 * @param array  $incoming Field id to value.
	 * @return true|\WP_Error The error's data has `fields`: field id to the reason it was refused.
	 */
	public function validate_settings( string $slug, array $incoming ) {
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
	 * @since 0.2.0
	 *
	 * @param string $slug     The slug of the page, whatever its store.
	 * @param array  $incoming Field id to value.
	 * @param array  $stored   Optional. The values stored now. Default empty.
	 * @return array The values to store. `$stored` if there is no such page.
	 */
	public function sanitize_settings( string $slug, array $incoming, array $stored = array() ): array {
		$config = Core::instance()->get_pages()[ $slug ] ?? array();

		return Settings::merge( Fields::from_page( $config ), Settings::to_arrays( $incoming ), $stored, true );
	}

	/**
	 * The version of the package.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function version(): string {
		return self::VERSION;
	}

	/**
	 * The handle of this version's script, for a plugin that enqueues its own script after it.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function script_handle(): string {
		return 'wp-sockets-js-' . self::VERSION;
	}
}
