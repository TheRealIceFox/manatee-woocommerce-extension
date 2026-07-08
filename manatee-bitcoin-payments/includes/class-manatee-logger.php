<?php
/**
 * WooCommerce logger wrapper.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Logger {
	private const SOURCE = 'manatee-bitcoin-payment-gateway-for-woocommerce';

	/**
	 * Whether debug-level logging is enabled.
	 *
	 * @var bool
	 */
	private bool $debug_enabled;

	public function __construct( bool $debug_enabled = false ) {
		$this->debug_enabled = $debug_enabled;
	}

	public static function from_gateway_settings(): Manatee_Logger {
		$settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		return new self( isset( $settings['debug_logging'] ) && 'yes' === $settings['debug_logging'] );
	}

	public function debug( string $message, array $context = array() ): void {
		if ( $this->debug_enabled ) {
			$this->log( 'debug', $message, $context );
		}
	}

	public function info( string $message, array $context = array() ): void {
		if ( $this->debug_enabled ) {
			$this->log( 'info', $message, $context );
		}
	}

	public function warning( string $message, array $context = array() ): void {
		if ( $this->debug_enabled ) {
			$this->log( 'warning', $message, $context );
		}
	}

	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	private function log( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger = wc_get_logger();
		$logger->log(
			$level,
			$message,
			array(
				'source'  => self::SOURCE,
				'context' => $this->mask_sensitive_values( $context ),
			)
		);
	}

	public function redact( $value ) {
		if ( is_array( $value ) ) {
			return $this->mask_sensitive_values( $value );
		}

		if ( is_string( $value ) ) {
			return $this->redact_sensitive_string( $value );
		}

		return $value;
	}

	private function mask_sensitive_values( array $context ): array {
		$sensitive_key_fragments = array( 'api_key', 'api-key', 'authorization', 'bearer', 'secret', 'signature', 'token', 'password' );

		foreach ( $context as $key => $value ) {
			$normalized_key = strtolower( (string) $key );

			foreach ( $sensitive_key_fragments as $fragment ) {
				if ( false !== strpos( $normalized_key, $fragment ) ) {
					$context[ $key ] = '***';
					continue 2;
				}
			}

			if ( is_array( $value ) ) {
				$context[ $key ] = $this->mask_sensitive_values( $value );
				continue;
			}

			if ( is_string( $value ) ) {
				$context[ $key ] = $this->redact_sensitive_string( $value );
			}
		}

		return $context;
	}

	private function redact_sensitive_string( string $value ): string {
		$redacted = preg_replace( '/Bearer\s+[A-Za-z0-9._~+\/=-]+/i', 'Bearer ***', $value );
		if ( null === $redacted ) {
			$redacted = $value;
		}

		$redacted = preg_replace( '/\b[a-f0-9]{48,}\b/i', '***', $redacted );
		if ( null === $redacted ) {
			$redacted = $value;
		}

		if ( preg_match( '/^[A-Za-z0-9._~+\/=-]{64,}$/', $redacted ) ) {
			return '***';
		}

		return $redacted;
	}
}
