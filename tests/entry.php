<?php
/**
 * The entry file, the API object it returns, and the assets_url page setting.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\{Core, Sockets};

$root   = dirname( __DIR__ );
$api    = fx_sockets();
$ns     = ( new ReflectionClass( $api ) )->getNamespaceName();
$handle = $api->script_handle();
fx_reset();

// The entry file.
$entry = $root . '/wp-sockets.php';
$here  = require $entry;
check( 'the entry file returns an API object, the same one each time for one caller', $here instanceof Sockets && $here === ( require $entry ) && $api instanceof Sockets && $here !== $api );
$composer = false;
foreach ( spl_autoload_functions() as $loader ) {
	$composer = $composer || ( is_array( $loader ) && $loader[0] instanceof \Composer\Autoload\ClassLoader && isset( $loader[0]->getPrefixesPsr4()[ $ns . '\\' ] ) );
}
check( "the package loaded without Composer's autoloader", ! $composer && class_exists( $ns . '\\History' ) );
$loader = require $root . '/vendor/autoload.php';
check( "Composer's autoloader finds the same files, and the object is still the same", realpath( $loader->findFile( $ns . '\\Values' ) ) === realpath( $root . '/src/Values.php' ) && $here === ( require $entry ) );

// Nothing outside the namespace.
check( 'no wp_sockets_ function is defined', array() === preg_grep( '/wp_sockets_/', get_defined_functions()['user'] ) );
check( 'functions.php and the init call are gone', ! is_file( $root . '/src/functions.php' ) && ! method_exists( Core::class, 'set_assets_url' ) );

// The API object.
check( 'it has the five operations and its version', array() === array_diff( array( 'register_page', 'get_settings', 'get_setting', 'validate_settings', 'sanitize_settings', 'version' ), get_class_methods( $api ) ) );
$callers = array();
$listen  = function ( $caller ) use ( &$callers ) {
	$callers[] = $caller;
};
add_action( 'doing_it_wrong_run', $listen );
$api->get_settings( 'fx-own' );
remove_action( 'doing_it_wrong_run', $listen );
check( 'a notice names the method that was misused', array( Sockets::class . '::get_settings' ) === $callers );

// The assets_url page setting.
$src = function ( string $slug, array $extra = array() ) use ( $api, $handle ) {
	$api->register_page( $slug, $extra + array( 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => array() ) );
	wp_dequeue_script( $handle );
	wp_deregister_script( $handle );
	fx_core()->register_admin_pages();
	fx_core()->enqueue_scripts( 'toplevel_page_' . $slug );
	return wp_scripts()->registered[ $handle ]->src ?? null;
};
$found = content_url( 'wp-sockets-pkg/assets/index.js' );
check( 'assets_url says where the script comes from, per page', 'https://a.example.test/assets/index.js' === $src( 'fx-assets-a', array( 'assets_url' => 'https://a.example.test/assets/' ) ) && 'https://b.example.test/x/index.js' === $src( 'fx-assets-b', array( 'assets_url' => 'https://b.example.test/x' ) ) );
check( 'without it, or with an empty or non-string one, the folder is detected as before', $found === $src( 'fx-assets-c' ) && $found === $src( 'fx-assets-d', array( 'assets_url' => '' ) ) && $found === $src( 'fx-assets-e', array( 'assets_url' => array( 'x' ) ) ) );
$given = null;
$swap  = function ( $url ) use ( &$given ) {
	$given = $url;
	return 'https://f.example.test';
};
add_filter( 'wp_sockets_assets_url_fx-assets-a', $swap );
check( 'the filter has the last word, and is given the page setting', 'https://f.example.test/index.js' === $src( 'fx-assets-a', array( 'assets_url' => 'https://a.example.test/assets/' ) ) && 'https://a.example.test/assets' === $given );
remove_filter( 'wp_sockets_assets_url_fx-assets-a', $swap );

// Handles are per version.
wp_dequeue_script( $handle );
wp_deregister_script( $handle );
fx_core()->enqueue_scripts( 'toplevel_page_fx-basic' );
check( 'the script and style handles carry the version', 'wp-sockets-js-' . Sockets::VERSION === $handle && wp_script_is( $handle ) && wp_style_is( 'wp-sockets-css-' . Sockets::VERSION ) );
check( 'the unversioned handles are not used', ! wp_script_is( 'wp-sockets-js', 'registered' ) && ! wp_style_is( 'wp-sockets-css', 'registered' ) );
check( 'the start-up script is on that handle and still calls window.WPSockets', false !== strpos( implode( '', (array) wp_scripts()->get_data( $handle, 'after' ) ), 'window.WPSockets.createSocketsWpRoot( "fx_basic_settings"' ) );

// One page's config can be filtered; the list of pages cannot.
$text = function ( $id ) {
	return array( 'id' => $id, 'type' => 'text', 'default' => strtoupper( $id ) );
};
$api->register_page( 'fx-filtered', array( 'page_title' => 'F', 'menu_title' => 'F', 'sockets' => array( $text( 'a' ) ) ) );
$given = array();
$add   = function ( ...$args ) use ( &$given, $text ) {
	$given                 = $args;
	$args[0]['sockets'][] = $text( 'b' );
	return $args[0];
};
add_filter( 'wp_sockets_page_config_fx-filtered', $add, 10, 5 );
check( 'wp_sockets_page_config_{slug} can add a field', array( 'a' => 'A', 'b' => 'B' ) === $api->get_settings( 'fx-filtered' ) && true === $api->validate_settings( 'fx-filtered', array( 'b' => 'x' ) ) );
check( 'it is given the config and nothing else', 1 === count( $given ) && 'F' === $given[0]['page_title'] );
remove_filter( 'wp_sockets_page_config_fx-filtered', $add, 10 );
add_filter( 'wp_sockets_page_config_fx-filtered', '__return_null' );
check( 'a callback that returns no array changes nothing', array( 'a' => 'A' ) === $api->get_settings( 'fx-filtered' ) );
remove_filter( 'wp_sockets_page_config_fx-filtered', '__return_null' );
add_filter( 'wp_sockets_pages', '__return_empty_array' );
check( 'wp_sockets_pages is no longer applied', isset( fx_core()->get_pages()['fx-basic'] ) );
remove_filter( 'wp_sockets_pages', '__return_empty_array' );
check( 'the API object has the seven methods of the design and no other', array() === array_diff( array( 'register_page', 'get_settings', 'get_setting', 'validate_settings', 'sanitize_settings', 'version', 'script_handle' ), get_class_methods( $api ) ) && 8 === count( get_class_methods( $api ) ) );

// A callback may read settings: its own page's filter is skipped while it runs.
$adds  = function ( string $reads, string $field, &$seen = null ) use ( $text ) {
	return function ( $config ) use ( $reads, $field, &$seen, $text ) {
		$seen                = fx_sockets()->get_settings( $reads );
		$config['sockets'][] = $text( $field );
		return $config;
	};
};
$inner = null;
$own   = $adds( 'fx-off', 'added', $inner );
add_filter( 'wp_sockets_page_config_fx-off', $own );
$outer = $api->get_settings( 'fx-off' );
check( 'a callback can read its own page, which it gets unfiltered', isset( $outer['added'] ) && isset( $inner['plain'] ) && ! isset( $inner['added'] ) );
remove_filter( 'wp_sockets_page_config_fx-off', $own );

$calls = array();
$count = function ( string $slug, callable $callback ) use ( &$calls ) {
	return function ( $config ) use ( $slug, $callback, &$calls ) {
		$calls[ $slug ] = ( $calls[ $slug ] ?? 0 ) + 1;
		// A broken guard would otherwise run these for hours.
		if ( array_sum( $calls ) > 500 ) {
			throw new OverflowException( 'fx' );
		}
		return $callback( $config );
	};
};
$ids   = function ( array $config ) {
	return array_column( $config['sockets'], 'id' );
};

$of_off   = $count( 'fx-off', $adds( 'fx-basic', 'added_off' ) );
$of_basic = $count( 'fx-basic', $adds( 'fx-off', 'added_basic' ) );
add_filter( 'wp_sockets_page_config_fx-off', $of_off );
add_filter( 'wp_sockets_page_config_fx-basic', $of_basic );
$pages = fx_core()->get_pages();
check( 'two callbacks can read each other\'s page, and both changes apply', in_array( 'added_off', $ids( $pages['fx-off'] ), true ) && in_array( 'added_basic', $ids( $pages['fx-basic'] ), true ) );
check( 'and each runs once for one read', 1 === ( $calls['fx-off'] ?? 0 ) && 1 === ( $calls['fx-basic'] ?? 0 ) );
remove_filter( 'wp_sockets_page_config_fx-off', $of_off );
remove_filter( 'wp_sockets_page_config_fx-basic', $of_basic );

$inner  = null;
$of_off = $adds( 'fx-basic', 'added_off', $inner );
$other  = $adds( 'fx-off', 'added_basic' );
add_filter( 'wp_sockets_page_config_fx-off', $of_off );
add_filter( 'wp_sockets_page_config_fx-basic', $other );
$pages = fx_core()->get_pages();
check( 'inside a callback another page is unfiltered, and filtered outside it', is_array( $inner ) && array() !== $inner && ! array_key_exists( 'added_basic', $inner ) && in_array( 'added_basic', $ids( $pages['fx-basic'] ), true ) );
remove_filter( 'wp_sockets_page_config_fx-off', $of_off );
remove_filter( 'wp_sockets_page_config_fx-basic', $other );

// Every page's callback reads every page. A page with a store of its own answers with a notice.
$slugs = array_keys( fx_core()->get_pages() );
$every = array();
foreach ( $slugs as $slug ) {
	$every[ $slug ] = $count(
		$slug,
		function ( $config ) use ( $slugs ) {
			foreach ( $slugs as $other ) {
				fx_sockets()->get_settings( $other );
			}
			return $config;
		}
	);
	add_filter( "wp_sockets_page_config_{$slug}", $every[ $slug ] );
}
add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
$calls = array();
try {
	fx_core()->get_pages();
} catch ( OverflowException $e ) {
	echo "stopped after 500 calls\n";
}
check( 'callbacks on every page, reading every page, each run once for one read', count( $slugs ) > 2 && array_fill_keys( $slugs, 1 ) === $calls );
remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
foreach ( $every as $slug => $callback ) {
	remove_filter( "wp_sockets_page_config_{$slug}", $callback );
}

$throw = true;
$once  = function ( $config ) use ( &$throw, $text ) {
	if ( $throw ) {
		$throw = false;
		throw new RuntimeException( 'fx' );
	}
	$config['sockets'][] = $text( 'added' );
	return $config;
};
add_filter( 'wp_sockets_page_config_fx-off', $once );
$caught = false;
try {
	$api->get_settings( 'fx-off' );
} catch ( RuntimeException $e ) {
	$caught = true;
}
check( 'after a callback throws, the filter applies on the next read', $caught && array_key_exists( 'added', $api->get_settings( 'fx-off' ) ) );
remove_filter( 'wp_sockets_page_config_fx-off', $once );

// One object per plugin.
$second = $root . '/tests/.copies/same/wp-sockets.php';
$tmp    = sys_get_temp_dir() . '/fx-plugins-' . uniqid();
$from   = function ( string $plugin, string $entry ) use ( $tmp ) {
	return fx_require_from( $tmp . '/' . $plugin . '/load.php', $entry );
};
$a = $from( 'a', $entry );
$b = $from( 'b', $entry );
check( 'two plugins that share a package folder have an object each', $a instanceof Sockets && $b instanceof Sockets && $a !== $b && ! in_array( $api, array( $a, $b ), true ) );
$classes = get_declared_classes();
$loaders = count( spl_autoload_functions() );
check( 'one plugin has one object, from another of its files and from a second package folder too', $a === $from( 'a', $entry ) && $a === fx_require_from( $tmp . '/a/again.php', $entry ) && $a === $from( 'a', $second ) );
$c = $from( 'c', $second );
check( 'a plugin with a package folder of its own has its own object', $c instanceof Sockets && ! in_array( $c, array( $a, $b, $api ), true ) );
check( 'a second package folder declares nothing', get_declared_classes() === $classes && count( spl_autoload_functions() ) === $loaders );
$p = fx_require_from( WP_PLUGIN_DIR . '/fx-plugin/fx-plugin.php', $entry );
check( 'the files of one plugin folder share an object, and a plugin in one file has its own', $p === fx_require_from( WP_PLUGIN_DIR . '/fx-plugin/inc/deep/load.php', $second ) && $p !== fx_require_from( WP_PLUGIN_DIR . '/fx-single.php', $entry ) && ! file_exists( WP_PLUGIN_DIR . '/fx-plugin' ) );
exec( PHP_BINARY . ' -d display_errors=1 ' . escapeshellarg( $entry ) . ' 2>&1', $output, $code );
check( 'opened on its own, without WordPress, the entry file prints nothing', 0 === $code && array() === $output );
// The second caller is not a file, so it stands for the package folder.
$script = $tmp . '-no-wp.php';
file_put_contents( $script, '<?php $entry = ' . var_export( $entry, true ) . '; $api = require $entry; echo $api->version(), " ", var_export( $api === eval( "return require \$entry;" ), true );' );
exec( PHP_BINARY . ' -d display_errors=1 ' . escapeshellarg( $script ) . ' 2>&1', $said, $code );
unlink( $script );
check( 'without WordPress a file that requires it gets the object of the package folder', 0 === $code && array( Sockets::VERSION . ' true' ) === $said );

// Their pages are apart, also under one slug.
foreach ( array( 'a' => $a, 'b' => $b ) as $name => $object ) {
	$object->register_page( 'fx-apart', array( 'id' => 'fx_apart_' . $name, 'page_title' => $name, 'menu_title' => $name, 'sockets' => array( $text( $name ) ) ) );
}
check( 'two plugins can each have a page with one slug', array( 'a' => 'A' ) === $a->get_settings( 'fx-apart' ) && array( 'b' => 'B' ) === $b->get_settings( 'fx-apart' ) && array() === $c->get_settings( 'fx-apart' ) && ! isset( fx_core()->get_pages()['fx-apart'] ) );

// The order is that of the first pages, not that of the require.
$slow   = $from( 'slow', $entry );
$quick  = $from( 'quick', $entry );
$hooked = function ( $object ) {
	return has_action( 'init', array( fx_core( $object ), 'register_settings' ) ) || has_action( 'admin_menu', array( fx_core( $object ), 'register_admin_pages' ) );
};
check( 'an object without a page hooks nothing', ! $hooked( $slow ) && ! $hooked( $quick ) );
foreach ( array( 'quick' => $quick, 'slow' => $slow ) as $name => $object ) {
	$object->register_page( 'fx-' . $name, array( 'id' => 'fx_order', 'page_title' => $name, 'menu_title' => $name, 'abilities' => true, 'sockets' => array( $text( $name ) ) ) );
}
$slow->register_page( 'fx-slow-too', array( 'page_title' => 'x', 'menu_title' => 'x', 'sockets' => array() ) );
check( 'the plugin whose first page came first has the ability names', 'fx-quick' === wp_get_ability( 'fx-order/get-settings' )->get_meta()['wp_sockets_page'] );
foreach ( $GLOBALS['wp_filter']['init']->callbacks[100] as $hook ) {
	if ( is_array( $hook['function'] ) && in_array( $hook['function'][0], array( fx_core( $slow ), fx_core( $quick ) ), true ) ) {
		call_user_func( $hook['function'] );
	}
}
check( 'and the option', array( 'quick' => 'QUICK' ) === $quick->get_settings( 'fx-quick' ) && array() === $slow->get_settings( 'fx-slow' ) );
check( 'the plugin that lost both has one notice for each', 2 === count( preg_grep( '/"fx-slow"/', $GLOBALS['fx_log'] ) ) );

finish();
