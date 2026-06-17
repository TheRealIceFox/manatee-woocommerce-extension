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
			esc_html__( 'Manatee Bitcoin Payments for WooCommerce requires WooCommerce to be installed and active.', 'manatee-bitcoin-payments' )
		);
	}

	public static function render_settings_notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_gateway_settings_screen() ) {
			return;
		}

		$settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( empty( $settings['api_key'] ) ) {
			self::render_warning( __( 'Manatee Bitcoin payments are missing an API key.', 'manatee-bitcoin-payments' ) );
		}

		if ( empty( $settings['webhook_secret'] ) ) {
			self::render_warning( __( 'Manatee Bitcoin payment webhooks will not work until a webhook secret is configured.', 'manatee-bitcoin-payments' ) );
		}

		if ( empty( $settings['sats_per_currency_unit'] ) ) {
			self::render_warning( __( 'Manatee Bitcoin payments need a sats-per-currency-unit value because the Manatee API expects amount_sats.', 'manatee-bitcoin-payments' ) );
		}
	}

	private static function is_gateway_settings_screen(): bool {
		$page    = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		$tab     = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

		return 'wc-settings' === $page && 'checkout' === $tab && 'manatee_bitcoin' === $section;
	}

	private static function render_warning( string $message ): void {
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html( $message )
		);
	}
}
