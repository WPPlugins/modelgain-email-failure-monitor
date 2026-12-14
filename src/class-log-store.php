<?php
/**
 * Stores observed wp_mail outcomes: hourly counters and recent sanitised failures.
 *
 * Never stores message subjects, bodies, headers, attachments or full addresses.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option-backed outcome store.
 */
final class Log_Store {
	/**
	 * Option name (not autoloaded).
	 */
	public const OPTION = 'modelgain_efm_log';

	/**
	 * Stored-record format marker; 2 keeps controlled diagnostics only.
	 */
	public const FORMAT_OPTION = 'modelgain_efm_format';
	public const FORMAT        = '2';

	/**
	 * Number of failures kept.
	 */
	public const MAX_FAILURES = 50;

	/**
	 * Hours of counters kept (7 days).
	 */
	public const HOURS_KEPT = 168;

	/**
	 * Read the normalised store.
	 *
	 * @return array{failures: list<array<string,mixed>>, hours: array<string, array{s:int,f:int}>, last_success: int, last_failure: int}
	 */
	public function get(): array {
		$raw = get_option( self::OPTION, array() );
		return self::normalize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Record one observed successful send.
	 *
	 * @param int $now Unix time.
	 * @return void
	 */
	public function record_success( int $now ): void {
		$data = $this->get();
		self::bump( $data, $now, 's' );
		$data['last_success'] = $now;
		$this->save( $data );
	}

	/**
	 * Record one observed failed send.
	 *
	 * @param array<string,mixed> $entry Sanitised failure entry; must contain int `time`.
	 * @return void
	 */
	public function record_failure( array $entry ): void {
		$now   = ( isset( $entry['time'] ) && is_numeric( $entry['time'] ) && (int) $entry['time'] > 0 ) ? (int) $entry['time'] : time();
		$clean = self::sanitize_entry( $entry, $now );
		$data  = $this->get();
		array_unshift( $data['failures'], $clean );
		$data['failures'] = array_slice( $data['failures'], 0, self::MAX_FAILURES );
		self::bump( $data, $now, 'f' );
		$data['last_failure'] = $now;
		$this->save( $data );
	}

	/**
	 * Observed successes and failures in the trailing window.
	 *
	 * @param int $hours Window size in hours (1-168).
	 * @param int $now   Unix time.
	 * @return array{sent:int, failed:int}
	 */
	public function totals( int $hours, int $now ): array {
		$hours = max( 1, min( self::HOURS_KEPT, $hours ) );
		$from  = self::bucket( $now - ( $hours - 1 ) * HOUR_IN_SECONDS );
		$out   = array(
			'sent'   => 0,
			'failed' => 0,
		);
		foreach ( $this->get()['hours'] as $key => $bucket ) {
			if ( strcmp( (string) $key, $from ) >= 0 ) {
				$out['sent']   += $bucket['s'];
				$out['failed'] += $bucket['f'];
			}
		}
		return $out;
	}

	/**
	 * Delete all stored outcomes.
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Observed sends and failures per day for the last days, oldest first, in the site time zone.
	 *
	 * @param int $days Number of days (1-7).
	 * @param int $now  Unix time.
	 * @return list<array{date:string, sent:int, failed:int}>
	 */
	public function daily( int $days, int $now ): array {
		$days  = max( 1, min( 7, $days ) );
		$out   = array();
		$order = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date         = (string) wp_date( 'Y-m-d', $now - $i * DAY_IN_SECONDS );
			$out[ $date ] = array(
				'date'   => $date,
				'sent'   => 0,
				'failed' => 0,
			);
			$order[]      = $date;
		}
		foreach ( $this->get()['hours'] as $key => $bucket ) {
			$time = gmmktime( (int) substr( $key, 9, 2 ), 0, 0, (int) substr( $key, 5, 2 ), (int) substr( $key, 7, 2 ), (int) substr( $key, 1, 4 ) );
			$date = (string) wp_date( 'Y-m-d', $time );
			if ( isset( $out[ $date ] ) ) {
				$out[ $date ]['sent']   += $bucket['s'];
				$out[ $date ]['failed'] += $bucket['f'];
			}
		}
		$list = array();
		foreach ( $order as $date ) {
			$list[] = $out[ $date ];
		}
		return $list;
	}

