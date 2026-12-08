<?php
/**
 * Manatee API client.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_API_Client {
	private string $api_base_url;
	private string $api_key;
	private Manatee_Logger $logger;

	public function __construct( string $api_base_url, string $api_key, Manatee_Logger $logger ) {
		$this->api_base_url = $this->normalize_api_base_url( $api_base_url );
		$this->api_key      = trim( $api_key );
		$this->logger       = $logger;
	}

	/**
	 * Create an on-chain payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function create_payment_intent( array $payload, string $idempotency_key, string $asset = Manatee_Assets::BTC ): array {
		$asset         = $this->require_supported_asset( $asset );
		$endpoint_path = Manatee_Assets::payments_path( $asset );
		$response      = wp_remote_post(
			$this->build_url( $endpoint_path ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'   => 'Bearer ' . $this->api_key,
					'Content-Type'    => 'application/json',
					'Idempotency-Key' => sanitize_text_field( $idempotency_key ),
				),
				'body'        => wp_json_encode( $payload ),
			)
		);

		$data = $this->handle_response( $response, 'create_payment', $endpoint_path );

		$amount_field = Manatee_Assets::XMR === $asset ? 'amount_atomic' : 'amount_sats';
		if (
			! isset( $data['id'], $data['address'], $data[ $amount_field ] )
			|| ! is_string( $data['id'] )
			|| '' === trim( $data['id'] )
			|| ! is_string( $data['address'] )
			|| '' === trim( $data['address'] )
			|| ( Manatee_Assets::XMR === $asset && ! is_string( $data[ $amount_field ] ) )
			|| ! $this->is_positive_integer( $data[ $amount_field ] )
			|| ( Manatee_Assets::XMR === $asset && ( ! isset( $data['atomic_unit'] ) || 'piconero' !== $data['atomic_unit'] ) )
		) {
			throw new RuntimeException( 'Manatee API response did not include a payment id, address, or amount.' );
		}

		if ( isset( $data['asset'] ) && ! is_string( $data['asset'] ) ) {
			throw new RuntimeException( 'Manatee API response included an invalid asset.' );
		}
		$response_asset = isset( $data['asset'] ) ? sanitize_key( $data['asset'] ) : '';
		if ( '' !== $response_asset && $asset !== $response_asset ) {
			throw new RuntimeException( 'Manatee API response asset did not match the requested asset.' );
		}
		if ( in_array( $asset, array( Manatee_Assets::BCH, Manatee_Assets::XMR ), true ) && '' === $response_asset ) {
			throw new RuntimeException( 'Manatee scoped API response did not include an asset.' );
		}

		if ( isset( $data['network'] ) && ! is_string( $data['network'] ) ) {
			throw new RuntimeException( 'Manatee API response included an invalid network.' );
		}
		$response_network = isset( $data['network'] ) ? sanitize_key( $data['network'] ) : '';
		if ( in_array( $asset, array( Manatee_Assets::BCH, Manatee_Assets::XMR ), true ) && '' === $response_network ) {
			throw new RuntimeException( 'Manatee scoped API response did not include a network.' );
		}
		if ( '' !== $response_network && ! in_array( $response_network, array( 'mainnet', 'testnet', 'stagenet', 'regtest' ), true ) ) {
			throw new RuntimeException( 'Manatee API response included an unsupported network.' );
		}

		return $data;
	}

	/**
	 * Retrieve an on-chain payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function get_payment_intent( string $payment_intent_id, string $asset = Manatee_Assets::BTC ): array {
		$endpoint_path = Manatee_Assets::payments_path( $this->require_supported_asset( $asset ) ) . '/' . rawurlencode( $payment_intent_id );
		$response      = wp_remote_get(
			$this->build_url( $endpoint_path ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $this->api_key,
				),
			)
		);

		return $this->handle_response( $response, 'get_payment', $endpoint_path );
	}

	/**
	 * Cancel a pending on-chain payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function cancel_payment_intent( string $payment_intent_id, string $asset = Manatee_Assets::BTC ): array {
		$endpoint_path = Manatee_Assets::payments_path( $this->require_supported_asset( $asset ) ) . '/' . rawurlencode( $payment_intent_id ) . '/cancel';
		$response      = wp_remote_post(
			$this->build_url( $endpoint_path ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'        => '{}',
			)
		);

		return $this->handle_response( $response, 'cancel_payment', $endpoint_path );
	}

	/**
	 * Verify that the configured API base URL and key can reach Manatee.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function test_connection(): array {
		return $this->get_usage();
	}

	/**
	 * Retrieve current account usage and plan limits.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function get_usage(): array {
		$endpoint_path = '/v1/usage';
		$response      = wp_remote_get(
			$this->build_url( $endpoint_path ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $this->api_key,
				),
			)
		);

		return $this->handle_response( $response, 'get_usage', $endpoint_path );
	}

	/**
	 * Return the non-sensitive XMR wallet readiness for this API-key scope.
	 *
	 * @throws RuntimeException When the request fails or the response is malformed.
	 */
	public function get_xmr_receive_wallet_status(): array {
		$endpoint_path = '/v1/xmr/receive-wallet-status';
		$response      = wp_remote_get(
			$this->build_url( $endpoint_path ),
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $this->api_key,
				),
			)
		);
		$data          = $this->handle_response( $response, 'get_xmr_receive_wallet_status', $endpoint_path );

		if (
			! isset( $data['asset'], $data['network'], $data['configured'], $data['ready'] )
			|| Manatee_Assets::XMR !== sanitize_key( (string) $data['asset'] )
			|| ! is_string( $data['network'] )
			|| ! is_bool( $data['configured'] )
			|| ! is_bool( $data['ready'] )
		) {
			throw new RuntimeException( 'Manatee API returned invalid XMR wallet status.' );
		}

		return $data;
	}

	private function require_supported_asset( string $asset ): string {
		$asset = sanitize_key( $asset );
		if ( ! Manatee_Assets::is_supported( $asset ) ) {
			throw new InvalidArgumentException( 'Unsupported Manatee payment asset.' );
		}

		return $asset;
	}

	/**
	 * Check that a decoded API value represents a positive integer.
	 *
	 * @param mixed $value Decoded JSON value.
	 */
	private function is_positive_integer( $value ): bool {
		if ( is_int( $value ) ) {
			return $value > 0;
		}

		return is_string( $value )
			&& 1 === preg_match( '/^[1-9][0-9]*$/', $value );
	}

	/**
	 * Accept HTTPS, with an explicit test-only exception for local HTTP development.
	 *
	 * @param string $api_base_url Configured API base URL.
	 */
	private function normalize_api_base_url( string $api_base_url ): string {
		$api_base_url = untrailingslashit( esc_url_raw( trim( $api_base_url ) ) );
		$parts        = wp_parse_url( $api_base_url );

		if ( ! is_array( $parts ) ) {
			return '';
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = (string) ( $parts['host'] ?? '' );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
			return '';
		}
		if ( 'http' === $scheme ) {
			$settings           = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
			$test_mode          = is_array( $settings ) && 'test' === ( $settings['environment_mode'] ?? '' );
			$local_host         = in_array( strtolower( $host ), array( 'localhost', '127.0.0.1', 'host.docker.internal' ), true );
			$local_http_enabled = defined( 'MANATEE_ALLOW_INSECURE_LOCAL_API' ) && true === MANATEE_ALLOW_INSECURE_LOCAL_API;
			if ( ! $local_http_enabled || ! $test_mode || ! $local_host ) {
				throw new RuntimeException( 'Manatee API requires HTTPS. Local HTTP requires test mode and MANATEE_ALLOW_INSECURE_LOCAL_API.' );
			}
		}

		foreach ( array( 'user', 'pass', 'query', 'fragment' ) as $disallowed_part ) {
			if ( isset( $parts[ $disallowed_part ] ) ) {
				return '';
			}
		}

		return $api_base_url;
	}

	private function build_url( string $path ): string {
		if ( '' === $this->api_base_url ) {
			throw new RuntimeException( 'Manatee API base URL is empty.' );
		}

		return $this->api_base_url . $path;
	}

	private function handle_response( $response, string $operation, string $endpoint_path ): array {
		if ( is_wp_error( $response ) ) {
			$this->logger->error(
				'Manatee API request failed.',
				array(
					'operation'     => $operation,
					'endpoint_path' => $endpoint_path,
					'error'         => $response->get_error_message(),
				)
			);
			throw new RuntimeException( 'Manatee API request failed.' );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );

		if ( $status_code < 200 || $status_code > 299 ) {
			$this->logger->error(
				'Manatee API returned an unsuccessful status code.',
				array(
					'operation'     => $operation,
					'endpoint_path' => $endpoint_path,
					'status_code'   => $status_code,
					'body_preview'  => $this->get_redacted_body_preview( $body ),
				)
			);
			$error_data = $this->decode_error_response( $body );
			$exception  = new Manatee_API_Exception(
				$status_code,
				$this->get_error_string( $error_data, 'error' ),
				$this->get_error_string( $error_data, 'limit' ),
				$this->get_error_integer( $error_data, 'current' ),
				$this->get_error_integer( $error_data, 'allowed' )
			);
			throw $exception;
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || JSON_ERROR_NONE !== json_last_error() ) {
			$this->logger->error(
				'Manatee API returned invalid JSON.',
				array(
					'operation'     => $operation,
					'endpoint_path' => $endpoint_path,
					'body_preview'  => $this->get_redacted_body_preview( $body ),
				)
			);
			throw new RuntimeException( 'Manatee API returned invalid JSON.' );
		}

		return $data;
	}

	/**
	 * Decode the controlled fields used by structured API errors.
	 *
	 * @param string $body Raw API response body.
	 * @return array<string,mixed>
	 */
	private function decode_error_response( string $body ): array {
		$data = json_decode( $body, true );

		return is_array( $data ) && JSON_ERROR_NONE === json_last_error() ? $data : array();
	}

	/**
	 * Read and sanitize a string field from an API error.
	 *
	 * @param array<string,mixed> $data Error response data.
	 * @param string              $key  Error response field name.
	 */
	private function get_error_string( array $data, string $key ): string {
		return isset( $data[ $key ] ) && is_string( $data[ $key ] )
			? sanitize_key( $data[ $key ] )
			: '';
	}

	/**
	 * Read an integer field from an API error.
	 *
	 * @param array<string,mixed> $data Error response data.
	 * @param string              $key  Error response field name.
	 */
	private function get_error_integer( array $data, string $key ): ?int {
		return isset( $data[ $key ] ) && is_numeric( $data[ $key ] )
			? (int) $data[ $key ]
			: null;
	}

	private function get_redacted_body_preview( string $body ): string {
		$preview = function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 500 ) : substr( $body, 0, 500 );
		$preview = $this->logger->redact( $preview );

		return is_string( $preview ) ? $preview : '';
	}
}
