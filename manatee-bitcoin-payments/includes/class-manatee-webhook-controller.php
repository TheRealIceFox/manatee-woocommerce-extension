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

		$status        = sanitize_key( (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true ) );
		$confirmations = absint( $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true ) );
		$order_cancelled_after_payment = $order->has_status( 'cancelled' )
			&& in_array( $status, array( 'detected', 'confirmed' ), true );

		return new WP_REST_Response(
			array(
				'payment_status' => '' !== $status ? $status : 'pending',
				'status_label'   => $this->status_label( $status ),
				'confirmations'  => $confirmations,
				'is_terminal'    => in_array( $status, array( 'confirmed', 'expired', 'cancelled', 'failed' ), true ),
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

		$event_id = sanitize_text_field(
			$this->first_non_empty(
				(string) $request->get_header( 'x-manatee-event-id' ),
				(string) $request->get_header( 'x-event-id' )
			)
		);
		$type     = sanitize_text_field(
			$this->first_non_empty(
				(string) $request->get_header( 'x-manatee-event-type' ),
				(string) $request->get_header( 'x-event-type' )
			)
		);
		$type     = '' !== $type || empty( $event['type'] ) ? $type : sanitize_text_field( (string) $event['type'] );
		$data     = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();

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

		$order = $this->find_order( $data );
		if ( ! $order ) {
			$this->logger->warning( 'Manatee webhook order was not found.', array( 'event_id' => $event_id ) );
			return new WP_REST_Response( array( 'message' => __( 'Order not found.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 404 );
		}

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
					'event_id'                 => $event_id,
					'order_id'                 => $order->get_id(),
					'stored_payment_intent_id' => $stored_intent_id,
					'webhook_payment_intent_id' => $payment_intent_id,
				)
			);
			return new WP_REST_Response( array( 'message' => __( 'Payment intent mismatch.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) ), 409 );
		}

		$processed = $this->apply_event_to_order( $order, $type, $data );
		if ( $processed ) {
			set_transient( $dedupe_key, '1', WEEK_IN_SECONDS );
		}

		return new WP_REST_Response( array( 'message' => $processed ? __( 'Webhook processed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) : 'ignored' ), 200 );
	}

	private function is_signature_valid( WP_REST_Request $request, string $raw_body ): bool {
		$secret = isset( $this->settings['webhook_secret'] ) ? (string) $this->settings['webhook_secret'] : '';

		if ( '' === $secret ) {
			$this->logger->error( 'Manatee webhook rejected because webhook_secret is not configured.' );
			return false;
		}

		$timestamp = trim( (string) $request->get_header( 'x-manatee-timestamp' ) );
		$signature = trim( (string) $request->get_header( 'x-manatee-signature' ) );

		if ( '' !== $timestamp && '' !== $signature && $this->is_timestamped_signature_valid( $secret, $signature, $timestamp, $raw_body ) ) {
			return true;
		}

		$legacy_signature = trim( (string) $request->get_header( 'x-signature' ) );
		return $this->is_body_signature_valid( $secret, $legacy_signature, $raw_body );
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

	private function find_order( array $data ): ?WC_Order {
		if ( ! empty( $data['order_id'] ) ) {
			$order = wc_get_order( absint( $data['order_id'] ) );
			if ( $order ) {
				return $order;
			}
		}

		if ( empty( $data['payment_id'] ) ) {
			return null;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => Manatee_Order_Meta::PAYMENT_INTENT_ID,
				'meta_value' => sanitize_text_field( (string) $data['payment_id'] ),
				'return'     => 'objects',
			)
		);

		return ! empty( $orders ) && $orders[0] instanceof WC_Order ? $orders[0] : null;
	}

	private function apply_event_to_order( WC_Order $order, string $type, array $data ): bool {
		$status        = isset( $data['status'] ) ? sanitize_text_field( (string) $data['status'] ) : $this->status_from_event_type( $type );
		$txid          = isset( $data['txid'] ) ? sanitize_text_field( (string) $data['txid'] ) : '';
		$confirmations = isset( $data['confirmations'] ) ? absint( $data['confirmations'] ) : 0;

		if ( $this->is_paid_order( $order ) ) {
			if ( in_array( $type, array( 'payment.expired', 'payment.failed', 'payment.cancelled' ), true ) ) {
				return true;
			}

			if ( 'payment.confirmed' === $type ) {
				$this->update_payment_meta( $order, $status, $txid, $confirmations );
				$order->save();
				return true;
			}
		}

		if ( 'payment.confirmed' === $type && $order->has_status( array( 'cancelled', 'failed' ) ) ) {
			$this->update_payment_meta( $order, $status, $txid, $confirmations );
			$order->add_order_note( __( 'Bitcoin payment confirmed after order was cancelled or failed. Manual review required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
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
				$this->handle_terminal_unpaid_event( $order, 'expired', 'cancelled', $txid, $confirmations, __( 'Bitcoin payment expired.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
				break;
			case 'payment.failed':
				$this->handle_terminal_unpaid_event( $order, 'failed', 'failed', $txid, $confirmations, __( 'Bitcoin payment failed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
				break;
			case 'payment.cancelled':
				$this->handle_terminal_unpaid_event( $order, 'cancelled', 'cancelled', $txid, $confirmations, __( 'Bitcoin payment cancelled.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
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

	private function handle_detected( WC_Order $order, string $txid ): void {
		$note = '' !== $txid
			? sprintf(
				/* translators: %s: transaction id. */
				__( 'Bitcoin payment detected. TXID: %s', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				$txid
			)
			: __( 'Bitcoin payment detected.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );

		$order->add_order_note( $note );

		if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status( $this->get_order_status_setting( 'order_status_detected', 'on-hold' ) );
		}
	}

	private function handle_confirmed( WC_Order $order, string $txid, int $confirmations ): void {
		$order->add_order_note(
			sprintf(
				/* translators: %d: confirmation count. */
				__( 'Bitcoin payment confirmed with %d confirmations.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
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

	private function is_paid_order( WC_Order $order ): bool {
		return $order->is_paid() || $order->has_status( array( 'processing', 'completed' ) );
	}

	private function status_from_event_type( string $type ): string {
		return str_replace( 'payment.', '', $type );
	}

	private function get_order_status_setting( string $key, string $default ): string {
		return $this->normalize_order_status_for_update( $this->settings[ $key ] ?? $default, $default );
	}

	private function normalize_order_status_for_update( $status, string $default ): string {
		$status = sanitize_key( (string) $status );
		$status = preg_replace( '/^wc-/', '', $status );
		if ( ! is_string( $status ) || '' === $status ) {
			return $default;
		}

		return array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ? $status : $default;
	}
}
