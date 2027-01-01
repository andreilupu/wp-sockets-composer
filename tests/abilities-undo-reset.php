<?php
/**
 * The undo and reset abilities.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

use function WPSockets\V0_2_0_alpha_1_dev\wp_sockets_register_page;

/**
 * Whether a result is an error with this code.
 *
 * @param mixed  $result Result.
 * @param string $code   Expected code.
 * @return bool
 */
function fx_code( $result, string $code ): bool {
	return is_wp_error( $result ) && $code === $result->get_error_code();
}

// Two pages sharing one option, registered before anything asks for abilities.
$page = function ( $slug, $prefix, $sockets ) {
	wp_sockets_register_page( $slug, array( 'page_title' => $slug, 'menu_title' => $slug, 'id' => 'fx_pair', 'sockets' => $sockets, 'abilities' => array( 'prefix' => $prefix ) ) );
};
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
			'sanitize_callback' => 'strtoupper',
		),
		// Callbacks of its own: the stored shape is the plugin's business.
		array(
			'id'                => 'list',
			'type'              => 'repeater',
			'children'          => array(
				array(
					'id'   => 'name',
					'type' => 'text',
				),
			),
			'sanitize_callback' => function ( $rows ) {
				return $rows;
			},
			'prepare_callback'  => function ( $stored ) {
				return $stored;
			},
		),
		// Stored in a form that nothing turns back: it always reads as the default.
		array(
			'id'                => 'onoff',
			'type'              => 'checkbox',
			'sanitize_callback' => function ( $value ) {
				return $value ? 'yes' : 'no';
			},
		),
	)
);
$page( 'fx-pair-b', 'b', array( array( 'id' => 'other', 'type' => 'text' ), array( 'id' => 'short', 'type' => 'text', 'maxLength' => 5 ), array( 'id' => 'motto', 'type' => 'text', 'maxLength' => 5, 'default' => 'a < b' ) ) );

fx_reset();
$history = 'fx_basic_settings_wp_sockets_history';
$ns      = 'fx-basic-settings/';
$up      = wp_get_ability( $ns . 'update-settings' );
$undo    = wp_get_ability( $ns . 'undo-settings-change' );
$reset   = wp_get_ability( $ns . 'reset-settings' );

$e = $undo->execute( array() );
check( 'nothing to undo', fx_code( $e, 'wp_sockets_nothing_to_undo' ) && 409 === $e->get_error_data()['status'] );
$up->execute( array( 'values' => array( 'title' => 'One' ) ) );
$up->execute( array( 'values' => array( 'title' => 'Two', 'count' => 5 ) ) );
$r = $undo->execute( array() );
check( 'undo restores the latest change', ! is_wp_error( $r ) && array( 'title', 'count' ) === $r['restored'] && array() === $r['not_restored'] && 'One' === $r['values']['title'] && 3 === $r['values']['count'] );
check( 'undo removes its entry and adds none', 1 === count( get_option( $history ) ) );
$r = $undo->execute( array() );
check( 'second undo steps back again', ! is_wp_error( $r ) && 'Hello' === $r['values']['title'] && array() === get_option( $history ) );

$up->execute( array( 'values' => array( 'title' => 'Mine', 'count' => 4 ) ) );
$o          = get_option( 'fx_basic_settings' );
$o['title'] = 'Changed on screen';
fx_seed( 'fx_basic_settings', $o );
$e = $undo->execute( array() );
check( 'undo refuses after an outside change', fx_code( $e, 'wp_sockets_undo_conflict' ) && 409 === $e->get_error_data()['status'] && array( 'title' ) === $e->get_error_data()['fields'] );
check( 'refused undo keeps history and values', 1 === count( get_option( $history ) ) && $o === get_option( 'fx_basic_settings' ) );

