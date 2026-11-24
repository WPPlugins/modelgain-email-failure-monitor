<?php
/**
 * Optional, dismissible information about the separate Pro add-on.
 *
 * Shown only on this plugin's own Tools screen and as a link on the Plugins
 * screen row. Never shown site-wide, never shown when Pro is active, and the
 * free plugin keeps every feature whether or not Pro is purchased.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pro add-on information card and Plugins screen link.
 */
final class Pro_Notice {
	public const DISMISS_META = 'modelgain_efm_pro_card_dismissed';
	private const ACTION      = 'modelgain_efm_dismiss_pro';
	private const PRODUCT_URL = 'https://modelgain.com/products/email-failure-monitor/';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'plugin_action_links_' . plugin_basename( MODELGAIN_EFM_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * Whether the Pro add-on is already active.
	 *
	 * @return bool
	 */
	public static function pro_active(): bool {
		return defined( 'MODELGAIN_EFM_PRO_VERSION' );
	}

	/**
	 * Product page URL with campaign parameters for funnel measurement.
	 *
	 * @param string $placement Where the link was shown.
	 * @return string
	 */
	public static function product_url( string $placement ): string {
		return add_query_arg(
			array(
				'utm_source'   => 'wp-plugin',
				'utm_medium'   => 'admin',
				'utm_campaign' => 'efm-pro',
				'utm_content'  => sanitize_key( $placement ),
			),
			self::PRODUCT_URL
		);
	}

	/**
	 * Add a "Pro add-on" link to the Plugins screen row.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		if ( ! self::pro_active() ) {
			$links[] = '<a href="' . esc_url( self::product_url( 'plugins-list' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pro add-on', 'modelgain-email-failure-monitor' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Render the information card unless Pro is active or the user dismissed it.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( self::pro_active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		?>
		<div class="mgefm-pro">
			<h2><?php echo esc_html__( 'Hear about a failed email before a customer tells you.', 'modelgain-email-failure-monitor' ); ?></h2>
			<p><?php echo esc_html__( 'This free plugin stays fully functional. When email is broken, an email alert is useless, so the optional Pro add-on alerts you somewhere else:', 'modelgain-email-failure-monitor' ); ?></p>
			<ul>
				<li><?php echo esc_html__( 'Instant alert to Slack, Discord or any webhook when wp_mail() fails', 'modelgain-email-failure-monitor' ); ?></li>
				<li><?php echo esc_html__( 'At most one alert per incident window, so a broken SMTP login does not flood the channel', 'modelgain-email-failure-monitor' ); ?></li>
				<li><?php echo esc_html__( 'Recovery notice when email sends again, plus a "Send test alert" button', 'modelgain-email-failure-monitor' ); ?></li>
			</ul>
			<p class="mgefm-pro-actions">
				<a class="button" href="<?php echo esc_url( self::product_url( 'tool-card' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'See Pro — from $19.99/year', 'modelgain-email-failure-monitor' ); ?></a>
				<a class="mgefm-pro-dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php echo esc_html__( 'Hide this', 'modelgain-email-failure-monitor' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Remember that the current user hid the card.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'modelgain-email-failure-monitor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );
		wp_safe_redirect( admin_url( 'tools.php?page=' . Admin_Page::PAGE_SLUG ) );
		exit;
	}
}
