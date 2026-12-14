<?php
/**
 * Turns stored, redacted failure messages into a likely cause and a next step.
 *
 * Works on the data already kept (error code and redacted message), so it also
 * explains failures recorded by earlier versions.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cause classification and grouping.
 */
final class Diagnosis {
	/**
	 * Cause keys in the order they are tested. The first match wins.
	 *
	 * @var array<string, list<string>>
	 */
	private const PATTERNS = array(
		'auth'               => array( 'could not authenticate', 'authentication failed', 'authentication unsuccessful', 'username and password not accepted', 'invalid login', 'invalid credentials', '535', 'unauthorized', 'invalid api key', 'api key is invalid', 'forbidden' ),
		'tls'                => array( 'starttls', 'certificate', 'ssl operation', 'ssl routines', 'tls handshake', 'enable_crypto' ),
		'connect'            => array( 'could not connect', 'failed to connect', 'connection refused', 'connection timed out', 'timed out', 'getaddrinfo', 'php_network_getaddresses', 'network is unreachable', 'no route to host' ),
		'no_mailer'          => array( 'could not instantiate mail function', 'mail function', 'sendmail', 'could not execute' ),
		'sender_rejected'    => array( 'from address failed', 'sender address rejected', 'not authorized to send', 'not allowed to send', 'sender not', 'spf', 'dmarc', 'unverified sender', 'sender identity' ),
		'rate_limited'       => array( 'rate limit', 'too many', 'quota', 'limit exceeded', 'try again later', '421', '452' ),
		'recipient_rejected' => array( 'recipients failed', 'recipient address rejected', 'user unknown', 'mailbox unavailable', 'no such user', '5.1.1' ),
		'invalid_address'    => array( 'invalid address', 'at least one recipient', 'invalid recipient' ),
	);

	/**
	 * Likely cause key for one stored failure.
	 *
	 * @param array<string,mixed> $entry Sanitised failure entry.
	 * @return string One of the PATTERNS keys or `unknown`.
	 */
	public static function classify( array $entry ): string {
		$text = strtolower(
			( isset( $entry['message'] ) && is_string( $entry['message'] ) ? $entry['message'] : '' ) . ' ' .
			( isset( $entry['code'] ) && is_string( $entry['code'] ) ? $entry['code'] : '' )
		);
		foreach ( self::PATTERNS as $cause => $needles ) {
			foreach ( $needles as $needle ) {
				if ( self::contains( $text, $needle ) ) {
					return $cause;
				}
			}
		}
		return 'unknown';
	}

	/**
	 * Short name of a cause.
	 *
	 * @param string $cause Cause key.
	 * @return string
	 */
	public static function label( string $cause ): string {
		switch ( $cause ) {
			case 'auth':
				return __( 'Mail login rejected', 'modelgain-email-failure-monitor' );
			case 'tls':
				return __( 'Secure connection failed', 'modelgain-email-failure-monitor' );
			case 'connect':
				return __( 'Mail server unreachable', 'modelgain-email-failure-monitor' );
			case 'no_mailer':
				return __( 'Server mail function unavailable', 'modelgain-email-failure-monitor' );
			case 'sender_rejected':
				return __( 'From address refused', 'modelgain-email-failure-monitor' );
			case 'rate_limited':
				return __( 'Sending limit reached', 'modelgain-email-failure-monitor' );
			case 'recipient_rejected':
				return __( 'Recipient refused', 'modelgain-email-failure-monitor' );
			case 'invalid_address':
				return __( 'Invalid recipient address', 'modelgain-email-failure-monitor' );
			default:
				return __( 'Other error', 'modelgain-email-failure-monitor' );
		}
	}