fx_reset();
$up->execute( array( 'values' => array( 'title' => 'With key', 'api_key' => 'K2' ) ) );
$r = $undo->execute( array() );
check( 'secret reported as not restored', ! is_wp_error( $r ) && array( 'title' ) === $r['restored'] && array( 'api_key' ) === $r['not_restored'] && 'K2' === get_option( 'fx_basic_settings' )['api_key'] && ! array_key_exists( 'api_key', $r['values'] ) );
update_option( $history, 'garbage' );
check( 'corrupted history means nothing to undo', fx_code( $undo->execute( array() ), 'wp_sockets_nothing_to_undo' ) );

// A repeater is put back whole.
fx_reset();
$first = array( array( 'name' => 'a', 'qty' => 1 ), array( 'name' => 'b', 'qty' => null ) );
$up->execute( array( 'values' => array( 'rows' => $first ) ) );
$up->execute( array( 'values' => array( 'rows' => array( array( 'name' => 'c', 'qty' => 2 ) ) ) ) );
$r = $undo->execute( array() );
check( 'undo restores a repeater', ! is_wp_error( $r ) && array( 'rows' ) === $r['restored'] && $first === $r['values']['rows'] && $first === get_option( 'fx_basic_settings' )['rows'] );

// The settings screen sends the whole option.
$request         = new WP_REST_Request( 'POST', '/wp/v2/settings' );
$screen          = get_option( 'fx_basic_settings' );
$screen['rows']  = array( array( 'name' => 'on screen', 'qty' => 3 ) );
$screen['title'] = 'On screen';
$request->set_body_params( array( 'fx_basic_settings' => $screen ) );
$status = rest_do_request( $request )->get_status();
$e      = $undo->execute( array() );
check( 'undo refuses after a save from the settings screen', 200 === $status && fx_code( $e, 'wp_sockets_undo_conflict' ) && array( 'rows' ) === $e->get_error_data()['fields'] && $screen == get_option( 'fx_basic_settings' ) && 1 === count( get_option( $history ) ) );

// Another plugin can keep a write from happening, in whole or in part.
fx_reset();
$up->execute( array( 'values' => array( 'title' => 'Changed', 'count' => 5 ) ) );
$o     = get_option( 'fx_basic_settings' );
$h     = get_option( $history );
$block = function ( $value, $old ) {
	return $old;
};
add_filter( 'pre_update_option_fx_basic_settings', $block, 10, 2 );
$e = $undo->execute( array() );
remove_filter( 'pre_update_option_fx_basic_settings', $block, 10 );
check( 'an undo that was not written is an error and keeps its entry', fx_code( $e, 'wp_sockets_undo_failed' ) && 500 === $e->get_error_data()['status'] && array( 'title', 'count' ) === $e->get_error_data()['fields'] && $o === get_option( 'fx_basic_settings' ) && $h === get_option( $history ) );
$part = function ( $value ) {
	$value['title'] = 'Changed';
	return $value;
};
add_filter( 'pre_update_option_fx_basic_settings', $part );
$e = $undo->execute( array() );
remove_filter( 'pre_update_option_fx_basic_settings', $part );
check( 'an undo written in part is taken back', fx_code( $e, 'wp_sockets_undo_failed' ) && array( 'title' ) === $e->get_error_data()['fields'] && $o === get_option( 'fx_basic_settings' ) && $h === get_option( $history ) );
$r = $undo->execute( array() );
check( 'and works once writes do', ! is_wp_error( $r ) && 'Hello' === $r['values']['title'] );

// A before value that is no longer allowed, as after a select choice is removed.
fx_reset();
$up->execute( array( 'values' => array( 'title' => 'Kept', 'mode' => 'b' ) ) );
$h                                 = get_option( $history );
$h[0]['changes']['mode']['before'] = 'gone';
update_option( $history, $h );
$o = get_option( 'fx_basic_settings' );
$e = $undo->execute( array() );
check( 'an invalid before value fails the whole undo', fx_code( $e, 'wp_sockets_invalid_value' ) && 'mode' === $e->get_error_data()['field'] && $o === get_option( 'fx_basic_settings' ) && $h === get_option( $history ) );

