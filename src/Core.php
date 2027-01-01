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
 * The page registry of one plugin.
 * Handles initialization, asset enqueueing, and page registration.
 *
 * @since 1.0.0
 */
class Core {

	/**
	 * The handle of this version's script, the same for every plugin.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'wp-sockets-js-' . Sockets::VERSION;

	/**
	 * Registered pages.
	 *
	 * @var array
	 */
	protected $pages = array();

	/**
	 * Whether a page config filter of this plugin is running now.
	 *
	 * @var bool
	 */
	private $filtering = false;

	/**
	 * Options this plugin registered as settings, as keys.
	 *
	 * @var array
	 */
	private $registered_options = array();

	/**
	 * Slugs of the pages refused because another plugin has their option, as keys.
	 *
	 * @var array
	 */
	private $refused = array();

	/**
	 * Slugs this plugin added a menu page for, as keys.
	 *
	 * @var array
	 */
	private $screens = array();

	/**
	 * Slugs of the pages without a screen, because they would save into another plugin's option, as keys.
	 *
	 * @var array
	 */
	private $screenless = array();

	/**
	 * The plugin's name in notices.
	 *
	 * @var string
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param string $plugin The plugin's name in notices.
	 */
	public function __construct( string $plugin ) {
		$this->plugin = $plugin;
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
		// Early, so that code on this hook does not read a page that is about to be refused.
		add_action( 'wp_loaded', array( $this, 'refuse_taken_options' ), 0 );
		// Saves are sanitized only while the settings endpoint handles them.
		add_filter( 'rest_request_before_callbacks', array( Settings::class, 'open_request' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( Settings::class, 'close_request' ), 10, 3 );
		Abilities::init( $this );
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
		unset( $this->refused[ $slug ], $this->screenless[ $slug ] );
		$this->pages[ $slug ] = $config;

		// Once a plugin has registered its settings, this page's option may be one of them.
		if ( in_array( 'wp_sockets', array_column( get_registered_settings(), 'group' ), true ) ) {
			$page = $this->get_pages()[ $slug ];
			if ( 'option' === Fields::store( $page ) && $this->refuse_taken_option( Fields::option_name( (string) $slug, $page ), array( $slug ) ) ) {
				return;
			}
			$this->close_unsafe_screen( (string) $slug, $page );
		}

		Abilities::report_late( $this, (string) $slug, $config );
	}

	/**
	 * Refuse pages whose option is a setting of another plugin: neither plugin knows the other's fields.
	 *
	 * @param string $option_name The option the pages store in.
	 * @param array  $slugs       Slugs of the pages.
	 * @return bool Whether they were refused.
	 */
	private function refuse_taken_option( string $option_name, array $slugs ): bool {
		if ( ! $this->is_taken( $option_name ) ) {
			return false;
		}

		foreach ( $slugs as $slug ) {
			$this->refused[ $slug ] = true;
			Fields::notice( sprintf( 'Page "%1$s" of "%2$s" was refused: the option "%3$s" already belongs to a page of another plugin.', $slug, $this->plugin, $option_name ) );
		}

		return true;
	}

	/**
	 * Give a page with a store of its own no screen if its option id is a setting of another plugin.
	 *
	 * The bundled script saves under the option id whatever the store.
	 *
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 */
	private function close_unsafe_screen( string $slug, array $config ): void {
		$option_name = Fields::option_name( $slug, $config );
		if ( 'option' === Fields::store( $config ) || ! $this->is_taken( $option_name ) ) {
			return;
		}

		$this->screenless[ $slug ] = true;
		Fields::notice( sprintf( 'Page "%1$s" of "%2$s" has no screen: its option id "%3$s" already belongs to a page of another plugin, and the screen would save into it.', $slug, $this->plugin, $option_name ) );
	}

	/**
	 * Whether an option is a setting that another plugin registered.
	 *
	 * @param string $option_name Option name.
	 * @return bool
	 */
	private function is_taken( string $option_name ): bool {
		return ! isset( $this->registered_options[ $option_name ] ) && 'wp_sockets' === ( get_registered_settings()[ $option_name ]['group'] ?? null );
	}

	/**
	 * Get all registered pages, each one filtered. A page refused for its option is not one of them.
	 *
	 * @return array
	 */
	public function get_pages() {
		$registered = array_diff_key( $this->pages, $this->refused );

		// A callback that reads the pages would otherwise run the callbacks again, without end.
		if ( $this->filtering ) {
			return $registered;
		}

		$pages           = array();
		$this->filtering = true;
		try {
			foreach ( $registered as $slug => $config ) {
				/**
				 * Filter the config of one page, each time the pages are read.
				 *
				 * Inside a callback of this filter every page of this plugin is read unfiltered.
				 *
				 * @param array $config The page's config. A return that is not an array is ignored.
				 */
				$filtered       = apply_filters( "wp_sockets_page_config_{$slug}", $config );
				$pages[ $slug ] = is_array( $filtered ) ? $filtered : $config;
			}
		} finally {
			$this->filtering = false;
		}
		return $pages;
	}

	/**
	 * Register settings for the admin pages, except those refused for their option.
	 */
	public function register_settings() {
		$options = array();
		$stores  = array();
		$pages   = $this->get_pages();
		foreach ( $pages as $page_slug => $config ) {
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
				$options[ $option_name ][ $page_slug ] = $config;
			}
		}

		// Once per option: a second sanitizer would not know the fields of the other pages sharing it.
		foreach ( $options as $option_name => $configs ) {
			if ( $this->refuse_taken_option( (string) $option_name, array_keys( $configs ) ) ) {
				continue;
			}
			$this->registered_options[ $option_name ] = true;

			$configs = array_values( $configs );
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

		// Only now are this plugin's own options known.
		foreach ( $pages as $page_slug => $config ) {
			$this->close_unsafe_screen( (string) $page_slug, $config );
		}
	}

	/**
	 * Refuse the pages whose option became a setting of another plugin after they were registered.
	 * Hooked on wp_loaded, when every plugin has registered its settings.
	 *
	 * A page registered on `init` at priority 100 can come before the settings of another plugin.
	 * A page with a store of its own needs no second look here: building the menu takes one.
	 */
	public function refuse_taken_options() {
		foreach ( $this->get_pages() as $page_slug => $config ) {
			if ( 'option' === Fields::store( $config ) ) {
				$this->refuse_taken_option( Fields::option_name( (string) $page_slug, $config ), array( $page_slug ) );
			}
		}
	}

	/**
	 * Register the ability categories of the pages.
	 * Hooked on wp_abilities_api_categories_init.
	 */
	public function register_ability_categories() {
		Abilities::register_categories( $this );
	}

	/**
	 * Register the abilities of the pages.
	 * Hooked on wp_abilities_api_init.
	 */
	public function register_abilities() {
		Abilities::register( $this );
	}

	/**
	 * Register admin pages based on the configuration.
	 *
	 * A page whose slug is an admin page already gets no screen, nor does one that would save into
	 * another plugin's option. The rest of such a page stays.
	 */
	public function register_admin_pages() {
		$pages = $this->get_pages();

		foreach ( $pages as $page_slug => $config ) {
			// Again: a plugin that came later may have registered the option since.
			$this->close_unsafe_screen( (string) $page_slug, $config );
			if ( isset( $this->screenless[ $page_slug ] ) ) {
				continue;
			}

			if ( ! isset( $this->screens[ $page_slug ] ) && isset( $GLOBALS['admin_page_hooks'][ $page_slug ] ) ) {
				Fields::notice( sprintf( 'Page "%1$s" of "%2$s" has no settings screen: another plugin already has an admin page with this slug.', $page_slug, $this->plugin ) );
				continue;
			}
			$this->screens[ $page_slug ] = true;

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
	 * Enqueue the necessary scripts and styles, on a screen this plugin built.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		$pages               = array_diff_key( array_intersect_key( $this->get_pages(), $this->screens ), $this->screenless );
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
			self::SCRIPT_HANDLE,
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
			self::SCRIPT_HANDLE,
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
