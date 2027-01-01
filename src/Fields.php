<?php
/**
 * Field definitions built from a page's sockets.
 *
 * @package WPSockets
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

/**
 * Class Fields
 *
 * Turns the `sockets` tree of a page config into flat field definitions.
 */
class Fields {

	/**
	 * Socket types that only lay out their children.
	 *
	 * @var string[]
	 */
	const CONTAINERS = array( 'group', 'dataform' );

	/**
	 * Further built-in types, mapped to what each one behaves as.
	 * The `builtin:` targets are not types themselves: a socket type `string` is a custom one.
	 *
	 * @var array
	 */
	const TYPE_ALIASES = array(
		'toggle'      => 'checkbox',
		'boolean'     => 'checkbox',
		'radio'       => 'select',
		'toggleGroup' => 'select',
		'integer'     => 'builtin:integer',
		'email'       => 'builtin:string',
		'url'         => 'builtin:string',
		'password'    => 'builtin:string',
		'color'       => 'builtin:string',
		'date'        => 'builtin:string',
		'datetime'    => 'builtin:string',
	);

	/**
	 * What surrounds a socket at the top level: see walk().
	 *
	 * @var array
	 */
	const TOP_LEVEL = array(
		'page'      => '',
		'ancestors' => array(),
		'group'     => '',
		'secret'    => false,
	);

	/**
	 * Notices already given during this request.
	 *
	 * @var array
	 */
	private static $noticed = array();

	/**
	 * Tell the developer about a mistake, once per request: fields are built on every read.
	 *
	 * @param string $message What is wrong.
	 * @param string $caller  The method that was used wrongly.
	 */
	public static function notice( string $message, string $caller = Sockets::class . '::register_page' ): void {
		if ( isset( self::$noticed[ $caller ][ $message ] ) ) {
			return;
		}

		self::$noticed[ $caller ][ $message ] = true;
		_doing_it_wrong( esc_html( $caller ), esc_html( $message ), '0.1.0' );
	}

	/**
	 * The option a page stores its values in.
	 *
	 * @param string $slug   Page slug.
	 * @param array  $config Page config.
	 * @return string
	 */
	public static function option_name( string $slug, array $config ): string {
		return (string) ( $config['id'] ?? $slug );
	}

	/**
	 * The store a page keeps its values in. Any other than `option` is the developer's own.
	 *
	 * @param array $config Page config.
	 * @return mixed
	 */
	public static function store( array $config ) {
		return $config['store'] ?? 'option';
	}

	/**
	 * Field definitions of a page, keyed by field id, in config order.
	 *
	 * @param array $config Page config.
	 * @return array
	 */
	public static function from_page( array $config ): array {
		$fields     = array();
		$containers = array();
		self::walk( $config['sockets'] ?? array(), self::top_level( $config ), $fields, $containers );

		return $fields;
	}

	/**
	 * The definitions an ability may touch.
	 *
	 * @param array $config Page config.
	 * @param array $fields Definitions from from_page().
	 * @return array
	 */
	public static function visible( array $config, array $fields ): array {
		$excluded = self::exclusions( $config );

		return array_filter(
			$fields,
			function ( array $field ) use ( $excluded ) {
				return self::is_typed( $field ) && ! self::is_excluded( $field, $excluded );
			}
		);
	}

	/**
	 * The ids a page keeps from abilities, as strings: field ids are.
	 *
	 * @param array $config Page config.
	 * @return string[]
	 */
	public static function exclusions( array $config ): array {
		return array_map( 'strval', array_filter( (array) ( $config['exclude_from_abilities'] ?? array() ), 'is_scalar' ) );
	}

	/**
	 * Whether a field is excluded: itself, through a container, or through a child at any depth.
	 * A repeater or custom value is read and replaced whole, so it cannot hide one child.
	 *
	 * @param array    $field    Field definition.
	 * @param string[] $excluded Ids from exclusions().
	 * @return bool
	 */
	public static function is_excluded( array $field, array $excluded ): bool {
		return self::is_named( $field, $excluded ) || self::has_excluded_child( $field, $excluded );
	}

	/**
	 * Ids of the fields that are excluded only because a child was named.
	 *
	 * @param array $config Page config.
	 * @param array $fields Definitions from from_page().
	 * @return string[]
	 */
	public static function excluded_by_child( array $config, array $fields ): array {
		$excluded = self::exclusions( $config );
		$ids      = array();
		foreach ( $fields as $field ) {
			if ( ! self::is_named( $field, $excluded ) && self::has_excluded_child( $field, $excluded ) ) {
				$ids[] = $field['id'];
			}
		}

		return $ids;
	}

