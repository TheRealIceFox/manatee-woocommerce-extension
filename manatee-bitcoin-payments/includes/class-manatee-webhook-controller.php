<?php
/**
 * REST webhook controller.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Webhook_Controller {
	private const ALLOWED_EVENTS = array(
		'payment.detected',
		'payment.confirmed',
		'payment.expired',
		'payment.failed',
		'payment.cancelled',
	);

	private Manatee_Logger $logger;
	private array $settings;

	public function __construct() {
		$settings       = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		$this->settings = is_array( $settings ) ? $settings : array();
		$this->logger   = Manatee_Logger::from_gateway_settings();
	}

	public function register_routes(): void {
		register_rest_route(
			'manatee/v1',
			'/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'manatee/v1',
			'/order-payment-status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'order_payment_status' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function order_payment_status( WP_REST_Request $request ): WP_REST_Response {
		$order_id  = absint( $request->get_param( 'order_id' ) );
		$order_key = sanitize_text_field( (string) $request->get_param( 'key' ) );

		if ( 0 === $order_id || '' === $order_key ) {
			return new WP_REST_Response( array( 'message' => __( 'Missing order credentials.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return new WP_REST_Response( array( 'message' => __( 'Order not found.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 404 );
		}

		if ( ! hash_equals( $order->get_order_key(), $order_key ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid order key.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 403 );
		}

		$status                        = sanitize_key( (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true ) );
		$confirmations                 = absint( $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true ) );
		$confirmation_label            = $this->confirmation_label( $confirmations );
		$order_cancelled_after_payment = $order->has_status( 'cancelled' )
			&& in_array( $status, array( 'detected', 'confirmed' ), true );

		return new WP_REST_Response(
			array(
				'payment_status'                => '' !== $status ? $status : 'pending',
				'status_label'                  => $this->status_label( $status ),
				'confirmations'                 => $confirmations,
				'confirmation_label'            => $confirmation_label,
				'is_terminal'                   => in_array( $status, array( 'confirmed', 'expired', 'cancelled', 'failed' ), true ),
				'order_cancelled_after_payment' => $order_cancelled_after_payment,
			),
			200
		);
	}

	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$raw_body = (string) $request->get_body();

		if ( ! $this->is_signature_valid( $request, $raw_body ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid webhook signature.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 401 );
		}

		$event = json_decode( $raw_body, true );
		if ( ! is_array( $event ) || JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid JSON.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		$event_id    = sanitize_text_field(
			$this->first_non_empty(
				(string) $request->get_header( 'x-manatee-event-id' ),
				(string) $request->get_header( 'x-event-id' )
			)
		);
		$header_type = sanitize_text_field(
			$this->first_non_empty(
				(string) $request->get_header( 'x-manatee-event-type' ),
				(string) $request->get_header( 'x-event-type' )
			)
		);
		$body_type   = empty( $event['type'] ) ? '' : sanitize_text_field( (string) $event['type'] );
		if ( '' !== $header_type && '' !== $body_type && $header_type !== $body_type ) {
			return new WP_REST_Response( array( 'message' => __( 'Webhook event type mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}
		$type = $body_type;
		$data = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();

		if ( '' === $event_id || '' === $type || empty( $data['payment_id'] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Missing required webhook fields.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		if ( ! in_array( $type, self::ALLOWED_EVENTS, true ) ) {
			$this->logger->info( 'Ignoring unknown Manatee webhook type.', array( 'type' => $type ) );
			return new WP_REST_Response( array( 'message' => 'ignored' ), 200 );
		}

		$dedupe_key = 'manatee_event_' . md5( $event_id );
		if ( get_transient( $dedupe_key ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Event already processed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 200 );
		}

		$order_id = $this->find_order_id( $data );
		if ( 0 === $order_id ) {
			$this->logger->warning( 'Manatee webhook order was not found.', array( 'event_id' => $event_id ) );
			return new WP_REST_Response( array( 'message' => __( 'Order not found.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 404 );
		}

		if ( ! Manatee_Webhook_Lock::acquire( $order_id ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Order update is busy. Retry delivery.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 503 );
		}

		try {
			// Another delivery may have completed between the initial check and lock acquisition.
			if ( get_transient( $dedupe_key ) ) {
				return new WP_REST_Response( array( 'message' => __( 'Event already processed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 200 );
			}

			// Load order state only after acquisition; pre-lock reads could be stale.
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				return new WP_REST_Response( array( 'message' => __( 'Order not found.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 404 );
			}
			$order->read_meta_data( true );

			return $this->process_locked_event( $order, $type, $data, $event_id, $dedupe_key );
		} finally {
			Manatee_Webhook_Lock::release( $order_id );
		}
	}

	/**
	 * Validate and apply an event after acquiring the order lock.
	 *
	 * @param WC_Order $order Freshly loaded order.
	 * @param string   $type Authenticated event type.
	 * @param array    $data Authenticated event data.
	 * @param string   $event_id Delivery identifier.
	 * @param string   $dedupe_key Transient key for completed delivery.
	 */
	private function process_locked_event( WC_Order $order, string $type, array $data, string $event_id, string $dedupe_key ): WP_REST_Response {
		$payment_intent_id = sanitize_text_field( (string) $data['payment_id'] );
		$stored_intent_id  = Manatee_Order_Meta::get_payment_intent_id( $order );

		if ( '' === $stored_intent_id ) {
			$this->logger->error(
				'Manatee webhook rejected because the order has no stored payment intent.',
				array(
					'event_id'          => $event_id,
					'order_id'          => $order->get_id(),
					'payment_intent_id' => $payment_intent_id,
				)
			);
			return new WP_REST_Response( array( 'message' => __( 'Order payment intent is missing.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 409 );
		}

		if ( $stored_intent_id !== $payment_intent_id ) {
			$this->logger->error(
				'Manatee webhook rejected because the payment intent did not match the order.',
				array(
					'event_id'                  => $event_id,
					'order_id'                  => $order->get_id(),
					'stored_payment_intent_id'  => $stored_intent_id,
					'webhook_payment_intent_id' => $payment_intent_id,
				)
			);
			return new WP_REST_Response( array( 'message' => __( 'Payment intent mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 409 );
		}

		$scope_error = $this->validate_event_scope( $order, $data );
		if ( $scope_error instanceof WP_REST_Response ) {
			return $scope_error;
		}

		$status_error = $this->validate_event_status( $type, $data );
		if ( $status_error instanceof WP_REST_Response ) {
			return $status_error;
		}

		$processed = $this->apply_event_to_order( $order, $type, $data );
		if ( $processed ) {
			set_transient( $dedupe_key, '1', WEEK_IN_SECONDS );
		}

		return new WP_REST_Response( array( 'message' => $processed ? __( 'Webhook processed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) : 'ignored' ), 200 );
	}

	private function is_signature_valid( WP_REST_Request $request, string $raw_body ): bool {
		$secrets = $this->get_webhook_secrets( $raw_body );

		if ( empty( $secrets ) ) {
			$this->logger->error( 'Manatee webhook rejected because no webhook secret is configured.' );
			return false;
		}

		$timestamp = trim( (string) $request->get_header( 'x-manatee-timestamp' ) );
		$signature = trim( (string) $request->get_header( 'x-manatee-signature' ) );

		if ( '' === $timestamp || '' === $signature ) {
			return false;
		}

		foreach ( $secrets as $secret ) {
			if ( $this->is_timestamped_signature_valid( $secret, $signature, $timestamp, $raw_body ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Select the network-scoped webhook secret from the untrusted payload. The
	 * selected secret still has to authenticate the complete raw body before any
	 * payload value is used for order lookup or mutation.
	 *
	 * @return array<int,string>
	 */
	private function get_webhook_secrets( string $raw_body ): array {
		$event         = json_decode( $raw_body, true );
		$asset         = is_array( $event ) && isset( $event['data'] ) && is_array( $event['data'] )
			? sanitize_key( (string) ( $event['data']['asset'] ?? '' ) )
			: '';
		$shared_secret = trim( (string) ( $this->settings['webhook_secret'] ?? '' ) );

		$secrets = '' === $shared_secret ? array() : array( $shared_secret );
		if ( Manatee_Assets::XMR === $asset ) {
			// Accept a previously stored XMR-only secret during migration. New
			// settings expose only the shared environment secret.
			$legacy_xmr_secret = trim( (string) ( $this->settings['xmr_webhook_secret'] ?? '' ) );
			if ( '' !== $legacy_xmr_secret && ! in_array( $legacy_xmr_secret, $secrets, true ) ) {
				$secrets[] = $legacy_xmr_secret;
			}
		}

		return $secrets;
	}

	private function is_timestamped_signature_valid( string $secret, string $signature, string $timestamp, string $raw_body ): bool {
		if ( ! ctype_digit( $timestamp ) ) {
			return false;
		}

		$signed_at = (int) $timestamp;
		if ( abs( time() - $signed_at ) > 5 * MINUTE_IN_SECONDS ) {
			return false;
		}

		return $this->is_body_signature_valid( $secret, $signature, $timestamp . '.' . $raw_body );
	}

	private function is_body_signature_valid( string $secret, string $signature, string $signed_payload ): bool {
		if ( '' === $signature ) {
			return false;
		}

		if ( 0 !== strpos( $signature, 'sha256=' ) ) {
			return false;
		}

		$provided = strtolower( substr( $signature, strlen( 'sha256=' ) ) );
		if ( ! ctype_xdigit( $provided ) ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $signed_payload, $secret );
		return hash_equals( $expected, $provided );
	}

	private function first_non_empty( string ...$values ): string {
		foreach ( $values as $value ) {
			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	private function find_order_id( array $data ): int {
		if ( ! empty( $data['order_id'] ) ) {
			return absint( $data['order_id'] );
		}

		if ( empty( $data['payment_id'] ) ) {
			return 0;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => Manatee_Order_Meta::PAYMENT_INTENT_ID,
				'meta_value' => sanitize_text_field( (string) $data['payment_id'] ),
				'return'     => 'ids',
			)
		);

		return ! empty( $orders ) ? absint( $orders[0] ) : 0;
	}

	private function validate_event_scope( WC_Order $order, array $data ): ?WP_REST_Response {
		$stored_asset = Manatee_Order_Meta::get_asset( $order );
		$event_asset  = isset( $data['asset'] ) ? sanitize_key( (string) $data['asset'] ) : '';

		if ( '' === $event_asset && in_array( $stored_asset, array( Manatee_Assets::BCH, Manatee_Assets::XMR ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Webhook asset is missing.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		if ( '' !== $event_asset && ( ! Manatee_Assets::is_supported( $event_asset ) || $stored_asset !== $event_asset ) ) {
			$this->logger->error(
				'Manatee webhook rejected because the asset did not match the order.',
				array(
					'order_id'     => $order->get_id(),
					'stored_asset' => $stored_asset,
					'event_asset'  => $event_asset,
				)
			);
			return new WP_REST_Response( array( 'message' => __( 'Payment asset mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 409 );
		}

		$stored_network = sanitize_key( (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_NETWORK, true ) );
		$event_network  = isset( $data['network'] ) ? sanitize_key( (string) $data['network'] ) : '';
		if ( '' !== $stored_network && '' === $event_network ) {
			return new WP_REST_Response( array( 'message' => __( 'Webhook network is missing.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		if ( '' !== $stored_network && '' !== $event_network && $stored_network !== $event_network ) {
			$this->logger->error(
				'Manatee webhook rejected because the network did not match the order.',
				array(
					'order_id'       => $order->get_id(),
					'stored_network' => $stored_network,
					'event_network'  => $event_network,
				)
			);
			return new WP_REST_Response( array( 'message' => __( 'Payment network mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 409 );
		}

		return null;
	}

	/**
	 * Ensure an optional payload status agrees with the signed event type.
	 *
	 * @param string              $type Signed webhook event type.
	 * @param array<string,mixed> $data Webhook event data.
	 */
	private function validate_event_status( string $type, array $data ): ?WP_REST_Response {
		$event_status = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : '';
		if ( '' !== $event_status && $event_status !== $this->status_from_event_type( $type ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Webhook payment status mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 400 );
		}

		return null;
	}

	private function apply_event_to_order( WC_Order $order, string $type, array $data ): bool {
		$status         = $this->status_from_event_type( $type );
		$txid           = isset( $data['txid'] ) ? sanitize_text_field( (string) $data['txid'] ) : '';
		$confirmations  = isset( $data['confirmations'] ) ? absint( $data['confirmations'] ) : 0;
		$current_status = sanitize_key( (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true ) );

		if ( $current_status === $status ) {
			$stored_confirmations = absint( $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true ) );
			$this->update_payment_meta( $order, $status, $txid, max( $stored_confirmations, $confirmations ) );
			$order->save();
			return true;
		}

		if ( 'confirmed' === $current_status && 'payment.confirmed' !== $type ) {
			return true;
		}

		if ( $this->is_paid_order( $order ) ) {
			if ( 'payment.confirmed' === $type ) {
				$this->update_payment_meta( $order, $status, $txid, $confirmations );
				$order->save();
			}

			return true;
		}

		if ( 'payment.confirmed' === $type && $order->has_status( array( 'cancelled', 'failed' ) ) ) {
			$this->update_payment_meta( $order, $status, $txid, $confirmations );
			$order->add_order_note(
				sprintf(
					/* translators: %s: cryptocurrency name. */
					__( '%s payment confirmed after order was cancelled or failed. Manual review required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					Manatee_Assets::label( Manatee_Order_Meta::get_asset( $order ) )
				)
			);
			// Conservative choice: leave cancelled/failed unchanged to avoid automatic fulfillment.
			$order->save();
			return true;
		}

		switch ( $type ) {
			case 'payment.detected':
				$this->update_payment_meta( $order, $status, $txid, $confirmations );
				$this->handle_detected( $order, $txid );
				break;
			case 'payment.confirmed':
				$this->update_payment_meta( $order, $status, $txid, $confirmations );
				$this->handle_confirmed( $order, $txid, $confirmations );
				break;
			case 'payment.expired':
				$this->handle_terminal_unpaid_event( $order, 'expired', 'cancelled', $txid, $confirmations, $this->asset_event_note( $order, 'expired' ) );
				break;
			case 'payment.failed':
				$this->handle_terminal_unpaid_event( $order, 'failed', 'failed', $txid, $confirmations, $this->asset_event_note( $order, 'failed' ) );
				break;
			case 'payment.cancelled':
				$this->handle_terminal_unpaid_event( $order, 'cancelled', 'cancelled', $txid, $confirmations, $this->asset_event_note( $order, 'cancelled' ) );
				break;
		}

		$order->save();
		return true;
	}

	private function update_payment_meta( WC_Order $order, string $status, string $txid, int $confirmations ): void {
		if ( '' !== $status ) {
			Manatee_Order_Meta::set_status( $order, $status );
		}

		if ( '' !== $txid ) {
			Manatee_Order_Meta::set_txid( $order, $txid );
		}

		Manatee_Order_Meta::set_confirmations( $order, $confirmations );
	}

	private function status_label( string $status ): string {
		switch ( $status ) {
			case 'detected':
				return __( 'Payment seen, waiting for confirmations', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case 'confirmed':
				return __( 'Payment confirmed', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case 'expired':
				return __( 'Payment expired', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case 'cancelled':
				return __( 'Payment cancelled', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case 'failed':
				return __( 'Payment failed', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case 'pending':
			case '':
				return __( 'Waiting for payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			default:
				return ucfirst( str_replace( '_', ' ', sanitize_text_field( $status ) ) );
		}
	}

	/**
	 * Build a translated confirmation count for status polling.
	 *
	 * @param int $confirmations Current confirmation count.
	 */
	private function confirmation_label( int $confirmations ): string {
		if ( $confirmations <= 0 ) {
			return '';
		}

		return sprintf(
			/* translators: %d: blockchain confirmation count. */
			_n( '%d confirmation', '%d confirmations', $confirmations, 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$confirmations
		);
	}

	private function handle_detected( WC_Order $order, string $txid ): void {
		$asset_label = Manatee_Assets::label( Manatee_Order_Meta::get_asset( $order ) );
		$note        = '' !== $txid
			? sprintf(
				/* translators: 1: cryptocurrency name, 2: transaction id. */
				__( '%1$s payment detected. TXID: %2$s', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				$asset_label,
				$txid
			)
			: sprintf(
				/* translators: %s: cryptocurrency name. */
				__( '%s payment detected.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				$asset_label
			);

		$order->add_order_note( $note );

		if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status( $this->get_order_status_setting( 'order_status_detected', 'on-hold' ) );
		}
	}

	private function handle_confirmed( WC_Order $order, string $txid, int $confirmations ): void {
		$order->add_order_note(
			sprintf(
				/* translators: 1: cryptocurrency name, 2: confirmation count. */
				__( '%1$s payment confirmed with %2$d confirmations.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				Manatee_Assets::label( Manatee_Order_Meta::get_asset( $order ) ),
				$confirmations
			)
		);

		if ( '' !== $txid ) {
			$order->payment_complete( $txid );
		} else {
			$order->payment_complete();
		}

		if ( ! $order->is_paid() ) {
			$order->update_status( $this->get_order_status_setting( 'order_status_confirmed', 'processing' ) );
		}
	}

	private function handle_terminal_unpaid_event( WC_Order $order, string $payment_status, string $order_status, string $txid, int $confirmations, string $note ): void {
		if ( $this->is_paid_order( $order ) ) {
			return;
		}

		$this->update_payment_meta( $order, $payment_status, $txid, $confirmations );
		$order->add_order_note( $note );

		if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status( $order_status );
		}

		$this->maybe_restore_stock( $order );
	}

	private function maybe_restore_stock( WC_Order $order ): void {
		if ( ! Manatee_Order_Meta::was_stock_reduced( $order ) || Manatee_Order_Meta::was_stock_restored( $order ) ) {
			return;
		}

		wc_maybe_increase_stock_levels( $order->get_id() );
		Manatee_Order_Meta::set_stock_restored( $order, true );
	}

	private function asset_event_note( WC_Order $order, string $status ): string {
		$asset_label = Manatee_Assets::label( Manatee_Order_Meta::get_asset( $order ) );

		switch ( $status ) {
			case 'failed':
				return sprintf(
					/* translators: %s: cryptocurrency name. */
					__( '%s payment failed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					$asset_label
				);
			case 'cancelled':
				return sprintf(
					/* translators: %s: cryptocurrency name. */
					__( '%s payment cancelled.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					$asset_label
				);
			case 'expired':
			default:
				return sprintf(
					/* translators: %s: cryptocurrency name. */
					__( '%s payment expired.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					$asset_label
				);
		}
	}

	private function is_paid_order( WC_Order $order ): bool {
		return $order->is_paid() || $order->has_status( array( 'processing', 'completed' ) );
	}

	private function status_from_event_type( string $type ): string {
		return str_replace( 'payment.', '', $type );
	}

	private function get_order_status_setting( string $key, string $fallback_status ): string {
		return $this->normalize_order_status_for_update( $this->settings[ $key ] ?? $fallback_status, $fallback_status );
	}

	private function normalize_order_status_for_update( $status, string $fallback_status ): string {
		$status = sanitize_key( (string) $status );
		$status = preg_replace( '/^wc-/', '', $status );
		if ( ! is_string( $status ) || '' === $status ) {
			return $fallback_status;
		}

		return array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ? $status : $fallback_status;
	}
}
