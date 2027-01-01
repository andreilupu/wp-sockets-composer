<?php
/**
 * Which plugin a file belongs to.
 *
 * @package WPSockets
 */

use WPSockets\V0_2_0_alpha_1_dev\Plugins;

require __DIR__ . '/lib.php';

$tmp = realpath( sys_get_temp_dir() ) . '/fx-owner-' . uniqid();
// The owner of a file that exists for the call only. Folders are made, and removed.
$owner = function ( string $file, ...$roots ) use ( $tmp ) {
	$made = array();
	for ( $dir = dirname( $file ); ! is_dir( $dir ); $dir = dirname( $dir ) ) {
		$made[] = $dir;
	}
	if ( $made ) {
		mkdir( $made[0], 0777, true );
	}
	touch( $file );
	$owner = Plugins::owner_of( $file, '/package', ...$roots );
	unlink( $file );
	array_map( 'rmdir', $made );
	return $owner;
};
mkdir( $tmp );

foreach ( array( 'plugins' => WP_PLUGIN_DIR, 'must-use plugins' => WPMU_PLUGIN_DIR ) as $name => $root ) {
	check( "a file in a folder of the {$name} folder belongs to that folder", "$root/fx-own" === $owner( "$root/fx-own/fx-own.php" ) );
	check( "so does one in a subfolder of it ({$name})", "$root/fx-own" === $owner( "$root/fx-own/inc/deep/load.php" ) );
	check( "a file right in the {$name} folder is its own owner", "$root/fx-single.php" === $owner( "$root/fx-single.php" ) );
}

// Themes.
$themes = get_theme_root();
check( 'a theme and its child are two owners', "$themes/fx-parent" === $owner( "$themes/fx-parent/functions.php" ) && "$themes/fx-child" === $owner( "$themes/fx-child/inc/a.php" ) );
$saved_themes = $GLOBALS['wp_theme_directories'];
$GLOBALS['wp_theme_directories'] = array( $themes, $tmp . '/more' );
mkdir( $tmp . '/more/group/inner', 0777, true );
touch( $tmp . '/more/group/inner/style.css' );
check( 'a second theme root counts, and a theme inside a folder of themes is the owner', "$tmp/more/fx-t" === $owner( "$tmp/more/fx-t/inc/a.php" ) && "$tmp/more/group/inner" === $owner( "$tmp/more/group/inner/inc/a.php" ) );

// Anywhere else.
check( 'a file anywhere else belongs to its folder', "$tmp/site/inc" === $owner( "$tmp/site/inc/load.php" ) );
check( 'a folder whose name starts like a root is not in it', WP_PLUGIN_DIR . '-old/foo/inc' === $owner( WP_PLUGIN_DIR . '-old/foo/inc/a.php' ) );
check( 'no file, and code that is no file, belongs to the package folder', '/package' === Plugins::owner_of( '', '/package' ) && '/package' === Plugins::owner_of( __DIR__ . "/owner.php(4) : eval()'d code", '/package' ) && '/package' === Plugins::owner_of( $tmp . '/gone.php', '/package' ) );

// Links: PHP reports the real path of a file.
mkdir( $tmp . '/real/plugins', 0777, true );
symlink( $tmp . '/real', $tmp . '/site-now' );
check( 'a root that is a link matches by its real path, and the owner has the name WordPress uses', "$tmp/site-now/plugins/foo" === $owner( "$tmp/real/plugins/foo/inc/a.php", array( $tmp . '/site-now/plugins/' ) ) && "$tmp/site-now/plugins/foo" === $owner( "$tmp/site-now/plugins/foo/a.php", array( $tmp . '/site-now/plugins/' ) ) );
$GLOBALS['wp_theme_directories'] = array( $tmp . '/site-now/plugins' );
check( 'so does a theme root', "$tmp/site-now/plugins/foo" === $owner( "$tmp/real/plugins/foo/inc/a.php" ) );
$GLOBALS['wp_theme_directories'] = $saved_themes;

$saved = $GLOBALS['wp_plugin_paths'];
$GLOBALS['wp_plugin_paths'] = array( WP_PLUGIN_DIR . '/fx-outer' => $tmp . '/dev', WP_PLUGIN_DIR . '/fx-inner' => $tmp . '/dev/inner' );
check( 'a plugin folder that is a link WordPress knows is the owner', WP_PLUGIN_DIR . '/fx-outer' === $owner( "$tmp/dev/inc/a.php" ) && WP_PLUGIN_DIR . '/fx-inner' === $owner( "$tmp/dev/inner/inc/a.php" ) && "$tmp/dev-two" === $owner( "$tmp/dev-two/a.php" ) );
$GLOBALS['wp_plugin_paths'] = $saved;

unlink( $tmp . '/site-now' );
unlink( $tmp . '/more/group/inner/style.css' );
array_map( 'rmdir', array( "$tmp/real/plugins", "$tmp/real", "$tmp/more/group/inner", "$tmp/more/group", "$tmp/more", $tmp ) );
check( 'nothing is left behind', ! file_exists( $tmp ) && ! file_exists( WP_PLUGIN_DIR . '-old' ) );

finish();