	/**
	 * Whether a list of ids has a field's own, or that of a container it is in.
	 *
	 * @param array    $field Field definition.
	 * @param string[] $ids   Ids.
	 * @return bool
	 */
	private static function is_named( array $field, array $ids ): bool {
		return in_array( $field['id'], $ids, true ) || array_intersect( $field['ancestors'], $ids );
	}

	/**
	 * Whether a repeater or custom field has an excluded child, at any depth.
	 *
	 * @param array    $field    Field definition.
	 * @param string[] $excluded Ids from exclusions().
	 * @return bool
	 */
	private static function has_excluded_child( array $field, array $excluded ): bool {
		foreach ( $field['children'] as $child ) {
			if ( self::is_excluded( $child, $excluded ) ) {
				return true;
			}
		}

		return (bool) array_intersect( $field['inner_ids'], $excluded );
	}

	/**
	 * Whether a field and everything nested in it has a schema.
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	private static function is_typed( array $field ): bool {
		// A repeater row is only as typed as its loosest descendant.
		foreach ( $field['children'] as $child ) {
			if ( ! self::is_typed( $child ) ) {
				return false;
			}
		}

		return $field['known'];
	}

	/**
	 * Excluded ids that match no field, no container and no child.
	 *
	 * @param array $config Page config.
	 * @return string[]
	 */
	public static function unknown_exclusions( array $config ): array {
		$fields     = array();
		$containers = array();
		self::walk( $config['sockets'] ?? array(), self::top_level( $config ), $fields, $containers );

		$unknown = array();
		foreach ( array_diff( self::exclusions( $config ), $containers ) as $id ) {
			foreach ( $fields as $field ) {
				if ( self::is_excluded( $field, array( $id ) ) ) {
					continue 2;
				}
			}
			$unknown[] = $id;
		}

		return $unknown;
	}

	/**
	 * What surrounds the sockets of a page.
	 *
	 * @param array $config Page config.
	 * @return array
	 */
	private static function top_level( array $config ): array {
		return array( 'page' => (string) ( $config['page_title'] ?? '' ) ) + self::TOP_LEVEL;
	}

	/**
	 * Collect the fields and container ids of one level of sockets.
	 * A group, a dataform and a tab without a type contain fields of the page. The children of
	 * any other type are its own business: they may describe the rows it stores.
	 *
	 * @param mixed    $sockets    Socket list.
	 * @param array    $around     What the sockets are in. Keys: page (its title, for notices),
	 *                             ancestors (ids of the containers),
	 *                             group (label of the nearest one),
	 *                             secret (whether a container is secret).
	 * @param array    $fields     Definitions collected so far.
	 * @param string[] $containers Container ids collected so far.
	 */
	private static function walk( $sockets, array $around, array &$fields, array &$containers ): void {
		if ( ! is_array( $sockets ) ) {
			return;
		}

		foreach ( $sockets as $socket ) {
			if ( ! is_array( $socket ) ) {
				continue;
			}

			$id     = (string) ( $socket['id'] ?? '' );
			$type   = (string) ( $socket['type'] ?? '' );
			$layout = in_array( $type, self::CONTAINERS, true ) || ( '' === $type && is_array( $socket['children'] ?? null ) );

			// A container needs no id: it stores nothing.
			if ( $layout ) {
				$ancestors = $around['ancestors'];
				if ( '' !== $id ) {
					$ancestors[]  = $id;
					$containers[] = $id;
				}
				self::walk(
					$socket['children'] ?? array(),
					array(
						'page'      => $around['page'],
						'ancestors' => $ancestors,
						'group'     => (string) ( $socket['label'] ?? '' ),
						'secret'    => ! empty( $socket['secret'] ?? $around['secret'] ),
					),
					$fields,
					$containers
				);
				continue;
			}

			if ( '' === $id ) {
				self::notice( sprintf( 'Page "%s": a socket without an id was skipped.', $around['page'] ) );
				continue;
			}

			if ( isset( $fields[ $id ] ) ) {
				self::notice( sprintf( 'Page "%s": duplicate socket id "%s", only the first is used.', $around['page'], $id ) );
				continue;
			}

			$fields[ $id ] = self::definition( $id, $type, $socket, $around );
		}
	}

