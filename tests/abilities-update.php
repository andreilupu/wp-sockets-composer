<?php
/**
 * The update ability and the change history.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';

use WPSockets\Core\{Abilities, History};
use function WPSockets\Core\wp_sockets_register_page;

/**
 * Whether a result is an error with one of these codes.
 *
 * @param mixed  $result Result.
 * @param string ...$codes Accepted codes.
 * @return bool
 */
function fx_code( $result, string ...$codes ): bool {
	return is_wp_error( $result ) && in_array( $result->get_error_code(), $codes, true );
}

// Two pages sharing one option, registered before anything asks for abilities.
$page = function ( $slug, $prefix, $sockets ) {
	wp_sockets_register_page( $slug, array( 'page_title' => $slug, 'menu_title' => $slug, 'id' => 'fx_pair', 'sockets' => $sockets, 'abilities' => array( 'prefix' => $prefix ) ) );
};
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
$page(
	'fx-pair-a',
	'a',
	array(
		array(
			'id'                => 'flag',
			'type'              => 'checkbox',
			'sanitize_callback' => function ( $value ) {
				return $value ? 'yes' : 'no';
			},
			'prepare_callback'  => function ( $stored ) {
				return 'yes' === $stored;
			},
		),
		array(
			'id'                => 'code',
			'type'              => 'text',
			'sanitize_callback' => function ( $value ) {
				if ( 'bad' === $value ) {
					return new WP_Error( 'fx_bad', 'Bad code.' );
				}
				return 'none' === $value ? null : $value;
			},
		),
	)
);
$page( 'fx-pair-b', 'b', array( array( 'id' => 'other', 'type' => 'text' ) ) );

fx_reset();
fx_seed( 'fx_basic_settings', array( 'title' => 'T', 'license_key' => 'LK', 'legacy_key' => 'keep', 'blob' => 'raw' ) );
$up  = wp_get_ability( 'fx-basic-settings/update-settings' );
$ann = $up->get_meta_item( 'annotations' );
check( 'update is destructive and not idempotent', true === $ann['destructive'] && false === $ann['idempotent'] && false === $ann['readonly'] );
$r = $up->execute( array( 'values' => array( 'title' => 'New', 'count' => 7 ) ) );
check( 'returns changed, previous and values', ! is_wp_error( $r ) && array( 'title', 'count' ) === $r['changed'] && array( 'title' => 'T', 'count' => 3 ) === $r['previous'] && 'New' === $r['values']['title'] );
$o = get_option( 'fx_basic_settings' );
check( 'partial change keeps everything else', array( 'title' => 'New', 'license_key' => 'LK', 'legacy_key' => 'keep', 'blob' => 'raw', 'count' => 7 ) === $o );
$h = get_option( 'fx_basic_settings_wp_sockets_history' );
check(
	'entry records time, user, ability and both values',
	is_array( $h ) && 1 === count( $h )
	&& abs( time() - $h[0]['time'] ) < 60 && get_current_user_id() === $h[0]['user'] && 'update' === $h[0]['ability']
	&& array( 'title' => array( 'before' => 'T', 'after' => 'New' ), 'count' => array( 'before' => 3, 'after' => 7 ) ) === $h[0]['changes']
	&& array() === $h[0]['secrets']
);
wp_cache_flush();
global $wpdb;
$autoload = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'fx_basic_settings_wp_sockets_history'" );
check( 'history is not autoloaded', in_array( $autoload, array( 'off', 'no' ), true ) );

