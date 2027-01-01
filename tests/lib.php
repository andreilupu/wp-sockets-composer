<?php
/**
 * Helpers shared by the test files run through `wp eval-file`.
 *
 * @package WPSockets
 */

use WPSockets\V0_2_0_alpha_1_dev\{Core, Sockets};

$GLOBALS['fx_checks'] = array(
	'passed' => 0,
	'total'  => 0,
);

/**
 * Record and print one assertion.
 *
 * @param string $label What is being checked.
 * @param bool   $ok    Whether it holds.
 */
function check( string $label, bool $ok ): void {
	++$GLOBALS['fx_checks']['total'];
	if ( $ok ) {
		++$GLOBALS['fx_checks']['passed'];
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}

/**
 * Print the result line and exit 1 if any check failed.
 */
function finish(): void {
	$passed = $GLOBALS['fx_checks']['passed'];
	$total  = $GLOBALS['fx_checks']['total'];
	echo "RESULT: {$passed}/{$total}\n";
	if ( $passed !== $total ) {
		exit( 1 );
	}
}

/**
 * The API object of the copy under test.
 *
 * @return Sockets
 */
function fx_sockets(): Sockets {
	static $sockets = null;

	if ( null === $sockets ) {
		$sockets = require dirname( __DIR__ ) . '/wp-sockets.php';
	}
	return $sockets;
}

/**
 * Run the callback while the copy under test knows only the given pages.
 *
 * @param string[] $slugs    Slugs of the pages to keep.
 * @param callable $callback What to run.
 */
function fx_only_pages( array $slugs, callable $callback ): void {
	$pages = new ReflectionProperty( Core::class, 'pages' );
	if ( PHP_VERSION_ID < 80100 ) {
		$pages->setAccessible( true );
	}
	$all = $pages->getValue( Core::instance() );
	$pages->setValue( Core::instance(), array_intersect_key( $all, array_flip( $slugs ) ) );
	try {
		$callback();
	} finally {
		$pages->setValue( Core::instance(), $all );
	}
}

/**
 * Delete every fixture option and its history, then act as an administrator.
 */
function fx_reset(): void {
	foreach ( Core::instance()->get_pages() as $slug => $config ) {
		if ( 0 !== strpos( $slug, 'fx-' ) ) {
			continue;
		}
		$option = $config['id'] ?? $slug;
		delete_option( $option );
		delete_option( $option . '_wp_sockets_history' );
	}
	delete_option( 'fx_legacy_enabled' );
	fx_user( 'administrator' );
}

/**
 * Store an option exactly as given, bypassing its sanitize filters.
 *
 * @param string $option Option name.
 * @param mixed  $value  Value to store.
 */
function fx_seed( string $option, $value ): void {
	global $wp_filter;

	$hook  = "sanitize_option_{$option}";
	$saved = $wp_filter[ $hook ] ?? null;
	unset( $wp_filter[ $hook ] );

	// Delete first: update_option() skips a write that matches the registered default.
	delete_option( $option );
	add_option( $option, $value );

	if ( null !== $saved ) {
		$wp_filter[ $hook ] = $saved;
	}
}

/**
 * Make a user with the given role current, creating it on first use.
 *
 * @param string $role Role name.
 * @return int User ID.
 */
function fx_user( string $role ): int {
	$login = 'fx_' . $role;
	$user  = get_user_by( 'login', $login );

	if ( $user ) {
		$user->set_role( $role );
		$id = $user->ID;
	} else {
		$id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => $login . '@example.test',
				'role'       => $role,
			)
		);
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
	}

	wp_set_current_user( $id );
	return $id;
}