	/**
	 * Hour bucket key for a timestamp (UTC).
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function bucket( int $time ): string {
		return 'h' . gmdate( 'YmdH', $time );
	}

	/**
	 * Normalise stored data, dropping anything malformed.
	 *
	 * @param array<mixed> $raw Raw option value.
	 * @return array{failures: list<array<string,mixed>>, hours: array<string, array{s:int,f:int}>, last_success: int, last_failure: int}
	 */
	public static function normalize( array $raw ): array {
		$failures = array();
		if ( isset( $raw['failures'] ) && is_array( $raw['failures'] ) ) {
			foreach ( $raw['failures'] as $item ) {
				if ( is_array( $item ) && isset( $item['time'] ) && is_numeric( $item['time'] ) && (int) $item['time'] > 0 ) {
					$failures[] = self::sanitize_entry( $item, (int) $item['time'] );
				}
			}
		}
		$hours = array();
		if ( isset( $raw['hours'] ) && is_array( $raw['hours'] ) ) {
			foreach ( $raw['hours'] as $key => $bucket ) {
				if ( is_string( $key ) && 1 === preg_match( '/^h\d{10}$/', $key ) && is_array( $bucket ) ) {
					$hours[ $key ] = array(
						's' => isset( $bucket['s'] ) ? max( 0, (int) $bucket['s'] ) : 0,
						'f' => isset( $bucket['f'] ) ? max( 0, (int) $bucket['f'] ) : 0,
					);
				}
			}
		}
		return array(
			'failures'     => array_slice( $failures, 0, self::MAX_FAILURES ),
			'hours'        => $hours,
			'last_success' => isset( $raw['last_success'] ) ? (int) $raw['last_success'] : 0,
			'last_failure' => isset( $raw['last_failure'] ) ? (int) $raw['last_failure'] : 0,
		);
	}


	/**
	 * Enforce the strict privacy allowlist and semantic field validation on a failure entry.
	 *
	 * Drops any unexpected keys (such as subject, body, headers or full email addresses),
	 * validates recipient domains, sanitises the error code, redacts emails/tokens in the
	 * message, and ensures a positive timestamp is always populated.
	 *
	 * @param array<string,mixed> $entry Raw entry.
	 * @param int                 $now   Fallback Unix time.
	 * @return array{time:int, domains:list<string>, code:string, exception_code:int, message:string, source:string}
	 */
	public static function sanitize_entry( array $entry, int $now ): array {
		$time = ( isset( $entry['time'] ) && is_numeric( $entry['time'] ) && (int) $entry['time'] > 0 )
			? (int) $entry['time']
			: ( $now > 0 ? $now : time() );

		return array(
			'time'           => $time,
			'domains'        => self::sanitize_domains( $entry['domains'] ?? array() ),
			'code'           => self::sanitize_code( $entry['code'] ?? '' ),
			'exception_code' => ( isset( $entry['exception_code'] ) && is_numeric( $entry['exception_code'] ) ) ? (int) $entry['exception_code'] : 0,
			'message'        => Diagnosis::controlled( isset( $entry['message'] ) && is_string( $entry['message'] ) ? $entry['message'] : '' ),
			'source'         => self::sanitize_source( $entry['source'] ?? '' ),
		);
	}

	/**
	 * Validate the component that sent a failed message: `core`, or a type and a folder name.
	 *
	 * @param mixed $raw_source Candidate source.
	 * @return string Valid source or empty string.
	 */
	public static function sanitize_source( $raw_source ): string {
		if ( ! is_string( $raw_source ) ) {
			return '';
		}
		$clean = strtolower( trim( $raw_source ) );
		if ( 'core' === $clean || 1 === preg_match( '/^(?:plugin|theme|mu-plugin):[a-z0-9][a-z0-9._-]{0,63}$/', $clean ) ) {
			return $clean;
		}
		return '';
	}

