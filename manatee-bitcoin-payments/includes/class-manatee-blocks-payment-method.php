<?php
/**
 * WooCommerce Blocks payment method integration.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Blocks_Payment_Method extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
	protected $name = 'manatee_bitcoin';

	/**
	 * Gateway settings.
	 *
	 * @var array<string,mixed>
	 */
	protected $settings = array();

	/**
	 * Classic gateway instance used as the source of truth for availability.
	 *
	 * @var Manatee_Bitcoin_Gateway|null
	 */
	private ?Manatee_Bitcoin_Gateway $gateway = null;

	public function initialize(): void {
		$this->settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		if ( class_exists( 'Manatee_Bitcoin_Gateway' ) ) {
			$this->gateway = new Manatee_Bitcoin_Gateway();
		}
	}

	public function is_active(): bool {
		if ( $this->gateway instanceof Manatee_Bitcoin_Gateway && method_exists( $this->gateway, 'is_available' ) ) {
			return $this->gateway->is_available();
		}

		return isset( $this->settings['enabled'] ) && 'yes' === $this->settings['enabled'];
	}

	public function get_payment_method_script_handles(): array {
		wp_register_script(
			'manatee-bitcoin-payments-blocks',
			MANATEE_BTC_PAYMENTS_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			MANATEE_BTC_PAYMENTS_VERSION,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'manatee-bitcoin-payments-blocks', 'manatee-bitcoin-payment-gateway-for-woocommerce', MANATEE_BTC_PAYMENTS_PATH . 'languages' );
		}

		return array( 'manatee-bitcoin-payments-blocks' );
	}

	public function get_payment_method_data(): array {
		return array(
			'title'       => isset( $this->settings['title'] ) ? sanitize_text_field( $this->settings['title'] ) : __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			'description' => isset( $this->settings['description'] ) ? wp_kses_post( $this->settings['description'] ) : __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			'supports'    => $this->get_supported_features(),
		);
	}

	/**
	 * Return supported Blocks checkout features.
	 *
	 * @return array<int,string>
	 */
	public function get_supported_features(): array {
		if ( $this->gateway instanceof Manatee_Bitcoin_Gateway && is_array( $this->gateway->supports ) ) {
			return array_values( array_filter( array_map( 'sanitize_key', $this->gateway->supports ) ) );
		}

		return array( 'products' );
	}
}