	/**
	 * What the cause usually means and what to check first.
	 *
	 * @param string $cause Cause key.
	 * @return string
	 */
	public static function advice( string $cause ): string {
		switch ( $cause ) {
			case 'auth':
				return __( 'The mail server or email service refused the login. The SMTP password, app password or API key saved in your SMTP plugin has usually expired or been changed. Update it there, then send a test email.', 'modelgain-email-failure-monitor' );
			case 'tls':
				return __( 'WordPress reached the mail server but the encrypted connection failed. Check the encryption and port in your SMTP plugin (TLS usually uses port 587, SSL port 465) and ask your host whether the server certificate is valid.', 'modelgain-email-failure-monitor' );
			case 'connect':
				return __( 'WordPress could not reach the mail server. Check the SMTP host name and port. Many hosts block outgoing SMTP ports, so ask your host or switch your SMTP plugin to an API mailer.', 'modelgain-email-failure-monitor' );
			case 'no_mailer':
				return __( 'This server cannot send mail with PHP mail(). Install an SMTP plugin and connect it to an email service or your mailbox provider.', 'modelgain-email-failure-monitor' );
			case 'sender_rejected':
				return __( 'The mail service refused the From address. Send from an address on a domain your mail service has verified, and check the domain SPF and DKIM records.', 'modelgain-email-failure-monitor' );
			case 'rate_limited':
				return __( 'The mail service is limiting how much this site can send. Check the plan limits of your email service, or look for a form or plugin that is sending far more mail than usual.', 'modelgain-email-failure-monitor' );
			case 'recipient_rejected':
				return __( 'The receiving server refused these recipients. This affects only those addresses, not your whole site. Check the address for typos or remove it from the list it came from.', 'modelgain-email-failure-monitor' );
			case 'invalid_address':
				return __( 'The address passed to wp_mail() was empty or malformed. Check the notification settings of the plugin shown under Sent by.', 'modelgain-email-failure-monitor' );
			default:
				return __( 'The error did not match a known type. Your SMTP plugin\'s own log usually shows the full error text; check your SMTP plugin documentation or ask your email service.', 'modelgain-email-failure-monitor' );
		}
	}

	/**
	 * Group failures since a time by cause, most frequent first.
	 *
	 * @param list<array<string,mixed>> $failures Stored failures, newest first.
	 * @param int                       $since    Unix time.
	 * @return list<array{cause:string, count:int, last:int, sources:list<string>, example:string}>
	 */
	public static function summarize( array $failures, int $since ): array {
		$groups = array();
		foreach ( $failures as $failure ) {
			$time = isset( $failure['time'] ) ? (int) $failure['time'] : 0;
			if ( $time < $since ) {
				continue;
			}
			$cause = self::classify( $failure );
			if ( ! isset( $groups[ $cause ] ) ) {
				$groups[ $cause ] = array(
					'cause'   => $cause,
					'count'   => 0,
					'last'    => $time,
					'sources' => array(),
					'example' => isset( $failure['message'] ) ? (string) $failure['message'] : '',
				);
			}
			++$groups[ $cause ]['count'];
			$groups[ $cause ]['last'] = max( $groups[ $cause ]['last'], $time );
			$source                   = isset( $failure['source'] ) ? (string) $failure['source'] : '';
			if ( '' !== $source && ! in_array( $source, $groups[ $cause ]['sources'], true ) ) {
				$groups[ $cause ]['sources'][] = $source;
			}
		}
		$groups = array_values( $groups );
		usort(
			$groups,
			static function ( array $a, array $b ): int {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				return $b['last'] <=> $a['last'];
			}
		);
		return $groups;
	}

	/**
	 * Readable name for a stored source such as `plugin:woocommerce`.
	 *
	 * @param string $source Stored source.
	 * @return string
	 */
	public static function source_label( string $source ): string {
		if ( '' === $source ) {
			return '—';
		}
		if ( 'core' === $source ) {
			return __( 'WordPress core', 'modelgain-email-failure-monitor' );
		}
		$parts = explode( ':', $source, 2 );
		if ( 2 !== count( $parts ) ) {
			return $source;
		}
		if ( 'plugin' === $parts[0] ) {
			return self::plugin_name( $parts[1] );
		}
		if ( 'theme' === $parts[0] ) {
			/* translators: %s: theme folder name. */
			return sprintf( __( 'Theme: %s', 'modelgain-email-failure-monitor' ), $parts[1] );
		}
		/* translators: %s: must-use plugin file name. */
		return sprintf( __( 'Must-use plugin: %s', 'modelgain-email-failure-monitor' ), $parts[1] );
	}

