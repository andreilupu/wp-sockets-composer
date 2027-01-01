<?php
/**
 * Registration of the abilities, and the describe and get abilities.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

use WPSockets\V0_2_0_alpha_1_dev\{Abilities, Core};
use function WPSockets\V0_2_0_alpha_1_dev\wp_sockets_register_page;

// Everything the package reports while abilities register, on the first use below.
$reported = array();
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) use ( &$reported ) {
		$reported[] = $message;
	},
	10,
	2
);
$page = function ( $slug, $abilities, $sockets, $excluded = array() ) {
	wp_sockets_register_page( $slug, array( 'page_title' => $slug, 'menu_title' => $slug, 'sockets' => $sockets, 'abilities' => $abilities, 'exclude_from_abilities' => $excluded ) );
};
$text = function ( $id ) {
	return array( 'id' => $id, 'type' => 'text' );
};
$types = array(
	'toggle'      => true,
	'boolean'     => true,
	'radio'       => 'b',
	'toggleGroup' => 'b',
	'integer'     => 4,
	'email'       => 'a@example.test',
	'url'         => 'https://example.test/a%20b',
	'password'    => 'p<ss %41',
	'color'       => '#ffffff',
	'date'        => '2026-12-28',
	'datetime'    => '2026-12-28T10:00:00',
);
$form  = array();
foreach ( array_keys( $types ) as $type ) {
	$form[] = array( 'id' => 'f_' . $type, 'type' => $type, 'choices' => array( 'a', 'b' ), 'max' => 5 );
}
$page( 'fx-form', true, array( array( 'id' => 'form', 'type' => 'dataform', 'children' => $form ) ) );
$page( 'fx-form-shut', true, array( array( 'id' => 'form', 'type' => 'dataform', 'children' => $form ), $text( 'open' ) ), array( 'form' ) );
$page( 'fx-typo', array( 'only' => array( 'get', 'delete' ), 'public' => false ), array( $text( 'a' ), array( 'id' => 'shape', 'type' => 'fx_custom' ), array( 'id' => 'box', 'type' => 'fx_box', 'children' => array( $text( 'boxed' ) ) ) ) );
$page( 'fx-creds', true, array( $text( 'a' ), array( 'id' => 'creds', 'type' => 'repeater', 'children' => array( $text( 'token' ) ) ) ), array( 'token' ) );
// A custom list whose row children share ids with page fields declared after it.
$list = function ( $id, $children, $extra = array() ) {
	return $extra + array( 'id' => $id, 'type' => 'fx_list', 'children' => $children );
};
$rows = array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ) );
$page( 'fx-list', true, array( $list( 'items', array( $text( 'api_key' ), $text( 'inside' ), array( 'id' => 'size', 'type' => 'number' ) ) ), $text( 'api_key' ) + array( 'secret' => true ), array( 'id' => 'shut', 'type' => 'group', 'children' => array( $text( 'inside' ) ) ), $text( 'size' ) ), array( 'shut' ) );
$page( 'fx-keys', true, array( $list( 'named', array( $text( 'token' ) ), $rows ), $list( 'keyed', array( $text( 'pw' ) + array( 'secret' => true ) ), $rows ), $list( 'plain', array( $text( 'c' ) ), $rows ) ), array( 'token' ) );
$page( 'fx-empty', array(), array( $text( 'a' ) ) );
// Defaults outside their own schema, on secret fields.
$page( 'fx-hint', true, array( array( 'id' => 'token', 'type' => 'fx_token', 'secret' => true, 'schema' => array( 'type' => 'object', 'default' => array( 'k' => 'HIDDEN-OBJ' ), 'properties' => array( 'k' => array( 'type' => 'string', 'default' => 'HIDDEN-PROP' ), 'default' => array( 'type' => 'string' ) ), 'allOf' => array( array( 'default' => 'HIDDEN-ALLOF' ) ), 'not' => array( 'default' => 'HIDDEN-NOT' ), 'definitions' => array( 'x' => array( 'type' => 'array', 'items' => array( array( 'default' => 'HIDDEN-ITEM' ) ) ) ) ) ), array( 'id' => 'tier', 'type' => 'select', 'choices' => array( 'a', 'b' ), 'default' => 'HIDDEN-TIER', 'secret' => true ), array( 'id' => 'pin', 'type' => 'text', 'maxLength' => 3, 'default' => 'HIDDEN-PIN', 'secret' => true ), array( 'id' => 'safe', 'type' => 'repeater', 'children' => array( array( 'id' => 'code', 'type' => 'text', 'maxLength' => 3, 'default' => 'HIDDEN-CODE' ), $text( 'pw' ) + array( 'secret' => true ) ) ), array( 'id' => 'open', 'type' => 'select', 'choices' => array( 'a', 'b' ), 'default' => 'SHOWN' ) ) );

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
check( 'abilities are public, unless the page opts out', true === $get->get_meta_item( 'public' ) && false === wp_get_ability( 'fx-typo/get-settings' )->get_meta_item( 'public' ) && true === wp_get_ability( 'fx-typo/get-settings' )->get_meta_item( 'show_in_rest' ) );
$listed = wp_json_encode( array_map( function ( $a ) { return array( $a->get_input_schema(), $a->get_output_schema(), $a->get_description() ); }, array_values( preg_grep( '#^fx-hint/#', $all ) ? array_filter( wp_get_abilities(), function ( $a ) { return 0 === strpos( $a->get_name(), 'fx-hint/' ); } ) : array() ) ) );
check( "a secret field's default is not in what the listing shows", false !== strpos( $listed, 'SHOWN' ) && false === strpos( $listed, 'HIDDEN' ) );
check( "nor in what describe returns", false === strpos( wp_json_encode( wp_get_ability( 'fx-hint/describe-settings' )->execute( array() ) ), 'HIDDEN' ) );
check( 'a property named default stays in a secret custom schema', false !== strpos( $listed, '"default":{"type":"string"' ) );
$r = wp_get_ability( 'fx-hint/update-settings' )->execute( array( 'values' => array( 'tier' => '', 'pin' => 'abc' ) ) );
check( 'such a secret can still be cleared and written', ! is_wp_error( $r ) && array( 'tier', 'pin' ) === $r['changed'] );
delete_option( 'fx-hint' );
delete_option( 'fx-hint_wp_sockets_history' );
check( 'an empty abilities array registers nothing', array() === preg_grep( '#^fx-empty/#', $all ) && false === Abilities::options( 'fx-empty', $pages['fx-empty'] )['enabled'] );
check( 'any other array is on unless it says otherwise', Abilities::options( 'x', array( 'abilities' => array( 'prefix' => 'p' ) ) )['enabled'] && ! Abilities::options( 'x', array( 'abilities' => array( 'enabled' => false ) ) )['enabled'] );
$told = function ( ...$parts ) use ( &$reported ) {
	foreach ( $reported as $message ) {
		if ( count( $parts ) === count( array_filter( $parts, function ( $part ) use ( $message ) { return false !== strpos( html_entity_decode( $message, ENT_QUOTES ), $part ); } ) ) ) {
			return true;
		}
	}
	return false;
};
check( 'a name clash is reported', $told( 'fx-clash', 'fx-basic-settings/describe-settings', 'already registered' ) );
check( 'an unknown "only" entry is reported', $told( 'fx-typo', '"only"', 'delete' ) );
check( 'types without a schema are reported, with children or not', $told( 'fx-typo', '"schema"', ': shape, box.' ) );
check( 'an exclusion that names nothing is reported', $told( 'fx-basic', 'no such field: no_such_field.' ) );
check( 'a repeater excluded by its child is reported as such', $told( 'fx-creds', 'child', ': creds.' ) && ! $told( 'fx-creds', 'no such field' ) );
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
check( 'an exclusion entry that matches nothing is an unknown field', 'wp_sockets_field_unknown' === $get->execute( array( 'fields' => array( 'no_such_field' ) ) )->get_error_code() );
check( 'an excluded group is refused as excluded', 'wp_sockets_field_excluded' === $get->execute( array( 'fields' => array( 'danger_zone' ) ) )->get_error_code() );
$creds = wp_get_ability( 'fx-creds/get-settings' );
check( 'a repeater excluded by its child is refused, and so is the child', array( 'a' ) === array_keys( $creds->execute( array() )['values'] ) && 'wp_sockets_field_excluded' === $creds->execute( array( 'fields' => array( 'creds' ) ) )->get_error_code() && 'wp_sockets_field_excluded' === $creds->execute( array( 'fields' => array( 'token' ) ) )->get_error_code() );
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

// A custom list's children never stand in for page fields.
fx_seed( 'fx-list', array( 'api_key' => 'KEY', 'inside' => 'HID', 'size' => 'large' ) );
$r  = wp_get_ability( 'fx-list/get-settings' )->execute( array() );
$by = array_column( wp_get_ability( 'fx-list/describe-settings' )->execute( array() )['fields'], null, 'id' );
check( 'get returns neither the secret nor the excluded page field', ! is_wp_error( $r ) && array( 'size' => 'large' ) === $r['values'] );
check( 'describe keeps the page fields as declared', array( 'api_key', 'size' ) === array_keys( $by ) && false === $by['api_key']['readable'] && 'text' === $by['size']['type'] );

// A custom field with a schema is judged by its children too.
fx_seed( 'fx-keys', array( 'named' => array( array( 'token' => 'TOK' ) ), 'keyed' => array( array( 'pw' => 'PW' ) ), 'plain' => array( array( 'c' => 'C' ) ) ) );
$r  = wp_get_ability( 'fx-keys/get-settings' )->execute( array() );
$by = array_column( wp_get_ability( 'fx-keys/describe-settings' )->execute( array() )['fields'], null, 'id' );
check( 'get leaves out custom fields with a secret or an excluded child', ! is_wp_error( $r ) && array( 'plain' => array( array( 'c' => 'C' ) ) ) === $r['values'] );
check( 'describe hides the one and marks the other secret', array( 'keyed', 'plain' ) === array_keys( $by ) && false === $by['keyed']['readable'] && true === $by['keyed']['has_value'] && true === $by['plain']['readable'] );
check( 'the custom field excluded by its child is reported', $told( 'fx-keys', 'child', ': named.' ) && ! $told( 'fx-keys', 'no such field' ) );

// The types only a dataform has.
$sent = array();
foreach ( $types as $type => $value ) {
	$sent[ 'f_' . $type ] = $value;
}
$shown = array_diff_key( $sent, array( 'f_password' => 1 ) );
$by    = array_column( wp_get_ability( 'fx-form/describe-settings' )->execute( array() )['fields'], null, 'id' );
check( 'describe lists the dataform types', array_keys( $sent ) === array_keys( $by ) && 'toggle' === $by['f_toggle']['type'] && array( 'a', 'b' ) === $by['f_radio']['choices'] && 5 === $by['f_integer']['max'] );
check( 'a dataform password is described as a secret', false === $by['f_password']['readable'] && false === $by['f_password']['has_value'] && ! array_key_exists( 'default', $by['f_password'] ) );
$r = wp_get_ability( 'fx-form/get-settings' )->execute( array() );
check( 'get reads the empty values of the dataform types', ! is_wp_error( $r ) && array_keys( $shown ) === array_keys( $r['values'] ) && false === $r['values']['f_toggle'] && null === $r['values']['f_integer'] && '' === $r['values']['f_radio'] );
$r = wp_get_ability( 'fx-form/update-settings' )->execute( array( 'values' => $sent ) );
check( 'update writes the dataform types', ! is_wp_error( $r ) && array_keys( $sent ) === $r['changed'] && $shown === $r['values'] && get_option( 'fx-form' ) === $sent );
check( 'get reads them back', wp_get_ability( 'fx-form/get-settings' )->execute( array() )['values'] === $shown );
check( 'the password is not in the history', false === strpos( wp_json_encode( get_option( 'fx-form_wp_sockets_history' ), JSON_UNESCAPED_SLASHES ), 'p<ss' ) );
check( 'an excluded dataform hides its fields', array( 'open' ) === array_keys( wp_get_ability( 'fx-form-shut/get-settings' )->execute( array() )['values'] ) );
fx_reset();

add_filter( 'wp_sockets_abilities_enabled', '__return_false' );
$off = Abilities::can( 'fx-basic' );
check( 'filter switches a page off', is_wp_error( $off ) && 'wp_sockets_abilities_disabled' === $off->get_error_code() );
remove_filter( 'wp_sockets_abilities_enabled', '__return_false' );

wp_sockets_register_page( 'fx-late', array( 'page_title' => 'Late', 'menu_title' => 'Late', 'abilities' => true, 'sockets' => array() ) );
check( 'a page registered too late is reported', 1 === count( preg_grep( '/fx-late/', $reported ) ) && ! wp_has_ability( 'fx-late/get-settings' ) );

fx_user( 'editor' );
check( 'editor refused', false === Abilities::can( 'fx-basic' ) && is_wp_error( $get->execute( array() ) ) );
update_option( 'fx_legacy_enabled', '1' );
check( 'page capability alone is not enough', false === Abilities::can( 'fx-legacy' ) );
finish();
