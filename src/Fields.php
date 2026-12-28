<?php
/**
 * Field definitions built from a page's sockets.
 *
 * @package WPSockets\Core
 */

namespace WPSockets\Core;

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
	 * Types a dataform renders itself, mapped to the type each one behaves as.
	 * The `dataform:` targets cannot collide with a socket type used elsewhere.
	 *
	 * @var array
	 */
	const DATAFORM_TYPES = array(
		'toggle'      => 'checkbox',
		'boolean'     => 'checkbox',
		'radio'       => 'select',
		'toggleGroup' => 'select',
		'integer'     => 'dataform:integer',
		'email'       => 'dataform:string',
		'url'         => 'dataform:string',
		'password'    => 'dataform:string',
		'color'       => 'dataform:string',
		'date'        => 'dataform:string',
		'datetime'    => 'dataform:string',
	);

	/**
	 * What surrounds a socket at the top level: see walk().
	 *
	 * @var array
	 */
	const TOP_LEVEL = array(
		'ancestors' => array(),
		'group'     => '',
		'dataform'  => false,
		'secret'    => false,
	);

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
	 * Field definitions of a page, keyed by field id, in config order.
	 *
	 * @param array $config Page config.
	 * @return array
	 */
	public static function from_page( array $config ): array {
		$fields     = array();
		$containers = array();
		self::walk( $config['sockets'] ?? array(), self::TOP_LEVEL, $fields, $containers );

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
		$excluded = (array) ( $config['exclude_from_abilities'] ?? array() );

		return array_filter(
			$fields,
			function ( array $field ) use ( $excluded ) {
				return self::is_typed( $field )
					&& ! in_array( $field['id'], $excluded, true )
					&& ! array_intersect( $field['ancestors'], $excluded );
			}
		);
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
	 * Excluded ids that match no field and no group.
	 *
	 * @param array $config Page config.
	 * @return array
	 */
	public static function unknown_exclusions( array $config ): array {
		$fields     = array();
		$containers = array();
		self::walk( $config['sockets'] ?? array(), self::TOP_LEVEL, $fields, $containers );

		$ids = array_merge( array_map( 'strval', array_keys( $fields ) ), $containers );

		return array_values( array_diff( (array) ( $config['exclude_from_abilities'] ?? array() ), $ids ) );
	}

	/**
	 * Collect the fields and container ids of one level of sockets.
	 * Any socket with children contains them, whatever its type: a tab needs no type, and a
	 * custom type may render its children. Only a repeater keeps them to itself.
	 *
	 * @param mixed    $sockets    Socket list.
	 * @param array    $around     What the sockets are in. Keys: ancestors (ids of the containers),
	 *                             group (label of the nearest one), dataform (whether a dataform
	 *                             renders the sockets), secret (whether a container is secret).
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
			$nests  = 'repeater' !== $type && is_array( $socket['children'] ?? null );
			$layout = in_array( $type, self::CONTAINERS, true ) || ( '' === $type && $nests );

			// A custom container may store a value of its own too, so it is also a field.
			if ( ! $layout ) {
				if ( isset( $fields[ $id ] ) ) {
					_doing_it_wrong(
						'wp_sockets_register_page',
						sprintf( 'Duplicate socket id "%s": only the first is used.', esc_html( $id ) ),
						'0.1.0'
					);
				} elseif ( '' !== $id ) {
					$fields[ $id ] = self::definition( $id, $type, $socket, $around, $nests );
				} elseif ( ! $nests ) {
					_doing_it_wrong( 'wp_sockets_register_page', 'A socket without an id was skipped.', '0.1.0' );
				}
			}

			if ( ! $layout && ! $nests ) {
				continue;
			}

			$ancestors = $around['ancestors'];
			if ( '' !== $id ) {
				$ancestors[]  = $id;
				$containers[] = $id;
			}
			self::walk(
				$socket['children'] ?? array(),
				array(
					'ancestors' => $ancestors,
					'group'     => (string) ( $socket['label'] ?? '' ),
					// Anything but a group renders its children itself, without the dataform.
					'dataform'  => 'dataform' === $type || ( 'group' === $type && $around['dataform'] ),
					'secret'    => ! empty( $socket['secret'] ?? $around['secret'] ),
				),
				$fields,
				$containers
			);
		}
	}

	/**
	 * Definition of one field.
	 *
	 * @param string $id     Field id.
	 * @param string $type   Socket type.
	 * @param array  $socket Socket config.
	 * @param array  $around What the socket is in: see walk().
	 * @param bool   $nests  Whether the socket also contains other fields.
	 * @return array
	 */
	private static function definition( string $id, string $type, array $socket, array $around, bool $nests ): array {
		$known    = true;
		$rules    = array();
		$children = array();
		$behaves  = $around['dataform'] ? self::DATAFORM_TYPES[ $type ] ?? $type : $type;
		// The built-in a field behaves as. A dataform type may share its name with a custom one.
		$kind = str_replace( 'dataform:', '', $behaves );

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
			case 'dataform:integer':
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

			case 'dataform:string':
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
				self::walk( $socket['children'] ?? array(), self::TOP_LEVEL, $children, $containers );
				$schema = self::repeater_schema( $id, $children );
				$empty  = array();
				break;

			default:
				$kind   = 'custom';
				$known  = isset( $socket['schema'] ) && is_array( $socket['schema'] );
				$schema = $known ? $socket['schema'] : array();
				$empty  = self::empty_value( $schema['type'] ?? null );
		}

		// Rows are replaced whole, so one secret anywhere in them makes the repeater write-only.
		$secret = ! empty( $socket['secret'] ?? $around['secret'] ) || in_array( true, array_column( $children, 'secret' ), true );

		$sanitize = $socket['sanitize_callback'] ?? null;
		$prepare  = $socket['prepare_callback'] ?? null;

		return array(
			'id'                => $id,
			'type'              => $type,
			'kind'              => $kind,
			'label'             => (string) ( $socket['label'] ?? '' ),
			'help'              => (string) ( $socket['description'] ?? $socket['help'] ?? '' ),
			'group'             => $around['group'],
			'ancestors'         => $around['ancestors'],
			'nests'             => $nests,
			'default'           => array_key_exists( 'default', $socket ) ? $socket['default'] : $empty,
			'secret'            => $secret,
			'known'             => $known,
			'schema'            => $schema,
			'rules'             => $rules,
			'children'          => $children,
			'sanitize_callback' => is_callable( $sanitize ) ? $sanitize : null,
			'prepare_callback'  => is_callable( $prepare ) ? $prepare : null,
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
