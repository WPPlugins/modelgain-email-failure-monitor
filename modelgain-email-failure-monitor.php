<?php
/**
 * Plugin Name:       ModelGain Email Failure Monitor – Failed Email Log & Site Health Check
 * Plugin URI:        https://modelgain.com/products/email-failure-monitor/
 * Description:       See when WordPress fails to send email: wp_mail error log, failure counts, test email and Site Health check. Works with SMTP plugins that use wp_mail().
 * Version:           2.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            ModelGain
 * Author URI:        https://modelgain.com/
 * Text Domain:       modelgain-email-failure-monitor
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package ModelGainEmailFailureMonitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MODELGAIN_EFM_VERSION', '2.1.0' );
define( 'MODELGAIN_EFM_FILE', __FILE__ );

require_once __DIR__ . '/src/class-log-store.php';
require_once __DIR__ . '/src/class-mail-observer.php';
require_once __DIR__ . '/src/class-diagnosis.php';
require_once __DIR__ . '/src/class-coverage.php';
require_once __DIR__ . '/src/class-incident-handoff.php';
require_once __DIR__ . '/src/class-pro-notice.php';
require_once __DIR__ . '/src/class-admin-page.php';
require_once __DIR__ . '/src/class-site-health.php';
require_once __DIR__ . '/src/class-plugin.php';

// Observe outcomes as early as possible so mail sent during plugin loading is counted.
\ModelGain\WordPress\EmailFailureMonitor\Plugin::instance()->observe();

add_action(
	'plugins_loaded',
	static function (): void {
		\ModelGain\WordPress\EmailFailureMonitor\Plugin::instance()->register();
	}
);
