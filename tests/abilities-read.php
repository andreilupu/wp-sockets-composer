<?php
/**
 * Registration of the abilities, and the describe and get abilities.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';

use WPSockets\Core\{Abilities, Core};
use function WPSockets\Core\wp_sockets_register_page;

fx_reset();
$pages = Core::instance()->get_pages();
fx_seed( 'fx_basic_settings', array( 'title' => 'T', 'enabled' => '1', 'license_key' => 'LK', 'api_key' => 'SECRET', 'wipe' => true ) );
$all = array_map( function ( $a ) { return $a->get_name(); }, array_values( wp_get_abilities() ) );
check( 'five abilities for fx-basic', 5 === count( preg_grep( '#^fx-basic-settings/#', $all ) ) );
check( 'none for a page without abilities', array() === preg_grep( '#^fx-off/#', $all ) );
check( 'prefix and only respected', in_array( 'fx-multi/a-update-settings', $all, true ) && in_array( 'fx-multi/b-get-settings', $all, true ) && ! in_array( 'fx-multi/b-update-settings', $all, true ) );
$get = wp_get_ability( 'fx-basic-settings/get-settings' );
check( 'clashing page did not take the name', 'fx-basic' === $get->get_meta_item( 'wp_sockets_page' ) );
check( 'empty namespace gives no names', array() === Abilities::names( 'fx-symbols', $pages['fx-symbols'] ) );
check( 'disabled by callable registers nothing', array() === preg_grep( '#^fx-legacy/#', $all ) );
check( 'default namespace comes from the option id', 'fx-basic-settings' === Abilities::options( 'fx-basic', $pages['fx-basic'] )['namespace'] );
$ann = $get->get_meta_item( 'annotations' );
check( 'get is readonly and in REST', true === $ann['readonly'] && true === $get->get_meta_item( 'show_in_rest' ) );
$v = $get->execute( array() )['values'];
check( 'stored value read', 'T' === $v['title'] );
check( 'string boolean read as boolean', true === $v['enabled'] );
check( 'defaults filled in', 3 === $v['count'] && 'a' === $v['mode'] );
check( 'excluded, secret and schema-less fields absent', ! isset( $v['license_key'] ) && ! isset( $v['wipe'] ) && ! array_key_exists( 'api_key', $v ) && ! isset( $v['blob'] ) );
check( 'get limited to requested fields', array( 'title' ) === array_keys( $get->execute( array( 'fields' => array( 'title' ) ) )['values'] ) );
$e = $get->execute( array( 'fields' => array( 'license_key' ) ) );
check( 'asking for an excluded field is refused', is_wp_error( $e ) && 'wp_sockets_field_excluded' === $e->get_error_code() );
$e = $get->execute( array( 'fields' => array( 'nope' ) ) );
check( 'asking for an unknown field is refused', is_wp_error( $e ) && 'wp_sockets_field_unknown' === $e->get_error_code() );
check( 'asking for a secret returns nothing', array() === $get->execute( array( 'fields' => array( 'api_key' ) ) )['values'] );
$d   = wp_get_ability( 'fx-basic-settings/describe-settings' )->execute( array() );
$ids = wp_list_pluck( $d['fields'], 'id' );
$by  = array_column( $d['fields'], null, 'id' );
check( 'describe lists visible fields only', in_array( 'title', $ids, true ) && ! in_array( 'license_key', $ids, true ) && ! in_array( 'wipe', $ids, true ) );
check( 'describe gives limits and choices', 10 === $by['count']['max'] && array( 'a', 'b', 'c' ) === $by['mode']['choices'] );
check( 'describe marks the secret', false === $by['api_key']['readable'] && true === $by['api_key']['has_value'] && ! isset( $by['api_key']['default'] ) );
$kids = array_column( $by['rows']['children'] ?? array(), null, 'id' );
check( 'describe gives the row shape of a repeater', array( 'name', 'qty' ) === array_keys( $kids ) && 'text' === $kids['name']['type'] && 'number' === $kids['qty']['type'] && '' === $kids['name']['default'] && array_key_exists( 'default', $kids['qty'] ) );
check( 'describe gives the row limit', 100 === ( $by['rows']['max_rows'] ?? null ) );
$in = wp_get_ability( 'fx-basic-settings/update-settings' )->get_input_schema()['properties']['values'];
check( 'update lets unknown and excluded ids reach the callback', true === $in['additionalProperties'] && 'string' === $in['properties']['title']['type'] && ! isset( $in['properties']['license_key'] ) );
fx_seed( 'fx_basic_settings', 'corrupted' );
check( 'non-array option reads as defaults', 'Hello' === $get->execute( array() )['values']['title'] );

// A select and a number without a declared default are outside their own schemas.
$bare = wp_get_ability( 'fx-bare/get-settings' );
$r    = $bare->execute( array() );
check( 'fields without a default read on a fresh site', ! is_wp_error( $r ) && '' === $r['values']['pick'] && null === $r['values']['amount'] );
$rows = array_fill( 0, 101, array( 'pick' => 'gone', 'amount' => '' ) );
fx_seed( 'fx_bare', array( 'pick' => 'gone', 'amount' => 'many', 'rows' => $rows ) );
$r = $bare->execute( array() );
check( 'unreadable and oversized stored values still pass the output schema', ! is_wp_error( $r ) && 101 === count( $r['values']['rows'] ) && '' === $r['values']['rows'][0]['pick'] );

$d    = wp_get_ability( 'fx-bare/describe-settings' )->execute( array() );
$by   = array_column( $d['fields'], null, 'id' );
$deep = $by['nest']['children'][0] ?? array();
check( 'describe recurses into nested repeaters', 'inner' === ( $deep['id'] ?? '' ) && 100 === ( $deep['max_rows'] ?? null ) && 'leaf' === ( $deep['children'][0]['id'] ?? '' ) );
check( 'a child keeps its choices and limits', array( 'a', 'b' ) === ( $by['rows']['children'][0]['choices'] ?? null ) && 1 === ( $by['rows']['children'][1]['min'] ?? null ) );
check( 'a secret repeater describes no children', false === ( $by['vault']['readable'] ?? null ) && ! isset( $by['vault']['children'] ) );

add_filter( 'wp_sockets_abilities_enabled', '__return_false' );
$off = Abilities::can( 'fx-basic' );
check( 'filter switches a page off', is_wp_error( $off ) && 'wp_sockets_abilities_disabled' === $off->get_error_code() );
remove_filter( 'wp_sockets_abilities_enabled', '__return_false' );

$reported = array();
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) use ( &$reported ) {
		$reported[] = $message;
	},
	10,
	2
);
wp_sockets_register_page( 'fx-late', array( 'page_title' => 'Late', 'menu_title' => 'Late', 'abilities' => true, 'sockets' => array() ) );
check( 'a page registered too late is reported', 1 === count( preg_grep( '/fx-late/', $reported ) ) && ! wp_has_ability( 'fx-late/get-settings' ) );

fx_user( 'editor' );
check( 'editor refused', false === Abilities::can( 'fx-basic' ) && is_wp_error( $get->execute( array() ) ) );
update_option( 'fx_legacy_enabled', '1' );
check( 'page capability alone is not enough', false === Abilities::can( 'fx-legacy' ) );
finish();
