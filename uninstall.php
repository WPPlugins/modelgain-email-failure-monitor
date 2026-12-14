<?php
/**
 * Uninstall handler for ModelGain Email Failure Monitor.
 *
 * Removes the outcome log option and the per-user "hide Pro card" flag.
 *
 * @package ModelGainEmailFailureMonitor
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'modelgain_efm_log' );
delete_option( 'modelgain_efm_format' );
delete_metadata( 'user', 0, 'modelgain_efm_pro_card_dismissed', '', true );
