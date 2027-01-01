<?php
/**
 * Two plugins that ship the package side by side, in the load order the run asks for.
 *
 * Run it twelve times. The rival of the main plugin is on another version, or with the argument
 * `with-second` on the same version from the same folder, or with `with-third` on the same version
 * from a folder of its own. Each of the three: as it is, with `other-first`, with `early-abilities`,
 * and with both.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

$main  = fx_sockets();
$other = $GLOBALS['fx_other'] ?? null;
if ( ! is_object( $other ) ) {
	check( 'the rival plugin is there (run `php tests/make-copies.php`)', false );
	finish();
}
$boot  = $GLOBALS['fx_log'];
$first = $GLOBALS['fx_other_first'];
$ns    = function ( $api ) {
	return ( new ReflectionClass( $api ) )->getNamespaceName();
};
$core  = 'fx_core';
$rival = $GLOBALS['fx_rival'];
fx_reset();
delete_option( 'fx_other' );

// The same option in both plugins: the first plugin keeps it.
$early = $GLOBALS['fx_early'];
$win   = $first ? $other : $main;
$lose  = $first ? $main : $other;
$w     = $win === $main ? 'main' : 'other';
$l     = $lose === $main ? 'main' : 'other';
$mine  = array_values( preg_grep( '/^PHP: |fx-other|fx-claim|fx_claim|fx-twin/', $boot ) );
check( 'at boot the later plugin refused its page with one notice, naming the page and the option', 1 === count( $mine ) && false !== strpos( $mine[0], '"fx-claim-' . $l . '"' ) && false !== strpos( $mine[0], '"fx_claim"' ) );
// What is logged, whole: any other message fails the checks that compare with these.
$label     = function ( $api ) use ( $main, $rival ) {
	return $api === $main ? 'main' : $rival;
};
$no_page   = function ( $api, string $slug, string $option ) use ( $label ) {
	return 'Page "' . $slug . '" of "' . $label( $api ) . '" was refused: the option "' . $option . '" already belongs to a page of another plugin.';
};
$no_screen = function ( $api, string $slug, string $option ) use ( $label ) {
	return 'Page "' . $slug . '" of "' . $label( $api ) . '" has no screen: its option id "' . $option . '" already belongs to a page of another plugin, and the screen would save into it.';
};
$at_boot   = array( $no_page( $lose, 'fx-claim-' . $l, 'fx_claim' ), $no_page( $lose, 'fx-both', 'fx_both' ), $no_page( $lose, 'fx-both-too', 'fx_both' ), $no_screen( $lose, 'fx-store-' . $l, 'fx_twin_' . $w ) );
$listing   = array(
	'Page "fx-basic": "exclude_from_abilities" names no such field: no_such_field.',
	'Page "fx-basic": custom fields without a "schema" are left out of abilities: blob.',
	'Page "fx-clash" has no abilities: "fx-basic-settings/describe-settings" is already registered.',
	'Page "fx-symbols" has no abilities: no namespace can be made from its id. Set abilities[namespace].',
	'Page "fx-broken": a socket without an id was skipped.',
	'Page "fx-broken": duplicate socket id "dup", only the first is used.',
	'Page "fx-own" has no abilities: they work only with the "option" store.',
	'Page "fx-name-' . $l . '" has no abilities: "fx-name/describe-settings" is already registered.',
);
$exactly   = function ( array $expected, array $log ) {
	sort( $expected );
	sort( $log );
	return $expected === $log;
};
check( 'and nothing else was logged than the notices of the other pages both plugins claim', $exactly( $early ? array_merge( $at_boot, $listing ) : $at_boot, $boot ) );
check( 'other' === $rival ? 'the two API objects are different classes, each in the namespace of its version' : 'the two API objects are two objects of one class', 'other' !== $rival ? $main !== $other && get_class( $main ) === get_class( $other ) : '9.9.9-rc.1' === $other->version() && 'WPSockets\\' . 'V9_9_9_rc_1' === $ns( $other ) && $ns( $main ) !== $ns( $other ) && ! $other instanceof $main );
$order = array_keys( get_registered_settings() );
check( 'the switch says which plugin comes first, and settings are registered in that order', $first === ( array_search( 'fx_other', $order, true ) < array_search( 'fx_basic_settings', $order, true ) ) );

// Each plugin has its own pages.
check( 'each sees only its own page', array( 'title' => 'Other' ) === $other->get_settings( 'fx-other' ) && array() === $main->get_settings( 'fx-other' ) && array() === $other->get_settings( 'fx-basic' ) && isset( $core( $other )->get_pages()['fx-other'] ) && ! isset( $core( $main )->get_pages()['fx-other'] ) );
$sent = array( 'title' => 'x' );
check( "and neither reads, checks or cleans the other's", 'fb' === $main->get_setting( 'fx-other', 'title', 'fb' ) && 'fb' === $other->get_setting( 'fx-basic', 'title', 'fb' ) && is_wp_error( $main->validate_settings( 'fx-other', $sent ) ) && is_wp_error( $other->validate_settings( 'fx-basic', $sent ) ) && array( 'k' => 1 ) === $main->sanitize_settings( 'fx-other', $sent, array( 'k' => 1 ) ) && array( 'k' => 1 ) === $other->sanitize_settings( 'fx-basic', $sent, array( 'k' => 1 ) ) );
$registered = get_registered_settings();
check( 'both pages have their setting', isset( $registered['fx_basic_settings'], $registered['fx_other'] ) );
check( 'and their abilities', wp_has_ability( 'fx-basic-settings/get-settings' ) && wp_has_ability( 'fx-other/get-settings' ) && array( 'title' => 'Other' ) === wp_get_ability( 'fx-other/get-settings' )->execute( array() )['values'] );
check( 'listing the abilities logged what the fixture is known for and nothing else', $exactly( array_merge( $at_boot, $listing ), $GLOBALS['fx_log'] ) );

// The menu is built in boot order, as WordPress would.
$before = count( $GLOBALS['fx_log'] );
$core( $win )->register_admin_pages();
$core( $lose )->register_admin_pages();
$built = array_slice( $GLOBALS['fx_log'], $before );
$menus = array_count_values( array_column( $GLOBALS['menu'], 2 ) );

// Each plugin serves the script of its version.
$enqueued = function ( $api, string $slug ) use ( $core, $main, $other ) {
	$handles = array_unique( array( $main->script_handle(), $other->script_handle() ) );
	array_map( 'wp_dequeue_script', $handles );
	array_map( 'wp_deregister_script', $handles );
	$core( $api )->enqueue_scripts( 'toplevel_page_' . $slug );
	return array_values( array_filter( $handles, 'wp_script_is' ) );
};
check( 'each enqueues its script under the handle of its version', 'wp-sockets-js-' . $other->version() === $other->script_handle() && array( $main->script_handle() ) === $enqueued( $main, 'fx-basic' ) && array( $other->script_handle() ) === $enqueued( $other, 'fx-other' ) );
// One version runs from one folder: that of the plugin that came first.
$folder = 'other' === $rival ? 'tests/.copies/other/' : ( 'third' === $rival && $first ? 'tests/.copies/same/' : '' );
check( 'from the folder its code runs from', content_url( 'wp-sockets-pkg/' . $folder . 'assets/index.js' ) === wp_scripts()->registered[ $other->script_handle() ]->src );
check( "and nothing on the other plugin's screen", array() === $enqueued( $main, 'fx-other' ) && array() === $enqueued( $other, 'fx-basic' ) );

// The stored format is shared. The pages are registered late, so neither is a registered setting.
$fields = array( array( 'id' => 'count', 'type' => 'number' ), array( 'id' => 'on', 'type' => 'checkbox' ), array( 'id' => 'rows', 'type' => 'repeater', 'children' => array( array( 'id' => 'name', 'type' => 'text' ) ) ) );
foreach ( array( 'fx-fmt-main' => $main, 'fx-fmt-other' => $other ) as $slug => $api ) {
	$api->register_page( $slug, array( 'id' => 'fx_fmt', 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => $fields ) );
}
$stored = array( 'count' => 7, 'on' => true, 'rows' => array( array( 'name' => 'n' ) ) );
update_option( 'fx_fmt', $stored );
check( 'one stored value is read the same by a page of each plugin', $stored === $main->get_settings( 'fx-fmt-main' ) && $stored === $other->get_settings( 'fx-fmt-other' ) );
update_option( 'fx_fmt', $main->sanitize_settings( 'fx-fmt-main', array( 'count' => '8', 'on' => '1', 'rows' => array( array( 'name' => 'm' ) ) ) ) );
check( 'and what one plugin cleans, the other reads', array( 'count' => 8, 'on' => true, 'rows' => array( array( 'name' => 'm' ) ) ) === $other->get_settings( 'fx-fmt-other' ) );
delete_option( 'fx_fmt' );

// The same version from another folder.
$classes = get_declared_classes();
$loaders = count( spl_autoload_functions() );
$same    = fx_require_from( __DIR__ . '/fixture/main/again.php', __DIR__ . '/.copies/same/wp-sockets.php' );
check( 'the same version from another folder gives the same object and declares nothing', $same === $main && get_declared_classes() === $classes && count( spl_autoload_functions() ) === $loaders );

delete_option( 'fx_claim' );
check( 'the refused page is no page of its plugin', array() === $lose->get_settings( 'fx-claim-' . $l ) && is_wp_error( $lose->validate_settings( 'fx-claim-' . $l, array() ) ) && ! isset( $core( $lose )->get_pages()[ 'fx-claim-' . $l ] ) );
check( 'the first plugin keeps its page, and the setting has one sanitizer', array( 'a' => $w ) === $win->get_settings( 'fx-claim-' . $w ) && isset( $registered['fx_claim'] ) && 1 === count( $GLOBALS['wp_filter']['sanitize_option_fx_claim']->callbacks[10] ) );
check( 'the refused page has no abilities, or none that run if they were listed before it was refused', $early ? is_wp_error( wp_get_ability( 'fx-claim-' . $l . '/get-settings' )->execute( array() ) ) : ! wp_has_ability( 'fx-claim-' . $l . '/get-settings' ) );
check( 'the first plugin has them', array( 'a' => $w ) === wp_get_ability( 'fx-claim-' . $w . '/get-settings' )->execute( array() )['values'] );

$seen = null;
$look = function ( $config ) use ( $core, $lose, &$seen ) {
	$seen = $core( $lose )->get_pages();
	return $config;
};
add_filter( 'wp_sockets_page_config_fx-twin', $look );
$core( $lose )->get_pages();
remove_filter( 'wp_sockets_page_config_fx-twin', $look );
check( 'nor does a page filter that reads the pages see it', isset( $seen['fx-twin'] ) && ! isset( $seen[ 'fx-claim-' . $l ] ) && ! isset( $seen['fx-both'] ) );
check( 'two pages on a refused option are both refused', ! array_intersect_key( $core( $lose )->get_pages(), array( 'fx-both' => 1, 'fx-both-too' => 1 ) ) && 2 === count( array_intersect_key( $core( $win )->get_pages(), array( 'fx-both' => 1, 'fx-both-too' => 1 ) ) ) );

// The same slug in both plugins.
$twin = 'Page "fx-twin" of "' . $label( $lose ) . '" has no settings screen: another plugin already has an admin page with this slug.';
check( 'a slug that is an admin page already is refused with one notice naming it', 1 === count( preg_grep( '/"fx-twin"/', $built ) ) && in_array( $twin, $built, true ) && 1 === $menus['fx-twin'] );
check( 'the same slug and the same option is the option notice only', array() === preg_grep( '/"fx-both/', $built ) && 1 === $menus['fx-both'] && array( $win->script_handle() ) === $enqueued( $win, 'fx-both' ) && array() === $enqueued( $lose, 'fx-both' ) );
check( 'a page refused for its option has no menu entry either', ! isset( $menus[ 'fx-claim-' . $l ] ) && 1 === $menus[ 'fx-claim-' . $w ] );
$starts = function ( $api, string $option ) {
	return false !== strpos( implode( '', (array) wp_scripts()->get_data( $api->script_handle(), 'after' ) ), 'createSocketsWpRoot( "' . $option . '"' );
};
check( 'only the first plugin serves that screen, which starts on its option', array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && $starts( $win, 'fx_twin_' . $w ) && array() === $enqueued( $lose, 'fx-twin' ) && array() === $enqueued( $lose, 'fx-claim-' . $l ) );
check( 'a page refused for its slug alone keeps its setting and its abilities, and each ability reads the page of its own plugin', isset( $registered['fx_twin_main'], $registered['fx_twin_other'] ) && array( 'a' => 'main' ) === wp_get_ability( 'fx-twin-main/get-settings' )->execute( array() )['values'] && array( 'a' => 'other' ) === wp_get_ability( 'fx-twin-other/get-settings' )->execute( array() )['values'] );
check( 'ability names go to the plugin that came first, and the later page keeps its setting and its screen', 'fx-name-' . $w === wp_get_ability( 'fx-name/get-settings' )->get_meta()['wp_sockets_page'] && isset( $registered['fx_name_main'], $registered['fx_name_other'] ) && 1 === $menus[ 'fx-name-' . $l ] && array( $lose->script_handle() ) === $enqueued( $lose, 'fx-name-' . $l ) );
$before = count( $GLOBALS['fx_log'] );
$core( $win )->register_admin_pages();
$core( $win )->register_settings();
$core( $lose )->register_admin_pages();
check( 'a plugin never refuses its own pages when its hooks run again', $before === count( $GLOBALS['fx_log'] ) && array( $win->script_handle() ) === $enqueued( $win, 'fx-twin' ) && isset( $core( $win )->get_pages()[ 'fx-claim-' . $w ] ) );

// A page with a store of its own, on an option of the other plugin: the screen would save into it. The
// later plugin knows when it registers its settings, the first one when it builds the menu.
foreach ( array( array( $lose, $l, $w, $boot ), array( $win, $w, $l, $built ) ) as list( $api, $own, $owner, $log ) ) {
	$slug = 'fx-store-' . $own;
	check( $slug . ' gets one notice, naming the page and the option', array( $no_screen( $api, $slug, 'fx_twin_' . $owner ) ) === array_values( preg_grep( '/"' . $slug . '"/', $GLOBALS['fx_log'] ) ) && 1 === count( preg_grep( '/"' . $slug . '"/', $log ) ) );
	check( 'it has no menu entry, no script, and no start-up script naming the option', ! isset( $menus[ $slug ] ) && array() === $enqueued( $api, $slug ) && ! wp_scripts()->get_data( $api->script_handle(), 'after' ) );
	check( 'it is still a page, and its helpers work', isset( $core( $api )->get_pages()[ $slug ] ) && true === $api->validate_settings( $slug, array( 'a' => 'x' ) ) && array( 'a' => 'x' ) === $api->sanitize_settings( $slug, array( 'a' => 'x', 'zz' => 1 ) ) );
}
check( 'a page with a store of its own and a free option id keeps its screen', 1 === $menus['fx-own'] && array( $main->script_handle() ) === $enqueued( $main, 'fx-own' ) );
check( 'building the menu logged nothing else', $exactly( array( $twin, $no_screen( $win, 'fx-store-' . $w, 'fx_twin_' . $l ) ), $built ) );

// A page registered after the settings is checked at once.
$late = function ( $api, string $slug, string $option, array $more = array() ) use ( $core ) {
	$before = count( $GLOBALS['fx_log'] );
	$api->register_page( $slug, $more + array( 'id' => $option, 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => array( array( 'id' => 'a', 'type' => 'text', 'default' => 'late' ) ) ) );
	return array( isset( $core( $api )->get_pages()[ $slug ] ), array_slice( $GLOBALS['fx_log'], $before ) );
};
list( $known, $said ) = $late( $lose, 'fx-late', 'fx_claim', array( 'abilities' => true ) );
check( 'a late page with an option of the first plugin is refused with one notice, naming the page and the option', ! $known && 1 === count( $said ) && false !== strpos( $said[0], '"fx-late"' ) && false !== strpos( $said[0], '"fx_claim"' ) );
check( 'and no ability of it can run', is_wp_error( call_user_func( array( $ns( $lose ) . '\\Abilities', 'can' ), $core( $lose ), 'fx-late' ) ) && ! wp_has_ability( 'fx-claim/update-settings' ) );
check( 'registered again with a free option it is a page again', array( true, array() ) === $late( $lose, 'fx-late', 'fx_late_free' ) && array( 'a' => 'late' ) === $lose->get_settings( 'fx-late' ) );
list( $known, $said ) = $late( $lose, 'fx-late', 'fx_twin_' . $w );
check( 'and with another taken option it is refused again, with a new notice', ! $known && 1 === count( $said ) && false !== strpos( $said[0], '"fx_twin_' . $w . '"' ) );
check( 'a late page on an option of its own plugin is not refused', array( true, array() ) === $late( $win, 'fx-late-own', 'fx_claim' ) );

// The same for a late page with a store of its own. The menu is built again where a check needs a screen.
$custom = array( 'store' => 'custom' );
check( 'a late page with a store of its own stays a page, with one notice that it has no screen', array( true, array( $no_screen( $lose, 'fx-late-store', 'fx_claim' ) ) ) === $late( $lose, 'fx-late-store', 'fx_claim', $custom ) );
$core( $lose )->register_admin_pages();
check( 'and has none when the menu is built', ! in_array( 'fx-late-store', array_column( $GLOBALS['menu'], 2 ), true ) && array() === $enqueued( $lose, 'fx-late-store' ) );
check( 'registered again with a free option id it has no notice', array( true, array() ) === $late( $lose, 'fx-late-store', 'fx_late_free', $custom ) );
check( 'nor one on an option its own plugin registered', array( true, array() ) === $late( $win, 'fx-late-store-own', 'fx_claim', $custom ) );
check( 'but registered after the menu was built, neither has a screen', array() === $enqueued( $lose, 'fx-late-store' ) && array() === $enqueued( $win, 'fx-late-store-own' ) );
$core( $win )->register_admin_pages();
$core( $lose )->register_admin_pages();
check( 'registered before it, both have one', array( $lose->script_handle() ) === $enqueued( $lose, 'fx-late-store' ) && array( $win->script_handle() ) === $enqueued( $win, 'fx-late-store-own' ) );
$late( $lose, 'fx-late-store', 'fx_twin_' . $w, $custom );
check( 'a page that moves onto a taken option after the menu was built loses its script', array() === $enqueued( $lose, 'fx-late-store' ) );

// A page registered after the menu was built has no screen, so it cannot start on another plugin's.
check( 'a late page with the slug of a screen of the first plugin is a page', array( true, array() ) === $late( $lose, 'fx-claim-' . $w, 'fx_late_free' ) );
check( 'that adds no script to that screen', array() === $enqueued( $lose, 'fx-claim-' . $w ) && array( $win->script_handle() ) === $enqueued( $win, 'fx-claim-' . $w ) );

$move = function ( $config ) {
	return array( 'id' => 'fx_claim' ) + $config;
};
add_filter( 'wp_sockets_page_config_fx-late-moved', $move );
check( 'the option that counts is the one the page config filter gives', false === $late( $lose, 'fx-late-moved', 'fx_late_free' )[0] );
remove_filter( 'wp_sockets_page_config_fx-late-moved', $move );

// Saves, abilities and filters with both plugins hooked in: each keeps to its own pages and options.
$clean = function () {
	fx_reset();
	delete_option( 'fx_other' );
	delete_option( 'fx_other_wp_sockets_history' );
};
$clean();
$save = function ( array $basic, array $theirs ) {
	$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$request->set_body_params( array( 'fx_basic_settings' => $basic, 'fx_other' => $theirs ) );
	return rest_do_request( $request )->get_status();
};
$both = function () {
	return array( get_option( 'fx_basic_settings' ), get_option( 'fx_other' ) );
};
// The title of fx-basic has a maxLength of 20, the one of fx-other has none.
$kept = array( array( 'title' => 'T', 'count' => 7, 'enabled' => true ), array( 'title' => 'Longer than fx-basic allows' ) );
check( 'one request saves an option of each plugin, each cleaned by its own rules', 200 === $save( array( 'title' => 'T', 'count' => '7', 'enabled' => '1' ), $kept[1] ) && $kept === $both() );
check( 'an invalid value for each keeps what each has stored', 200 === $save( array( 'count' => 99 ), array( 'title' => array( 'x' ) ) ) && $kept === $both() );
$raw = array( array( 'count' => 'raw' ), array( 'title' => array( 'raw' ) ) );
update_option( 'fx_basic_settings', $raw[0] );
update_option( 'fx_other', $raw[1] );
check( 'after the request update_option() passes through for both', $raw === $both() );
update_option( 'fx_basic_settings', $kept[0] );
update_option( 'fx_other', $kept[1] );
$run     = function ( string $name, array $input = array() ) {
	return ! is_wp_error( wp_get_ability( $name )->execute( $input ) );
};
$changed = array( array( 'title' => 'by ability' ) + $kept[0], array( 'title' => 'by ability' ) );
check( 'an update ability of one plugin changes its own option only', $run( 'fx-other/update-settings', array( 'values' => array( 'title' => 'by ability' ) ) ) && array( $kept[0], $changed[1] ) === $both() && false === get_option( 'fx_basic_settings_wp_sockets_history' ) );
check( 'and so does one of the other', $run( 'fx-basic-settings/update-settings', array( 'values' => array( 'title' => 'by ability' ) ) ) && $changed == $both() );
check( 'undo in one plugin puts back its own change only', $run( 'fx-other/undo-settings-change' ) && array( $changed[0], $kept[1] ) == $both() );
check( 'and so does undo in the other', $run( 'fx-basic-settings/undo-settings-change' ) && $kept == $both() );
$clean();

$seen  = null;
$reads = function ( $config ) use ( $other, &$seen ) {
	$seen = $other->get_settings( 'fx-other' );
	return $config;
};
$adds  = function ( $config ) use ( $main ) {
	$main->get_settings( 'fx-basic' );
	$config['sockets'][] = array( 'id' => 'added', 'type' => 'text', 'default' => 'x' );
	return $config;
};
add_filter( 'wp_sockets_page_config_fx-basic', $reads );
add_filter( 'wp_sockets_page_config_fx-other', $adds );
$main->get_settings( 'fx-basic' );
check( "a page filter of one plugin reads the other plugin's pages filtered", array( 'title' => 'Other', 'added' => 'x' ) === $seen );
remove_filter( 'wp_sockets_page_config_fx-basic', $reads );
remove_filter( 'wp_sockets_page_config_fx-other', $adds );

// A notice is given once per text, and the text names the plugin.
$more = fx_require_from( sys_get_temp_dir() . '/fx-more/load.php', dirname( __DIR__ ) . '/wp-sockets.php' );
$lost = 'Page "fx-late" of "fx-more" was refused: the option "fx_claim" already belongs to a page of another plugin.';
check( 'a second plugin that loses the same page is told too', array( false, array( $lost ) ) === $late( $more, 'fx-late', 'fx_claim' ) );

$told = array(
	$lost,
	$twin,
	$no_screen( $win, 'fx-store-' . $w, 'fx_twin_' . $l ),
	$no_page( $lose, 'fx-late', 'fx_claim' ),
	$no_page( $lose, 'fx-late', 'fx_twin_' . $w ),
	$no_page( $lose, 'fx-late-moved', 'fx_claim' ),
	$no_screen( $lose, 'fx-late-store', 'fx_claim' ),
	$no_screen( $lose, 'fx-late-store', 'fx_twin_' . $w ),
);
if ( $early ) {
	// WordPress reports the listed ability of the refused page, which was run above.
	$told[] = 'The abilities of this settings page are switched off.';
}
check( 'nothing was logged but the notices above', $exactly( array_merge( $at_boot, $listing, $told ), $GLOBALS['fx_log'] ) );

finish();