$e = $up->execute( array( 'values' => array( 'title' => 'Again', 'count' => 99 ) ) );
check( 'one invalid value saves nothing', fx_code( $e, 'wp_sockets_invalid_value', 'ability_invalid_input' ) && $o === get_option( 'fx_basic_settings' ) );
$e = $up->execute( array( 'values' => array( 'title' => str_repeat( 'x', 21 ) ) ) );
check( 'too long a text refused', fx_code( $e, 'wp_sockets_invalid_value', 'ability_invalid_input' ) );
$e = $up->execute( array( 'values' => array( 'title' => 'Again', 'license_key' => 'x' ) ) );
check( 'excluded field refused, not ignored', fx_code( $e, 'wp_sockets_field_excluded' ) && 403 === $e->get_error_data()['status'] && $o === get_option( 'fx_basic_settings' ) );
check( 'field of an excluded group refused', fx_code( $up->execute( array( 'values' => array( 'wipe' => true ) ) ), 'wp_sockets_field_excluded' ) );
$e = $up->execute( array( 'values' => array( 'nope' => 1 ) ) );
check( 'unknown field refused', fx_code( $e, 'wp_sockets_field_unknown' ) && 400 === $e->get_error_data()['status'] );
check( 'schema-less field is unknown', fx_code( $up->execute( array( 'values' => array( 'blob' => 'x' ) ) ), 'wp_sockets_field_unknown' ) );
check( 'empty values refused', fx_code( $up->execute( array( 'values' => array() ) ), 'ability_invalid_input' ) );
$e = Abilities::apply( 'fx-basic', array( 'count' => '99' ), 'update' );
check( 'callback names the field and reason', fx_code( $e, 'wp_sockets_invalid_value' ) && 'count' === $e->get_error_data()['field'] && '' !== $e->get_error_data()['reason'] );

