<?php
/**
 * Observes wp_mail() outcomes through the core wp_mail_succeeded / wp_mail_failed hooks.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records sanitised outcomes. No subject, body, header or full address is kept.
 */
final class Mail_Observer {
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
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_mail_succeeded', array( $this, 'on_success' ), 10, 0 );
		add_action( 'wp_mail_failed', array( $this, 'on_failure' ), 10, 1 );
	}

	/**
	 * Count one observed successful send.
	 *
	 * @return void
	 */
	public function on_success(): void {
		$this->store->record_success( time() );
	}

	/**
	 * Record one observed failed send.
	 *
	 * @param mixed $error WP_Error passed by wp_mail().
	 * @return void
	 */
	public function on_failure( $error ): void {
		if ( ! is_wp_error( $error ) ) {
			return;
		}
		$entry = self::entry( $error, time(), self::source( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Only file paths are read, on failure only, to name the plugin that sent the mail.
		$this->store->record_failure( $entry );

		/**
		 * Fires after a failed wp_mail() attempt has been recorded.
		 *
		 * The entry is already sanitised: time, recipient domains, error code, redacted message
		 * and the component that called wp_mail() (for example `plugin:woocommerce` or `core`).
		 *
		 * @param array<string,mixed> $entry Sanitised failure entry.
		 */
		do_action( 'modelgain_efm_failure_recorded', $entry );
	}

	/**
	 * Build a sanitised failure entry.
	 *
	 * @param \WP_Error $error  Failure.
	 * @param int       $now    Unix time.
	 * @param string    $source Component that called wp_mail(), or empty.
	 * @return array{time:int, domains:list<string>, code:string, exception_code:int, message:string, source:string}
	 */
	public static function entry( \WP_Error $error, int $now, string $source = '' ): array {
		$data = $error->get_error_data();
		$to   = is_array( $data ) && isset( $data['to'] ) ? $data['to'] : array();
		$code = is_array( $data ) && isset( $data['phpmailer_exception_code'] ) ? (int) $data['phpmailer_exception_code'] : 0;

		return array(
			'time'           => $now,
			'domains'        => self::domains( $to ),
			'code'           => sanitize_key( (string) $error->get_error_code() ),
			'exception_code' => $code,
			'message'        => self::redact( (string) $error->get_error_message() ),
			'source'         => Log_Store::sanitize_source( $source ),
		);
	}

	/**
	 * Name the component that called wp_mail(), from the call site's file path.
	 *
	 * Only the folder name of the plugin, theme or must-use plugin is kept. Nothing
	 * about the message, its recipients or function arguments is read.
	 *
	 * @param array<int, array<string,mixed>> $trace Backtrace without arguments.
	 * @return string `plugin:<folder>`, `theme:<folder>`, `mu-plugin:<file>`, `core` or empty.
	 */
	public static function source( array $trace ): string {
		$file = '';
		foreach ( $trace as $frame ) {
			if ( isset( $frame['function'], $frame['file'] ) && 'wp_mail' === $frame['function'] && ! isset( $frame['class'] ) ) {
				$file = (string) $frame['file'];
			}
		}
		if ( '' === $file ) {
			return '';
		}
		return self::component( $file );
	}

	/**
	 * Map a file path to a component.
	 *
	 * @param string $file Absolute file path.
	 * @return string
	 */
	public static function component( string $file ): string {
		$file  = wp_normalize_path( $file );
		$roots = array(
			'plugin'    => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '',
			'mu-plugin' => defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '',
			'theme'     => function_exists( 'get_theme_root' ) ? get_theme_root() : '',
		);
		foreach ( $roots as $type => $root ) {
			$root = '' === $root ? '' : trailingslashit( wp_normalize_path( (string) $root ) );
			if ( '' !== $root && 0 === strpos( $file, $root ) ) {
				$rest  = substr( $file, strlen( $root ) );
				$first = explode( '/', $rest )[0];
				if ( 'mu-plugin' === $type || 'plugin' === $type ) {
					$first = preg_replace( '/\.php$/', '', $first );
				}
				return Log_Store::sanitize_source( $type . ':' . strtolower( (string) $first ) );
			}
		}
		$abspath = defined( 'ABSPATH' ) ? wp_normalize_path( ABSPATH ) : '';
		if ( '' !== $abspath && ( 0 === strpos( $file, $abspath . 'wp-includes/' ) || 0 === strpos( $file, $abspath . 'wp-admin/' ) || 0 === strpos( $file, $abspath . 'wp-login.php' ) ) ) {
			return 'core';
		}
		return '';
	}

	/**
	 * Recipient domains only, lower-case, unique, at most five.
	 *
	 * @param mixed $to Recipient list as passed to wp_mail().
	 * @return list<string>
	 */
	public static function domains( $to ): array {
		if ( is_string( $to ) ) {
			$to = explode( ',', $to );
		}
		if ( ! is_array( $to ) ) {
			return array();
		}
		$domains = array();
		foreach ( $to as $recipient ) {
			if ( ! is_string( $recipient ) ) {
				continue;
			}
			if ( 1 === preg_match( '/<([^>]+)>/', $recipient, $match ) ) {
				$recipient = $match[1];
			}
			$at = strrpos( $recipient, '@' );
			if ( false === $at ) {
				continue;
			}
			$domain = strtolower( trim( substr( $recipient, $at + 1 ), " \t\n\r\0\x0B>" ) );
			if ( '' !== $domain && 1 === preg_match( '/^[a-z0-9.-]+$/', $domain ) ) {
				$domains[ $domain ] = true;
			}
		}
		return array_slice( array_keys( $domains ), 0, 5 );
	}

	/**
	 * Controlled diagnostic for storage: the mailer's own text is never kept.
	 *
	 * @param string $message Raw error message.
	 * @return string
	 */
	public static function redact( string $message ): string {
		return Diagnosis::controlled( $message );
	}
}