// A field excluded since it was changed.
fx_reset();
fx_seed( 'fx_basic_settings', array( 'license_key' => 'LK' ) );
$up->execute( array( 'values' => array( 'title' => 'T' ) ) );
$h                                 = get_option( $history );
$h[0]['changes']['license_key'] = array(
	'before' => 'old',
	'after'  => 'other',
);
update_option( $history, $h );
$r = $undo->execute( array() );
check( 'undo never touches an excluded field', ! is_wp_error( $r ) && array( 'title' ) === $r['restored'] && array( 'license_key' ) === $r['not_restored'] && 'LK' === get_option( 'fx_basic_settings' )['license_key'] );

fx_reset();
fx_seed( 'fx_basic_settings', array( 'title' => 'X', 'count' => 9, 'license_key' => 'LK', 'wipe' => true, 'legacy_key' => 'keep' ) );
$r = $reset->execute( array( 'fields' => array( 'title' ) ) );
check( 'reset of one field', ! is_wp_error( $r ) && 'Hello' === $r['values']['title'] && 9 === $r['values']['count'] && array( 'title' => 'X' ) === $r['previous'] && array( 'title' ) === $r['changed'] );
check( 'reset is recorded as reset', 'reset' === get_option( $history )[0]['ability'] );
$r = $reset->execute( array() );
$o = get_option( 'fx_basic_settings' );
check( 'full reset returns visible fields to defaults', ! is_wp_error( $r ) && 3 === $r['values']['count'] && array( 'count' ) === $r['changed'] );
check( 'full reset leaves excluded and legacy data alone', 'LK' === $o['license_key'] && true === $o['wipe'] && 'keep' === $o['legacy_key'] );
$r = $reset->execute( array() );
check( 'reset with everything at its default records nothing', ! is_wp_error( $r ) && array() === $r['changed'] && 2 === count( get_option( $history ) ) );
$e = $reset->execute( array( 'fields' => array( 'title', 'license_key' ) ) );
check( 'reset of an excluded field refused', fx_code( $e, 'wp_sockets_field_excluded' ) );
check( 'reset of a field in an excluded group refused', fx_code( $reset->execute( array( 'fields' => array( 'wipe' ) ) ), 'wp_sockets_field_excluded' ) );
check( 'reset of an unknown field refused', fx_code( $reset->execute( array( 'fields' => array( 'nope' ) ) ), 'wp_sockets_field_unknown' ) );
check( 'reset of a schema-less field refused', fx_code( $reset->execute( array( 'fields' => array( 'blob' ) ) ), 'wp_sockets_field_unknown' ) );
$r = $undo->execute( array() );
check( 'reset can be undone', ! is_wp_error( $r ) && 9 === $r['values']['count'] );

fx_reset();
$up->execute( array( 'values' => array( 'api_key' => 'S3' ) ) );
$r = $reset->execute( array() );
check( 'full reset leaves a secret alone', ! is_wp_error( $r ) && array() === $r['changed'] && 'S3' === get_option( 'fx_basic_settings' )['api_key'] );
$r = $reset->execute( array( 'fields' => array( 'api_key' ) ) );
check( 'a secret is reset when named, without showing it', ! is_wp_error( $r ) && '' === get_option( 'fx_basic_settings' )['api_key'] && in_array( 'api_key', $r['changed'], true ) && ! array_key_exists( 'api_key', $r['values'] ) && ! array_key_exists( 'api_key', $r['previous'] ) );
$r = $undo->execute( array() );
check( 'a reset secret is not restored', ! is_wp_error( $r ) && in_array( 'api_key', $r['not_restored'], true ) && '' === get_option( 'fx_basic_settings' )['api_key'] );

