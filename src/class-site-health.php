<?php
/**
 * Site Health integration.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds recent wp_mail() failures to Tools → Site Health.
 */
final class Site_Health {
	public const TEST_ID = 'modelgain_efm_recent_failures';

	/**
	 * Outcome store.
	 *
	 * @var Log_Store
	 */
	private Log_Store $store;

	/**
	 * Constructor.
	 *
	 * @param Log_Store $store Outcome store.
	 */
	public function __construct( Log_Store $store ) {
		$this->store = $store;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_test' ) );
	}

	/**
	 * Add the direct Site Health test.
	 *
	 * @param array<string,mixed> $tests Registered tests.
	 * @return array<string,mixed>
	 */
	public function add_test( array $tests ): array {
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct'][ self::TEST_ID ] = array(
			'label' => __( 'Recent email send failures', 'modelgain-email-failure-monitor' ),
			'test'  => array( $this, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Run the test.
	 *
	 * @return array<string,mixed>
	 */
	public function run_test(): array {
		$now   = time();
		$data  = $this->store->get();
		$day   = $this->store->totals( 24, $now );
		$cause = array() !== $data['failures'] ? Diagnosis::classify( $data['failures'][0] ) : '';
		return self::result( $day['sent'], $day['failed'], $data['last_success'], $data['last_failure'], $cause );
	}

	/**
	 * Map observed outcomes to a Site Health result.
	 *
	 * @param int    $sent         Observed successes in 24 hours.
	 * @param int    $failed       Observed failures in 24 hours.
	 * @param int    $last_success Unix time of the last observed success.
	 * @param int    $last_failure Unix time of the last observed failure.
	 * @param string $cause        Likely cause of the most recent failure, or empty.
	 * @return array<string,mixed>
	 */
	public static function result( int $sent, int $failed, int $last_success, int $last_failure, string $cause = '' ): array {
		if ( $failed > 0 && $last_failure > $last_success ) {
			$status = 'critical';
			$label  = __( 'WordPress email is failing to send', 'modelgain-email-failure-monitor' );
			/* translators: %d: number of failed send attempts. */
			$text = sprintf( _n( '%d wp_mail() attempt failed in the last 24 hours and the most recent attempt failed. Password resets, orders and form notifications may not be sent.', '%d wp_mail() attempts failed in the last 24 hours and the most recent attempt failed. Password resets, orders and form notifications may not be sent.', $failed, 'modelgain-email-failure-monitor' ), $failed );
		} elseif ( $failed > 0 ) {
			$status = 'recommended';
			$label  = __( 'Some WordPress emails failed to send recently', 'modelgain-email-failure-monitor' );
			/* translators: 1: failed attempts, 2: successful attempts. */
			$text = sprintf( __( 'In the last 24 hours %1$d wp_mail() attempts failed and %2$d succeeded. Mail is sending again, but check the errors.', 'modelgain-email-failure-monitor' ), $failed, $sent );
		} else {
			$status = 'good';
			$label  = __( 'No email send failures observed in the last 24 hours', 'modelgain-email-failure-monitor' );
			$text   = __( 'A successful send means your mail server accepted the message. It does not prove the message reached the inbox.', 'modelgain-email-failure-monitor' );
		}

		$description = '<p>' . esc_html( $text ) . '</p>';
		if ( 'good' !== $status && '' !== $cause ) {
			$description .= '<p><strong>' . esc_html(
				sprintf(
					/* translators: %s: likely cause, for example "Mail login rejected". */
					__( 'Most likely cause: %s.', 'modelgain-email-failure-monitor' ),
					Diagnosis::label( $cause )
				)
			) . '</strong> ' . esc_html( Diagnosis::advice( $cause ) ) . '</p>';
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Email', 'modelgain-email-failure-monitor' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => sprintf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( admin_url( 'tools.php?page=' . Admin_Page::PAGE_SLUG ) ),
				esc_html__( 'Open Email Failure Monitor', 'modelgain-email-failure-monitor' )
			),
			'test'        => self::TEST_ID,
		);
	}
}
