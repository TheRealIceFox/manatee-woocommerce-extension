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
		$this->api_base_url = untrailingslashit( esc_url_raw( $api_base_url ) );
		$this->api_key      = trim( $api_key );
		$this->logger       = $logger;
	}

	/**
	 * Create a Bitcoin payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function create_payment_intent( array $payload, string $idempotency_key ): array {
		$endpoint_path = '/v1/btc/payments';
		$response = wp_remote_post(
			$this->build_url( $endpoint_path ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $this->api_key,
					'Content-Type'    => 'application/json',
					'Idempotency-Key' => sanitize_text_field( $idempotency_key ),
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		$data = $this->handle_response( $response, 'create_payment', $endpoint_path );

		if ( empty( $data['id'] ) || empty( $data['address'] ) || empty( $data['amount_sats'] ) ) {
			throw new RuntimeException( 'Manatee API response did not include a payment id, address, or amount.' );
		}

		return $data;
	}

	/**
	 * Retrieve a Bitcoin payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function get_payment_intent( string $payment_intent_id ): array {
		$endpoint_path = '/v1/btc/payments/' . rawurlencode( $payment_intent_id );
		$response = wp_remote_get(
			$this->build_url( $endpoint_path ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
				),
			)
		);

		return $this->handle_response( $response, 'get_payment', $endpoint_path );
	}

	/**
	 * Cancel a pending Bitcoin payment.
	 *
	 * @throws RuntimeException When the request fails.
	 */
	public function cancel_payment_intent( string $payment_intent_id ): array {
		$endpoint_path = '/v1/btc/payments/' . rawurlencode( $payment_intent_id ) . '/cancel';
		$response      = wp_remote_post(
			$this->build_url( $endpoint_path ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => '{}',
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
		$endpoint_path = '/v1/usage';
		$response      = wp_remote_get(
			$this->build_url( $endpoint_path ),
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
				),
			)
		);

		return $this->handle_response( $response, 'test_connection', $endpoint_path );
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
