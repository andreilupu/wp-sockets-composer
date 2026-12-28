<?php
/**
 * Behaviour of the package before abilities were added.
 *
 * @package WPSockets\Core
 */

require __DIR__ . '/lib.php';
fx_reset();
$registered = get_registered_settings();
check( 'fx-off setting is registered under its slug', isset( $registered['fx-off'] ) );
check( 'fx-basic setting is registered under its id', isset( $registered['fx_basic_settings'] ) );
check( 'fx-basic setting is shown in REST', ! empty( $registered['fx_basic_settings']['show_in_rest'] ) );
check( 'setting is not exposed to core settings abilities', empty( $registered['fx_basic_settings']['show_in_abilities'] ) );
finish();
