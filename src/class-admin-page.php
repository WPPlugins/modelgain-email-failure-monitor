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
	public const PAGE_SLUG     = 'modelgain-email-failure-monitor';
	private const TEST_ACTION  = 'modelgain_efm_send_test';
	private const CLEAR_ACTION = 'modelgain_efm_clear';
	private const RESULT_KEY   = 'modelgain_efm_test_result_';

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
				$detail = is_wp_error( $error ) ? Mail_Observer::redact( $error->get_error_message() ) : __( 'No error message was provided by the mailer.', 'modelgain-email-failure-monitor' );
				$result = array(
					'ok'      => false,
					/* translators: %s: redacted error message. */
					'message' => sprintf( __( 'wp_mail() failed: %s', 'modelgain-email-failure-monitor' ), $detail ),
				);
			}
		}
		set_transient( self::RESULT_KEY . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) );
		exit;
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
		?>
		<div class="wrap mgefm">
			<h1><?php echo esc_html__( 'Email Failure Monitor', 'modelgain-email-failure-monitor' ); ?></h1>
			<p class="mgefm-lead"><?php echo esc_html__( 'Counts every wp_mail() attempt this site observed and keeps the last 50 failures. Subjects, message bodies and full addresses are never stored.', 'modelgain-email-failure-monitor' ); ?></p>

			<?php if ( is_array( $result ) && isset( $result['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $result['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( (string) $result['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="mgefm-status mgefm-status--<?php echo esc_attr( (string) $health['status'] ); ?>">
				<strong><?php echo esc_html( (string) $health['label'] ); ?></strong>
			</div>

			<div class="mgefm-cards">
				<div class="mgefm-card"><span><?php echo esc_html__( 'Failed, last 24 hours', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $day['failed'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Sent, last 24 hours', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $day['sent'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Failed, last 7 days', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $week['failed'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Sent, last 7 days', 'modelgain-email-failure-monitor' ); ?></span><b><?php echo esc_html( number_format_i18n( $week['sent'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Last successful send', 'modelgain-email-failure-monitor' ); ?></span><b class="mgefm-small"><?php echo esc_html( self::when( $data['last_success'] ) ); ?></b></div>
				<div class="mgefm-card"><span><?php echo esc_html__( 'Last failure', 'modelgain-email-failure-monitor' ); ?></span><b class="mgefm-small"><?php echo esc_html( self::when( $data['last_failure'] ) ); ?></b></div>
			</div>

			<?php $this->pro_notice->render(); ?>

			<h2><?php echo esc_html__( 'Recent failures', 'modelgain-email-failure-monitor' ); ?></h2>
			<?php if ( array() === $data['failures'] ) : ?>
				<p><?php echo esc_html__( 'No failed wp_mail() attempts recorded.', 'modelgain-email-failure-monitor' ); ?></p>
			<?php else : ?>
				<table class="widefat striped mgefm-table">
					<thead><tr>
						<th scope="col"><?php echo esc_html__( 'Time', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Recipient domain', 'modelgain-email-failure-monitor' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Error', 'modelgain-email-failure-monitor' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $data['failures'] as $failure ) : ?>
						<tr>
							<td><?php echo esc_html( self::when( (int) $failure['time'] ) ); ?></td>
							<td><?php echo esc_html( isset( $failure['domains'] ) && is_array( $failure['domains'] ) && array() !== $failure['domains'] ? implode( ', ', array_map( 'strval', $failure['domains'] ) ) : '—' ); ?></td>
							<td><?php echo esc_html( isset( $failure['message'] ) ? (string) $failure['message'] : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php echo esc_html__( 'Send a test email', 'modelgain-email-failure-monitor' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgefm-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_ACTION ); ?>">
				<?php wp_nonce_field( self::TEST_ACTION ); ?>
				<label for="modelgain-efm-to"><?php echo esc_html__( 'Send to', 'modelgain-email-failure-monitor' ); ?></label>
				<input type="email" id="modelgain-efm-to" name="modelgain_efm_to" class="regular-text" value="<?php echo esc_attr( $admin_email ); ?>" required>
				<?php submit_button( __( 'Send test email', 'modelgain-email-failure-monitor' ), 'primary', 'submit', false ); ?>
			</form>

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
