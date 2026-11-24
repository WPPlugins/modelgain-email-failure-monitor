<?php
/**
 * Explains what this monitor can and cannot observe on this site.
 *
 * @package ModelGainEmailFailureMonitor
 */

namespace ModelGain\WordPress\EmailFailureMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only coverage check.
 */
final class Coverage {
	/**
	 * Inspect how wp_mail() is implemented here.
	 *
	 * @return array{core_wp_mail:bool, replaced_by:string, short_circuit:bool}
	 */
	public function report(): array {
		$file = '';
		if ( function_exists( 'wp_mail' ) ) {
			try {
				$reflection = new \ReflectionFunction( 'wp_mail' );
				$file       = (string) $reflection->getFileName();
			} catch ( \ReflectionException $e ) {
				$file = '';
			}
		}
		$file    = '' === $file ? '' : wp_normalize_path( $file );
		$core    = wp_normalize_path( ABSPATH . 'wp-includes/pluggable.php' );
		$is_core = '' === $file || $file === $core;

		return array(
			'core_wp_mail'  => $is_core,
			'replaced_by'   => $is_core ? '' : self::owner( $file ),
			'short_circuit' => false !== has_filter( 'pre_wp_mail' ),
		);
	}

	/**
	 * Plugin folder (or file) that defines a replacement wp_mail().
	 *
	 * @param string $file Normalised path.
	 * @return string
	 */
	public static function owner( string $file ): string {
		$roots = array(
			wp_normalize_path( WP_PLUGIN_DIR ) . '/',
			wp_normalize_path( WPMU_PLUGIN_DIR ) . '/',
		);
		foreach ( $roots as $root ) {
			if ( 0 === strpos( $file, $root ) ) {
				$relative = substr( $file, strlen( $root ) );
				$parts    = explode( '/', $relative );
				return sanitize_file_name( $parts[0] );
			}
		}
		return sanitize_file_name( basename( $file ) );
	}
}
