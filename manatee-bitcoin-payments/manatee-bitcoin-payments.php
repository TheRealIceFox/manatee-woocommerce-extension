<?php
/**
 * Plugin Name: Manatee Bitcoin Payment Gateway for WooCommerce
 * Plugin URI: https://manatee-api.io/woocommerce-bitcoin-payment-gateway
 * Description: Accept non-custodial Bitcoin payments in WooCommerce. Manatee verifies incoming Bitcoin transactions and updates your orders automatically.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * Author: Manatee
 * Author URI: https://manatee-api.io
 * Text Domain: manatee-bitcoin-payments
 * Domain Path: /languages
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

define( 'MANATEE_BTC_PAYMENTS_VERSION', '0.1.0' );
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
	require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-gateway.php';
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
	'init',
	static function () {
		load_plugin_textdomain(
			'manatee-bitcoin-payments',
			false,
			dirname( plugin_basename( __FILE__ ) ) . '/languages'
		);
	}
);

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
