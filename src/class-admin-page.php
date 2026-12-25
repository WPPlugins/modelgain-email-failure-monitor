<?php
/**
 * Tools → Email Failure Monitor screen.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the dashboard and handles the test email and clear actions.
 */
final class Admin_Page {
	public const PAGE_SLUG               = 'modelgain-email-failure-monitor';
	private const TEST_ACTION            = 'modelgain_efm_send_test';
	private const CLEAR_ACTION           = 'modelgain_efm_clear';
	private const HANDOFF_ACTION         = 'modelgain_efm_download_handoff';
	private const HANDOFF_PREVIEW_ACTION = 'modelgain_efm_handoff_preview';
	private const RESULT_KEY             = 'modelgain_efm_test_result_';

	/**
	 * Outcome store.
	 *
	 * @var Log_Store
	 */
	private Log_Store $store;

	/**
	 * Coverage check.
	 *
	 * @var Coverage
	 */
	private Coverage $coverage;

	/**
	 * Pro information card.
	 *
	 * @var Pro_Notice
	 */
	private Pro_Notice $pro_notice;

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Log_Store  $store      Outcome store.
	 * @param Coverage   $coverage   Coverage check.
	 * @param Pro_Notice $pro_notice Pro card.
	 */
	public function __construct( Log_Store $store, Coverage $coverage, Pro_Notice $pro_notice ) {
		$this->store      = $store;
		$this->coverage   = $coverage;
		$this->pro_notice = $pro_notice;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( $this, 'handle_test' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'handle_clear' ) );
		add_action( 'admin_post_' . self::HANDOFF_ACTION, array( $this, 'handle_download_handoff' ) );
		add_action( 'wp_ajax_' . self::HANDOFF_PREVIEW_ACTION, array( $this, 'handle_handoff_preview' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MODELGAIN_EFM_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the Tools page.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_management_page(
			__( 'Email Failure Monitor', 'modelgain-email-failure-monitor' ),
			__( 'Email Failure Monitor', 'modelgain-email-failure-monitor' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
		if ( is_string( $hook ) ) {
			$this->hook_suffix = $hook;
		}
	}

	/**
	 * Add a Monitor link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ),
				esc_html__( 'Monitor', 'modelgain-email-failure-monitor' )
			)
		);
		return $links;
	}

	/**
	 * Load the page stylesheet.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'modelgain-efm-admin',
			plugins_url( 'assets/admin.css', MODELGAIN_EFM_FILE ),
			array(),
			MODELGAIN_EFM_VERSION
		);
		wp_enqueue_script(
			'modelgain-efm-admin',
			plugins_url( 'assets/admin.js', MODELGAIN_EFM_FILE ),
			array(),
			MODELGAIN_EFM_VERSION,
			true
		);
	}

	/**
	 * Send a test email to a validated address.
	 *
	 * @return void
	 */
	public function handle_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'modelgain-email-failure-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::TEST_ACTION );

		$to = isset( $_POST['modelgain_efm_to'] ) ? sanitize_email( wp_unslash( $_POST['modelgain_efm_to'] ) ) : '';
		if ( '' === $to || ! is_email( $to ) ) {
			$result = array(
				'ok'      => false,
				'message' => __( 'Enter a valid email address.', 'modelgain-email-failure-monitor' ),
			);
		} else {
			$error   = null;
			$capture = static function ( $wp_error ) use ( &$error ): void {
				$error = $wp_error;
			};
			add_action( 'wp_mail_failed', $capture, 20, 1 );
			$sent = wp_mail(
				$to,
				__( 'Test email from Email Failure Monitor', 'modelgain-email-failure-monitor' ),
				sprintf(
					/* translators: %s: site URL. */
					__( "This test was sent by the Email Failure Monitor plugin on %s.\n\nIf you received it, WordPress can hand mail to your mail server and the server delivered it to this inbox.", 'modelgain-email-failure-monitor' ),
					home_url( '/' )
				)
			);
			remove_action( 'wp_mail_failed', $capture, 20 );
			if ( $sent ) {
				$result = array(
					'ok'      => true,
					'message' => __( 'wp_mail() reported success. Check that inbox (and spam) to confirm the message arrived.', 'modelgain-email-failure-monitor' ),
				);
			} else {
				$result = array(
					'ok'      => false,
					'message' => self::test_failure_message( $error ),
				);
			}
		}
		set_transient( self::RESULT_KEY . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Text shown once after a failed test email. Holds only the controlled error
	 * type and SMTP status codes: the result is kept in a short-lived transient,
	 * which can be written to the database, and the mailer's own text can quote
	 * the subject, body or address.
	 *
	 * @param mixed $error Error passed to wp_mail_failed, if any.
	 * @return string
	 */
	public static function test_failure_message( $error ): string {
		if ( ! is_wp_error( $error ) ) {
			/* translators: %s: error type and SMTP status codes. */
			return sprintf( __( 'wp_mail() failed: %s', 'modelgain-email-failure-monitor' ), __( 'No error message was provided by the mailer.', 'modelgain-email-failure-monitor' ) );
		}
		/* translators: %s: error type and SMTP status codes. */
		return sprintf( __( 'wp_mail() failed: %s', 'modelgain-email-failure-monitor' ), Diagnosis::controlled( $error->get_error_message() ) ) . ' ' . Diagnosis::advice( Diagnosis::classify( Mail_Observer::entry( $error, time() ) ) );
	}

	/**
	 * Clear the stored outcomes.
	 *
	 * @return void
	 */
	public function handle_clear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'modelgain-email-failure-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CLEAR_ACTION );
		$this->store->clear();
		set_transient(
			self::RESULT_KEY . get_current_user_id(),
			array(
				'ok'      => true,
				'message' => __( 'The failure log and counters were cleared.', 'modelgain-email-failure-monitor' ),
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Download the sanitized incident handoff as a plain-text file.
	 *
	 * @return void
	 */
	public function handle_download_handoff(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'modelgain-email-failure-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::HANDOFF_ACTION );

		$include_attribution = isset( $_POST['modelgain_efm_include_attribution'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['modelgain_efm_include_attribution'] ) );
		$include_details     = isset( $_POST['modelgain_efm_include_details'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['modelgain_efm_include_details'] ) );
		$now                 = time();
		$report              = $this->build_handoff( $now, $include_attribution, $include_details );

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . Incident_Handoff::filename( $now ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $report; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text file attachment (Content-Type: text/plain; nosniff) built from controlled diagnostics, counts and translated labels.
		exit;
	}

	/**
	 * Return the exact incident handoff preview over authenticated same-origin admin-ajax
	 * when the user explicitly toggles optional technical details.
	 *
	 * Keeping opt-in technical slugs out of the initial page HTML ensures the default
	 * handoff markup contains only closed-schema categories and counts.
	 *
	 * @return void
	 */
	public function handle_handoff_preview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do this.', 'modelgain-email-failure-monitor' ) ),
				403
			);
		}
		if ( ! check_ajax_referer( self::HANDOFF_ACTION, '_wpnonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid security token.', 'modelgain-email-failure-monitor' ) ),
				403
			);
		}

		$include_attribution = isset( $_POST['modelgain_efm_include_attribution'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['modelgain_efm_include_attribution'] ) );
		$include_details     = isset( $_POST['modelgain_efm_include_details'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['modelgain_efm_include_details'] ) );
		$report              = $this->build_handoff( time(), $include_attribution, $include_details );

		wp_send_json_success( array( 'text' => $report ) );
	}

	/**
	 * Build the sanitized incident handoff summary for the current site state.
	 *
	 * @param int  $now                 Current Unix time.
	 * @param bool $include_attribution Whether to include the opt-in plugin link.
	 * @param bool $include_details     Whether to include opt-in major.minor versions and sanitized slugs.
	 * @return string
	 */
	private function build_handoff( int $now, bool $include_attribution = false, bool $include_details = false ): string {
		$data     = $this->store->get();
		$day      = $this->store->totals( 24, $now );
		$week     = $this->store->totals( Log_Store::HOURS_KEPT, $now );
		$coverage = $this->coverage->report();

		return Incident_Handoff::build(
			$data,
			$day,
			$week,
			$coverage,
			$now,
			(string) get_bloginfo( 'version' ),
			PHP_VERSION,
			$include_attribution,
			$include_details
		);
	}

	/**
	 * Format a timestamp in the site timezone, or a dash.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function when( int $time ): string {
		if ( $time <= 0 ) {
			return '—';
		}
		$format = get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' );
		return (string) wp_date( (string) $format, $time );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'modelgain-email-failure-monitor' ) );
		}
		$now      = time();
		$data     = $this->store->get();
		$day      = $this->store->totals( 24, $now );
		$week     = $this->store->totals( Log_Store::HOURS_KEPT, $now );
		$coverage = $this->coverage->report();
		$health   = Site_Health::result( $day['sent'], $day['failed'], $data['last_success'], $data['last_failure'] );
		$result   = get_transient( self::RESULT_KEY . get_current_user_id() );
		if ( false !== $result ) {
			delete_transient( self::RESULT_KEY . get_current_user_id() );
		}
		$admin_email = (string) get_option( 'admin_email', '' );
		$causes      = Diagnosis::summarize( $data['failures'], $now - Log_Store::HOURS_KEPT * HOUR_IN_SECONDS );
		$daily       = $this->store->daily( 7, $now );
		$peak        = 1;
		foreach ( $daily as $row ) {
			$peak = max( $peak, $row['sent'] + $row['failed'] );
		}
		$latest_cause = ( 'critical' === $health['status'] && array() !== $data['failures'] ) ? Diagnosis::classify( $data['failures'][0] ) : '';
		$handoff_text = Incident_Handoff::build(
			$data,
			$day,
			$week,
			$coverage,
			$now,
			'',
			'',
			false,
			false
		);
		?>
		<div class="wrap mgefm">
			<h1><?php echo esc_html__( 'Email Failure Monitor', 'modelgain-email-failure-monitor' ); ?></h1>
			<p class="mgefm-lead"><?php echo esc_html__( 'Counts every wp_mail() attempt this site observed and keeps the last 50 failures. Subjects, message bodies and full addresses are never stored.', 'modelgain-email-failure-monitor' ); ?></p>

			<?php if ( is_array( $result ) && isset( $result['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $result['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( (string) $result['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="mgefm-status mgefm-status--<?php echo esc_attr( (string) $health['status'] ); ?>">
				<strong><?php echo esc_html( (string) $health['label'] ); ?></strong>
				<?php if ( '' !== $latest_cause ) : ?>
					<p>
						<?php
						/* translators: %s: likely cause, for example "Mail login rejected". */
						echo esc_html( sprintf( __( 'Most likely cause: %s.', 'modelgain-email-failure-monitor' ), Diagnosis::label( $latest_cause ) ) );
						?>
						<?php echo esc_html( Diagnosis::advice( $latest_cause ) ); ?>
					</p>
				<?php elseif ( 0 === $data['last_success'] && 0 === $data['last_failure'] ) : ?>
					<p><?php echo esc_html__( 'No email has been sent since the monitor was activated. Send a test email below to check that this site can send.', 'modelgain-email-failure-monitor' ); ?></p>
				<?php endif; ?>
				<?php if ( 'good' !== $health['status'] ) : ?>
					<p class="mgefm-status-action"><a href="#mgefm-handoff"><?php echo esc_html__( 'Prepare safe incident handoff for host or developer', 'modelgain-email-failure-monitor' ); ?></a></p>
				<?php endif; ?>
			</div>

			<div class="mgefm-cards">
				<div class="mgefm-card"><span><?php echo esc_html__( 'Failed, last 24 hours', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $day['failed'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Sent, last 24 hours', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $day['sent'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Failed, last 7 days', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $week['failed'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Sent, last 7 days', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $week['sent'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Last successful send', 'modelgain-email-failure-monitor' ); ?></span><b class="mgefm-small"><?php echo esc_html( self::when( $data['last_success'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Last failure', 'modelgain-email-failure-monitor' ); ?></span><b class="mgefm-small"><?php echo esc_html( self::when( $data['last_failure'] ) ); ?></b></div>
			</div>

			<?php if ( array() !== $causes ) : ?>
				<h2><?php echo esc_html__( 'Likely causes, last 7 days', 'modelgain-email-failure-monitor' ); ?></h2>
				<div class="mgefm-causes">
					<?php foreach ( $causes as $group ) : ?>
						<section class="mgefm-cause mgefm-cause--<?php echo esc_attr( $group['cause'] ); ?>">
							<h3>
								<?php echo esc_html( Diagnosis::label( $group['cause'] ) ); ?>
								<span class="mgefm-count">
									<?php
									/* translators: %s: number of failures. */
									echo esc_html( sprintf( _n( '%s failure', '%s failures', $group['count'], 'modelgain-email-failure-monitor' ), number_format_i18n( $group['count'] ) ) );
									?>
								</span>
							</h3>
							<p><?php echo esc_html( Diagnosis::advice( $group['cause'] ) ); ?></p>
							<p class="mgefm-meta">
								<?php
								/* translators: %s: date and time. */
								echo esc_html( sprintf( __( 'Last seen %s', 'modelgain-email-failure-monitor' ), self::when( $group['last'] ) ) );
								if ( array() !== $group['sources'] ) {
									echo ' · ';
									/* translators: %s: comma-separated plugin, theme or core names. */
									echo esc_html( sprintf( __( 'Sent by %s', 'modelgain-email-failure-monitor' ), implode( ', ', array_map( array( Diagnosis::class, 'source_label' ), $group['sources'] ) ) ) );
								}
								?>
							</p>
							<?php if ( '' !== $group['example'] ) : ?>
								<p class="mgefm-example"><code><?php echo esc_html( $group['example'] ); ?></code></p>
							<?php endif; ?>
						</section>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h2><?php echo esc_html__( 'Last 7 days', 'modelgain-email-failure-monitor' ); ?></h2>
			<table class="widefat mgefm-days">
				<caption class="screen-reader-text"><?php echo esc_html__( 'Emails sent and failed per day', 'modelgain-email-failure-monitor' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php echo esc_html__( 'Day', 'modelgain-email-failure-monitor' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Sent', 'modelgain-email-failure-monitor' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Failed', 'modelgain-email-failure-monitor' ); ?></th>
					<th scope="col" aria-hidden="true"></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $daily as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( (string) wp_date( 'D j M', (int) strtotime( $row['date'] . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $row['sent'] ) ); ?></td>
						<td class="<?php echo $row['failed'] > 0 ? 'mgefm-bad' : ''; ?>"><?php echo esc_html( number_format_i18n( $row['failed'] ) ); ?></td>
						<td aria-hidden="true" class="mgefm-bar-cell">
							<span class="mgefm-bar mgefm-bar--sent" style="width:<?php echo esc_attr( (string) round( 100 * $row['sent'] / $peak, 1 ) ); ?>%"></span><span class="mgefm-bar mgefm-bar--failed" style="width:<?php echo esc_attr( (string) round( 100 * $row['failed'] / $peak, 1 ) ); ?>%"></span>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php echo esc_html__( 'Recent failures', 'modelgain-email-failure-monitor' ); ?></h2>
			<?php if ( array() === $data['failures'] ) : ?>
				<p><?php echo esc_html__( 'No failed wp_mail() attempts recorded.', 'modelgain-email-failure-monitor' ); ?></p>
			<?php else : ?>
				<div class="mgefm-scroll">
				<table class="widefat striped mgefm-table">
					<thead><tr>
						<th scope="col"><?php echo esc_html__( 'Time', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Likely cause', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Sent by', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Recipient domain', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Error', 'modelgain-email-failure-monitor' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $data['failures'] as $failure ) : ?>
						<tr>
							<td><?php echo esc_html( self::when( (int) $failure['time'] ) ); ?></td>
							<td><?php echo esc_html( Diagnosis::label( Diagnosis::classify( $failure ) ) ); ?></td>
							<td><?php echo esc_html( Diagnosis::source_label( isset( $failure['source'] ) ? (string) $failure['source'] : '' ) ); ?></td>
							<td><?php echo esc_html( isset( $failure['domains'] ) && is_array( $failure['domains'] ) && array() !== $failure['domains'] ? implode( ', ', array_map( 'strval', $failure['domains'] ) ) : '—' ); ?></td>
							<td><?php echo esc_html( isset( $failure['message'] ) ? (string) $failure['message'] : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>

			<?php $this->pro_notice->render(); ?>

			<h2><?php echo esc_html__( 'Send a test email', 'modelgain-email-failure-monitor' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgefm-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_ACTION ); ?>">
				<?php wp_nonce_field( self::TEST_ACTION ); ?>
				<label for="modelgain-efm-to"><?php echo esc_html__( 'Send to', 'modelgain-email-failure-monitor' ); ?></label>
				<input type="email" id="modelgain-efm-to" name="modelgain_efm_to" class="regular-text" value="<?php echo esc_attr( $admin_email ); ?>" required>
				<?php submit_button( __( 'Send test email', 'modelgain-email-failure-monitor' ), 'primary', 'submit', false ); ?>
			</form>

			<section id="mgefm-handoff" class="mgefm-handoff" aria-labelledby="mgefm-handoff-title">
				<h2 id="mgefm-handoff-title"><?php echo esc_html__( 'Incident handoff for host or developer', 'modelgain-email-failure-monitor' ); ?></h2>
				<p class="mgefm-handoff-lead"><?php echo esc_html__( 'Copy or download a closed-schema plain-text summary for your hosting provider, email service or developer. By default it contains only aggregate counts, generic source categories, controlled SMTP status codes and coverage status — no site URL, version or host metadata, email addresses, recipient domains, plugin names, component slugs or raw mailer text.', 'modelgain-email-failure-monitor' ); ?></p>
				<label for="mgefm-handoff-preview" class="screen-reader-text"><?php echo esc_html__( 'Sanitized incident handoff preview', 'modelgain-email-failure-monitor' ); ?></label>
				<textarea id="mgefm-handoff-preview" class="mgefm-handoff-preview code" readonly rows="14" data-attribution="<?php echo esc_attr( Incident_Handoff::attribution_line() ); ?>" data-preview-action="<?php echo esc_attr( self::HANDOFF_PREVIEW_ACTION ); ?>" data-loading-label="<?php echo esc_attr__( 'Updating preview…', 'modelgain-email-failure-monitor' ); ?>" data-error-label="<?php echo esc_attr__( 'Could not update preview. Use Download .txt to export with your selected options.', 'modelgain-email-failure-monitor' ); ?>"><?php echo esc_textarea( $handoff_text ); ?></textarea>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgefm-handoff-form">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::HANDOFF_ACTION ); ?>">
					<?php wp_nonce_field( self::HANDOFF_ACTION ); ?>
					<div class="mgefm-handoff-optins">
						<p class="mgefm-handoff-optin">
							<label for="mgefm-handoff-details">
								<input type="checkbox" id="mgefm-handoff-details" name="modelgain_efm_include_details" value="1">
								<?php echo esc_html__( 'Include optional technical details (WordPress/PHP major.minor versions and sanitized component/coverage slugs; never plugin Name headers)', 'modelgain-email-failure-monitor' ); ?>
							</label>
						</p>
						<p class="mgefm-handoff-optin">
							<label for="mgefm-handoff-attribution">
								<input type="checkbox" id="mgefm-handoff-attribution" name="modelgain_efm_include_attribution" value="1">
								<?php echo esc_html__( 'Include plugin link (wordpress.org/plugins/modelgain-email-failure-monitor/)', 'modelgain-email-failure-monitor' ); ?>
							</label>
						</p>
					</div>
					<div class="mgefm-handoff-actions">
						<button type="button" class="button button-primary" id="mgefm-copy-handoff" data-copied-label="<?php echo esc_attr__( 'Copied to clipboard.', 'modelgain-email-failure-monitor' ); ?>" data-fallback-label="<?php echo esc_attr__( 'Summary selected. Press Ctrl+C (or Cmd+C) to copy.', 'modelgain-email-failure-monitor' ); ?>"><?php echo esc_html__( 'Copy handoff summary', 'modelgain-email-failure-monitor' ); ?></button>
						<button type="submit" class="button button-secondary"><?php echo esc_html__( 'Download .txt', 'modelgain-email-failure-monitor' ); ?></button>
						<span id="mgefm-copy-status" class="mgefm-copy-status" role="status" aria-live="polite"></span>
					</div>
				</form>
			</section>

			<h2><?php echo esc_html__( 'What this monitor can see', 'modelgain-email-failure-monitor' ); ?></h2>
			<ul class="mgefm-coverage">
				<?php if ( $coverage['core_wp_mail'] ) : ?>
					<li><?php echo esc_html__( 'wp_mail() is the WordPress core function. SMTP plugins that hook into it (for example WP Mail SMTP or Easy WP SMTP) are observed directly.', 'modelgain-email-failure-monitor' ); ?></li>
				<?php else : ?>
					<li class="mgefm-warn">
						<?php
						/* translators: %s: plugin folder name. */
						echo esc_html( sprintf( __( 'wp_mail() is replaced by "%s". Failures are only recorded if that plugin fires the standard wp_mail_failed hook. Use the test email to confirm.', 'modelgain-email-failure-monitor' ), $coverage['replaced_by'] ) );
						?>
					</li>
				<?php endif; ?>
				<?php if ( $coverage['short_circuit'] ) : ?>
					<li class="mgefm-warn"><?php echo esc_html__( 'Another plugin filters pre_wp_mail. Messages it handles itself skip the core hooks and are not counted here.', 'modelgain-email-failure-monitor' ); ?></li>
				<?php endif; ?>
				<li><?php echo esc_html__( 'A successful send means the mail server accepted the message. Bounces and spam-folder placement happen later and are not visible to WordPress.', 'modelgain-email-failure-monitor' ); ?></li>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgefm-clear">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>">
				<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
				<?php submit_button( __( 'Clear log and counters', 'modelgain-email-failure-monitor' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
