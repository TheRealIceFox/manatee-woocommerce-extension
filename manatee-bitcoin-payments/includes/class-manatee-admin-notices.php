<?php
/**
 * Admin notices.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Admin_Notices {
	public static function init_dependency_notice(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render_dependency_notice' ) );
	}

	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_notices', array( __CLASS__, 'render_settings_notices' ) );
	}

	public static function render_dependency_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Manatee Crypto Payments for WooCommerce requires WooCommerce to be installed and active.', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
		);
	}

	public static function render_settings_notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_gateway_settings_screen() ) {
			return;
		}

		self::render_connection_test_notice();

		$settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( empty( $settings['api_key'] ) ) {
			self::render_warning( __( 'Manatee crypto payments are missing an API key.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		}

		if ( empty( $settings['webhook_secret'] ) ) {
			self::render_warning( __( 'Manatee crypto payment webhooks will not work until a webhook secret is configured.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
		}
	}

	private static function is_gateway_settings_screen(): bool {
		// These read-only routing values do not trigger a state change.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page    = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$section = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

		return 'wc-settings' === $page && 'checkout' === $tab && 'manatee_bitcoin' === $section;
	}

	private static function render_connection_test_notice(): void {
		// The query values only select a notice after the nonce-protected admin action redirects.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = isset( $_GET['manatee_connection_test'] ) ? sanitize_key( wp_unslash( $_GET['manatee_connection_test'] ) ) : '';
		if ( '' === $result ) {
			return;
		}

		if ( 'success' === $result ) {
			self::render_success( __( 'Manatee API connection test succeeded.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reason = isset( $_GET['manatee_connection_reason'] ) ? sanitize_key( wp_unslash( $_GET['manatee_connection_reason'] ) ) : '';
		if ( 'missing_credentials' === $reason ) {
			self::render_error( __( 'Manatee API connection test failed because API Base URL or API Key is missing. Enter both values and try again.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
			return;
		}

		self::render_error( __( 'Manatee API connection test failed. Check the API Base URL, API Key, and WooCommerce logs.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ) );
	}

	private static function render_warning( string $message ): void {
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	private static function render_success( string $message ): void {
		printf(
			'<div class="notice notice-success"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	private static function render_error( string $message ): void {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html( $message )
		);
	}
}
