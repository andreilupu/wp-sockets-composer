<?php
/**
 * Abilities generated from a page's config.
 *
 * @package WPSockets
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Abilities
 *
 * Registers five abilities for each page that sets `abilities`.
 */
class Abilities {

	/**
	 * Ability keys, as used in `only`, mapped to the name each one is registered with.
	 *
	 * @var array
	 */
	const SUFFIXES = array(
		'describe' => 'describe-settings',
		'get'      => 'get-settings',
		'update'   => 'update-settings',
		'undo'     => 'undo-settings-change',
		'reset'    => 'reset-settings',
	);

	/**
	 * Registries whose turn to register abilities is over.
	 *
	 * @var Core[]
	 */
	private static $done = array();

	/**
	 * Hook a registry in, on WordPress versions that have the Abilities API.
	 *
	 * Each registry has hooks of its own, as it has for its settings: plugins on other versions
	 * then take their turn in between, in the order of the first pages.
	 *
	 * @param Core $core Registry whose pages may have abilities.
	 */
	public static function init( Core $core ): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$register = array( $core, 'register_abilities' );
		if ( doing_action( 'wp_abilities_api_init' ) && ! has_action( 'wp_abilities_api_init', $register ) && $GLOBALS['wp_filter']['wp_abilities_api_init']->current_priority() >= 10 ) {
			// WordPress does not run a callback added to the priority it is at, or to one it has passed.
			self::$done[] = $core;
		}