$r = $up->execute( array( 'values' => array( 'api_key' => 'S3' ) ) );
check( 'secret written but never returned', ! is_wp_error( $r ) && 'S3' === get_option( 'fx_basic_settings' )['api_key'] && array( 'api_key' ) === $r['changed'] && ! array_key_exists( 'api_key', $r['values'] ) && ! array_key_exists( 'api_key', $r['previous'] ) );
$h = get_option( 'fx_basic_settings_wp_sockets_history' );
check( 'two entries, secret recorded by id only', 2 === count( $h ) && array( 'api_key' ) === end( $h )['secrets'] && array() === end( $h )['changes'] && false === strpos( wp_json_encode( $h ), 'S3' ) );
$before = count( $h );
$r      = $up->execute( array( 'values' => array( 'title' => 'New' ) ) );
check( 'no-op change records nothing', ! is_wp_error( $r ) && array() === $r['changed'] && array() === $r['previous'] && $before === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
// Whether the value was already stored must not show: that would let a caller test guesses.
$r = $up->execute( array( 'values' => array( 'api_key' => 'S3' ) ) );
check( 'a secret written with its stored value still counts as changed', ! is_wp_error( $r ) && array( 'api_key' ) === $r['changed'] && $before + 1 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
for ( $i = 0; $i < 12; $i++ ) {
	$up->execute( array( 'values' => array( 'notes' => "n$i" ) ) );
}
check( 'history capped at 10', 10 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
check( 'latest is the newest entry', 'n11' === History::latest( 'fx_basic_settings', 'fx-basic' )['changes']['notes']['after'] );
History::pop( 'fx_basic_settings', 'fx-basic' );
check( 'pop removes the newest entry', 'n10' === History::latest( 'fx_basic_settings', 'fx-basic' )['changes']['notes']['after'] && 9 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );

$limit = function () {
	return 2;
};
add_filter( 'wp_sockets_history_limit', $limit );
History::push( 'fx_basic_settings', array( 'page' => 'fx-basic', 'changes' => array() ) );
check( 'limit is filterable', 2 === count( get_option( 'fx_basic_settings_wp_sockets_history' ) ) );
remove_filter( 'wp_sockets_history_limit', $limit );
add_filter( 'wp_sockets_history_limit', '__return_zero' );
History::push( 'fx_basic_settings', array( 'page' => 'fx-basic', 'changes' => array() ) );
check( 'a limit of zero keeps nothing', array() === get_option( 'fx_basic_settings_wp_sockets_history' ) );
remove_filter( 'wp_sockets_history_limit', '__return_zero' );

update_option( 'fx_basic_settings_wp_sockets_history', 'broken', false );
check( 'unreadable history reads as empty', null === History::latest( 'fx_basic_settings', 'fx-basic' ) );
$mine = array(
	'page'    => 'fx-basic',
	'changes' => array(),
);
update_option( 'fx_basic_settings_wp_sockets_history', array( $mine, 'junk', array( 'page' => 'fx-basic' ) ), false );
check( 'unreadable entries are skipped', $mine === History::latest( 'fx_basic_settings', 'fx-basic' ) );
$unowned = array( array( 'changes' => array() ), array( 'page' => 7, 'changes' => array() ) );
update_option( 'fx_basic_settings_wp_sockets_history', array_merge( array( $mine ), $unowned ), false );
check( 'entries without a page are skipped', $mine === History::latest( 'fx_basic_settings', 'fx-basic' ) );
History::pop( 'fx_basic_settings', 'fx-basic' );
check( 'pop leaves entries without a page', $unowned === get_option( 'fx_basic_settings_wp_sockets_history' ) );

fx_seed( 'fx_basic_settings', array( 'count' => 5 ) );
$r = $up->execute( array( 'values' => array( 'count' => 5 ) ) );
check( 'an unchanged number is no change', ! is_wp_error( $r ) && array() === $r['changed'] && 5 === get_option( 'fx_basic_settings' )['count'] );
$r = $up->execute( array( 'values' => array( 'rows' => array( array( 'name' => 'a', 'qty' => 1 ) ) ) ) );
check( 'repeater replaced whole', ! is_wp_error( $r ) && array( array( 'name' => 'a', 'qty' => 1 ) ) === $r['values']['rows'] );
$e = $up->execute( array( 'values' => array( 'rows' => array( 'x' ) ) ) );
check( 'malformed repeater row refused', fx_code( $e, 'wp_sockets_invalid_value', 'ability_invalid_input' ) );
$e = $up->execute( array( 'values' => array( 'rows' => array( array( 'name' => 'a', 'extra' => 1 ) ) ) ) );
check( 'unknown row key refused, not dropped', fx_code( $e, 'wp_sockets_invalid_value', 'ability_invalid_input' ) );
$e = Abilities::apply( 'fx-basic', array( 'rows' => array( array( 'name' => 'a', 'extra' => 1 ) ) ), 'update' );
check( 'the package refuses it too, not only core', fx_code( $e, 'wp_sockets_invalid_value' ) && 'rows' === $e->get_error_data()['field'] );

fx_seed( 'fx_basic_settings', 'corrupted' );
$r = $up->execute( array( 'values' => array( 'title' => ' <b>Clean</b> ' ) ) );
check( 'non-array option counts as empty and text is stored cleaned', ! is_wp_error( $r ) && array( 'title' => 'Clean' ) === get_option( 'fx_basic_settings' ) );
check( 'cleaned text is reported as stored', ! is_wp_error( $r ) && 'Clean' === $r['values']['title'] && array( 'title' ) === $r['changed'] );

$r = $up->execute( array( 'values' => array( 'notes' => "<p>one</p>\ntwo%20 < three", 'rows' => array( array( 'name' => ' <b>n</b> ', 'qty' => 1 ) ) ) ) );
check( 'a textarea and text in a row are cleaned', ! is_wp_error( $r ) && "one\ntwo &lt; three" === $r['values']['notes'] && array( array( 'name' => 'n', 'qty' => 1 ) ) === $r['values']['rows'] && $r['values']['notes'] === get_option( 'fx_basic_settings' )['notes'] );
$r = $up->execute( array( 'values' => array( 'title' => '<i>Clean</i>' ) ) );
check( 'text that is stored already once cleaned is no change', ! is_wp_error( $r ) && array() === $r['changed'] );
$up->execute( array( 'values' => array( 'count' => 5, 'mode' => 'b' ) ) );
$r = $up->execute( array( 'values' => array( 'count' => null, 'mode' => '' ) ) );
check( 'a number and a select with defaults can be cleared', ! is_wp_error( $r ) && null === $r['values']['count'] && '' === $r['values']['mode'] && array( 'count', 'mode' ) === $r['changed'] );

// A repeater with a secret child is write-only as a whole.
$vault = wp_get_ability( 'fx-bare/update-settings' );
$r     = $vault->execute( array( 'values' => array( 'vault' => array( array( 'token' => 'TOPSECRET' ) ) ) ) );
check( 'secret repeater written', ! is_wp_error( $r ) && array( array( 'token' => 'TOPSECRET' ) ) === get_option( 'fx_bare' )['vault'] && array( 'vault' ) === $r['changed'] );
check( 'secret repeater not returned', ! is_wp_error( $r ) && ! array_key_exists( 'vault', $r['values'] ) && ! array_key_exists( 'vault', $r['previous'] ) );
$vault->execute( array( 'values' => array( 'vault' => array( array( 'token' => 'NEWSECRET' ) ) ) ) );
$json = wp_json_encode( get_option( 'fx_bare_wp_sockets_history' ) );
check( 'no row content of a secret repeater in history', false === strpos( $json, 'SECRET' ) && false === strpos( $json, 'token' ) && array( 'vault' ) === History::latest( 'fx_bare', 'fx-bare' )['secrets'] );

// Custom sanitizers, and two pages sharing one option.
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
fx_seed( 'fx_pair', array( 'other' => ' raw ' ) );
$r = Abilities::apply( 'fx-pair-a', array( 'flag' => true ), 'update' );
check( 'custom stored shape written, schema form returned', ! is_wp_error( $r ) && array( 'other' => ' raw ', 'flag' => 'yes' ) === get_option( 'fx_pair' ) && true === $r['values']['flag'] && array( 'flag' => false ) === $r['previous'] );
$e = Abilities::apply( 'fx-pair-a', array( 'flag' => false, 'code' => 'bad' ), 'update' );
check( 'sanitizer error saves nothing', fx_code( $e, 'wp_sockets_invalid_value' ) && 'code' === $e->get_error_data()['field'] && 'Bad code.' === $e->get_error_data()['reason'] && 'yes' === get_option( 'fx_pair' )['flag'] );
$e = Abilities::apply( 'fx-pair-a', array( 'code' => 'none' ), 'update' );
check( 'sanitizer null saves nothing', fx_code( $e, 'wp_sockets_invalid_value' ) && ! isset( get_option( 'fx_pair' )['code'] ) );
check( "another page's field is unknown", fx_code( Abilities::apply( 'fx-pair-a', array( 'other' => 'x' ), 'update' ), 'wp_sockets_field_unknown' ) );
$r = Abilities::apply( 'fx-pair-b', array( 'other' => 'set' ), 'reset' );
check( 'shared option keeps one history', ! is_wp_error( $r ) && array( 'other' => 'set', 'flag' => 'yes' ) === get_option( 'fx_pair' ) && 2 === count( get_option( 'fx_pair_wp_sockets_history' ) ) && 'reset' === History::latest( 'fx_pair', 'fx-pair-b' )['ability'] );

delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
$a = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'code' => 'one' ) ) );
$b = wp_get_ability( 'fx-pair/b-update-settings' )->execute( array( 'values' => array( 'other' => 'two' ) ) );
$x = History::latest( 'fx_pair', 'fx-pair-a' );
$y = History::latest( 'fx_pair', 'fx-pair-b' );
check( 'each page sees its own newest entry', ! is_wp_error( $a ) && ! is_wp_error( $b ) && 'fx-pair-a' === ( $x['page'] ?? '' ) && array( 'code' ) === array_keys( $x['changes'] ) && 'fx-pair-b' === ( $y['page'] ?? '' ) && array( 'other' ) === array_keys( $y['changes'] ) );
History::pop( 'fx_pair', 'fx-pair-a' );
check( "pop removes only that page's entry", null === History::latest( 'fx_pair', 'fx-pair-a' ) && $y === History::latest( 'fx_pair', 'fx-pair-b' ) && array( $y ) === get_option( 'fx_pair_wp_sockets_history' ) );
History::pop( 'fx_pair', 'fx-pair-a' );
check( 'pop with no entry of that page removes nothing', 1 === count( get_option( 'fx_pair_wp_sockets_history' ) ) );

