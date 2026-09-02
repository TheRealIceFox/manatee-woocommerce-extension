<?php
/**
 * Admin-only actions for gateway operations.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Admin_Actions {
	/**
	 * Posted field used to request a connection test after saving settings.
	 */
	public const SAVE_AND_TEST_FIELD = 'manatee_test_connection_after_save';

	/**
	 * Register admin-post handlers.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_post_manatee_test_connection', array( __CLASS__, 'test_connection' ) );
	}

	/**
	 * Test the configured Manatee API connection and redirect back to settings.
	 */
	public static function test_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'You are not allowed to test this connection.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'manatee_test_connection' );
		self::run_connection_test();
	}

	/**
	 * Test the connection after WooCommerce has saved the gateway settings.
	 *
	 * WooCommerce verifies the settings nonce before firing the gateway-specific
	 * update hook that calls this method.
	 */
	public static function test_saved_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'You are not allowed to test this connection.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'woocommerce-settings' );
		self::run_connection_test();
	}

	/**
	 * Run the connection test with the persisted gateway settings and redirect.
	 */
	private static function run_connection_test(): void {

		$settings = get_option( 'woocommerce_manatee_bitcoin_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$result = 'success';
		$reason = '';
		$logger = Manatee_Logger::from_gateway_settings();

		$api_base_url = isset( $settings['api_base_url'] ) ? untrailingslashit( esc_url_raw( (string) $settings['api_base_url'] ) ) : '';
		$api_key      = isset( $settings['api_key'] ) ? sanitize_text_field( (string) $settings['api_key'] ) : '';

		if ( '' === $api_base_url || '' === $api_key ) {
			$result = 'failure';
			$reason = 'missing_credentials';
		} else {
			try {
				$client = new Manatee_API_Client(
					$api_base_url,
					$api_key,
					$logger
				);
				$usage = $client->test_connection();
				Manatee_Admin_Usage_Overview::cache( $api_base_url, $api_key, $usage );
			} catch ( RuntimeException $exception ) {
				$result = 'failure';
				$reason = 'request_failed';

				$logger->error(
					'Manatee API connection test failed.',
					array( 'error' => $exception->getMessage() )
				);
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                       => 'wc-settings',
					'tab'                        => 'checkout',
					'section'                    => 'manatee_bitcoin',
					'manatee_connection_test'    => $result,
					'manatee_connection_reason' => $reason,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