// Stored values that read as the default are not rewritten, and defaults are not filled in.
fx_reset();
$raw = array( 'count' => '3', 'mode' => 'gone', 'enabled' => '0' );
fx_seed( 'fx_basic_settings', $raw );
$r = $reset->execute( array() );
check( 'full reset leaves what reads as the default', ! is_wp_error( $r ) && array() === $r['changed'] && $raw === get_option( 'fx_basic_settings' ) && false === get_option( $history ) );
$r = $reset->execute( array( 'fields' => array( 'mode', 'title' ) ) );
check( 'so does a reset by field', ! is_wp_error( $r ) && array() === $r['changed'] && $raw === get_option( 'fx_basic_settings' ) );
fx_seed( 'fx_basic_settings', $raw + array( 'title' => 'X' ) );
$r = $reset->execute( array() );
check( 'only what differs is reset', ! is_wp_error( $r ) && array( 'title' ) === $r['changed'] && $raw + array( 'title' => 'Hello' ) === get_option( 'fx_basic_settings' ) );
fx_reset();
$reset->execute( array() );
check( 'reset stores nothing on a fresh site', 'none' === get_option( 'fx_basic_settings', 'none' ) );

// A repeater with a secret child is write-only as a whole.
$bare = 'fx-bare/';
$rows = array( array( 'token' => 'TOPSECRET' ) );
wp_get_ability( $bare . 'update-settings' )->execute( array( 'values' => array( 'pick' => 'b', 'amount' => 2, 'vault' => $rows ) ) );
$r = wp_get_ability( $bare . 'undo-settings-change' )->execute( array() );
check( 'undo leaves a secret repeater as it is', ! is_wp_error( $r ) && array( 'pick', 'amount' ) === $r['restored'] && array( 'vault' ) === $r['not_restored'] && $rows === get_option( 'fx_bare' )['vault'] && ! array_key_exists( 'vault', $r['values'] ) );
check( 'undo restores an empty select and number', ! is_wp_error( $r ) && '' === $r['values']['pick'] && null === $r['values']['amount'] );
wp_get_ability( $bare . 'update-settings' )->execute( array( 'values' => array( 'pick' => 'b', 'amount' => 2 ) ) );
$r = wp_get_ability( $bare . 'reset-settings' )->execute( array() );
check( 'reset works without declared defaults', ! is_wp_error( $r ) && '' === $r['values']['pick'] && null === $r['values']['amount'] && $rows === get_option( 'fx_bare' )['vault'] );
$r = wp_get_ability( $bare . 'reset-settings' )->execute( array( 'fields' => array( 'vault' ) ) );
check( 'a secret repeater is reset when named', ! is_wp_error( $r ) && array( 'vault' ) === $r['changed'] && array() === get_option( 'fx_bare' )['vault'] );

