<?php
/**
 * WP Sockets Core Class
 *
 * @package WPSockets
 * @since   1.0.0
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Core
 *
 * Main entry point for the WP Sockets library.
 * Handles initialization, asset enqueueing, and page registration.
 *
 * @since 1.0.0
 */
class Core {

	/**
	 * The single instance of the class.
	 *
	 * @var Core
	 */
	protected static $instance = null;



	/**
	 * Registered pages.
	 *
	 * @var array
	 */
	protected $pages = array();

	/**
	 * Slugs of the pages whose config filter is running now.
	 *
	 * @var array<string|int, true>
	 */
	private $filtering = array();

	/**
	 * Main Core Instance.
	 *
	 * Ensures only one instance of Core is loaded or can be loaded.
	 *
	 * @return Core - Main instance.
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the library.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_admin_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		// Hook to init (not admin_init) so settings are registered for REST API.
		// Use high priority to ensure all pages are registered first.
		add_action( 'init', array( $this, 'register_settings' ), 100 );
		// Saves are sanitized only while the settings endpoint handles them.
		add_filter( 'rest_request_before_callbacks', array( Settings::class, 'open_request' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( Settings::class, 'close_request' ), 10, 3 );
		Abilities::init();
	}

	/**
	 * Register a new admin page.
	 *
	 * Auto-initializes the framework if not already initialized.
	 *
	 * @param string $slug   The slug of the page.
	 * @param array  $config The configuration for the page.
	 */
	public function register_socket( $slug, $config ) {
		// Auto-initialize if not already done.
		$this->init();

		// Basic validation.
		if ( empty( $slug ) || empty( $config['page_title'] ) || empty( $config['menu_title'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'WP Sockets: Invalid page configuration for slug: ' . sanitize_key( $slug ) );
			return;
		}
		$this->pages[ $slug ] = $config;
		Abilities::report_late( (string) $slug, $config );
	}

	/**
	 * Get all registered pages, each one filtered.
	 *
	 * @return array
	 */
	public function get_pages() {
		$pages = array();
		foreach ( $this->pages as $slug => $config ) {
			// A callback that reads the pages would otherwise run itself again, without end.
			if ( isset( $this->filtering[ $slug ] ) ) {
				$pages[ $slug ] = $config;
				continue;
			}

			$this->filtering[ $slug ] = true;
			try {
				/**
				 * Filter the config of one page, each time the pages are read.
				 *
				 * Inside its own callback a page's config is read unfiltered.
				 *
				 * @param array $config The page's config. A return that is not an array is ignored.
				 */
				$filtered = apply_filters( "wp_sockets_page_config_{$slug}", $config );
			} finally {
				unset( $this->filtering[ $slug ] );
			}

			$pages[ $slug ] = is_array( $filtered ) ? $filtered : $config;
		}
		return $pages;
	}

	/**
	 * Register settings for the admin pages.
	 */
	public function register_settings() {
		$options = array();
		$stores  = array();
		foreach ( $this->get_pages() as $page_slug => $config ) {
			// If the page has a specific setting ID, use it. Otherwise use the page slug.
			$option_name = $config['id'] ?? $page_slug;
			$store       = Fields::store( $config );

			// The option may be registered for one page and not for the other, whose fields then go unchecked.
			if ( array_key_exists( $option_name, $stores ) && $stores[ $option_name ] !== $store ) {
				Fields::notice( sprintf( 'Pages that share the option id "%s" do not all use the same "store".', $option_name ) );
			}
			$stores[ $option_name ] = $store;

			// Saving is up to the developer's own store.
			if ( 'option' === $store ) {
				$options[ $option_name ][] = $config;
			}
		}

		// Once per option: a second sanitizer would not know the fields of the other pages sharing it.
		foreach ( $options as $option_name => $configs ) {
			register_setting(
				// Not a group of core's: saving one of its screens empties every option of the group it did not send.
				'wp_sockets',
				$option_name,
				array(
					'type'              => 'object',
					'show_in_rest'      => array(
						'schema' => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
					),
					'default'           => array(),
					// The REST schema stays permissive: fields are checked one by one here.
					'sanitize_callback' => function ( $incoming ) use ( $option_name, $configs ) {
						return Settings::sanitize_option( $option_name, $configs[0], $incoming, array_slice( $configs, 1 ) );
					},
				)
			);
		}
	}

	/**
	 * Register admin pages based on the configuration.
	 */
	public function register_admin_pages() {
		$pages = $this->get_pages();

		foreach ( $pages as $page_slug => $config ) {
			$capability = $config['capability'] ?? 'manage_options';

			add_menu_page(
				$config['page_title'],
				$config['menu_title'],
				$capability,
				$page_slug,
				function () use ( $page_slug ) {
					echo '<div id="wp-sockets-root-' . esc_attr( $page_slug ) . '"></div>';
				}
			);
		}
	}

	/**
	 * Enqueue the necessary scripts and styles.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		$pages               = $this->get_pages();
		$current_page_slug   = null;
		$current_page_config = null;

		// Check if we are on one of our pages.
		foreach ( $pages as $slug => $config ) {
			if ( 'toplevel_page_' . $slug === $hook ) {
				$current_page_slug   = $slug;
				$current_page_config = $config;
				break;
			}
		}

		if ( ! $current_page_slug ) {
			return;
		}

		$asset_file = include dirname( __DIR__ ) . '/assets/index.asset.php';

		// Determine the assets URL with filter support per page.
		// Priority:
		// 1. Filter: wp_sockets_assets_url_{$option_name}
		// 2. The page's own `assets_url`, if it is a non-empty string
		// 3. Default: the URL of this copy's folder inside the content directory
		// 4. Outside the content directory: plugins_url() relative to this file.
		$page_assets_url = $current_page_config['assets_url'] ?? '';
		if ( is_string( $page_assets_url ) && '' !== $page_assets_url ) {
			$default_assets_url = untrailingslashit( $page_assets_url );
		} else {
			$assets_dir  = dirname( __DIR__ ) . '/assets';
			$content_dir = wp_normalize_path( WP_CONTENT_DIR );
			$file_path   = wp_normalize_path( $assets_dir );

			if ( strpos( $file_path, $content_dir ) !== false ) {
				// We are inside wp-content, so we can construct the URL reliably.
				$content_url        = untrailingslashit( content_url() );
				$default_assets_url = str_replace( $content_dir, $content_url, $file_path );
			} else {
				// Fallback for weird symlink setups or outside wp-content.
				$default_assets_url = plugins_url( '../assets', __FILE__ );
			}
		}

		/**
		 * Filter the assets URL for a specific page.
		 *
		 * Allows developers to customize the assets location on a per-page basis.
		 * Useful for themes or custom setups where the default path doesn't work.
		 *
		 * @param string $assets_url The assets directory URL (without trailing slash).
		 * @param string $page_slug  The page slug.
		 */
		$option_name = $current_page_config['id'] ?? $current_page_slug;
		$assets_url  = apply_filters( "wp_sockets_assets_url_{$option_name}", $default_assets_url, $current_page_slug );

		$js_url = trailingslashit( $assets_url ) . 'index.js';

		wp_enqueue_script(
			Sockets::instance()->script_handle(),
			$js_url,
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);

		// Initialize the app.
		$init_config = array(
			'selector'       => '#wp-sockets-root-' . $current_page_slug,
			'mode'           => $current_page_config['mode'] ?? 'panel',
			'sockets'        => $current_page_config['sockets'] ?? array(),
			'title'          => $current_page_config['page_title'] ?? '',
			'withSaveButton' => $current_page_config['withSaveButton'] ?? true,
			'autosave'       => $current_page_config['autosave'] ?? false,
			'store'          => Fields::store( $current_page_config ),
		);

		// Use the correct option name (ID if set, otherwise slug).
		$option_name = $current_page_config['id'] ?? $current_page_slug;

		// Use wp.domReady to ensure the DOM is fully loaded before mounting React.
		wp_add_inline_script(
			Sockets::instance()->script_handle(),
			sprintf(
				'wp.domReady( function() { window.WPSockets.createSocketsWpRoot( "%s", %s ); } );',
				esc_js( $option_name ),
				wp_json_encode( $init_config )
			)
		);

		if ( file_exists( dirname( __DIR__ ) . '/assets/index.css' ) ) {
			$css_url = trailingslashit( $assets_url ) . 'index.css';

			wp_enqueue_style(
				'wp-sockets-css-' . Sockets::VERSION,
				$css_url,
				array( 'wp-components' ), // Depend on WordPress components styles.
				$asset_file['version']
			);
		}

		// Enqueue WordPress components styles for proper Gutenberg UI.
		wp_enqueue_style( 'wp-components' );
	}
}
