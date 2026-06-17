<?php
/**
 * Minimal WooCommerce Blocks payment method integration.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Blocks_Payment_Method extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
	protected $name = 'manatee_bitcoin';

	public function initialize(): void {
		$this->settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
	}

	public function is_active(): bool {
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

		return array( 'manatee-bitcoin-payments-blocks' );
	}

	public function get_payment_method_data(): array {
		return array(
			'title'       => isset( $this->settings['title'] ) ? sanitize_text_field( $this->settings['title'] ) : __( 'Bitcoin', 'manatee-bitcoin-payments' ),
			'description' => isset( $this->settings['description'] ) ? wp_kses_post( $this->settings['description'] ) : __( 'Pay securely with Bitcoin.', 'manatee-bitcoin-payments' ),
		);
	}
}
