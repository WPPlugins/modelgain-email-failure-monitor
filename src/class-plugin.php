<?php
/**
 * Main plugin service.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin coordinator.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Outcome store shared with add-ons.
	 *
	 * @var Log_Store
	 */
	private Log_Store $store;

	/**
	 * Whether mail hooks are attached.
	 *
	 * @var bool
	 */
	private bool $observing = false;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Attach the wp_mail outcome hooks.
	 *
	 * @return void
	 */
	public function observe(): void {
		if ( $this->observing ) {
			return;
		}
		$this->observing = true;
		( new Mail_Observer( $this->store ) )->register();
	}

	/**
	 * Register admin and Site Health hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->store->upgrade();
		$this->observe();
		$coverage   = new Coverage();
		$pro_notice = new Pro_Notice();
		$pro_notice->register();
		( new Admin_Page( $this->store, $coverage, $pro_notice ) )->register();
		( new Site_Health( $this->store ) )->register();

		/**
		 * Fires after the free plugin is ready, so add-ons can reuse its outcome store.
		 *
		 * @param Plugin $plugin Main plugin instance.
		 */
		do_action( 'modelgain_efm_loaded', $this );
	}

	/**
	 * Outcome store for add-ons (read and summary access).
	 *
	 * @return Log_Store
	 */
	public function store(): Log_Store {
		return $this->store;
	}

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {
		$this->store = new Log_Store();
	}
}
