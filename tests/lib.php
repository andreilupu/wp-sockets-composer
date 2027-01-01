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
	return $GLOBALS['fx_main'];
}

/**
 * The page registry behind an API object.
 *
 * @param object|null $api API object of any version. Default: the main fixture plugin's.
 * @return object Its Core.
 */
function fx_core( ?object $api = null ): object {
	$api  = $api ?? fx_sockets();
	$core = new ReflectionProperty( $api, 'core' );
	if ( PHP_VERSION_ID < 80100 ) {
		$core->setAccessible( true );
	}
	return $core->getValue( $api );
}

/**
 * Require an entry file from a file of its own, which is written for the call and deleted after it.
 *
 * @param string $file  Absolute path of the calling file. Missing folders are made, and removed.
 * @param string $entry The entry file.
 * @return object What the entry file returned.
 */
function fx_require_from( string $file, string $entry ): object {
	$made = array();
	for ( $dir = dirname( $file ); ! is_dir( $dir ); $dir = dirname( $dir ) ) {
		$made[] = $dir;
	}
	if ( $made ) {
		mkdir( $made[0], 0777, true );
	}
	$remove = function () use ( $file, $made ) {
		if ( is_file( $file ) ) {
			unlink( $file );
			array_map( 'rmdir', $made );
		}
	};
	// An exit, or a fatal error that PHP does not throw, skips the `finally`.
	register_shutdown_function( $remove );
	file_put_contents( $file, '<?php return require $entry;' );
	try {
		return require $file;
	} finally {
		$remove();
	}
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
	$all = $pages->getValue( fx_core() );
	$pages->setValue( fx_core(), array_intersect_key( $all, array_flip( $slugs ) ) );
	try {
		$callback();
	} finally {
		$pages->setValue( fx_core(), $all );
	}
}

/**
 * Delete every fixture option and its history, then act as an administrator.
 */
function fx_reset(): void {
	foreach ( fx_core()->get_pages() as $slug => $config ) {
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