	/**
	 * Validate and deduplicate recipient domain names (never full email addresses or arbitrary strings).
	 *
	 * @param mixed $raw_domains Candidate domains list.
	 * @return list<string>
	 */
	public static function sanitize_domains( $raw_domains ): array {
		if ( ! is_array( $raw_domains ) ) {
			return array();
		}
		$domains = array();
		foreach ( $raw_domains as $domain ) {
			if ( ! is_string( $domain ) ) {
				continue;
			}
			$clean = strtolower( trim( $domain ) );
			if ( '' === $clean || strlen( $clean ) > 253 || false !== strpos( $clean, '@' ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $clean ) ) {
				$domains[ $clean ] = true;
			}
		}
		return array_slice( array_keys( $domains ), 0, 5 );
	}

	/**
	 * Sanitise an error code key, stripping email addresses and secret-looking tokens.
	 *
	 * @param mixed $raw_code Candidate error code.
	 * @return string
	 */
	public static function sanitize_code( $raw_code ): string {
		if ( ! is_string( $raw_code ) ) {
			return '';
		}
		$clean = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '', $raw_code );
		$clean = (string) preg_replace( '/\b[A-Za-z0-9_\-]{32,}\b/', '', $clean );
		$clean = (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $clean ) );
		if ( strlen( $clean ) > 64 ) {
			$clean = substr( $clean, 0, 64 );
		}
		return $clean;
	}

	/**
	 * Strip tags, redact email addresses and secret-looking tokens, and bound message length.
	 *
	 * @param string $message Raw error message.
	 * @return string
	 */
	public static function redact_message( string $message ): string {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$message = wp_strip_all_tags( $message );
		} else {
			$message = strip_tags( $message ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Fallback only when running standalone PHPUnit without WordPress loaded.
		}
		$message = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $message );
		$message = (string) preg_replace( '/\b[A-Za-z0-9_\-]{32,}\b/', '[redacted]', $message );
		$message = trim( (string) preg_replace( '/\s+/', ' ', $message ) );
		if ( strlen( $message ) > 300 ) {
			$message = substr( $message, 0, 297 ) . '...';
		}
		return $message;
	}

	/**
	 * Increment an hourly counter and prune old buckets.
	 *
	 * @param array{failures: list<array<string,mixed>>, hours: array<string, array{s:int,f:int}>, last_success: int, last_failure: int} $data Store, by reference.
	 * @param int                                                                                                                        $now  Unix time.
	 * @param string                                                                                                                     $kind `s` or `f`.
	 * @return void
	 */
	private static function bump( array &$data, int $now, string $kind ): void {
		$key = self::bucket( $now );
		if ( ! isset( $data['hours'][ $key ] ) ) {
			$data['hours'][ $key ] = array(
				's' => 0,
				'f' => 0,
			);
		}
		if ( 's' === $kind ) {
			++$data['hours'][ $key ]['s'];
		} else {
			++$data['hours'][ $key ]['f'];
		}
		$oldest = self::bucket( $now - ( self::HOURS_KEPT - 1 ) * HOUR_IN_SECONDS );
		foreach ( array_keys( $data['hours'] ) as $bucket_key ) {
			if ( strcmp( $bucket_key, $oldest ) < 0 ) {
				unset( $data['hours'][ $bucket_key ] );
			}
		}
		ksort( $data['hours'] );
	}

	/**
	 * Persist without autoloading.
	 *
	 * @param array<string,mixed> $data Store.
	 * @return void
	 */
	private function save( array $data ): void {
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Rewrite records stored by earlier versions once, so no mailer error text stays stored.
	 *
	 * @since 2.0.0
	 * @return void
	 */
	public function upgrade(): void {
		if ( self::FORMAT === get_option( self::FORMAT_OPTION ) ) {
			return;
		}
		$raw = get_option( self::OPTION, null );
		if ( is_array( $raw ) ) {
			$this->save( self::normalize( $raw ) );
		}
		update_option( self::FORMAT_OPTION, self::FORMAT, true );
	}
}
