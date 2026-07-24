<?php
/**
 * WooCommerce payment gateway.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Bitcoin_Gateway extends WC_Payment_Gateway {
	private Manatee_Logger $manatee_logger;

	/**
	 * Tracks payment instructions already rendered during the current request.
	 *
	 * @var array<string,bool>
	 */
	private static array $rendered_payment_instructions = array();

	/**
	 * Tracks admin order metadata blocks already rendered during the current request.
	 *
	 * @var array<string,bool>
	 */
	private static array $rendered_admin_order_details = array();

	public function __construct() {
		$this->id                 = 'manatee_bitcoin';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'Bitcoin via Manatee', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$this->method_description = __( 'Accept Bitcoin payments via the Manatee Bitcoin Payment API.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title          = $this->get_option( 'title', __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		$this->description    = $this->get_option( 'description', __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		$this->enabled        = $this->get_option( 'enabled', 'no' );
		$this->manatee_logger = new Manatee_Logger( 'yes' === $this->get_option( 'debug_logging', 'no' ) );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin_order_details' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'maybe_cancel_manatee_payment' ), 10, 2 );
	}

	/**
	 * Gateway setting fields.
	 */
	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'                => array(
				'title'   => __( 'Enable/Disable', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Bitcoin payments via Manatee', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default' => 'no',
			),
			'title'                  => array(
				'title'       => __( 'Title', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method title shown to customers during checkout.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'            => array(
				'title'       => __( 'Description', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description shown to customers during checkout.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'environment_mode'       => array(
				'title'       => __( 'Environment Mode', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Use a testnet Manatee API key for test mode and a mainnet Manatee API key for live mode. The selected value is stored on each order for auditability.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'test',
				'options'     => array(
					'test' => __( 'Test', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					'live' => __( 'Live', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				),
			),
			'api_base_url'           => array(
				'title'       => __( 'API Base URL', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Base URL of the Manatee Bitcoin Payment API.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'https://api.manatee-api.io',
				'desc_tip'    => true,
			),
			'api_key'                => array(
				'title'       => __( 'API Key', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Bearer token used to authenticate with the Manatee API.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'connection_test'        => array(
				'title'       => __( 'Connection Test', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'manatee_connection_test',
				'description' => __( 'Save your API Base URL and API Key, then run a read-only request to /v1/usage.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'webhook_secret'         => array(
				'title'       => __( 'Webhook Secret', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Secret used to verify Manatee webhook signatures.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'webhook_url'            => array(
				'title'       => __( 'Default Webhook URL', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: webhook URL. */
					__( 'Used when no override is configured: %s', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					'<code>' . esc_html( rest_url( 'manatee/v1/webhook' ) ) . '</code>'
				),
			),
			'webhook_url_override'   => array(
				'title'       => __( 'Webhook URL Override', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Optional absolute webhook URL sent to Manatee. Leave empty to use the default WordPress REST URL. The URL must point to this shop endpoint: /wp-json/manatee/v1/webhook.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'confirmations_required' => array(
				'title'             => __( 'Confirmations Required', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'Manatee API accepts values from 1 to 6.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'           => 2,
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 6,
					'step' => 1,
				),
			),
			'order_status_detected'  => array(
				'title'       => __( 'Order Status When Detected', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'select',
				'default'     => 'on-hold',
				'options'     => $this->get_order_status_options(),
				'description' => __( 'Status applied when a Bitcoin transaction is detected but not fully confirmed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'order_status_confirmed' => array(
				'title'       => __( 'Order Status When Confirmed', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'select',
				'default'     => 'processing',
				'options'     => $this->get_order_status_options(),
				'description' => __( 'Fallback status if payment_complete cannot be applied.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'payment_expiry_minutes' => array(
				'title'             => __( 'Payment Expiry Minutes', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'              => 'number',
				'default'           => 30,
				'custom_attributes' => array(
					'min'  => 5,
					'max'  => 1440,
					'step' => 1,
				),
			),
			'debug_logging'          => array(
				'title'   => __( 'Debug Logging', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Log debug information in WooCommerce logs', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default' => 'no',
			),
		);
	}

	/**
	 * Render the Manatee connection test button on the gateway settings screen.
	 */
	public function generate_manatee_connection_test_html( string $key, array $data ): string {
		$field_key   = $this->get_field_key( $key );
		$title       = isset( $data['title'] ) ? (string) $data['title'] : '';
		$description = isset( $data['description'] ) ? (string) $data['description'] : '';
		$test_url    = wp_nonce_url(
			admin_url( 'admin-post.php?action=manatee_test_connection' ),
			'manatee_test_connection'
		);

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $title ); ?></label>
			</th>
			<td class="forminp">
				<a id="<?php echo esc_attr( $field_key ); ?>" class="button" href="<?php echo esc_url( $test_url ); ?>">
					<?php esc_html_e( 'Test API connection', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?>
				</a>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Sanitize settings before saving.
	 */
	public function process_admin_options(): bool {
		$saved = parent::process_admin_options();

		$settings = get_option( 'woocommerce_' . $this->id . '_settings', array() );
		if ( is_array( $settings ) ) {
			$settings = $this->sanitize_gateway_settings( $settings );
			update_option( 'woocommerce_' . $this->id . '_settings', $settings );
		}

		return $saved;
	}

	/**
	 * Process classic checkout payment.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,string>
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Unable to start Bitcoin payment for this order.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		try {
			$client          = $this->get_api_client();
			$idempotency_key = 'manatee_wc_order_' . $order->get_id() . '_' . $order->get_order_key();
			$payload         = $this->build_payment_payload( $order );
			$intent          = $client->create_payment_intent( $payload, $idempotency_key );

			Manatee_Order_Meta::set_payment_intent( $order, $intent );
			Manatee_Order_Meta::set_checkout_context(
				$order,
				(string) ( $intent['fiat_amount'] ?? $this->format_fiat_amount( $order ) ),
				(string) ( $intent['fiat_currency'] ?? $order->get_currency() ),
				(string) ( $intent['exchange_rate'] ?? '' ),
				(string) ( $intent['exchange_rate_timestamp'] ?? '' ),
				(string) ( $intent['pricing_source'] ?? '' ),
				$this->get_environment_mode()
			);
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: %s: payment intent id. */
					__( 'Awaiting Bitcoin payment via Manatee. Payment Intent: %s', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					sanitize_text_field( (string) $intent['id'] )
				)
			);

			if ( ! Manatee_Order_Meta::was_stock_reduced( $order ) ) {
				wc_reduce_stock_levels( $order->get_id() );
				Manatee_Order_Meta::set_stock_reduced( $order, true );
			}

			$order->save();

			if ( WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		} catch ( RuntimeException $exception ) {
			if ( $exception instanceof Manatee_API_Exception && $exception->is_active_webhook_limit() ) {
				return $this->handle_concurrent_payment_limit( $order, $exception );
			}

			$this->manatee_logger->error(
				'Could not create Manatee payment intent.',
				array(
					'order_id' => $order->get_id(),
					'error'    => $exception->getMessage(),
				)
			);

			wc_add_notice( __( 'Bitcoin payment could not be started. Please choose another payment method or try again.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}
	}

	/**
	 * Report exhausted concurrent payment capacity to the customer and store owner.
	 *
	 * @param WC_Order              $order     WooCommerce order being processed.
	 * @param Manatee_API_Exception $exception Structured plan-limit error.
	 * @return array<string,string>
	 */
	private function handle_concurrent_payment_limit( WC_Order $order, Manatee_API_Exception $exception ): array {
		$current = $exception->get_current();
		$allowed = $exception->get_allowed();

		$this->manatee_logger->error(
			'Manatee concurrent payment limit reached.',
			array(
				'order_id'    => $order->get_id(),
				'status_code' => $exception->get_status_code(),
				'current'     => $current,
				'allowed'     => $allowed,
			)
		);

		if ( null !== $current && null !== $allowed ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: current concurrent payments, 2: allowed concurrent payments. */
					__( 'Manatee could not create the Bitcoin payment because the concurrent payment limit was reached (%1$d of %2$d active). Pending payments can be cancelled; confirmed, expired, or cancelled payments release a slot.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					$current,
					$allowed
				)
			);
		} else {
			$order->add_order_note( __( 'Manatee could not create the Bitcoin payment because the concurrent payment limit was reached. Pending payments can be cancelled; confirmed, expired, or cancelled payments release a slot.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		}

		wc_add_notice( __( 'Bitcoin checkout is temporarily at capacity. Please try again shortly or choose another payment method.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
		return array( 'result' => 'failure' );
	}

	/**
	 * Optional receipt page fallback.
	 */
	public function receipt_page( $order_id ): void {
		$this->render_payment_instructions( $order_id );
	}

	/**
	 * Render payment instructions on the order received page.
	 */
	public function thankyou_page( $order_id ): void {
		$this->render_payment_instructions( $order_id );
	}

	/**
	 * Cancel the Manatee payment when a pending WooCommerce order is cancelled.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order object supplied by WooCommerce.
	 */
	public function maybe_cancel_manatee_payment( $order_id, $order = null ): void {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$payment_id = Manatee_Order_Meta::get_payment_intent_id( $order );
		if ( '' === $payment_id ) {
			return;
		}

		$payment_status = sanitize_key( (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true ) );
		if ( ! in_array( $payment_status, array( '', 'pending' ), true ) ) {
			if ( ! Manatee_Order_Meta::was_cancel_review_note_added( $order ) ) {
				$order->add_order_note( __( 'WooCommerce order was cancelled, but the Manatee payment was already in progress. Manual review may be required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
				Manatee_Order_Meta::set_cancel_review_note_added( $order, true );
			}
			$order->save();
			return;
		}

		try {
			$intent = $this->get_api_client()->cancel_payment_intent( $payment_id );
			Manatee_Order_Meta::set_status( $order, (string) ( $intent['status'] ?? 'cancelled' ) );
			$order->add_order_note( __( 'Manatee Bitcoin payment cancelled after WooCommerce order cancellation.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
			$order->save();
		} catch ( RuntimeException $exception ) {
			$this->manatee_logger->error(
				'Could not cancel Manatee payment after WooCommerce order cancellation.',
				array(
					'order_id'   => $order->get_id(),
					'payment_id' => $payment_id,
					'error'      => $exception->getMessage(),
				)
			);
			$order->add_order_note( __( 'Could not cancel the Manatee Bitcoin payment automatically. Manual review required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
			$order->save();
		}
	}

	/**
	 * Render the customer-facing Bitcoin instructions for one WooCommerce order.
	 */
	private function render_payment_instructions( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$address        = (string) $order->get_meta( Manatee_Order_Meta::BITCOIN_ADDRESS, true );
		$amount_sats    = (string) $order->get_meta( Manatee_Order_Meta::AMOUNT_SATS, true );
		$expires_at     = (string) $order->get_meta( Manatee_Order_Meta::EXPIRES_AT, true );
		$payment_id     = (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_INTENT_ID, true );
		$payment_status = (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true );
		$confirmations  = (string) $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true );
		$order_cancelled_after_payment = $order->has_status( 'cancelled' )
			&& in_array( $payment_status, array( 'detected', 'confirmed' ), true );

		if ( '' === $address || '' === $amount_sats ) {
			return;
		}

		$render_key = (string) $order->get_id();
		if ( isset( self::$rendered_payment_instructions[ $render_key ] ) ) {
			return;
		}
		self::$rendered_payment_instructions[ $render_key ] = true;

		$bitcoin_uri  = $this->build_bitcoin_uri( $address, absint( $amount_sats ) );
		$qr_data_uri  = Manatee_QR_Code::svg_data_uri( $bitcoin_uri );

		printf(
			'<section class="manatee-bitcoin-instructions" data-manatee-payment-status data-status-url="%1$s" data-order-id="%2$d" data-order-key="%3$s" data-poll-interval="5000" data-initial-payment-status="%7$s" data-initial-confirmations="%8$s" data-order-cancelled-after-payment="%4$s" data-order-cancelled-detected-text="%5$s" data-order-cancelled-confirmed-text="%6$s">',
			esc_url( rest_url( 'manatee/v1/order-payment-status' ) ),
			absint( $order->get_id() ),
			esc_attr( $order->get_order_key() ),
			$order_cancelled_after_payment ? '1' : '0',
			esc_attr__( 'Your Bitcoin payment was detected, but this order was cancelled. Do not send another payment. Please contact the store; the payment must be reviewed manually and the store will advise you about a possible refund.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			esc_attr__( 'Your Bitcoin payment was confirmed, but this order was cancelled. Do not send another payment. The store must review this payment manually. Please contact the store about fulfilment or a possible refund.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			esc_attr( $payment_status ),
			esc_attr( $confirmations )
		);
		echo '<div class="manatee-payment-card">';
		echo '<div class="manatee-payment-summary">';
		echo '<p class="manatee-payment-eyebrow">' . esc_html__( 'Bitcoin payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</p>';
		echo '<h2>' . esc_html__( 'Send Bitcoin to complete your order', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Send the exact amount below. This page checks for verified payment updates automatically.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</p>';

		echo '<div class="manatee-order-cancelled-notice" data-manatee-order-cancelled-notice role="alert" hidden>';
		echo '<strong>' . esc_html__( 'Order cancelled after payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</strong>';
		echo '<span data-manatee-order-cancelled-message></span>';
		echo '</div>';

		echo '<dl class="manatee-payment-details">';
		$this->render_detail_row( __( 'Amount', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), number_format_i18n( absint( $amount_sats ) ) . ' sats' );
		$this->render_detail_row( __( 'Bitcoin address', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $address, true );

		if ( '' !== $expires_at ) {
			$this->render_detail_row( __( 'Expires at', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $expires_at );
		}
		if ( '' !== $payment_id ) {
			$this->render_detail_row( __( 'Payment ID', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $payment_id, true );
		}
		echo '</dl>';

		echo '<p class="manatee-payment-actions">';
		printf(
			'<a class="button manatee-open-wallet" href="%1$s">%2$s</a>',
			esc_url( $bitcoin_uri ),
			esc_html__( 'Open wallet', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
		);
		echo '</p>';
		echo '</div>';

		echo '<div class="manatee-payment-side">';
		if ( '' !== $qr_data_uri ) {
			printf(
				'<img class="manatee-payment-qr" src="%1$s" alt="%2$s" width="220" height="220" loading="lazy" />',
				esc_attr( $qr_data_uri ),
				esc_attr__( 'Bitcoin payment QR code', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
			);
		}
		echo '<div class="manatee-payment-status">';
		echo '<span>' . esc_html__( 'Status', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</span>';
		echo '<strong data-manatee-status-label>' . esc_html( $this->status_label( $payment_status ) ) . '</strong>';
		if ( '' !== $confirmations ) {
			printf(
				'<small data-manatee-confirmations>%s</small>',
				esc_html(
					sprintf(
						/* translators: %d: Bitcoin confirmation count. */
						_n( '%d confirmation', '%d confirmations', absint( $confirmations ), 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
						absint( $confirmations )
					)
				)
			);
		} else {
			echo '<small data-manatee-confirmations hidden></small>';
		}
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Render one label/value pair in the customer payment summary.
	 */
	private function render_detail_row( string $label, string $value, bool $code = false ): void {
		echo '<div>';
		echo '<dt>' . esc_html( $label ) . '</dt>';
		echo '<dd>';
		if ( $code ) {
			echo '<code>' . esc_html( $value ) . '</code>';
		} else {
			echo esc_html( $value );
		}
		echo '</dd>';
		echo '</div>';
	}

	/**
	 * Build a BIP21 wallet URI from the returned address and satoshi amount.
	 */
	private function build_bitcoin_uri( string $address, int $amount_sats ): string {
		$amount_btc = number_format( $amount_sats / 100000000, 8, '.', '' );
		return 'bitcoin:' . rawurlencode( $address ) . '?amount=' . rawurlencode( $amount_btc );
	}

	/**
	 * Convert stored Manatee payment status values into customer-facing labels.
	 */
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
	 * Render Manatee metadata in admin order details.
	 */
	public function render_admin_order_details( WC_Order $order ): void {
		if ( $this->id !== $order->get_payment_method() ) {
			return;
		}

		$order_id = (string) $order->get_id();
		if ( isset( self::$rendered_admin_order_details[ $order_id ] ) ) {
			return;
		}
		self::$rendered_admin_order_details[ $order_id ] = true;

		$fields = array(
			__( 'Manatee Payment Intent', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) => $order->get_meta( Manatee_Order_Meta::PAYMENT_INTENT_ID, true ),
			__( 'Bitcoin Address', 'manatee-bitcoin-payment-gateway-for-woocommerce' )        => $order->get_meta( Manatee_Order_Meta::BITCOIN_ADDRESS, true ),
			__( 'Amount Sats', 'manatee-bitcoin-payment-gateway-for-woocommerce' )            => $order->get_meta( Manatee_Order_Meta::AMOUNT_SATS, true ),
			__( 'Fiat Amount', 'manatee-bitcoin-payment-gateway-for-woocommerce' )            => $order->get_meta( Manatee_Order_Meta::FIAT_AMOUNT, true ),
			__( 'Currency', 'manatee-bitcoin-payment-gateway-for-woocommerce' )               => $order->get_meta( Manatee_Order_Meta::CURRENCY, true ),
			__( 'Exchange Rate', 'manatee-bitcoin-payment-gateway-for-woocommerce' )          => $order->get_meta( Manatee_Order_Meta::EXCHANGE_RATE, true ),
			__( 'Rate Timestamp', 'manatee-bitcoin-payment-gateway-for-woocommerce' )         => $order->get_meta( Manatee_Order_Meta::RATE_TIMESTAMP, true ),
			__( 'Pricing Source', 'manatee-bitcoin-payment-gateway-for-woocommerce' )         => $order->get_meta( Manatee_Order_Meta::PRICING_SOURCE, true ),
			__( 'Environment', 'manatee-bitcoin-payment-gateway-for-woocommerce' )            => $order->get_meta( Manatee_Order_Meta::ENVIRONMENT_MODE, true ),
			__( 'Payment Status', 'manatee-bitcoin-payment-gateway-for-woocommerce' )         => $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true ),
			__( 'TXID', 'manatee-bitcoin-payment-gateway-for-woocommerce' )                   => $order->get_meta( Manatee_Order_Meta::TXID, true ),
			__( 'Confirmations', 'manatee-bitcoin-payment-gateway-for-woocommerce' )          => $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true ),
		);

		echo '<div class="manatee-order-details">';
		echo '<h4>' . esc_html__( 'Manatee Bitcoin Payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</h4>';

		foreach ( $fields as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}

			printf(
				'<p><strong>%1$s:</strong> %2$s</p>',
				esc_html( $label ),
				esc_html( (string) $value )
			);
		}

		echo '</div>';
	}

	private function build_payment_payload( WC_Order $order ): array {
		$fiat_amount = $this->format_fiat_amount( $order );
		if ( (float) $fiat_amount <= 0 ) {
			throw new RuntimeException( 'Order total must be greater than zero.' );
		}

		$fiat_currency = strtoupper( sanitize_text_field( (string) $order->get_currency() ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $fiat_currency ) ) {
			throw new RuntimeException( 'Order currency is not a valid ISO currency code.' );
		}

		return array(
			'fiat_amount'                => $fiat_amount,
			'fiat_currency'              => $fiat_currency,
			'webhook_url'                => $this->get_webhook_url(),
			'required_confirmations'     => $this->get_confirmations_required(),
			'expires_in'                 => $this->get_payment_expiry_seconds(),
			'underpayment_tolerance_ppm' => 0,
			'reference'                  => 'woocommerce_order_' . $order->get_id(),
		);
	}

	private function get_api_client(): Manatee_API_Client {
		return new Manatee_API_Client(
			$this->get_option( 'api_base_url', 'https://api.manatee-api.io' ),
			$this->get_option( 'api_key', '' ),
			$this->manatee_logger
		);
	}

	private function get_order_status_options(): array {
		$options = array();
		foreach ( wc_get_order_statuses() as $status => $label ) {
			$options[ $this->normalize_order_status_for_storage( $status, 'on-hold' ) ] = $label;
		}

		return $options;
	}

	private function sanitize_gateway_settings( array $settings ): array {
		$settings['enabled']                = $this->sanitize_yes_no( $settings['enabled'] ?? 'no' );
		$settings['title']                  = isset( $settings['title'] ) ? sanitize_text_field( (string) $settings['title'] ) : __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$settings['description']            = isset( $settings['description'] ) ? wp_kses_post( (string) $settings['description'] ) : __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$settings['environment_mode']       = $this->sanitize_environment_mode( $settings['environment_mode'] ?? $settings['test_mode'] ?? 'test' );
		$settings['api_base_url']           = isset( $settings['api_base_url'] ) ? untrailingslashit( esc_url_raw( (string) $settings['api_base_url'] ) ) : '';
		$settings['api_key']                = isset( $settings['api_key'] ) ? sanitize_text_field( (string) $settings['api_key'] ) : '';
		$settings['webhook_secret']         = isset( $settings['webhook_secret'] ) ? sanitize_text_field( (string) $settings['webhook_secret'] ) : '';
		$settings['webhook_url_override']   = isset( $settings['webhook_url_override'] ) ? $this->sanitize_optional_http_url( (string) $settings['webhook_url_override'] ) : '';
		$settings['confirmations_required'] = isset( $settings['confirmations_required'] ) ? (string) min( 6, max( 1, absint( $settings['confirmations_required'] ) ) ) : '2';
		unset( $settings['sats_per_currency_unit'] );
		$settings['order_status_detected']  = $this->normalize_order_status_for_storage( $settings['order_status_detected'] ?? 'on-hold', 'on-hold' );
		$settings['order_status_confirmed'] = $this->normalize_order_status_for_storage( $settings['order_status_confirmed'] ?? 'processing', 'processing' );
		$settings['payment_expiry_minutes'] = isset( $settings['payment_expiry_minutes'] ) ? (string) min( 1440, max( 5, absint( $settings['payment_expiry_minutes'] ) ) ) : '30';
		$settings['debug_logging']          = $this->sanitize_yes_no( $settings['debug_logging'] ?? 'no' );

		return $settings;
	}

	private function sanitize_yes_no( $value ): string {
		return 'yes' === $value ? 'yes' : 'no';
	}

	private function sanitize_environment_mode( $value ): string {
		if ( 'yes' === $value ) {
			return 'test';
		}

		if ( 'no' === $value ) {
			return 'live';
		}

		$value = sanitize_key( (string) $value );
		return in_array( $value, array( 'test', 'live' ), true ) ? $value : 'test';
	}

	private function sanitize_optional_http_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$sanitized = esc_url_raw( $url );
		if ( '' === $sanitized ) {
			return '';
		}

		$scheme = wp_parse_url( $sanitized, PHP_URL_SCHEME );
		return in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ? $sanitized : '';
	}

	private function normalize_order_status_for_storage( $status, string $default ): string {
		$status = sanitize_key( (string) $status );
		$status = preg_replace( '/^wc-/', '', $status );
		if ( ! is_string( $status ) || '' === $status ) {
			return $default;
		}

		$wc_status = 'wc-' . $status;
		return array_key_exists( $wc_status, wc_get_order_statuses() ) ? $status : $default;
	}

	private function format_fiat_amount( WC_Order $order ): string {
		$total = trim( (string) $order->get_total() );
		$total = str_replace( ',', '.', $total );

		if ( '' === $total || ! is_numeric( $total ) ) {
			throw new RuntimeException( 'Order total is not numeric.' );
		}

		return number_format( (float) $total, 2, '.', '' );
	}

	private function get_webhook_url(): string {
		$override = $this->sanitize_optional_http_url( (string) $this->get_option( 'webhook_url_override', '' ) );
		return '' !== $override ? $override : rest_url( 'manatee/v1/webhook' );
	}

	private function get_confirmations_required(): int {
		return min( 6, max( 1, absint( $this->get_option( 'confirmations_required', 2 ) ) ) );
	}

	private function get_payment_expiry_seconds(): int {
		$minutes = min( 1440, max( 5, absint( $this->get_option( 'payment_expiry_minutes', 30 ) ) ) );
		return $minutes * 60;
	}

	private function get_environment_mode(): string {
		return $this->sanitize_environment_mode( $this->get_option( 'environment_mode', $this->get_option( 'test_mode', 'test' ) ) );
	}
}