	/**
	 * Installed plugin name for a folder slug, or the slug itself.
	 *
	 * @param string $slug Plugin folder.
	 * @return string
	 */
	private static function plugin_name( string $slug ): string {
		static $names = null;
		if ( null === $names ) {
			$names = array();
			if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( function_exists( 'get_plugins' ) ) {
				foreach ( get_plugins() as $file => $plugin ) {
					$folder = dirname( (string) $file );
					if ( '.' !== $folder && isset( $plugin['Name'] ) ) {
						$names[ $folder ] = (string) $plugin['Name'];
					}
				}
			}
		}
		return $names[ $slug ] ?? $slug;
	}

	/**
	 * Controlled diagnostic text kept instead of the mailer's own error text.
	 *
	 * Mailer and server error text can quote parts of the message, so it is never
	 * stored. Only a phrase from the fixed list above and SMTP status codes are kept,
	 * which is enough for classify() to give the same cause.
	 *
	 * @since 2.0.0
	 * @param string $raw Mailer error text.
	 * @return string
	 */
	public static function controlled( string $raw ): string {
		$text  = strtolower( $raw );
		$parts = array();
		foreach ( self::PATTERNS as $needles ) {
			foreach ( $needles as $needle ) {
				if ( 1 !== preg_match( '/^[0-9.]+$/', $needle ) && self::contains( $text, $needle ) ) {
					$parts[] = $needle;
					break 2;
				}
			}
		}
		// Reply codes only where a server puts them: at the start, after a colon, or
		// before an enhanced status code. Other numbers may come from the message itself.
		$codes = array();
		foreach ( array( '/(?:^|:\s*)([45][0-9]{2})(?=[\s\-]|$)/m', '/([45][0-9]{2})(?=[\s\-][245]\.[0-9])/', '/(?<![0-9.])([245]\.[0-9]{1,3}\.[0-9]{1,3})(?![0-9.])/' ) as $pattern ) {
			if ( preg_match_all( $pattern, $text, $matches ) ) {
				$codes = array_merge( $codes, $matches[1] );
			}
		}
		$codes = array_slice( array_values( array_unique( $codes ) ), 0, 3 );
		if ( ! empty( $codes ) ) {
			$parts[] = 'smtp ' . implode( ' ', $codes );
		}
		$out   = empty( $parts ) ? 'unrecognised error (mailer text not stored)' : implode( '; ', $parts );
		$cause = self::classify( array( 'message' => $raw ) );
		if ( 'unknown' !== $cause && self::classify( array( 'message' => $out ) ) !== $cause ) {
			foreach ( self::PATTERNS[ $cause ] as $needle ) {
				if ( self::contains( $text, $needle ) ) {
					$out = ( empty( $parts ) ? '' : $out . '; ' ) . 'smtp ' . $needle;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Word-aware substring test: numeric needles must stand alone.
	 *
	 * @param string $text   Lower-case haystack.
	 * @param string $needle Lower-case needle.
	 * @return bool
	 */
	private static function contains( string $text, string $needle ): bool {
		if ( 1 === preg_match( '/^[0-9.]+$/', $needle ) ) {
			return 1 === preg_match( '/(?<![0-9.])' . preg_quote( $needle, '/' ) . '(?![0-9])/', $text );
		}
		if ( 3 >= strlen( $needle ) ) {
			return 1 === preg_match( '/\b' . preg_quote( $needle, '/' ) . '\b/', $text );
		}
		return false !== strpos( $text, $needle );
	}
}