// Row keys that no child declares: a custom socket may store them, and abilities never return them.
fx_reset();
$raw = array(
	array(
		'name'  => 'a',
		'qty'   => 1,
		'extra' => 'keep',
	),
);
fx_seed( 'fx_basic_settings', array( 'rows' => $raw ) );
$read = wp_get_ability( $ns . 'get-settings' )->execute( array() )['values']['rows'];
check( 'undeclared row keys are not returned', array( array( 'name' => 'a', 'qty' => 1 ) ) === $read );
$r = $up->execute( array( 'values' => array( 'rows' => $read ) ) );
check( 'writing back what was read keeps undeclared row keys', ! is_wp_error( $r ) && array() === $r['changed'] && $raw === get_option( 'fx_basic_settings' )['rows'] && false === get_option( $history ) );
$r = $up->execute( array( 'values' => array( 'rows' => array( array( 'qty' => 1, 'name' => 'a' ) ) ) ) );
check( 'the same rows with keys in another order are no change', ! is_wp_error( $r ) && array() === $r['changed'] && $raw === get_option( 'fx_basic_settings' )['rows'] );
$r = $up->execute( array( 'values' => array( 'rows' => array( array( 'name' => 'b', 'qty' => 2 ) ) ) ) );
check( 'a real change replaces the rows whole', ! is_wp_error( $r ) && array( 'rows' ) === $r['changed'] && array( array( 'name' => 'b', 'qty' => 2 ) ) === get_option( 'fx_basic_settings' )['rows'] );
$r = $undo->execute( array() );
check( 'undo brings back undeclared row keys', ! is_wp_error( $r ) && array( 'rows' ) === $r['restored'] && $read === $r['values']['rows'] && $raw === get_option( 'fx_basic_settings' )['rows'] );
// Only rows that are stored as they read are left alone.
$legacy = array(
	array(
		'name'  => 'a',
		'qty'   => '1',
		'extra' => 'keep',
	),
);
fx_seed( 'fx_basic_settings', array( 'rows' => $legacy ) );
$r = $up->execute( array( 'values' => array( 'rows' => $read ) ) );
check( 'rows stored in another spelling are left alone too', ! is_wp_error( $r ) && array() === $r['changed'] && $legacy === get_option( 'fx_basic_settings' )['rows'] );
fx_seed(
	'fx_basic_settings',
	array(
		'rows' => array(
			array(
				'name'  => 'a',
				'qty'   => 'many',
				'extra' => 'keep',
			),
		),
	)
);
$odd = get_option( 'fx_basic_settings' )['rows'];
$bad = wp_get_ability( $ns . 'get-settings' )->execute( array() )['values']['rows'];
$r   = $up->execute( array( 'values' => array( 'rows' => $bad ) ) );
check( 'rows holding a value that cannot be read are replaced by what was read', ! is_wp_error( $r ) && $bad === get_option( 'fx_basic_settings' )['rows'] );
check( 'rows stored anew are a change, though they read the same', ! is_wp_error( $r ) && array( 'rows' ) === $r['changed'] && $bad === $r['values']['rows'] && 1 === count( (array) get_option( $history ) ) );
$r = $undo->execute( array() );
check( 'and undo puts them back as they were stored', ! is_wp_error( $r ) && array( 'rows' ) === $r['restored'] && $odd === get_option( 'fx_basic_settings' )['rows'] );
fx_reset();

// A write is stored whatever the stored value reads as: reading falls back to the default.
fx_seed( 'fx_basic_settings', array( 'mode' => 'gone' ) );
$r = $up->execute( array( 'values' => array( 'mode' => 'a' ) ) );
check( 'a stored value that cannot be read is replaced by a write of the default', ! is_wp_error( $r ) && 'a' === $r['values']['mode'] && 'a' === get_option( 'fx_basic_settings' )['mode'] );
fx_reset();
$r = $up->execute( array( 'values' => array( 'title' => 'Hello' ) ) );
check( 'a default written on purpose is stored', ! is_wp_error( $r ) && array() === $r['changed'] && array( 'title' => 'Hello' ) === get_option( 'fx_basic_settings' ) && false === get_option( $history ) );
fx_reset();