	/**
	 * Definition of one field.
	 *
	 * @param string $id     Field id.
	 * @param string $type   Socket type.
	 * @param array  $socket Socket config.
	 * @param array  $around What the socket is in: see walk().
	 * @return array
	 */
	private static function definition( string $id, string $type, array $socket, array $around ): array {
		$known    = true;
		$rules    = array();
		$children = array();
		$inner    = array(
			'ids'    => array(),
			'secret' => false,
		);
		// A schema of its own makes a socket a custom one, whatever its type is called. An empty one says nothing.
		$custom  = ! empty( $socket['schema'] ) && is_array( $socket['schema'] );
		$behaves = $custom ? 'custom' : self::TYPE_ALIASES[ $type ] ?? $type;
		// The built-in a field behaves as.
		$kind = str_replace( 'builtin:', '', $behaves );

		$limits = array_filter(
			array( 'choices', 'min', 'max', 'maxLength', 'step' ),
			function ( string $key ) use ( $socket ) {
				return isset( $socket[ $key ] );
			}
		);
		// Only for a built-in type name: a plugin's own type may use these keys for its control.
		$named_builtin = isset( self::TYPE_ALIASES[ $type ] ) || in_array( $type, array( 'text', 'textarea', 'number', 'checkbox', 'select', 'repeater' ), true );
		if ( $custom && $named_builtin && $limits ) {
			self::notice( sprintf( 'Page "%s": the "schema" of the field "%s" decides what is valid, so these keys are ignored when a value is checked: %s.', $around['page'], $id, implode( ', ', $limits ) ) );
		}

		switch ( $behaves ) {
			case 'text':
			case 'textarea':
				$schema = array( 'type' => 'string' );
				if ( isset( $socket['maxLength'] ) ) {
					$rules['max_length'] = $socket['maxLength'];
					$schema['maxLength'] = $socket['maxLength'];
				}
				$empty = '';
				break;

			case 'number':
			case 'builtin:integer':
				$schema = array( 'type' => 'number' === $behaves ? 'number' : 'integer' );
				if ( isset( $socket['min'] ) ) {
					$rules['min']      = $socket['min'];
					$schema['minimum'] = $socket['min'];
				}
				if ( isset( $socket['max'] ) ) {
					$rules['max']      = $socket['max'];
					$schema['maximum'] = $socket['max'];
				}
				if ( isset( $socket['step'] ) ) {
					$rules['step'] = $socket['step'];
				}
				$empty = null;
				break;

			case 'builtin:string':
				$schema = array( 'type' => 'string' );
				$empty  = '';
				break;

			case 'checkbox':
				$schema = array( 'type' => 'boolean' );
				$empty  = false;
				break;

			case 'select':
				if ( isset( $socket['choices'] ) && is_array( $socket['choices'] ) ) {
					$rules['choices'] = self::choice_values( $socket['choices'] );
				}
				$schema = self::select_schema( $rules['choices'] ?? array() );
				$empty  = '';
				break;

			case 'repeater':
				$containers = array();
				self::walk( $socket['children'] ?? array(), array( 'page' => $around['page'] ) + self::TOP_LEVEL, $children, $containers );
				$schema = self::repeater_schema( $id, $children );
				$empty  = array();
				break;

			default:
				$kind   = 'custom';
				$known  = $custom;
				$schema = $known ? $socket['schema'] : array();
				$empty  = self::empty_value( $schema['type'] ?? null );
				$inner  = self::look_inside( $socket['children'] ?? array() );
		}

		// The value is read and replaced whole, so one secret anywhere in it makes the field write-only.
		// A password is secret unless its socket says otherwise.
		$secret = ! empty( $socket['secret'] ?? ( $around['secret'] || 'password' === $type ) ) || $inner['secret'] || in_array( true, array_column( $children, 'secret' ), true );

		return array(
			'id'                => $id,
			'type'              => $type,
			'kind'              => $kind,
			'label'             => (string) ( $socket['label'] ?? '' ),
			'help'              => (string) ( $socket['description'] ?? $socket['help'] ?? '' ),
			'group'             => $around['group'],
			'ancestors'         => $around['ancestors'],
			'default'           => array_key_exists( 'default', $socket ) ? $socket['default'] : $empty,
			'secret'            => $secret,
			'known'             => $known,
			'schema'            => $schema,
			'rules'             => $rules,
			'children'          => $children,
			'inner_ids'         => $inner['ids'],
			'sanitize_callback' => self::callback( 'sanitize_callback', $id, $socket, $around['page'] ),
			'prepare_callback'  => self::callback( 'prepare_callback', $id, $socket, $around['page'] ),
		);
	}

