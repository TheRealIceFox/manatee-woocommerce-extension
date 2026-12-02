<?php
/**
 * Plugin Name: Manatee Crypto Gateway for WooCommerce
 * Plugin URI: https://manatee-api.io/woocommerce-crypto-payment-gateway/
 * Description: Accept non-custodial Bitcoin, Bitcoin Cash, and Monero payments in WooCommerce with signed payment status updates.
 * Version: 0.4.3
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.3.1
 * Author: Manatee
 * Author URI: https://manatee-api.io
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: manatee-bitcoin-payment-gateway-for-woocommerce
 * Domain Path: /languages
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

define( 'MANATEE_BTC_PAYMENTS_VERSION', '0.4.3' );
define( 'MANATEE_BTC_PAYMENTS_FILE', __FILE__ );
define( 'MANATEE_BTC_PAYMENTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'MANATEE_BTC_PAYMENTS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Register WooCommerce Checkout Blocks support as soon as Blocks is available.
 */
function manatee_btc_payments_register_blocks_support(): void {
	if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-logger.php';
	require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-assets.php';
	require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-bitcoin-gateway.php';
	require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-blocks-payment-method.php';

	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		static function ( $payment_method_registry ): void {
			$payment_method_registry->register( new Manatee_Blocks_Payment_Method() );
		}
	);
}

add_action( 'woocommerce_blocks_loaded', 'manatee_btc_payments_register_blocks_support' );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-admin-notices.php';

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
			Manatee_Admin_Notices::init_dependency_notice();
			return;
		}

		require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-plugin.php';
		Manatee_Plugin::instance()->init();
	},
	11
);
