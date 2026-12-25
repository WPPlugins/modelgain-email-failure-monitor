<?php
/**
 * Builds a sanitized plain-text SMTP incident handoff for a host, mail service or developer.
 *
 * Default output uses a closed schema of fixed categories, aggregate counts, controlled
 * SMTP status codes and generic coverage status only. It never includes site URLs, host or
 * version metadata, full email addresses, recipient domains, installed plugin Name headers,
 * component slugs, coverage replacement slugs, subjects, bodies, credentials or raw mailer
 * text. Optional technical details (major.minor versions and sanitized component/coverage
 * slugs, never plugin Name headers) and optional plugin attribution are both strictly opt-in
 * and off by default.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure plain-text incident handoff formatter.
 */
final class Incident_Handoff {
	/**
	 * Canonical WordPress.org directory URL used only when the user explicitly opts in.
	 */
	public const PLUGIN_URL = 'https://wordpress.org/plugins/modelgain-email-failure-monitor/';

	/**
	 * Closed-schema source category order for deterministic aggregate output.
	 *
	 * @var list<string>
	 */
	private const SOURCE_CATEGORY_ORDER = array(
		'core',
		'plugin',
		'theme',
		'mu-plugin',
		'unknown',
	);

	/**
	 * Build the sanitized plain-text incident handoff summary.
	 *
	 * @param array{failures: list<array<string,mixed>>, hours: array<string, array{s:int,f:int}>, last_success: int, last_failure: int} $data                Normalised outcome store data.
	 * @param array{sent:int, failed:int}                                                                                                $day                 24-hour observed counts.
	 * @param array{sent:int, failed:int}                                                                                                $week                7-day observed counts.
	 * @param array{core_wp_mail:bool, replaced_by:string, short_circuit:bool}                                                           $coverage            Coverage report.
	 * @param int                                                                                                                        $now                 Current Unix timestamp.
	 * @param string                                                                                                                     $wp_version          WordPress version string (used only when $include_details is true).
	 * @param string                                                                                                                     $php_version         PHP version string (used only when $include_details is true).
	 * @param bool                                                                                                                       $include_attribution Whether the user opted in to include the plugin link.
	 * @param bool                                                                                                                       $include_details     Whether the user opted in to include major.minor versions and sanitized slugs.
	 * @return string
	 */
	public static function build(
		array $data,
		array $day,
		array $week,
		array $coverage,
		int $now,
		string $wp_version = '',
		string $php_version = '',
		bool $include_attribution = false,
		bool $include_details = false
	): string {
		$day_sent     = max( 0, $day['sent'] );
		$day_failed   = max( 0, $day['failed'] );
		$week_sent    = max( 0, $week['sent'] );
		$week_failed  = max( 0, $week['failed'] );
		$last_success = max( 0, $data['last_success'] );
		$last_failure = max( 0, $data['last_failure'] );

		$status_line = self::status_summary( $day_failed, $last_success, $last_failure );
		$causes      = Diagnosis::summarize( $data['failures'], $now - Log_Store::HOURS_KEPT * HOUR_IN_SECONDS );

		$lines = array(
			__( 'WordPress Email Failure Handoff', 'modelgain-email-failure-monitor' ),
			/* translators: %s: UTC date and time. */
			sprintf( __( 'Generated: %s', 'modelgain-email-failure-monitor' ), self::utc_time( $now ) ),
			/* translators: %s: current observed status summary. */
			sprintf( __( 'Status: %s', 'modelgain-email-failure-monitor' ), $status_line ),
			'',
			__( 'Observed wp_mail() counts', 'modelgain-email-failure-monitor' ),
			sprintf(
				/* translators: 1: failed count, 2: sent count. */
				__( '- Last 24 hours: %1$d failed, %2$d sent', 'modelgain-email-failure-monitor' ),
				$day_failed,
				$day_sent
			),
			sprintf(
				/* translators: 1: failed count, 2: sent count. */
				__( '- Last 7 days: %1$d failed, %2$d sent', 'modelgain-email-failure-monitor' ),
				$week_failed,
				$week_sent
			),
			sprintf(
				/* translators: %s: UTC timestamp or "None observed". */
				__( '- Last successful send: %s', 'modelgain-email-failure-monitor' ),
				$last_success > 0 ? self::utc_time( $last_success ) : __( 'None observed', 'modelgain-email-failure-monitor' )
			),
			sprintf(
				/* translators: %s: UTC timestamp or "None observed". */
				__( '- Last failure: %s', 'modelgain-email-failure-monitor' ),
				$last_failure > 0 ? self::utc_time( $last_failure ) : __( 'None observed', 'modelgain-email-failure-monitor' )
			),
			'',
			__( 'Likely causes (last 7 days)', 'modelgain-email-failure-monitor' ),
		);

		if ( array() === $causes ) {
			$lines[] = __( '- None recorded.', 'modelgain-email-failure-monitor' );
		} else {
			foreach ( $causes as $index => $group ) {
				$count_text = sprintf(
					/* translators: %d: number of failures. */
					_n( '%d failure', '%d failures', $group['count'], 'modelgain-email-failure-monitor' ),
					$group['count']
				);
				$lines[] = sprintf(
					/* translators: 1: item number, 2: cause label, 3: failure count phrase, 4: UTC timestamp. */
					__( '%1$d. %2$s (%3$s; last seen %4$s)', 'modelgain-email-failure-monitor' ),
					$index + 1,
					self::clean_line( Diagnosis::label( $group['cause'] ) ),
					$count_text,
					self::utc_time( $group['last'] )
				);

				$diagnostic = Diagnosis::controlled( $group['example'] );
				$lines[]    = sprintf(
					/* translators: %s: controlled diagnostic string and SMTP codes. */
					__( '   - Diagnostic: %s', 'modelgain-email-failure-monitor' ),
					self::clean_line( $diagnostic )
				);

				$lines[] = sprintf(
					/* translators: %s: comma-separated closed-schema source categories (WordPress core, Plugin, Theme, Must-use plugin, Unknown). */
					__( '   - Source category: %s', 'modelgain-email-failure-monitor' ),
					implode( ', ', self::source_categories( $group['sources'] ) )
				);

				if ( $include_details ) {
					$slugs   = self::sanitized_source_slugs( $group['sources'] );
					$lines[] = sprintf(
						/* translators: %s: comma-separated sanitized component slugs or "None captured". */
						__( '   - Component slugs (opt-in): %s', 'modelgain-email-failure-monitor' ),
						array() !== $slugs ? implode( ', ', $slugs ) : __( 'None captured', 'modelgain-email-failure-monitor' )
					);
				}

				$lines[] = sprintf(
					/* translators: %s: plain-language next step for this cause. */
					__( '   - Next step: %s', 'modelgain-email-failure-monitor' ),
					self::clean_line( Diagnosis::advice( $group['cause'] ) )
				);
			}
		}

		$lines[] = '';
		$lines[] = __( 'Coverage', 'modelgain-email-failure-monitor' );

		if ( $coverage['core_wp_mail'] ) {
			$lines[] = __( '- wp_mail(): Core wp_mail()', 'modelgain-email-failure-monitor' );
		} else {
			$lines[] = __( '- wp_mail(): Replaced by another plugin (failures only recorded if it fires wp_mail_failed)', 'modelgain-email-failure-monitor' );
			if ( $include_details ) {
				$replaced_by = self::sanitize_folder( $coverage['replaced_by'] );
				$lines[]     = sprintf(
					/* translators: %s: sanitized replacement plugin folder slug. */
					__( '- wp_mail() replacement slug (opt-in): %s', 'modelgain-email-failure-monitor' ),
					'' !== $replaced_by ? $replaced_by : __( 'Unknown', 'modelgain-email-failure-monitor' )
				);
			}
		}

		$lines[] = $coverage['short_circuit']
			? __( '- pre_wp_mail filter: Detected (some sends may bypass core hooks)', 'modelgain-email-failure-monitor' )
			: __( '- pre_wp_mail filter: Not detected', 'modelgain-email-failure-monitor' );

		if ( $include_details ) {
			$lines[] = sprintf(
				/* translators: %s: WordPress major.minor version or Unknown. */
				__( '- WordPress version (opt-in): %s', 'modelgain-email-failure-monitor' ),
				self::major_minor_version( $wp_version )
			);
			$lines[] = sprintf(
				/* translators: %s: PHP major.minor version or Unknown. */
				__( '- PHP version (opt-in): %s', 'modelgain-email-failure-monitor' ),
				self::major_minor_version( $php_version )
			);
		}

		$lines[] = '';
		if ( $include_details ) {
			$lines[] = __( 'Privacy note: Contains aggregate counts, closed-schema categories, controlled SMTP status codes, and opt-in technical details (major.minor versions and sanitized component/coverage slugs). No site URL, email addresses, recipient domains, plugin Name headers, subjects, message bodies, credentials, or raw mailer text are included.', 'modelgain-email-failure-monitor' );
		} else {
			$lines[] = __( 'Privacy note: Contains aggregate counts, closed-schema categories, controlled SMTP status codes, and generic coverage status only. No site URL, host or version metadata, email addresses, recipient domains, plugin names, component slugs, subjects, message bodies, credentials, or raw mailer text are included.', 'modelgain-email-failure-monitor' );
		}

		if ( $include_attribution ) {
			$lines[] = self::attribution_line();
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Map raw or stored source values strictly to closed-schema category labels.
	 *
	 * Never resolves installed plugin Name headers and never emits raw slugs.
	 *
	 * @param array<int, string> $sources Stored source strings.
	 * @return list<string>
	 */
	public static function source_categories( array $sources ): array {
		$found = array();
		foreach ( $sources as $source ) {
			$category           = self::source_category_key( $source );
			$found[ $category ] = true;
		}
		if ( array() === $found ) {
			$found['unknown'] = true;
		}

		$labels = array();
		foreach ( self::SOURCE_CATEGORY_ORDER as $key ) {
			if ( isset( $found[ $key ] ) ) {
				$labels[] = self::source_category_label( $key );
			}
		}
		return $labels;
	}

	/**
	 * Classify a single source into the closed 5-value enum: core, plugin, theme, mu-plugin, unknown.
	 *
	 * @param mixed $raw_source Candidate source string.
	 * @return string
	 */
	public static function source_category_key( $raw_source ): string {
		$clean = Log_Store::sanitize_source( $raw_source );
		if ( 'core' === $clean ) {
			return 'core';
		}
		if ( 0 === strpos( $clean, 'plugin:' ) ) {
			return 'plugin';
		}
		if ( 0 === strpos( $clean, 'theme:' ) ) {
			return 'theme';
		}
		if ( 0 === strpos( $clean, 'mu-plugin:' ) ) {
			return 'mu-plugin';
		}
		return 'unknown';
	}

	/**
	 * Closed-schema human label for a source category enum key.
	 *
	 * @param string $category One of core, plugin, theme, mu-plugin, unknown.
	 * @return string
	 */
	public static function source_category_label( string $category ): string {
		switch ( $category ) {
			case 'core':
				return __( 'WordPress core', 'modelgain-email-failure-monitor' );
			case 'plugin':
				return __( 'Plugin', 'modelgain-email-failure-monitor' );
			case 'theme':
				return __( 'Theme', 'modelgain-email-failure-monitor' );
			case 'mu-plugin':
				return __( 'Must-use plugin', 'modelgain-email-failure-monitor' );
			default:
				return __( 'Unknown', 'modelgain-email-failure-monitor' );
		}
	}

	/**
	 * Optional single-line attribution appended only when the user opts in.
	 *
	 * @return string
	 */
	public static function attribution_line(): string {
		/* translators: %s: WordPress.org plugin directory URL. */
		return sprintf( __( 'Tool: ModelGain Email Failure Monitor (%s)', 'modelgain-email-failure-monitor' ), self::PLUGIN_URL );
	}

	/**
	 * Safe ASCII filename for downloading the handoff text file.
	 *
	 * @param int $now Unix timestamp.
	 * @return string
	 */
	public static function filename( int $now ): string {
		return 'email-failure-handoff-' . gmdate( 'Y-m-d', $now ) . '.txt';
	}

	/**
	 * Return unique, strictly validated source slugs for opt-in technical details only.
	 *
	 * Never resolves installed plugin Name headers.
	 *
	 * @param array<int, string> $sources Stored source strings.
	 * @return list<string>
	 */
	private static function sanitized_source_slugs( array $sources ): array {
		$out = array();
		foreach ( $sources as $source ) {
			$sanitized = Log_Store::sanitize_source( $source );
			if ( '' !== $sanitized && ! in_array( $sanitized, $out, true ) ) {
				$out[] = $sanitized;
			}
		}
		return $out;
	}

	/**
	 * Map observed outcomes to the same severity summary used by Site Health.
	 *
	 * @param int $day_failed   Observed failures in 24 hours.
	 * @param int $last_success Unix time of last success.
	 * @param int $last_failure Unix time of last failure.
	 * @return string
	 */
	private static function status_summary( int $day_failed, int $last_success, int $last_failure ): string {
		if ( $day_failed > 0 && $last_failure > $last_success ) {
			return __( 'Critical — WordPress email is failing to send', 'modelgain-email-failure-monitor' );
		}
		if ( $day_failed > 0 ) {
			return __( 'Warning — Some WordPress emails failed to send recently', 'modelgain-email-failure-monitor' );
		}
		return __( 'Good — No email send failures observed in the last 24 hours', 'modelgain-email-failure-monitor' );
	}

	/**
	 * Format a Unix timestamp in unambiguous UTC.
	 *
	 * @param int $time Unix timestamp.
	 * @return string
	 */
	private static function utc_time( int $time ): string {
		return gmdate( 'Y-m-d H:i', max( 0, $time ) ) . ' UTC';
	}

	/**
	 * Collapse control characters and newlines so a single field cannot break report structure.
	 *
	 * @param string $value Candidate text.
	 * @return string
	 */
	private static function clean_line( string $value ): string {
		$clean = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value );
		return trim( (string) preg_replace( '/\s+/', ' ', $clean ) );
	}

	/**
	 * Extract numeric major.minor version only, stripping distro, host or custom build suffixes.
	 *
	 * @param string $version Candidate version.
	 * @return string
	 */
	private static function major_minor_version( string $version ): string {
		if ( 1 === preg_match( '/^\s*(\d{1,3}\.\d{1,3})\b/', $version, $matches ) ) {
			return $matches[1];
		}
		return __( 'Unknown', 'modelgain-email-failure-monitor' );
	}

	/**
	 * Restrict a replacement plugin folder name to safe path-segment characters (opt-in only).
	 *
	 * @param string $folder Candidate folder name.
	 * @return string
	 */
	private static function sanitize_folder( string $folder ): string {
		$clean = (string) preg_replace( '/[^a-zA-Z0-9._\-]/', '', $folder );
		return substr( $clean, 0, 64 );
	}
}
