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
		if ( empty( $this->get_enabled_asset_data() ) ) {
			return false;
		}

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
			'title'       => $this->gateway instanceof Manatee_Bitcoin_Gateway ? $this->gateway->title : __( 'Pay with crypto', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			'description' => $this->gateway instanceof Manatee_Bitcoin_Gateway ? wp_kses_post( $this->gateway->description ) : __( 'Choose Bitcoin, Bitcoin Cash, or Monero.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			'assets'      => $this->get_enabled_asset_data(),
			'chooseLabel' => __( 'Choose a cryptocurrency', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			'supports'    => $this->get_supported_features(),
		);
	}

	/**
	 * Return customer-facing data for enabled assets.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function get_enabled_asset_data(): array {
		$assets = $this->gateway instanceof Manatee_Bitcoin_Gateway
			? $this->gateway->get_enabled_assets()
			: array( Manatee_Assets::BTC );

		return array_map(
			static function ( string $asset ): array {
				return array(
					'id'     => $asset,
					'label'  => Manatee_Assets::label( $asset ),
					'ticker' => Manatee_Assets::ticker( $asset ),
				);
			},
			$assets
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