	/**
	 * A callback of a socket. One that cannot be called is ignored, with a notice.
	 *
	 * @param string $key    Socket key.
	 * @param string $id     Field id.
	 * @param array  $socket Socket config.
	 * @param string $page   Page title.
	 * @return callable|null
	 */
	private static function callback( string $key, string $id, array $socket, string $page ) {
		$callback = $socket[ $key ] ?? null;
		if ( null === $callback || is_callable( $callback, false, $name ) ) {
			return $callback;
		}

		self::notice( sprintf( 'Page "%s": the %s of the field "%s" was ignored, because it cannot be called: %s.', $page, $key, $id, $name ) );

		return null;
	}

	/**
	 * The ids in a custom type's children, at any depth, and whether one of them is secret.
	 * What the children mean is unknown, so they get no definitions and no notices.
	 *
	 * @param mixed $sockets Children.
	 * @return array Keys: ids (strings), secret (bool).
	 */
	private static function look_inside( $sockets ): array {
		$ids    = array();
		$secret = false;

		foreach ( is_array( $sockets ) ? $sockets : array() as $socket ) {
			if ( ! is_array( $socket ) ) {
				continue;
			}

			if ( isset( $socket['id'] ) && is_scalar( $socket['id'] ) ) {
				$ids[] = (string) $socket['id'];
			}

			$inner  = self::look_inside( $socket['children'] ?? array() );
			$ids    = array_merge( $ids, $inner['ids'] );
			$secret = $secret || $inner['secret'] || ! empty( $socket['secret'] ?? ( 'password' === ( $socket['type'] ?? '' ) ) );
		}

		return array(
			'ids'    => $ids,
			'secret' => $secret,
		);
	}

	/**
	 * Values of a select's choices, given as plain values or value/label pairs.
	 *
	 * @param array $choices Choices from the socket.
	 * @return array
	 */
	private static function choice_values( array $choices ): array {
		$values = array();
		foreach ( $choices as $choice ) {
			if ( is_array( $choice ) ) {
				if ( ! isset( $choice['value'] ) ) {
					continue;
				}
				$choice = $choice['value'];
			}
			$values[] = $choice;
		}

		return $values;
	}

	/**
	 * Schema of a select value.
	 *
	 * @param array $choices Allowed values.
	 * @return array
	 */
	private static function select_schema( array $choices ): array {
		$types = array_values( array_unique( array_map( 'gettype', $choices ) ) );

		if ( array( 'string' ) === $types ) {
			$schema = array( 'type' => 'string' );
		} elseif ( array( 'integer' ) === $types ) {
			$schema = array( 'type' => 'integer' );
		} else {
			$schema = array( 'type' => array( 'string', 'number' ) );
		}

		// An empty enum is not valid JSON Schema.
		if ( $choices ) {
			$schema['enum'] = $choices;
		}

		return $schema;
	}

	/**
	 * Schema of a repeater value.
	 *
	 * @param string $id       Field id.
	 * @param array  $children Child definitions.
	 * @return array
	 */
	private static function repeater_schema( string $id, array $children ): array {
		$properties = array();
		foreach ( $children as $child_id => $child ) {
			// A child with no schema accepts anything, so a row keeps its value.
			$properties[ $child_id ] = $child['known']
				? $child['schema']
				: array( 'type' => array( 'string', 'number', 'boolean', 'array', 'object', 'null' ) );
		}

		return array(
			'type'     => 'array',
			/**
			 * Filters the number of rows a repeater may hold.
			 *
			 * @param int    $max      Row limit.
			 * @param string $field_id Repeater field id.
			 */
			'maxItems' => (int) apply_filters( 'wp_sockets_repeater_max_rows', 100, $id ),
			'items'    => array(
				'type'                 => 'object',
				'properties'           => $properties,
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Empty value for a custom type, from its schema type.
	 *
	 * @param mixed $type Schema type.
	 * @return mixed
	 */
	private static function empty_value( $type ) {
		$empty = array(
			'string'  => '',
			'boolean' => false,
			'array'   => array(),
			'object'  => array(),
		);

		return is_string( $type ) && array_key_exists( $type, $empty ) ? $empty[ $type ] : null;
	}
}