		add_action( 'wp_abilities_api_categories_init', array( $core, 'register_ability_categories' ) );
		add_action( 'wp_abilities_api_init', $register );
	}

	/**
	 * Report a page that arrives after registration has run: it is not exposed.
	 *
	 * @param Core   $core   Registry of the page.
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 */
	public static function report_late( Core $core, string $slug, array $config ): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$late = in_array( $core, self::$done, true ) || ( did_action( 'wp_abilities_api_init' ) && ! doing_action( 'wp_abilities_api_init' ) );
		if ( $late && ! self::report_store( $slug, $config ) && self::options( $slug, $config )['enabled'] ) {
			Fields::notice( sprintf( 'Page "%s" was registered after abilities were initialised, so it has none.', $slug ) );
		}
	}

	/**
	 * Report a page that asks for abilities but brings its own store: they could not read or write it.
	 *
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 * @return bool Whether it is such a page.
	 */
	private static function report_store( string $slug, array $config ): bool {
		if ( empty( $config['abilities'] ) || 'option' === Fields::store( $config ) ) {
			return false;
		}

		Fields::notice( sprintf( 'Page "%s" has no abilities: they work only with the "option" store.', $slug ) );

		return true;
	}

	/**
	 * The abilities settings of a page.
	 *
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 * @return array Keys: enabled, namespace, prefix, only.
	 */
	public static function options( string $slug, array $config ): array {
		$abilities = $config['abilities'] ?? false;
		$args      = is_array( $abilities ) ? $abilities : array();
		$enabled   = false;

		// The filter cannot switch on a page whose developer never asked for abilities, or whose
		// values are in a store the package does not know.
		if ( $abilities && 'option' === Fields::store( $config ) ) {
			$enabled = $args['enabled'] ?? true;
			if ( is_callable( $enabled ) ) {
				$enabled = call_user_func( $enabled );
			}

			/**
			 * Filters whether a page's abilities are enabled.
			 *
			 * @param bool   $enabled Whether they are.
			 * @param string $slug    Page slug.
			 * @param array  $config  Page config.
			 */
			$enabled = apply_filters( 'wp_sockets_abilities_enabled', (bool) $enabled, $slug, $config );
		}

		$keys = array_keys( self::SUFFIXES );

		return array(
			'enabled'   => (bool) $enabled,
			'namespace' => self::slugify( (string) ( $args['namespace'] ?? Fields::option_name( $slug, $config ) ) ),
			'prefix'    => self::slugify( (string) ( $args['prefix'] ?? '' ) ),
			'only'      => isset( $args['only'] ) ? array_values( array_intersect( $keys, (array) $args['only'] ) ) : $keys,
		);
	}

	/**
	 * The names of a page's abilities.
	 *
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 * @return array Key to full name. Empty without a usable namespace.
	 */
	public static function names( string $slug, array $config ): array {
		$options = self::options( $slug, $config );
		if ( '' === $options['namespace'] ) {
			return array();
		}

		$start = $options['namespace'] . '/' . ( '' === $options['prefix'] ? '' : $options['prefix'] . '-' );
		$names = array();
		foreach ( $options['only'] as $key ) {
			$names[ $key ] = $start . self::SUFFIXES[ $key ];
		}

		return $names;
	}

	/**
	 * Register one category per namespace of a plugin's pages.
	 *
	 * @param Core $core Registry of the plugin.
	 */
	public static function register_categories( Core $core ): void {
		foreach ( $core->get_pages() as $slug => $config ) {
			$options = self::options( $slug, $config );

			// The first page of a namespace names the category.
			if ( ! $options['enabled'] || '' === $options['namespace'] || ! $options['only'] || wp_has_ability_category( $options['namespace'] ) ) {
				continue;
			}

			wp_register_ability_category(
				$options['namespace'],
				array(
					'label'       => (string) $config['page_title'],
					'description' => sprintf( 'Settings of %s.', $config['page_title'] ),
				)
			);
		}
	}

	/**
	 * Register the abilities of every enabled page of a plugin.
	 *
	 * @param Core $core Registry of the plugin.
	 */
	public static function register( Core $core ): void {
		self::$done[] = $core;

		foreach ( $core->get_pages() as $slug => $config ) {
			$slug = (string) $slug;
			if ( ! self::report_store( $slug, $config ) && self::options( $slug, $config )['enabled'] ) {
				self::register_page( $core, $slug, $config );
			}
		}
	}

	/**
	 * Permission check shared by a page's abilities.
	 *
	 * @param Core   $core Registry of the page.
	 * @param string $slug Page slug.
	 * @return bool|\WP_Error An error if the page's abilities are switched off.
	 */
	public static function can( Core $core, string $slug ) {
		$config = $core->get_pages()[ $slug ] ?? null;

		if ( null === $config || ! self::options( $slug, $config )['enabled'] ) {
			return new \WP_Error(
				'wp_sockets_abilities_disabled',
				'The abilities of this settings page are switched off.',
				array( 'status' => 403 )
			);
		}

		// The page's Save button needs manage_options too, whatever the page's capability.
		return current_user_can( $config['capability'] ?? 'manage_options' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Current value of every field that may be read, in schema form.
	 *
	 * @param Core   $core Registry of the page.
	 * @param string $slug Page slug.
	 * @return array Field id to value.
	 */
	public static function read_values( Core $core, string $slug ): array {
		$config = $core->get_pages()[ $slug ] ?? array();
		$fields = self::readable( Fields::visible( $config, Fields::from_page( $config ) ) );
		$stored = get_option( Fields::option_name( $slug, $config ) );
		$stored = is_array( $stored ) ? $stored : array();
		$values = Values::defaults( $fields );

		foreach ( array_intersect_key( $fields, $stored ) as $id => $field ) {
			$values[ $id ] = Values::prepare( $field, $stored[ $id ] );
		}

		return $values;
	}

	/**
	 * The describe ability: what the page's settings are.
	 *
	 * @param Core   $core Registry of the page.
	 * @param string $slug Page slug.
	 * @return array
	 */
	public static function describe( Core $core, string $slug ): array {
		$config = $core->get_pages()[ $slug ] ?? array();
		$fields = Fields::visible( $config, Fields::from_page( $config ) );
		$stored = get_option( Fields::option_name( $slug, $config ) );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'page'   => array(
				'slug'  => $slug,
				'title' => (string) ( $config['page_title'] ?? '' ),
			),
			'fields' => self::describe_fields( $fields, $stored ),
		);
	}

	/**
	 * Describe entries of a page's fields, or of a repeater's children.
	 *
	 * @param array $fields Definitions.
	 * @param array $stored Stored values, read only to tell whether a secret is set.
	 * @return array
	 */
	private static function describe_fields( array $fields, array $stored ): array {
		$defaults = Values::defaults( $fields );
		$list     = array();

		foreach ( $fields as $id => $field ) {
			$item = array(
				'id'       => (string) $id,
				'type'     => $field['type'],
				'label'    => $field['label'],
				'help'     => $field['help'],
				'group'    => $field['group'],
				'readable' => ! $field['secret'],
			);

			if ( $field['secret'] ) {
				$item['has_value'] = ! in_array( $stored[ $id ] ?? null, array( null, '', array() ), true );
			} else {
				$item['default'] = $defaults[ $id ];
			}

			$item += array_intersect_key( $field['rules'], array_flip( array( 'choices', 'min', 'max', 'step', 'max_length' ) ) );

			if ( 'custom' === $field['kind'] ) {
				$item['schema'] = $field['secret'] ? self::without_defaults( $field['schema'] ) : $field['schema'];
			}

			if ( 'repeater' === $field['kind'] ) {
				$item['max_rows'] = $field['schema']['maxItems'];
				// A secret repeater is write-only as a whole. Any other has no secret child.
				if ( ! $field['secret'] ) {
					$item['children'] = self::describe_fields( $field['children'], array() );
				}
			}

			$list[] = $item;
		}

		return $list;
	}

	/**
	 * The get ability: current values.
	 *
	 * @param Core   $core  Registry of the page.
	 * @param string $slug  Page slug.
	 * @param array  $input Ability input: optionally `fields`, a list of ids.
	 * @return array|\WP_Error
	 */
	public static function get( Core $core, string $slug, array $input ) {
		$values = self::read_values( $core, $slug );

		if ( ! isset( $input['fields'] ) ) {
			return array( 'values' => $values );
		}

		$requested = array_flip( (array) $input['fields'] );
		$missing   = array_keys( array_diff_key( $requested, $values ) );

		if ( $missing ) {
			$config  = $core->get_pages()[ $slug ] ?? array();
			$fields  = Fields::from_page( $config );
			$visible = Fields::visible( $config, $fields );

			foreach ( $missing as $id ) {
				// A secret is visible but never returned.
				if ( ! isset( $visible[ $id ] ) ) {
					return self::refusal( $config, $fields, (string) $id );
				}
			}
		}

		return array( 'values' => array_intersect_key( $values, $requested ) );
	}

	/**
	 * The update ability: change the named fields.
	 *
	 * @param Core   $core  Registry of the page.
	 * @param string $slug  Page slug.
	 * @param array  $input Ability input: `values`, field id to new value.
	 * @return array|\WP_Error
	 */
	public static function update( Core $core, string $slug, array $input ) {
		return self::apply( $core, $slug, (array) ( $input['values'] ?? array() ), 'update' );
	}

	/**
	 * The undo ability: put back the values from before the page's newest change. All or nothing.
	 *
	 * @param Core   $core Registry of the page.
	 * @param string $slug Page slug.
	 * @return array|\WP_Error Keys: values, restored (ids), not_restored (ids of fields left as they are).
	 */
	public static function undo( Core $core, string $slug ) {
		$config = $core->get_pages()[ $slug ] ?? array();
		$option = Fields::option_name( $slug, $config );
		$entry  = History::latest( $option, $slug );

		if ( null === $entry ) {
			return new \WP_Error( 'wp_sockets_nothing_to_undo', 'There is no change to undo.', array( 'status' => 409 ) );
		}

		$current = self::read_values( $core, $slug );
		$before  = array();
		$raw     = array();
		// A secret's old value was never recorded.
		$not_restored = array_values( (array) ( $entry['secrets'] ?? array() ) );
		$conflicts    = array();

		foreach ( $entry['changes'] as $id => $change ) {
			// Excluded, removed or made secret since the change: not ours to write any more.
			if ( ! array_key_exists( $id, $current ) ) {
				$not_restored[] = (string) $id;
				continue;
			}
			if ( $current[ $id ] !== $change['after'] ) {
				$conflicts[] = (string) $id;
			}
			$before[ $id ] = $change['before'];
			// What was stored, where reading it gave something else: keys abilities never return go back too.
			if ( array_key_exists( 'raw', $change ) ) {
				$raw[ $id ] = $change['raw'];
			}
		}

		if ( $conflicts ) {
			return new \WP_Error(
				'wp_sockets_undo_conflict',
				sprintf( 'Changed since, so nothing was undone: %s.', implode( ', ', $conflicts ) ),
				array(
					'status' => 409,
					'fields' => $conflicts,
				)
			);
		}

		if ( $before ) {
			$result = self::write( $core, $slug, $before, $raw );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$failed = array();
			foreach ( $before as $id => $value ) {
				// Rows left alone already hold the old ones. A sanitizer may store the old value in
				// another form, so what was sent counts too.
				if ( array_key_exists( $id, $result['storable'] ) && $result['values'][ $id ] !== $value && ( $result['written'][ $id ] ?? null ) !== $result['storable'][ $id ] ) {
					$failed[] = (string) $id;
				}
			}

			if ( $failed ) {
				if ( $result['written'] !== $result['stored'] ) {
					update_option( $option, $result['stored'] );
				}

				return new \WP_Error(
					'wp_sockets_undo_failed',
					sprintf( 'Nothing was undone, because these fields could not be written: %s.', implode( ', ', $failed ) ),
					array(
						'status' => 500,
						'fields' => $failed,
					)
				);
			}
		}

		History::pop( $option, $slug );

		return array(
			'values'       => self::read_values( $core, $slug ),
			'restored'     => array_map( 'strval', array_keys( $before ) ),
			'not_restored' => $not_restored,
		);
	}

	/**
	 * The reset ability: put fields back to their defaults. Without `fields`, secrets are
	 * left alone: they cannot be put back.
	 *
	 * @param Core   $core  Registry of the page.
	 * @param string $slug  Page slug.
	 * @param array  $input Ability input: optionally `fields`, a list of ids.
	 * @return array|\WP_Error
	 */
	public static function reset( Core $core, string $slug, array $input ) {
		$config  = $core->get_pages()[ $slug ] ?? array();
		$fields  = Fields::from_page( $config );
		$visible = Fields::visible( $config, $fields );
		$stored  = get_option( Fields::option_name( $slug, $config ) );
		$stored  = is_array( $stored ) ? $stored : array();

		$defaults = Values::defaults( $visible );
		$current  = self::read_values( $core, $slug );
		$target   = array();
		foreach ( (array) ( $input['fields'] ?? array_keys( $current ) ) as $id ) {
			if ( ! isset( $visible[ $id ] ) ) {
				return self::refusal( $config, $fields, (string) $id );
			}
			// What already reads as the default is not written: the raw value may differ, and no history
			// would tell. A secret is never read, so one that is stored at all is written.
			$is_default = $visible[ $id ]['secret'] ? ! array_key_exists( $id, $stored ) : $current[ $id ] === $defaults[ $id ];
			if ( ! $is_default ) {
				$target[ $id ] = $defaults[ $id ];
			}
		}

		return self::apply( $core, $slug, $target, 'reset' );
	}

	/**
	 * Write new values and record the change. All or nothing.
	 *
	 * @param Core   $core       Registry of the page.
	 * @param string $slug       Page slug.
	 * @param array  $new_values Field id to value in schema form.
	 * @param string $ability    What is recorded in history: update or reset.
	 * @return array|\WP_Error Keys: values (every readable field), previous (changed readable fields), changed (ids).
	 */
	public static function apply( Core $core, string $slug, array $new_values, string $ability ) {
		$result = self::write( $core, $slug, $new_values );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$previous = array();
		$changes  = array();
		$secrets  = array();
		$changed  = array();
		foreach ( array_keys( $result['storable'] ) as $id ) {
			// Only a readable field has a value here.
			if ( ! array_key_exists( $id, $result['values'] ) ) {
				// Always reported as changed: saying that nothing changed would confirm a guessed value.
				$secrets[] = (string) $id;
			} else {
				// Rows stored anew can read the same and still have lost keys that abilities never
				// return. That is a change too, so that undo can put them back.
				$anew = 'repeater' === $result['fields'][ $id ]['kind'] && array_key_exists( $id, $result['stored'] ) && ( $result['written'][ $id ] ?? null ) !== $result['stored'][ $id ];
				if ( $result['before'][ $id ] === $result['values'][ $id ] && ! $anew ) {
					continue;
				}
				$previous[ $id ] = $result['before'][ $id ];
				$changes[ $id ]  = array(
					'before' => $result['before'][ $id ],
					'after'  => $result['values'][ $id ],
				);
					// Kept for undo when it is not what was read: a repeater's rows may hold keys no child declares.
				if ( array_key_exists( $id, $result['stored'] ) && $result['stored'][ $id ] !== $result['before'][ $id ] ) {
					$changes[ $id ]['raw'] = $result['stored'][ $id ];
				}
			}
			$changed[] = (string) $id;
		}

		if ( $changed ) {
			History::push(
				Fields::option_name( $slug, $core->get_pages()[ $slug ] ?? array() ),
				array(
					'time'    => time(),
					'user'    => get_current_user_id(),
					'page'    => $slug,
					'ability' => $ability,
					'changes' => $changes,
					'secrets' => $secrets,
				)
			);
		}

		return array(
			'values'   => $result['values'],
			'previous' => $previous,
			'changed'  => $changed,
		);
	}

	/**
	 * Write new values into a page's option, or none if one is refused.
	 * The caller checks permission; which fields may be written is checked here.
	 *
	 * A repeater whose stored rows already hold the new ones is left as it is stored: a write
	 * would only remove what abilities do not return, the keys in its rows that no child declares.
	 * Every other value is written, whatever the stored one reads as.
	 *
	 * @param Core   $core       Registry of the page.
	 * @param string $slug       Page slug.
	 * @param array  $new_values Field id to value in schema form.
	 * @param array  $raw        Field id to the exact value to store in place of the checked one. Undo only.
	 * @return array|\WP_Error Keys: storable (the fields written, in stored form), stored and written (the
	 *                         option before and after), before and values (every readable field, likewise),
	 *                         fields (the definitions of the fields that may be written).
	 */
	private static function write( Core $core, string $slug, array $new_values, array $raw = array() ) {
		$config  = $core->get_pages()[ $slug ] ?? array();
		$fields  = Fields::from_page( $config );
		$visible = Fields::visible( $config, $fields );
		$option  = Fields::option_name( $slug, $config );

		$before = self::read_values( $core, $slug );
		$stored = get_option( $option );
		$stored = is_array( $stored ) ? $stored : array();

		$storable = array();
		foreach ( $new_values as $id => $value ) {
			if ( ! isset( $visible[ $id ] ) ) {
				return self::refusal( $config, $fields, (string) $id );
			}

			$value = Settings::to_stored( $visible[ $id ], $value );
			if ( is_wp_error( $value ) ) {
				return $value;
			}

			if ( array_key_exists( $id, $raw ) ) {
				$storable[ $id ] = $raw[ $id ];
			} elseif ( ! array_key_exists( $id, $stored ) || ! self::holds_rows( $visible[ $id ], $stored[ $id ], $value ) ) {
				$storable[ $id ] = $value;
			}
		}

		// Read again: a field's sanitizer may have stored something itself.
		$stored = get_option( $option );
		$stored = is_array( $stored ) ? $stored : array();

		// Only the named keys are replaced: everything else stored stays as it is.
		if ( $storable ) {
			update_option( $option, array_replace( $stored, $storable ) );
		}

		$written = get_option( $option );

		return array(
			'storable' => $storable,
			'stored'   => $stored,
			'written'  => is_array( $written ) ? $written : array(),
			'before'   => $before,
			'values'   => self::read_values( $core, $slug ),
			'fields'   => $visible,
		);
	}

	/**
	 * Whether a repeater's stored rows already hold the new ones: the same rows, each with the
	 * same value for every child, whatever the order of a row's keys and whatever else it holds.
	 *
	 * Values are compared as they are stored, never as they read: what cannot be read gives the
	 * default, so two values that read alike can differ. A secret is never read, and a callback
	 * of the repeater's own stores a shape that cannot be compared, so those are always written.
	 * Rows that are written and read the same as before are recorded by apply().
	 *
	 * @param array $field  Field definition.
	 * @param mixed $stored Stored value.
	 * @param mixed $value  New value in stored form.
	 * @return bool
	 */
	private static function holds_rows( array $field, $stored, $value ): bool {
		if ( 'repeater' !== $field['kind'] || $field['secret'] || $field['sanitize_callback'] || $field['prepare_callback'] ) {
			return false;
		}
		if ( ! is_array( $stored ) || ! is_array( $value ) || ! wp_is_numeric_array( $stored ) || count( $stored ) !== count( $value ) ) {
			return false;
		}

		$stored = array_values( $stored );
		foreach ( array_values( $value ) as $index => $row ) {
			$old = $stored[ $index ];
			if ( ! is_array( $old ) || ! is_array( $row ) ) {
				return false;
			}

			$old = array_intersect_key( $old, $field['children'] );
			if ( array_diff_key( $old, $row ) || array_diff_key( $row, $old ) ) {
				return false;
			}

			foreach ( $old as $id => $was ) {
				$child = $field['children'][ $id ];
				if ( 'repeater' === $child['kind'] ) {
					$same = self::holds_rows( $child, $was, $row[ $id ] );
				} elseif ( $child['sanitize_callback'] || 'custom' === $child['kind'] ) {
					// Converting a custom value can clean it, which would hide a difference.
					$same = $was === $row[ $id ];
				} else {
					// A number saved as "7" by an older version is the number 7.
					$same = Values::cast( $child, $was ) === Values::cast( $child, $row[ $id ] );
				}
				if ( ! $same ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Why abilities may not touch a field.
	 *
	 * @param array  $config Page config.
	 * @param array  $fields Definitions from Fields::from_page().
	 * @param string $id     Id that is not among the visible fields.
	 * @return \WP_Error
	 */
	private static function refusal( array $config, array $fields, string $id ): \WP_Error {
		$listed   = Fields::exclusions( $config );
		$excluded = isset( $fields[ $id ] )
			? Fields::is_excluded( $fields[ $id ], $listed )
			// A container or a field's child, unless the entry names nothing at all.
			: in_array( $id, $listed, true ) && ! in_array( $id, Fields::unknown_exclusions( $config ), true );

		if ( $excluded ) {
			return new \WP_Error(
				'wp_sockets_field_excluded',
				sprintf( 'The field "%s" is not available to abilities.', $id ),
				array(
					'status' => 403,
					'field'  => $id,
				)
			);
		}

		return new \WP_Error(
			'wp_sockets_field_unknown',
			Settings::unknown_field( $id ),
			array(
				'status' => 400,
				'field'  => $id,
			)
		);
	}

	/**
	 * Register one page's abilities, all of them or none.
	 *
	 * @param Core   $core   Registry of the page.
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 */
	private static function register_page( Core $core, string $slug, array $config ): void {
		$options = self::options( $slug, $config );
		$only    = is_array( $config['abilities'] ) ? (array) ( $config['abilities']['only'] ?? array() ) : array();
		$unknown = array_diff( $only, array_keys( self::SUFFIXES ) );

		if ( $unknown ) {
			Fields::notice( sprintf( 'Page "%s": unknown entries in "only" were ignored: %s.', $slug, implode( ', ', $unknown ) ) );
		}

		if ( '' === $options['namespace'] ) {
			Fields::notice( sprintf( 'Page "%s" has no abilities: no namespace can be made from its id. Set abilities[namespace].', $slug ) );
			return;
		}

		$names = self::names( $slug, $config );
		foreach ( $names as $name ) {
			if ( wp_has_ability( $name ) ) {
				Fields::notice( sprintf( 'Page "%s" has no abilities: "%s" is already registered.', $slug, $name ) );
				return;
			}
		}

		$fields = Fields::from_page( $config );

		// Walking the page again repeats its notices, so only do it when there is something to check.
		if ( ! empty( $config['exclude_from_abilities'] ) ) {
			$typos = Fields::unknown_exclusions( $config );
			if ( $typos ) {
				Fields::notice( sprintf( 'Page "%s": "exclude_from_abilities" names no such field: %s.', $slug, implode( ', ', $typos ) ) );
			}

			$parents = Fields::excluded_by_child( $config, $fields );
			if ( $parents ) {
				Fields::notice( sprintf( 'Page "%s": "exclude_from_abilities" names a child of a repeater or custom field, so the whole field was excluded: %s.', $slug, implode( ', ', $parents ) ) );
			}
		}

		$untyped = self::untyped( $fields, Fields::exclusions( $config ) );
		if ( $untyped ) {
			Fields::notice( sprintf( 'Page "%s": custom fields without a "schema" are left out of abilities: %s.', $slug, implode( ', ', $untyped ) ) );
		}

		$definitions = self::definitions( $core, $slug, (string) $config['page_title'], Fields::visible( $config, $fields ) );

		foreach ( $names as $key => $name ) {
			$definition = $definitions[ $key ];
			$readonly   = in_array( $key, array( 'describe', 'get' ), true );

			wp_register_ability(
				$name,
				array(
					'label'               => $definition['label'],
					'description'         => $definition['description'],
					'category'            => $options['namespace'],
					'input_schema'        => $definition['input_schema'],
					'output_schema'       => $definition['output_schema'],
					'execute_callback'    => $definition['execute_callback'],
					'permission_callback' => function () use ( $core, $slug ) {
						return self::can( $core, $slug );
					},
					'meta'                => array(
						'show_in_rest'    => true,
						// Tells clients the ability is meant for them. WordPress 7.0 keeps it as unknown meta.
						'public'          => (bool) ( is_array( $config['abilities'] ) ? $config['abilities']['public'] ?? true : true ),
						// Never destructive and idempotent at once: WordPress would run it over DELETE.
						'annotations'     => array(
							'readonly'    => $readonly,
							'destructive' => ! $readonly,
							'idempotent'  => $readonly,
						),
						'wp_sockets_page' => $slug,
					),
				)
			);
		}
	}

	/**
	 * What differs between the five abilities of a page.
	 *
	 * @param Core   $core    Registry of the page.
	 * @param string $slug    Page slug.
	 * @param string $title   Page title.
	 * @param array  $visible Definitions abilities may see.
	 * @return array Ability key to label, description, schemas and callback.
	 */
	private static function definitions( Core $core, string $slug, string $title, array $visible ): array {
		$writable = array();
		foreach ( $visible as $id => $field ) {
			$writable[ $id ] = self::value_schema( $field, false );
		}

		$readable = array();
		foreach ( self::readable( $visible ) as $id => $field ) {
			$readable[ $id ] = self::value_schema( $field, true );
		}

		$values = self::object_schema( $readable );
		$ids    = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		$no_input  = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
		$by_fields = function ( string $description ) use ( $ids ) {
			return self::object_schema(
				array(
					'fields' => array_merge(
						$ids,
						array(
							'description' => $description,
							'minItems'    => 1,
						)
					),
				)
			) + array( 'default' => array() );
		};

		$changes = self::object_schema(
			array(
				'values'   => $values,
				'previous' => $values,
				'changed'  => $ids,
			)
		);

		return array(
			'describe' => array(
				'label'            => sprintf( 'Describe %s settings', $title ),
				'description'      => sprintf( 'Lists the settings of %s with their types, defaults and limits. Changes nothing.', $title ),
				'input_schema'     => $no_input,
				'output_schema'    => self::object_schema(
					array(
						'page'   => array( 'type' => 'object' ),
						'fields' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
					)
				),
				'execute_callback' => function () use ( $core, $slug ) {
					return self::describe( $core, $slug );
				},
			),
			'get'      => array(
				'label'            => sprintf( 'Get %s settings', $title ),
				'description'      => sprintf( 'Returns the current settings of %s. Secret values are never returned. Changes nothing.', $title ),
				'input_schema'     => $by_fields( 'Field ids. Leave out for all fields.' ),
				'output_schema'    => self::object_schema( array( 'values' => $values ) ),
				'execute_callback' => function ( $input ) use ( $core, $slug ) {
					return self::get( $core, $slug, (array) $input );
				},
			),
			'update'   => array(
				'label'            => sprintf( 'Update %s settings', $title ),
				'description'      => sprintf( 'Overwrites the given settings of %s. Fields not named keep their values; a list field is replaced whole.', $title ),
				'input_schema'     => array_merge(
					self::object_schema(
						array(
							// Other ids are let through so the callback can say why it refuses them.
							'values' => array_merge(
								self::object_schema( $writable ),
								array(
									'additionalProperties' => true,
									'minProperties'        => 1,
								)
							),
						)
					),
					array( 'required' => array( 'values' ) )
				),
				'output_schema'    => $changes,
				'execute_callback' => function ( $input ) use ( $core, $slug ) {
					return self::update( $core, $slug, (array) $input );
				},
			),
			'undo'     => array(
				'label'            => sprintf( 'Undo a %s settings change', $title ),
				'description'      => sprintf( 'Puts back the values from before the latest change made to %s through abilities. Secrets cannot be put back.', $title ),
				'input_schema'     => $no_input,
				'output_schema'    => self::object_schema(
					array(
						'values'       => $values,
						'restored'     => $ids,
						'not_restored' => array_merge( $ids, array( 'description' => 'Changed fields left as they are: secrets, and fields abilities may no longer write.' ) ),
					)
				),
				'execute_callback' => function () use ( $core, $slug ) {
					return self::undo( $core, $slug );
				},
			),
			'reset'    => array(
				'label'            => sprintf( 'Reset %s settings', $title ),
				'description'      => sprintf( 'Overwrites settings of %s with their defaults: the named fields, or every field that is not secret if none are named. A secret that is reset cannot be put back.', $title ),
				'input_schema'     => $by_fields( 'Field ids. Leave out for all fields that are not secret.' ),
				'output_schema'    => $changes,
				'execute_callback' => function ( $input ) use ( $core, $slug ) {
					return self::reset( $core, $slug, (array) $input );
				},
			),
		);
	}

	/**
	 * Schema of one field's value, which also accepts the field's default and empty value.
	 *
	 * @param array $field  Field definition.
	 * @param bool  $output Whether the value is one read from storage.
	 * @param bool  $secret Whether the field is inside one that is secret as a whole.
	 * @return array
	 */
	private static function value_schema( array $field, bool $output, bool $secret = false ): array {
		$secret = $secret || $field['secret'];
		$schema = $secret ? self::without_defaults( $field['schema'] ) : $field['schema'];

		if ( 'repeater' === $field['kind'] ) {
			// More rows than the limit may already be stored.
			if ( $output ) {
				unset( $schema['maxItems'] );
			}
			foreach ( $field['children'] as $id => $child ) {
				$schema['items']['properties'][ $id ] = self::value_schema( $child, $output, $secret );
			}
		}

		$accepted = array( $schema );
		foreach ( Values::always_valid( $field ) as $value ) {
			// Every signed-in user can list abilities and their schemas, so a secret's default stays out.
			if ( $secret && ! in_array( $value, array( null, '' ), true ) ) {
				continue;
			}
			$only = self::only_schema( $value );
			if ( is_wp_error( rest_validate_value_from_schema( $value, $schema, $field['id'] ) ) && ! in_array( $only, $accepted, true ) ) {
				$accepted[] = $only;
			}
		}
		if ( count( $accepted ) > 1 ) {
			$schema = array( 'anyOf' => $accepted );
		}

		$description = trim( $field['label'] . '. ' . $field['help'], '. ' );
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * A schema without its `default` keywords, at any depth. A property named "default" stays.
	 *
	 * @param array $schema JSON Schema.
	 * @return array
	 */
	private static function without_defaults( array $schema ): array {
		unset( $schema['default'] );

		// Keywords that hold values, not schemas.
		$values = array( 'enum', 'const', 'examples', 'required', 'type' );
		// Keywords that hold schemas by name: a name is not a keyword.
		$named = array( 'properties', 'patternProperties', 'definitions', '$defs', 'dependencies' );

		foreach ( $schema as $key => $inner ) {
			if ( ! is_array( $inner ) || in_array( $key, $values, true ) ) {
				continue;
			}

			if ( in_array( $key, $named, true ) || wp_is_numeric_array( $inner ) ) {
				// Each entry is a schema: by name, or in a list such as allOf.
				foreach ( $inner as $name => $entry ) {
					if ( is_array( $entry ) ) {
						$schema[ $key ][ $name ] = self::without_defaults( $entry );
					}
				}
			} else {
				$schema[ $key ] = self::without_defaults( $inner );
			}
		}

		return $schema;
	}

	/**
	 * Schema that accepts one value.
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	private static function only_schema( $value ): array {
		if ( null === $value ) {
			return array( 'type' => 'null' );
		}

		$types = array(
			'boolean' => 'boolean',
			'integer' => 'integer',
			'double'  => 'number',
			'string'  => 'string',
		);
		$type  = $types[ gettype( $value ) ] ?? ( is_array( $value ) && wp_is_numeric_array( $value ) ? 'array' : 'object' );

		return array(
			'type' => $type,
			'enum' => array( $value ),
		);
	}

	/**
	 * Schema of an object with these properties and no others.
	 *
	 * @param array $properties Property schemas.
	 * @return array
	 */
	private static function object_schema( array $properties ): array {
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
	}

	/**
	 * The definitions whose values may be returned.
	 *
	 * @param array $visible Definitions from Fields::visible().
	 * @return array
	 */
	private static function readable( array $visible ): array {
		return array_filter(
			$visible,
			function ( array $field ) {
				return ! $field['secret'];
			}
		);
	}

	/**
	 * Ids of the fields, and repeater children, that have no schema.
	 *
	 * @param array    $fields   Definitions.
	 * @param string[] $excluded Ids the developer excluded, which need no notice.
	 * @return string[]
	 */
	private static function untyped( array $fields, array $excluded ): array {
		$ids = array();
		foreach ( $fields as $id => $field ) {
			if ( Fields::is_excluded( $field, $excluded ) ) {
				continue;
			}
			if ( ! $field['known'] ) {
				$ids[] = (string) $id;
			}
			$ids = array_merge( $ids, self::untyped( $field['children'], $excluded ) );
		}

		return $ids;
	}

	/**
	 * A name part: lowercase letters and digits, separated by single dashes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function slugify( string $text ): string {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $text ) ), '-' );
	}
}