// Two pages sharing one option.
wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'flag' => true ) ) );
wp_get_ability( 'fx-pair/b-update-settings' )->execute( array( 'values' => array( 'other' => 'two' ) ) );
$theirs = get_option( 'fx_pair_wp_sockets_history' )[1];
$r      = wp_get_ability( 'fx-pair/a-undo-settings-change' )->execute( array() );
check( "undo reverts only its page's change", ! is_wp_error( $r ) && array( 'flag' ) === $r['restored'] && array( 'flag' => 'no', 'other' => 'two' ) === get_option( 'fx_pair' ) );
check( "undo leaves the other page's entry alone", array( $theirs ) === get_option( 'fx_pair_wp_sockets_history' ) );
check( 'a page with no entry of its own has nothing to undo', fx_code( wp_get_ability( 'fx-pair/a-undo-settings-change' )->execute( array() ), 'wp_sockets_nothing_to_undo' ) );
// The sanitizer changes the old value on its way back: that is still a write.
fx_seed( 'fx_pair', array( 'code' => 'old' ) );
wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'code' => 'new' ) ) );
$r = wp_get_ability( 'fx-pair/a-undo-settings-change' )->execute( array() );
check( 'undo accepts what the sanitizer makes of the old value', ! is_wp_error( $r ) && array( 'code' ) === $r['restored'] && 'OLD' === get_option( 'fx_pair' )['code'] );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
// The sanitizer turns the old value into the current one: there is nothing left to write.
fx_seed( 'fx_pair', array( 'code' => 'abc' ) );
$r = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'code' => 'ABC' ) ) );
check( 'a change that only the sanitizer makes is recorded', ! is_wp_error( $r ) && array( 'code' ) === $r['changed'] );
$r = wp_get_ability( 'fx-pair/a-undo-settings-change' )->execute( array() );
check( 'undo is not stuck where the sanitizer maps the old value onto the current one', ! is_wp_error( $r ) && array( 'code' ) === $r['restored'] && array() === get_option( 'fx_pair_wp_sockets_history' ) );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
$kept = array(
	array(
		'name'  => 'a',
		'extra' => 'keep',
	),
);
fx_seed( 'fx_pair', array( 'list' => $kept ) );
$seen = wp_get_ability( 'fx-pair/a-get-settings' )->execute( array() )['values']['list'];
$r    = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'list' => $seen ) ) );
check( 'a repeater with callbacks of its own is always stored, and that is recorded', array( array( 'name' => 'a' ) ) === $seen && ! is_wp_error( $r ) && array( 'list' ) === $r['changed'] && $seen === get_option( 'fx_pair' )['list'] );
$r = wp_get_ability( 'fx-pair/a-undo-settings-change' )->execute( array() );
check( 'so undo brings its undeclared row keys back', ! is_wp_error( $r ) && array( 'list' ) === $r['restored'] && $kept === get_option( 'fx_pair' )['list'] );
$r = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'list' => $seen ) ) );
$r = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'list' => $seen ) ) );
check( 'storing the same rows again is no change', ! is_wp_error( $r ) && array() === $r['changed'] && 1 === count( (array) get_option( 'fx_pair_wp_sockets_history' ) ) );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );
$r = wp_get_ability( 'fx-pair/a-update-settings' )->execute( array( 'values' => array( 'onoff' => true ) ) );
check( 'a write is stored where its stored form cannot be read back', ! is_wp_error( $r ) && 'yes' === ( get_option( 'fx_pair' )['onoff'] ?? null ) );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );

// Text at its length limit goes through every write as it is.
fx_seed( 'fx_pair', array( 'motto' => 'Mine' ) );
$b_up = wp_get_ability( 'fx-pair/b-update-settings' );
$r    = $b_up->execute( array( 'values' => array( 'short' => 'a < b' ) ) );
check( 'an ability stores text at its length limit as sent', ! is_wp_error( $r ) && 'a < b' === $r['values']['short'] && 'a < b' === get_option( 'fx_pair' )['short'] );
$b_up->execute( array( 'values' => array( 'short' => 'next' ) ) );
$r = wp_get_ability( 'fx-pair/b-undo-settings-change' )->execute( array() );
check( 'undo puts such text back', ! is_wp_error( $r ) && array( 'short' ) === $r['restored'] && 'a < b' === get_option( 'fx_pair' )['short'] );
$r = wp_get_ability( 'fx-pair/b-reset-settings' )->execute( array( 'fields' => array( 'motto' ) ) );
check( 'reset stores such a default', ! is_wp_error( $r ) && array( 'motto' ) === $r['changed'] && 'a < b' === get_option( 'fx_pair' )['motto'] );
delete_option( 'fx_pair' );
delete_option( 'fx_pair_wp_sockets_history' );

foreach ( array( $undo, $reset ) as $a ) {
	$ann = $a->get_meta_item( 'annotations' );
	check( $a->get_name() . ' is destructive, not idempotent', true === $ann['destructive'] && false === $ann['idempotent'] );
}
finish();
