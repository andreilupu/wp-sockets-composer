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
	 * The version of the package.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function version(): string {
		return self::VERSION;
	}
}
