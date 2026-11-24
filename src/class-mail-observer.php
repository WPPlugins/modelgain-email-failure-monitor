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
		$entry = self::entry( $error, time() );
		$this->store->record_failure( $entry );

		/**
		 * Fires after a failed wp_mail() attempt has been recorded.
		 *
		 * The entry is already sanitised: time, recipient domains, error code and redacted message.
		 *
		 * @param array<string,mixed> $entry Sanitised failure entry.
		 */
		do_action( 'modelgain_efm_failure_recorded', $entry );
	}

	/**
	 * Build a sanitised failure entry.
	 *
	 * @param \WP_Error $error Failure.
	 * @param int       $now   Unix time.
	 * @return array{time:int, domains:list<string>, code:string, exception_code:int, message:string}
	 */
	public static function entry( \WP_Error $error, int $now ): array {
		$data = $error->get_error_data();
		$to   = is_array( $data ) && isset( $data['to'] ) ? $data['to'] : array();
		$code = is_array( $data ) && isset( $data['phpmailer_exception_code'] ) ? (int) $data['phpmailer_exception_code'] : 0;

		return array(
			'time'           => $now,
			'domains'        => self::domains( $to ),
			'code'           => sanitize_key( (string) $error->get_error_code() ),
			'exception_code' => $code,
			'message'        => self::redact( (string) $error->get_error_message() ),
		);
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
	 * Remove addresses and secret-looking tokens from an error message.
	 *
	 * @param string $message Raw error message.
	 * @return string
	 */
	public static function redact( string $message ): string {
		$message = wp_strip_all_tags( $message );
		$message = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $message );
		$message = (string) preg_replace( '/\b[A-Za-z0-9_\-]{32,}\b/', '[redacted]', $message );
		$message = trim( (string) preg_replace( '/\s+/', ' ', $message ) );
		if ( strlen( $message ) > 300 ) {
			$message = substr( $message, 0, 297 ) . '...';
		}
		return '' === $message ? 'Unknown error' : $message;
	}
}
