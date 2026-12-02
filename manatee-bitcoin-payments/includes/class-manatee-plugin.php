<?php
/**
 * Central plugin bootstrap.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Manatee_Plugin|null
	 */
	private static ?Manatee_Plugin $instance = null;

	/**
	 * Returns the plugin instance.
	 */
	public static function instance(): Manatee_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize hooks.
	 */
	public function init(): void {
		$this->load_files();

		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_action( 'rest_api_init', array( $this, 'register_webhook_route' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_blocks_asset' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		Manatee_Admin_Notices::init();
		Manatee_Admin_Actions::init();
	}

	/**
	 * Load plugin classes.
	 */
	private function load_files(): void {
		$files = array(
			'class-manatee-logger.php',
			'class-manatee-assets.php',
			'class-manatee-order-meta.php',
			'class-manatee-qr-code.php',
			'class-manatee-api-exception.php',
			'class-manatee-api-client.php',
			'class-manatee-admin-actions.php',
			'class-manatee-admin-usage-overview.php',
			'class-manatee-bitcoin-gateway.php',
			'class-manatee-webhook-lock.php',
			'class-manatee-webhook-controller.php',
			'class-manatee-admin-notices.php',
		);

		foreach ( $files as $file ) {
			require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/' . $file;
		}
	}

	/**
	 * Register WooCommerce gateway class.
	 *
	 * @param array<int,string> $gateways Gateway classes.
	 * @return array<int,string>
	 */
	public function register_gateway( array $gateways ): array {
		$gateways[] = 'Manatee_Bitcoin_Gateway';
		return $gateways;
	}

	/**
	 * Register REST webhook route.
	 */
	public function register_webhook_route(): void {
		$controller = new Manatee_Webhook_Controller();
		$controller->register_routes();
	}

	/**
	 * Register the Checkout Blocks payment script.
	 */
	public function register_blocks_asset(): void {
		wp_register_script(
			'manatee-bitcoin-payments-blocks',
			MANATEE_BTC_PAYMENTS_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			MANATEE_BTC_PAYMENTS_VERSION,
			true
		);
	}

	/**
	 * Load small admin styling for order metadata.
	 */
	public function enqueue_admin_assets(): void {
		wp_enqueue_style(
			'manatee-bitcoin-payments-admin',
			MANATEE_BTC_PAYMENTS_URL . 'assets/css/admin.css',
			array(),
			MANATEE_BTC_PAYMENTS_VERSION
		);

		if ( ! $this->is_gateway_settings_screen() ) {
			return;
		}

		wp_enqueue_script(
			'manatee-bitcoin-payments-admin',
			MANATEE_BTC_PAYMENTS_URL . 'assets/js/admin.js',
			array(),
			MANATEE_BTC_PAYMENTS_VERSION,
			true
		);

		wp_localize_script(
			'manatee-bitcoin-payments-admin',
			'manateeAdminSettings',
			array(
				'showApiKey'        => __( 'Show API key', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'hideApiKey'        => __( 'Hide API key', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'showWebhookSecret' => __( 'Show webhook secret', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'hideWebhookSecret' => __( 'Hide webhook secret', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			)
		);
	}

	/**
	 * Check whether the current admin screen is the Manatee gateway settings.
	 */
	private function is_gateway_settings_screen(): bool {
		// These read-only values only identify the current WooCommerce settings page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';

		return 'wc-settings' === $page && 'checkout' === $tab && 'manatee_bitcoin' === $section;
	}

	/**
	 * Load customer-facing payment instruction styling.
	 */
	public function enqueue_frontend_assets(): void {
		if ( function_exists( 'is_checkout' ) && ! is_checkout() ) {
			return;
		}

		wp_enqueue_style(
			'manatee-bitcoin-payments-frontend',
			MANATEE_BTC_PAYMENTS_URL . 'assets/css/frontend.css',
			array(),
			MANATEE_BTC_PAYMENTS_VERSION
		);

		wp_enqueue_script(
			'manatee-bitcoin-payments-frontend',
			MANATEE_BTC_PAYMENTS_URL . 'assets/js/frontend.js',
			array(),
			MANATEE_BTC_PAYMENTS_VERSION,
			true
		);
	}

	/**
	 * Prepare WooCommerce Blocks integration when the package is available.
	 */
	public function register_blocks_support(): void {
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}

		require_once MANATEE_BTC_PAYMENTS_PATH . 'includes/class-manatee-blocks-payment-method.php';

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $payment_method_registry ): void {
				$payment_method_registry->register( new Manatee_Blocks_Payment_Method() );
			}
		);
	}
}
