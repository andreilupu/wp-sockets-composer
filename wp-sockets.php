<?php
/**
 * Entry file: returns the API object of this copy of WP Sockets.
 *
 * Load it with `require`, never `require_once`, which returns the object only the first time.
 *
 * @package WPSockets
 * @since   0.2.0
 */

namespace WPSockets\V0_2_0_alpha_1_dev;

// Already loaded if another plugin ships this same version.
if ( ! class_exists( Sockets::class, false ) ) {
	spl_autoload_register(
		static function ( $name ) {
			$prefix = __NAMESPACE__ . '\\';
			if ( 0 !== strpos( $name, $prefix ) ) {
				return;
			}

			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $name, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require $file;
			}
		}
	);
}

return Sockets::instance();
