<?php
/**
 * The abilities over their REST routes.
 *
 * @package WPSockets
 */

require __DIR__ . '/lib.php';

use function WPSockets\V0_2_0_alpha_1_dev\wp_sockets_register_page;

/**
 * Send a request through the REST server.
 *
 * @param string     $method Request method.
 * @param string     $route  Route under /wp-abilities/v1/abilities.
 * @param array|null $params Query parameters for GET and DELETE, else the JSON body.
 * @return array Status and body.
 */
function fx_rest( string $method, string $route, ?array $params = null ): array {
	$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities' . $route );

	if ( null !== $params ) {
		if ( 'POST' === $method ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		} else {
			$request->set_query_params( $params );
		}
	}

	$response = rest_do_request( $request );

	// As the client would see it: objects and arrays after a trip through JSON.
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
}

/**
 * Whether a response is an error with this status and code.
 *
 * @param array  $response Response from fx_rest().
 * @param int    $status   Expected status.
 * @param string $code     Expected code.
 * @return bool
 */
function fx_error( array $response, int $status, string $code ): bool {
	return $status === $response[0] && $code === ( $response[1]['code'] ?? null );
}

// An address is checked by the package only: its schema is a plain string, so core lets any through.
wp_sockets_register_page(
	'fx-rest',
	array(
		'page_title' => 'fx-rest',
		'menu_title' => 'fx-rest',
		'id'         => 'fx_rest',
		'abilities'  => true,
		'sockets'    => array(
			array(
				'id'       => 'form',
				'type'     => 'dataform',
				'children' => array(
					array(
						'id'   => 'mail',
						'type' => 'email',
					),
				),
			),
		),
	)
);

fx_reset();
// Abilities register once, on the first use below: fx-legacy has to be on by then.
update_option( 'fx_legacy_enabled', '1' );

$get    = '/fx-basic-settings/get-settings/run';
$update = '/fx-basic-settings/update-settings/run';
$undo   = '/fx-basic-settings/undo-settings-change/run';
$reset  = '/fx-basic-settings/reset-settings/run';

list( $status, $body ) = fx_rest( 'GET', '', array( 'per_page' => 100 ) );
check( 'listed over REST', 200 === $status && in_array( 'fx-basic-settings/get-settings', array_column( $body, 'name' ), true ) );

list( $status, $body ) = fx_rest( 'GET', $get );
check( 'get runs over GET', 200 === $status && 'Hello' === $body['values']['title'] );
list( $status, $body ) = fx_rest( 'GET', $get, array( 'input' => array( 'fields' => array( 'count' ) ) ) );
check( 'get takes its input over GET', 200 === $status && array( 'count' => 3 ) === $body['values'] );
list( $status, $body ) = fx_rest( 'GET', '/fx-basic-settings/describe-settings/run' );
check( 'describe runs over GET', 200 === $status && 'fx-basic' === $body['page']['slug'] );

check( 'undo with no history is a 409', fx_error( fx_rest( 'POST', $undo ), 409, 'wp_sockets_nothing_to_undo' ) );

list( $status, $body ) = fx_rest( 'POST', $update, array( 'input' => array( 'values' => array( 'title' => 'Over REST' ) ) ) );
check( 'update runs over POST', 200 === $status && array( 'title' ) === $body['changed'] && 'Over REST' === get_option( 'fx_basic_settings' )['title'] );

$input = array( 'input' => array( 'values' => array( 'title' => 'No' ) ) );
list( $on_get )    = fx_rest( 'GET', $update, $input );
list( $on_delete ) = fx_rest( 'DELETE', $update, $input );
check( 'update refuses GET and DELETE', 405 === $on_get && 405 === $on_delete );

$response = fx_rest( 'POST', '/fx-rest/update-settings/run', array( 'input' => array( 'values' => array( 'mail' => 'not an address' ) ) ) );
check( 'invalid value is a 400 naming the field', fx_error( $response, 400, 'wp_sockets_invalid_value' ) && 'mail' === $response[1]['data']['field'] && false === get_option( 'fx_rest' ) );
$response = fx_rest( 'POST', $update, array( 'input' => array( 'values' => array( 'count' => 99 ) ) ) );
check( 'a value outside the schema is refused by core', fx_error( $response, 400, 'ability_invalid_input' ) );
$response = fx_rest( 'POST', $update, array( 'input' => array( 'values' => array( 'license_key' => 'x' ) ) ) );
check( 'excluded field is a 403', fx_error( $response, 403, 'wp_sockets_field_excluded' ) );
$response = fx_rest( 'POST', $update, array( 'input' => array( 'values' => array( 'nope' => 'x' ) ) ) );
check( 'unknown field is a 400', fx_error( $response, 400, 'wp_sockets_field_unknown' ) );
check( 'refused updates store nothing', array( 'title' => 'Over REST' ) === get_option( 'fx_basic_settings' ) );

list( $status, $body ) = fx_rest( 'POST', $undo );
check( 'undo runs over POST', 200 === $status && array( 'title' ) === $body['restored'] && 'Hello' === $body['values']['title'] );

fx_rest( 'POST', $update, array( 'input' => array( 'values' => array( 'count' => 8 ) ) ) );
list( $status, $body ) = fx_rest( 'POST', $reset, array( 'input' => array( 'fields' => array( 'count' ) ) ) );
check( 'reset runs over POST', 200 === $status && array( 'count' ) === $body['changed'] && 3 === $body['values']['count'] );

$stored = get_option( 'fx_basic_settings' );
foreach ( array( 'contributor', 'logged out' ) as $who ) {
	if ( 'logged out' === $who ) {
		wp_set_current_user( 0 );
		$expected = 401;
	} else {
		fx_user( $who );
		$expected = 403;
	}

	list( $read )  = fx_rest( 'GET', $get );
	list( $write ) = fx_rest( 'POST', $update, $input );
	list( $back )  = fx_rest( 'POST', $undo );
	list( $clear ) = fx_rest( 'POST', $reset );
	check( "$who: refused without manage_options", array_fill( 0, 4, $expected ) === array( $read, $write, $back, $clear ) );
	// The page's own capability, edit_posts, is not enough either.
	list( $legacy ) = fx_rest( 'GET', '/fx-legacy/get-settings/run' );
	check( "$who: the page capability alone is not enough", $expected === $legacy );
}
check( 'refused requests change nothing', get_option( 'fx_basic_settings' ) === $stored );

fx_user( 'administrator' );
list( $status ) = fx_rest( 'GET', '/fx-legacy/get-settings/run' );
check( 'switched on, fx-legacy runs', 200 === $status );
update_option( 'fx_legacy_enabled', '0' );
$result = wp_get_ability( 'fx-legacy/get-settings' )->execute( array() );
// Core puts its own code in place of ours here.
check( 'switched off mid-request refuses to run', is_wp_error( $result ) && 'ability_invalid_permissions' === $result->get_error_code() );
check( 'switched off is a 403 over REST', fx_error( fx_rest( 'GET', '/fx-legacy/get-settings/run' ), 403, 'wp_sockets_abilities_disabled' ) );

finish();