// The limit is per page: a busy page does not push out the entries of another.
$push  = function ( $slug, $n ) {
	History::push( 'fx_pair', array( 'page' => $slug, 'changes' => array( 'n' => $n ) ) );
};
$count = function () {
	return array_count_values( array_column( get_option( 'fx_pair_wp_sockets_history' ), 'page' ) );
};
delete_option( 'fx_pair_wp_sockets_history' );
$push( 'fx-pair-b', 0 );
for ( $i = 0; $i < 12; $i++ ) {
	$push( 'fx-pair-a', $i );
}
$list = get_option( 'fx_pair_wp_sockets_history' );
check( 'each page keeps its own newest entries', array( 'fx-pair-b' => 1, 'fx-pair-a' => 10 ) === $count() && 2 === $list[1]['changes']['n'] && 11 === end( $list )['changes']['n'] );
$seen  = array();
$limit = function ( $max, $option, $slug = null ) use ( &$seen ) {
	$seen = array( $max, $option, $slug );
	return 'fx-pair-a' === $slug ? 1 : $max;
};
add_filter( 'wp_sockets_history_limit', $limit, 10, 3 );
$push( 'fx-pair-a', 12 );
check( 'the limit filter gets the page', array( 10, 'fx_pair', 'fx-pair-a' ) === $seen && array( 'fx-pair-b' => 1, 'fx-pair-a' => 1 ) === $count() );
remove_filter( 'wp_sockets_history_limit', $limit, 10 );
add_filter( 'wp_sockets_history_limit', '__return_zero' );
$push( 'fx-pair-a', 13 );
check( "a limit of zero leaves the other page's entries", array( 'fx-pair-b' => 1 ) === $count() );
remove_filter( 'wp_sockets_history_limit', '__return_zero' );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
// A sanitizer's own error, whatever its data, comes out as ours.
$own = function ( $id, $data ) {
	return array(
		'id'                => $id,
		'type'              => 'text',
		'sanitize_callback' => function () use ( $data ) {
			return new WP_Error( 'fx_own', 'Own.', $data );
		},
	);
};
$junk = array(
	'id'                => 'junk',
	'type'              => 'repeater',
	'children'          => array( array( 'id' => 'name', 'type' => 'text' ) ),
	'sanitize_callback' => function () {
		return 'garbage';
	},
);
wp_sockets_register_page(
	'fx-odd',
	array(
		'page_title' => 'Odd',
		'menu_title' => 'Odd',
		'id'         => 'fx_odd',
		'sockets'    => array(
			$own( 'keyed', array( 'reason' => 'x' ) ),
			$own( 'object', (object) array( 'reason' => 'x' ) ),
			array(
				'id'                => 'mute',
				'type'              => 'text',
				'sanitize_callback' => function () {
					return new WP_Error( 'x', null );
				},
			),
			array(
				'id'       => 'list',
				'type'     => 'repeater',
				'children' => array( $own( 'cell', null ) ),
			),
			$junk,
			array( 'id' => 'plain', 'type' => 'text' ),
			array( 'id' => 'size', 'type' => 'number', 'max' => 10 ),
		),
	)
);
$kept = array(
	'junk'  => array( array( 'name' => 'kept' ) ),
	'plain' => 'kept',
);
fx_seed( 'fx_odd', $kept );
delete_option( 'fx_odd_wp_sockets_history' );
$refused = function ( array $values, string $field ) use ( $kept ) {
	try {
		$e = Abilities::apply( 'fx-odd', $values, 'update' );
	} catch ( Throwable $thrown ) {
		return false;
	}
	$data = fx_code( $e, 'wp_sockets_invalid_value' ) ? $e->get_error_data() : array();
	return 400 === ( $data['status'] ?? null ) && $field === ( $data['field'] ?? null ) && get_option( 'fx_odd' ) === $kept;
};
check( "a sanitizer's error with a reason in its data is wrapped", $refused( array( 'keyed' => 'v' ), 'keyed' ) );
check( "a sanitizer's error with object data is wrapped", $refused( array( 'object' => 'v' ), 'object' ) );
check( 'an error without a message is wrapped', $refused( array( 'mute' => 'v' ), 'mute' ) );
check( 'a row rejection names the repeater', $refused( array( 'list' => array( array( 'cell' => 'v' ) ) ), 'list' ) );
$e = Abilities::apply( 'fx-odd', array( 'list' => array( array( 'cell' => 'v' ) ) ), 'update' );
check( 'and the row and message', fx_code( $e, 'wp_sockets_invalid_value' ) && 'Row 1: Own.' === $e->get_error_data()['reason'] );
check( "a repeater sanitizer's result is checked", $refused( array( 'junk' => array( array( 'name' => 'new' ) ) ), 'junk' ) );
check( 'apply saves nothing when one of two values is invalid', $refused( array( 'plain' => 'new', 'size' => 99 ), 'size' ) && array() === get_option( 'fx_odd_wp_sockets_history', array() ) );
delete_option( 'fx_odd' );
finish();
