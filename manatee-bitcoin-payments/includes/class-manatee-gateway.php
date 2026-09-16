<?php
/**
 * WooCommerce payment gateway.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Bitcoin_Gateway extends WC_Payment_Gateway {
	private const XMR_WALLET_STATUS_CACHE_TTL = 300;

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
		$this->has_fields         = true;
		$this->method_title       = __( 'Crypto via Manatee', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$this->method_description = __( 'Accept non-custodial Bitcoin, Bitcoin Cash, and staged Monero payments through Manatee.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title          = $this->get_checkout_title();
		$this->description    = $this->get_checkout_description();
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
			'usage_overview'         => array(
				'title'       => __( 'Plan usage', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'manatee_usage_overview',
				'description' => __( 'A short-lived cache keeps this overview responsive and avoids repeated API requests.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'checkout_section'       => array(
				'title'       => __( 'Checkout', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'Configure the shared crypto payment method and the assets customers may choose.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'enabled'                => array(
				'title'   => __( 'Enable/Disable', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable crypto payments via Manatee', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default' => 'no',
			),
			'title'                  => array(
				'title'       => __( 'Title', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method title shown to customers during checkout.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => __( 'Pay with crypto', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'            => array(
				'title'       => __( 'Description', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description shown to customers during checkout.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => __( 'Choose Bitcoin, Bitcoin Cash, or Monero.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'enable_btc'             => array(
				'title'       => __( 'Bitcoin (BTC)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Offer Bitcoin in the crypto checkout', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'description' => __( 'Enable this only after configuring a BTC receive wallet for the selected API key network in Manatee.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'yes',
			),
			'enable_bch'             => array(
				'title'       => __( 'Bitcoin Cash (BCH)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Offer Bitcoin Cash in the crypto checkout', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'description' => __( 'Enable this only after configuring a BCH receive wallet for the selected API key network in Manatee.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'no',
			),
			'enable_xmr'             => array(
				'title'       => __( 'Monero (XMR)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Offer Monero in the crypto checkout', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'description' => __( 'Test mode offers XMR on Stagenet. Customers see XMR only when the XMR API key has a configured, synchronized XMR view-only receive wallet in Manatee.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'no',
			),
			'connection_section'     => array(
				'title'       => __( 'Manatee connection', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'Test mode combines BTC/BCH Testnet with XMR Stagenet. Because API keys are network-scoped, staging deployments should configure separate XMR credentials.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'environment_mode'       => array(
				'title'       => __( 'Environment Mode', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Test offers BTC/BCH on Testnet and XMR on Stagenet. XMR Stagenet keeps the legacy XMR-only setup. Live offers BTC/BCH on Mainnet; XMR Mainnet remains disabled. The selected value is stored on each order for auditability.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'test',
				'options'     => array(
					'test' => __( 'Test (BTC/BCH Testnet + XMR Stagenet)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					'stagenet' => __( 'XMR Stagenet', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					'live' => __( 'Live', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				),
			),
			'api_base_url'           => array(
				'title'       => __( 'API Base URL', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Base URL of the Manatee Payment API.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => 'https://api.manatee-api.io',
				'desc_tip'    => true,
			),
			'api_key'                => array(
				'title'       => __( 'BTC/BCH API Key', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Network-scoped bearer token used for BTC and BCH. In local Regtest this can also be used for XMR.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'xmr_api_key'            => array(
				'title'       => __( 'XMR Stagenet API Key', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Optional Stagenet bearer token used only for XMR in Test mode. Leave empty to reuse the BTC/BCH API key, for example with one local Regtest key.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'connection_test'        => array(
				'title'       => __( 'Connection Test', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'manatee_connection_test',
				'description' => __( 'Saves all gateway settings first, then sends a read-only request to /v1/usage.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'webhook_section'        => array(
				'title'       => __( 'Webhook delivery', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'Webhook secrets are network-scoped. Test mode can verify both the BTC/BCH Testnet secret and the XMR Stagenet secret.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'webhook_secret'         => array(
				'title'       => __( 'BTC/BCH Webhook Secret', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Secret used to verify Manatee webhook signatures.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'xmr_webhook_secret'     => array(
				'title'       => __( 'XMR Stagenet Webhook Secret', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Optional secret for XMR Stagenet webhook signatures. Leave empty to reuse the BTC/BCH webhook secret for local Regtest.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'webhook_url'            => array(
				'title'       => __( 'Default Webhook URL', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'manatee_webhook_url',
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
			'processing_section'     => array(
				'title'       => __( 'Payment processing', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'These order and expiry rules apply to all enabled crypto assets.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			),
			'confirmations_required' => array(
				'title'             => __( 'BTC Confirmations Required', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'Manatee API accepts values from 1 to 6.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'           => 2,
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 6,
					'step' => 1,
				),
			),
			'bch_confirmations_required' => array(
				'title'             => __( 'BCH Confirmations Required', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'Manatee API accepts values from 1 to 6.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'           => 3,
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 6,
					'step' => 1,
				),
			),
			'xmr_confirmations_required' => array(
				'title'             => __( 'XMR Confirmations Required', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'Monero accepts values from 10 to 60. XMR is offered on Stagenet and local Regtest in this release.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'default'           => 10,
				'custom_attributes' => array(
					'min'  => 10,
					'max'  => 60,
					'step' => 1,
				),
			),
			'order_status_detected'  => array(
				'title'       => __( 'Order Status When Detected', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'type'        => 'select',
				'default'     => 'on-hold',
				'options'     => $this->get_order_status_options(),
				'description' => __( 'Status applied when a crypto transaction is detected but not fully confirmed.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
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
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $title ); ?></label>
			</th>
			<td class="forminp">
				<button id="<?php echo esc_attr( $field_key ); ?>" class="button" type="submit" name="<?php echo esc_attr( Manatee_Admin_Actions::SAVE_AND_TEST_FIELD ); ?>" value="1">
					<?php esc_html_e( 'Save and test API connection', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?>
				</button>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render current plan usage at the top of the settings screen.
	 */
	public function generate_manatee_usage_overview_html( string $key, array $data ): string {
		$field_key   = $this->get_field_key( $key );
		$description = isset( $data['description'] ) ? (string) $data['description'] : '';
		$overview = new Manatee_Admin_Usage_Overview(
			(string) $this->get_option( 'api_base_url', '' ),
			(string) $this->get_option( 'api_key', '' ),
			$this->manatee_logger
		);

		return $overview->render( $field_key, $description );
	}

	/**
	 * Render the generated webhook URL as a regular settings row.
	 */
	public function generate_manatee_webhook_url_html( string $key, array $data ): string {
		$title       = isset( $data['title'] ) ? (string) $data['title'] : '';
		$description = isset( $data['description'] ) ? (string) $data['description'] : '';

		return sprintf(
			'<tr valign="top"><th scope="row" class="titledesc">%1$s</th><td class="forminp">%2$s</td></tr>',
			esc_html( $title ),
			wp_kses_post( $description )
		);
	}

	/**
	 * Render one shared crypto method with an asset selector.
	 */
	public function payment_fields(): void {
		if ( '' !== trim( (string) $this->description ) ) {
			echo wp_kses_post( wpautop( (string) $this->description ) );
		}

		$assets   = $this->get_enabled_assets();
		$selected = $this->get_submitted_asset();

		if ( 1 === count( $assets ) ) {
			printf( '<input type="hidden" name="manatee_asset" value="%s" />', esc_attr( $assets[0] ) );
			printf(
				'<p class="manatee-asset-single"><strong>%1$s (%2$s)</strong></p>',
				esc_html( Manatee_Assets::label( $assets[0] ) ),
				esc_html( Manatee_Assets::ticker( $assets[0] ) )
			);
			return;
		}

		echo '<fieldset class="manatee-asset-selector"><legend>' . esc_html__( 'Choose a cryptocurrency', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</legend>';
		foreach ( $assets as $asset ) {
			$field_id = 'manatee_asset_' . $asset;
			printf(
				'<label for="%1$s" class="manatee-asset-option"><input id="%1$s" type="radio" name="manatee_asset" value="%2$s" %3$s /><span><strong>%4$s</strong><small>%5$s</small></span></label>',
				esc_attr( $field_id ),
				esc_attr( $asset ),
				checked( $selected, $asset, false ),
				esc_html( Manatee_Assets::label( $asset ) ),
				esc_html( Manatee_Assets::ticker( $asset ) )
			);
		}
		echo '</fieldset>';
	}

	public function validate_fields(): bool {
		if ( '' !== $this->get_submitted_asset() ) {
			return true;
		}

		wc_add_notice( __( 'Please choose an available cryptocurrency.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
		return false;
	}

	/**
	 * Return assets enabled for checkout.
	 *
	 * @return array<int,string>
	 */
	public function get_enabled_assets(): array {
		$assets = array();
		$environment_mode = $this->get_environment_mode();
		if ( 'stagenet' !== $environment_mode ) {
			if ( 'yes' === $this->get_option( 'enable_btc', 'yes' ) ) {
				$assets[] = Manatee_Assets::BTC;
			}
			if ( 'yes' === $this->get_option( 'enable_bch', 'no' ) ) {
				$assets[] = Manatee_Assets::BCH;
			}
		}
		if ( $this->is_xmr_receive_wallet_available() ) {
			$assets[] = Manatee_Assets::XMR;
		}

		return $assets;
	}

	/**
	 * Hide the gateway if its configuration contains no enabled asset.
	 */
	public function is_available(): bool {
		return ! empty( $this->get_enabled_assets() ) && parent::is_available();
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

		// A valid save request may return false when no option value changed. The
		// explicit connection test must still run with the persisted settings.
		if ( $this->should_test_connection_after_save() ) {
			Manatee_Admin_Actions::test_saved_connection();
		}

		return $saved;
	}

	/**
	 * Check whether the merchant requested a connection test with this save.
	 */
	private function should_test_connection_after_save(): bool {
		// WooCommerce verifies its settings nonce before calling process_admin_options().
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification is owned by the WooCommerce settings handler.
		$requested_action = isset( $_POST[ Manatee_Admin_Actions::SAVE_AND_TEST_FIELD ] )
			? sanitize_text_field( wp_unslash( $_POST[ Manatee_Admin_Actions::SAVE_AND_TEST_FIELD ] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return '1' === $requested_action;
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
			wc_add_notice( __( 'Unable to start the crypto payment for this order.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$asset = $this->get_submitted_asset();
		if ( '' === $asset ) {
			wc_add_notice( __( 'Please choose an available cryptocurrency.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		try {
			$client          = $this->get_api_client( $asset );
			$idempotency_key = $this->build_idempotency_key( $order, $asset );
			$payload         = $this->build_payment_payload( $order, $asset );
			$intent          = $client->create_payment_intent( $payload, $idempotency_key, $asset );

			Manatee_Order_Meta::set_payment_intent( $order, $intent, $asset );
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
					/* translators: 1: cryptocurrency name, 2: payment intent id. */
					__( 'Awaiting %1$s payment via Manatee. Payment Intent: %2$s', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					Manatee_Assets::label( $asset ),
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

			wc_add_notice( __( 'Crypto payment could not be started. Please choose another payment method or try again.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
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
					__( 'Manatee could not create the crypto payment because the concurrent payment limit was reached (%1$d of %2$d active). Pending payments can be cancelled; confirmed, expired, or cancelled payments release a slot.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					$current,
					$allowed
				)
			);
		} else {
			$order->add_order_note( __( 'Manatee could not create the crypto payment because the concurrent payment limit was reached. Pending payments can be cancelled; confirmed, expired, or cancelled payments release a slot.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		}

		wc_add_notice( __( 'Crypto checkout is temporarily at capacity. Please try again shortly or choose another payment method.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), 'error' );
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
		if ( in_array( $payment_status, array( 'expired', 'failed', 'cancelled' ), true ) ) {
			return;
		}

		if ( ! in_array( $payment_status, array( '', 'pending' ), true ) ) {
			if ( ! Manatee_Order_Meta::was_cancel_review_note_added( $order ) ) {
				$order->add_order_note( __( 'WooCommerce order was cancelled, but the Manatee payment was already in progress. Manual review may be required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
				Manatee_Order_Meta::set_cancel_review_note_added( $order, true );
			}
			$order->save();
			return;
		}

		try {
			$asset  = Manatee_Order_Meta::get_asset( $order );
			$intent = $this->get_api_client( $asset )->cancel_payment_intent( $payment_id, $asset );
			Manatee_Order_Meta::set_status( $order, (string) ( $intent['status'] ?? 'cancelled' ) );
			$order->add_order_note(
				sprintf(
					/* translators: %s: cryptocurrency name. */
					__( 'Manatee %s payment cancelled after WooCommerce order cancellation.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					Manatee_Assets::label( $asset )
				)
			);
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
			$order->add_order_note( __( 'Could not cancel the Manatee crypto payment automatically. Manual review required.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
			$order->save();
		}
	}

	/**
	 * Render customer-facing payment instructions for one WooCommerce order.
	 */
	private function render_payment_instructions( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$address        = (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_ADDRESS, true );
		$amount_sats    = (string) $order->get_meta( Manatee_Order_Meta::AMOUNT_SATS, true );
		$amount_atomic  = (string) $order->get_meta( Manatee_Order_Meta::AMOUNT_ATOMIC, true );
		$expires_at     = (string) $order->get_meta( Manatee_Order_Meta::EXPIRES_AT, true );
		$payment_id     = (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_INTENT_ID, true );
		$payment_status = (string) $order->get_meta( Manatee_Order_Meta::PAYMENT_STATUS, true );
		$confirmations  = (string) $order->get_meta( Manatee_Order_Meta::CONFIRMATIONS, true );
		$asset          = Manatee_Order_Meta::get_asset( $order );
		$asset_label    = Manatee_Assets::label( $asset );
		$asset_ticker   = Manatee_Assets::ticker( $asset );
		$order_cancelled_after_payment = $order->has_status( 'cancelled' )
			&& in_array( $payment_status, array( 'detected', 'confirmed' ), true );

		$stored_amount = Manatee_Assets::XMR === $asset ? $amount_atomic : $amount_sats;
		if ( '' === $address || '' === $stored_amount ) {
			return;
		}

		$render_key = (string) $order->get_id();
		if ( isset( self::$rendered_payment_instructions[ $render_key ] ) ) {
			return;
		}
		self::$rendered_payment_instructions[ $render_key ] = true;

		$payment_uri     = Manatee_Assets::payment_uri( $asset, $address, $stored_amount );
		$qr_data_uri     = Manatee_QR_Code::svg_data_uri( $payment_uri );
		$display_amount  = Manatee_Assets::display_amount( $asset, $stored_amount );
		$cancelled_detected_text = sprintf(
			/* translators: %s: cryptocurrency name. */
			__( 'Your %s payment was detected, but this order was cancelled. Do not send another payment. Please contact the store; the payment must be reviewed manually and the store will advise you about a possible refund.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_label
		);
		$cancelled_confirmed_text = sprintf(
			/* translators: %s: cryptocurrency name. */
			__( 'Your %s payment was confirmed, but this order was cancelled. Do not send another payment. The store must review this payment manually. Please contact the store about fulfilment or a possible refund.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_label
		);
		$payment_eyebrow = sprintf(
			/* translators: %s: cryptocurrency ticker. */
			__( '%s payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_ticker
		);
		$payment_heading = sprintf(
			/* translators: %s: cryptocurrency name. */
			__( 'Send %s to complete your order', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_label
		);
		$address_label = sprintf(
			/* translators: %s: cryptocurrency ticker. */
			__( '%s address', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_ticker
		);
		$qr_alt = sprintf(
			/* translators: %s: cryptocurrency name. */
			__( '%s payment QR code', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			$asset_label
		);

		printf(
			'<section class="manatee-bitcoin-instructions" data-manatee-payment-status data-status-url="%1$s" data-order-id="%2$d" data-order-key="%3$s" data-poll-interval="5000" data-initial-payment-status="%7$s" data-initial-confirmations="%8$s" data-order-cancelled-after-payment="%4$s" data-order-cancelled-detected-text="%5$s" data-order-cancelled-confirmed-text="%6$s">',
			esc_url( rest_url( 'manatee/v1/order-payment-status' ) ),
			absint( $order->get_id() ),
			esc_attr( $order->get_order_key() ),
			$order_cancelled_after_payment ? '1' : '0',
			esc_attr( $cancelled_detected_text ),
			esc_attr( $cancelled_confirmed_text ),
			esc_attr( $payment_status ),
			esc_attr( $confirmations )
		);
		echo '<div class="manatee-payment-card">';
		echo '<div class="manatee-payment-summary">';
		echo '<p class="manatee-payment-eyebrow">' . esc_html( $payment_eyebrow ) . '</p>';
		echo '<h2>' . esc_html( $payment_heading ) . '</h2>';
		echo '<p>' . esc_html__( 'Send the exact amount below. This page checks for verified payment updates automatically.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</p>';

		echo '<div class="manatee-order-cancelled-notice" data-manatee-order-cancelled-notice role="alert" hidden>';
		echo '<strong>' . esc_html__( 'Order cancelled after payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</strong>';
		echo '<span data-manatee-order-cancelled-message></span>';
		echo '</div>';

		echo '<dl class="manatee-payment-details">';
		$this->render_detail_row( __( 'Amount', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $display_amount );
		$this->render_detail_row( $address_label, $address, true );

		if ( '' !== $expires_at ) {
			$this->render_expiry_detail_row( $expires_at );
		}
		if ( '' !== $payment_id ) {
			$this->render_detail_row( __( 'Payment ID', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $payment_id, true );
		}
		echo '</dl>';

		echo '<p class="manatee-payment-actions">';
		printf(
			'<a class="button manatee-open-wallet" href="%1$s">%2$s</a>',
			esc_url( $payment_uri, Manatee_Assets::wallet_protocols() ),
			esc_html__( 'Open wallet', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
		);
		echo '</p>';
		echo '</div>';

		echo '<div class="manatee-payment-side">';
		if ( '' !== $qr_data_uri ) {
			printf(
				'<img class="manatee-payment-qr" src="%1$s" alt="%2$s" width="220" height="220" loading="lazy" />',
				esc_attr( $qr_data_uri ),
				esc_attr( $qr_alt )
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
						/* translators: %d: blockchain confirmation count. */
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
	 * Render the payment expiry in the store's localized date and time format.
	 *
	 * @param string $expires_at Expiry timestamp returned by the Manatee API.
	 */
	private function render_expiry_detail_row( string $expires_at ): void {
		$timestamp = strtotime( $expires_at );
		if ( false === $timestamp ) {
			$this->render_detail_row( __( 'Expires at', 'manatee-bitcoin-payment-gateway-for-woocommerce' ), $expires_at );
			return;
		}

		$date_format = (string) get_option( 'date_format', 'F j, Y' );
		$formatted   = wp_date( trim( $date_format . ' H:i' ), $timestamp );

		if ( false === $formatted ) {
			$formatted = $expires_at;
		}

		echo '<div>';
		echo '<dt>' . esc_html__( 'Expires at', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</dt>';
		printf(
			'<dd><time datetime="%1$s" data-manatee-local-time>%2$s</time></dd>',
			esc_attr( $expires_at ),
			esc_html( $formatted )
		);
		echo '</div>';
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
			__( 'Asset', 'manatee-bitcoin-payment-gateway-for-woocommerce' )                  => Manatee_Assets::ticker( Manatee_Order_Meta::get_asset( $order ) ),
			__( 'Network', 'manatee-bitcoin-payment-gateway-for-woocommerce' )                => $order->get_meta( Manatee_Order_Meta::PAYMENT_NETWORK, true ),
			__( 'Payment Address', 'manatee-bitcoin-payment-gateway-for-woocommerce' )        => $order->get_meta( Manatee_Order_Meta::PAYMENT_ADDRESS, true ),
			Manatee_Assets::XMR === Manatee_Order_Meta::get_asset( $order ) ? __( 'Amount (piconero)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) : __( 'Amount Sats', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) => Manatee_Assets::XMR === Manatee_Order_Meta::get_asset( $order ) ? $order->get_meta( Manatee_Order_Meta::AMOUNT_ATOMIC, true ) : $order->get_meta( Manatee_Order_Meta::AMOUNT_SATS, true ),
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
		echo '<h4>' . esc_html__( 'Manatee Crypto Payment', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) . '</h4>';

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

	private function build_payment_payload( WC_Order $order, string $asset = Manatee_Assets::BTC ): array {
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
			'required_confirmations'     => $this->get_confirmations_required( $asset ),
			'expires_in'                 => $this->get_payment_expiry_seconds(),
			'underpayment_tolerance_ppm' => 0,
			'reference'                  => 'woocommerce_order_' . $order->get_id(),
		);
	}

	/**
	 * Build a stable idempotency key without exposing the WooCommerce order key.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $asset Selected payment asset.
	 */
	private function build_idempotency_key( WC_Order $order, string $asset ): string {
		$order_key_hash = substr( hash( 'sha256', $order->get_order_key() ), 0, 32 );

		return sprintf(
			'manatee_wc_order_%d_%s_%s',
			$order->get_id(),
			Manatee_Assets::normalize( $asset ),
			$order_key_hash
		);
	}

	private function get_api_client( string $asset = Manatee_Assets::BTC ): Manatee_API_Client {
		$api_key = (string) $this->get_option( 'api_key', '' );
		if ( Manatee_Assets::XMR === Manatee_Assets::normalize( $asset ) ) {
			$xmr_api_key = trim( (string) $this->get_option( 'xmr_api_key', '' ) );
			if ( '' !== $xmr_api_key ) {
				$api_key = $xmr_api_key;
			}
		}

		return new Manatee_API_Client(
			$this->get_option( 'api_base_url', 'https://api.manatee-api.io' ),
			$api_key,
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
		$settings['title']                  = isset( $settings['title'] ) ? sanitize_text_field( (string) $settings['title'] ) : __( 'Pay with crypto', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$settings['description']            = isset( $settings['description'] ) ? wp_kses_post( (string) $settings['description'] ) : __( 'Choose Bitcoin, Bitcoin Cash, or Monero.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$settings['enable_btc']             = $this->sanitize_yes_no( $settings['enable_btc'] ?? 'yes' );
		$settings['enable_bch']             = $this->sanitize_yes_no( $settings['enable_bch'] ?? 'no' );
		$settings['enable_xmr']             = $this->sanitize_yes_no( $settings['enable_xmr'] ?? 'no' );
		if ( 'no' === $settings['enable_btc'] && 'no' === $settings['enable_bch'] && 'no' === $settings['enable_xmr'] ) {
			$settings['enable_btc'] = 'yes';
		}
		$settings['environment_mode']       = $this->sanitize_environment_mode( $settings['environment_mode'] ?? $settings['test_mode'] ?? 'test' );
		$settings['api_base_url']           = isset( $settings['api_base_url'] ) ? untrailingslashit( esc_url_raw( (string) $settings['api_base_url'] ) ) : '';
		$settings['api_key']                = isset( $settings['api_key'] ) ? sanitize_text_field( (string) $settings['api_key'] ) : '';
		$settings['xmr_api_key']            = isset( $settings['xmr_api_key'] ) ? sanitize_text_field( (string) $settings['xmr_api_key'] ) : '';
		$settings['webhook_secret']         = isset( $settings['webhook_secret'] ) ? sanitize_text_field( (string) $settings['webhook_secret'] ) : '';
		$settings['xmr_webhook_secret']     = isset( $settings['xmr_webhook_secret'] ) ? sanitize_text_field( (string) $settings['xmr_webhook_secret'] ) : '';
		$settings['webhook_url_override']   = isset( $settings['webhook_url_override'] ) ? $this->sanitize_optional_http_url( (string) $settings['webhook_url_override'] ) : '';
		$settings['confirmations_required'] = isset( $settings['confirmations_required'] ) ? (string) min( 6, max( 1, absint( $settings['confirmations_required'] ) ) ) : '2';
		$settings['bch_confirmations_required'] = isset( $settings['bch_confirmations_required'] ) ? (string) min( 6, max( 1, absint( $settings['bch_confirmations_required'] ) ) ) : '3';
		$settings['xmr_confirmations_required'] = isset( $settings['xmr_confirmations_required'] ) ? (string) min( 60, max( 10, absint( $settings['xmr_confirmations_required'] ) ) ) : '10';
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
		return in_array( $value, array( 'test', 'stagenet', 'live' ), true ) ? $value : 'test';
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

	private function get_checkout_title(): string {
		$title = trim( (string) $this->get_option( 'title', '' ) );
		if ( '' === $title || ( ( $this->has_multiple_assets_configured() || 'stagenet' === $this->get_environment_mode() ) && __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) === $title ) ) {
			return __( 'Pay with crypto', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		}

		return $title;
	}

	private function get_checkout_description(): string {
		$description = trim( (string) $this->get_option( 'description', '' ) );
		$legacy_bitcoin_description = __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		$legacy_crypto_description  = __( 'Choose Bitcoin or Bitcoin Cash.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		if ( 'stagenet' === $this->get_environment_mode() && ( '' === $description || $legacy_bitcoin_description === $description ) ) {
			return __( 'Pay with Monero (XMR) on Stagenet.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		}
		if ( $this->is_xmr_enabled() && 'test' === $this->get_environment_mode() && $legacy_crypto_description === $description ) {
			return __( 'Choose Bitcoin, Bitcoin Cash, or Monero.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		}
		if ( '' === $description || ( $this->has_multiple_assets_configured() && $legacy_bitcoin_description === $description ) ) {
			return $this->is_xmr_enabled() && 'live' !== $this->get_environment_mode()
				? __( 'Choose Bitcoin, Bitcoin Cash, or Monero.', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
				: __( 'Choose Bitcoin or Bitcoin Cash.', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		}

		return $description;
	}

	private function is_bch_enabled(): bool {
		return 'yes' === $this->get_option( 'enable_bch', 'no' );
	}

	private function is_xmr_enabled(): bool {
		return 'yes' === $this->get_option( 'enable_xmr', 'no' );
	}

	private function has_multiple_assets_configured(): bool {
		$environment_mode = $this->get_environment_mode();
		if ( 'stagenet' === $environment_mode ) {
			return false;
		}

		$asset_count = 'yes' === $this->get_option( 'enable_btc', 'yes' ) ? 1 : 0;
		$asset_count += $this->is_bch_enabled() ? 1 : 0;
		$asset_count += 'test' === $environment_mode && $this->is_xmr_enabled() ? 1 : 0;

		return $asset_count > 1;
	}

	private function get_submitted_asset(): string {
		$asset = '';
		// WooCommerce validates the checkout nonce before invoking a gateway.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_data = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array();

		if ( isset( $post_data['manatee_asset'] ) ) {
			$asset = sanitize_key( (string) $post_data['manatee_asset'] );
		} elseif ( isset( $post_data['payment_data'] ) && is_array( $post_data['payment_data'] ) ) {
			$payment_data = $post_data['payment_data'];
			if ( isset( $payment_data['manatee_asset'] ) ) {
				$asset = sanitize_key( (string) $payment_data['manatee_asset'] );
			} else {
				foreach ( $payment_data as $entry ) {
					if ( is_array( $entry ) && 'manatee_asset' === ( $entry['key'] ?? '' ) ) {
						$asset = sanitize_key( (string) ( $entry['value'] ?? '' ) );
						break;
					}
				}
			}
		}

		$enabled_assets = $this->get_enabled_assets();
		if ( '' === $asset ) {
			return $enabled_assets[0] ?? '';
		}

		return in_array( $asset, $enabled_assets, true ) ? $asset : '';
	}

	private function get_webhook_url(): string {
		$override = $this->sanitize_optional_http_url( (string) $this->get_option( 'webhook_url_override', '' ) );
		return '' !== $override ? $override : rest_url( 'manatee/v1/webhook' );
	}

	private function get_confirmations_required( string $asset = Manatee_Assets::BTC ): int {
		$asset = Manatee_Assets::normalize( $asset );
		if ( Manatee_Assets::XMR === $asset ) {
			return min( 60, max( 10, absint( $this->get_option( 'xmr_confirmations_required', 10 ) ) ) );
		}
		$key     = Manatee_Assets::BCH === $asset ? 'bch_confirmations_required' : 'confirmations_required';
		$default = Manatee_Assets::BCH === $asset ? 3 : 2;

		return min( 6, max( 1, absint( $this->get_option( $key, $default ) ) ) );
	}

	private function get_payment_expiry_seconds(): int {
		$minutes = min( 1440, max( 5, absint( $this->get_option( 'payment_expiry_minutes', 30 ) ) ) );
		return $minutes * 60;
	}

	private function get_environment_mode(): string {
		return $this->sanitize_environment_mode( $this->get_option( 'environment_mode', $this->get_option( 'test_mode', 'test' ) ) );
	}

	/**
	 * XMR is a staged Stagenet integration. Cache the API-key-scoped readiness
	 * probe briefly so checkout rendering never exposes it for a missing or
	 * unsynchronized receive wallet.
	 */
	private function is_xmr_receive_wallet_available(): bool {
		if ( ! $this->is_xmr_enabled() || ! in_array( $this->get_environment_mode(), array( 'test', 'stagenet' ), true ) ) {
			return false;
		}
		$xmr_api_key = trim( (string) $this->get_option( 'xmr_api_key', '' ) );
		if ( '' === $xmr_api_key ) {
			$xmr_api_key = (string) $this->get_option( 'api_key', '' );
		}
		$cache_key = 'manatee_xmr_wallet_ready_' . md5( (string) $this->get_option( 'api_base_url', '' ) . '|' . $xmr_api_key );
		$cached    = get_transient( $cache_key );
		if ( 'yes' === $cached || 'no' === $cached ) {
			return 'yes' === $cached;
		}

		try {
			$status  = $this->get_api_client( Manatee_Assets::XMR )->get_xmr_receive_wallet_status();
			$network = sanitize_key( (string) $status['network'] );
			// Regtest deliberately reuses the staged XMR path in local development
			// after the API key scope is changed in Manatee's DB.
			$ready   = ! empty( $status['configured'] )
				&& ! empty( $status['ready'] )
				&& in_array( $network, array( 'stagenet', 'regtest' ), true );
		} catch ( RuntimeException $exception ) {
			$ready = false;
		}

		set_transient( $cache_key, $ready ? 'yes' : 'no', self::XMR_WALLET_STATUS_CACHE_TTL );
		return $ready;
	}
}
