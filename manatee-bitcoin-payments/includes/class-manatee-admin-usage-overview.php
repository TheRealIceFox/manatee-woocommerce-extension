<?php
/**
 * Cached account usage overview for gateway settings.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads and renders read-only usage data without coupling it to checkout logic.
 */
class Manatee_Admin_Usage_Overview {
	private const CACHE_TTL = 2 * MINUTE_IN_SECONDS;

	/**
	 * Sanitized API base URL.
	 *
	 * @var string
	 */
	private string $api_base_url;

	/**
	 * Sanitized API credential.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Redacting plugin logger.
	 *
	 * @var Manatee_Logger
	 */
	private Manatee_Logger $logger;

	/**
	 * Initialize the usage overview.
	 *
	 * @param string         $api_base_url API base URL.
	 * @param string         $api_key      API credential.
	 * @param Manatee_Logger $logger       Redacting plugin logger.
	 */
	public function __construct( string $api_base_url, string $api_key, Manatee_Logger $logger ) {
		$this->api_base_url = untrailingslashit( esc_url_raw( $api_base_url ) );
		$this->api_key      = sanitize_text_field( $api_key );
		$this->logger       = $logger;
	}

	/**
	 * Store usage returned by an explicit connection test.
	 *
	 * @param string              $api_base_url API base URL.
	 * @param string              $api_key      API credential.
	 * @param array<string,mixed> $usage        Valid usage response.
	 */
	public static function cache( string $api_base_url, string $api_key, array $usage ): void {
		set_transient( self::cache_key( $api_base_url, $api_key ), $usage, self::CACHE_TTL );
	}

	/**
	 * Refresh usage on the next admin request after checkout reaches capacity.
	 *
	 * @param string $api_base_url API base URL.
	 * @param string $api_key      API credential.
	 */
	public static function invalidate( string $api_base_url, string $api_key ): void {
		delete_transient( self::cache_key( $api_base_url, $api_key ) );
	}

	/**
	 * Render the overview settings row.
	 *
	 * @param string $field_key   Generated WooCommerce field ID.
	 * @param string $description Explanatory settings text.
	 */
	public function render( string $field_key, string $description ): string {
		$usage = $this->get_usage();

		ob_start();
		?>
		<tr valign="top" class="manatee-usage-overview-row">
			<td colspan="2">
				<div id="<?php echo esc_attr( $field_key ); ?>" class="manatee-usage-overview">
					<input type="hidden" name="save" value="1" />
					<div class="manatee-usage-overview__header">
						<div>
							<span class="manatee-usage-overview__eyebrow"><?php esc_html_e( 'Manatee account', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></span>
							<h3><?php esc_html_e( 'Plan usage at a glance', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></h3>
						</div>
						<button class="button" type="submit" name="<?php echo esc_attr( Manatee_Admin_Actions::SAVE_AND_TEST_FIELD ); ?>" value="1"><?php esc_html_e( 'Save, refresh and test connection', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></button>
					</div>

					<?php if ( null === $usage ) : ?>
						<p class="manatee-usage-overview__empty"><?php esc_html_e( 'Enter a valid API Base URL and API Key, then save and test the connection to display current usage and limits.', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></p>
					<?php else : ?>
						<?php $this->render_usage_cards( $usage ); ?>
					<?php endif; ?>

					<p class="description"><?php echo esc_html( $description ); ?></p>
				</div>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render usage cards from a validated API response.
	 *
	 * @param array<string,mixed> $usage Valid usage response.
	 */
	private function render_usage_cards( array $usage ): void {
		$plan_usage = isset( $usage['plan_usage'] ) && is_array( $usage['plan_usage'] ) ? $usage['plan_usage'] : array();
		$limits     = isset( $usage['limits'] ) && is_array( $usage['limits'] ) ? $usage['limits'] : array();
		$confirmed  = isset( $plan_usage['payments_confirmed'] ) ? absint( $plan_usage['payments_confirmed'] ) : 0;
		$allowance  = isset( $limits['payments_confirmed_monthly'] ) ? absint( $limits['payments_confirmed_monthly'] ) : 0;
		$remaining  = max( 0, $allowance - $confirmed );
		$active     = isset( $usage['active_payments_with_webhook'] ) && is_array( $usage['active_payments_with_webhook'] ) ? $usage['active_payments_with_webhook'] : array();
		$networks   = isset( $usage['networks'] ) && is_array( $usage['networks'] ) ? $usage['networks'] : array();
		$active_max = isset( $limits['max_active_webhooks'] ) ? absint( $limits['max_active_webhooks'] ) : 0;

		foreach ( array_keys( $networks ) as $network ) {
			if ( is_string( $network ) && ! isset( $active[ $network ] ) ) {
				$active[ $network ] = 0;
			}
		}
		?>
		<div class="manatee-usage-grid">
			<div class="manatee-usage-card">
				<span><?php esc_html_e( 'Plan', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></span>
				<strong><?php echo esc_html( ucfirst( sanitize_text_field( (string) ( $usage['plan'] ?? 'unknown' ) ) ) ); ?></strong>
			</div>
			<div class="manatee-usage-card">
				<span><?php esc_html_e( 'Mainnet confirmed payments remaining', 'manatee-bitcoin-payment-gateway-for-woocommerce' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $remaining ) ); ?></strong>
				<small>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: confirmed payments used, 2: monthly allowance. */
							__( '%1$s of %2$s used this month', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
							number_format_i18n( $confirmed ),
							number_format_i18n( $allowance )
						)
					);
					?>
				</small>
			</div>
			<?php foreach ( $this->sort_network_usage( $active ) as $network => $count ) : ?>
				<?php
				$network_text = sprintf(
					/* translators: %s: blockchain network name. */
					__( '%s active webhooks', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
					ucfirst( sanitize_key( (string) $network ) )
				);
				?>
				<div class="manatee-usage-card">
					<span><?php echo esc_html( $network_text ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( absint( $count ) ) . ' / ' . number_format_i18n( $active_max ) ); ?></strong>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Load usage from the short-lived cache or the Manatee API.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_usage(): ?array {
		if ( '' === $this->api_base_url || '' === $this->api_key ) {
			return null;
		}

		$cached = get_transient( self::cache_key( $this->api_base_url, $this->api_key ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'unavailable' === $cached ) {
			return null;
		}

		try {
			$usage = ( new Manatee_API_Client( $this->api_base_url, $this->api_key, $this->logger ) )->get_usage();
			self::cache( $this->api_base_url, $this->api_key, $usage );
			return $usage;
		} catch ( RuntimeException $exception ) {
			set_transient( self::cache_key( $this->api_base_url, $this->api_key ), 'unavailable', self::CACHE_TTL );
			$this->logger->warning(
				'Could not load Manatee usage for the gateway settings overview.',
				array( 'error' => $exception->getMessage() )
			);
			return null;
		}
	}

	/**
	 * Build a non-secret cache key for one credential pair.
	 *
	 * @param string $api_base_url API base URL.
	 * @param string $api_key      API credential.
	 */
	private static function cache_key( string $api_base_url, string $api_key ): string {
		return 'manatee_usage_' . substr( hash( 'sha256', untrailingslashit( $api_base_url ) . '|' . $api_key ), 0, 32 );
	}

	/**
	 * Sort network counters into a stable display order.
	 *
	 * @param array<string,mixed> $usage Usage values keyed by network.
	 * @return array<string,mixed>
	 */
	private function sort_network_usage( array $usage ): array {
		$order  = array(
			'mainnet' => 0,
			'testnet' => 1,
			'regtest' => 2,
		);
		$result = array();
		foreach ( $usage as $network => $count ) {
			$network = sanitize_key( (string) $network );
			if ( '' !== $network ) {
				$result[ $network ] = $count;
			}
		}

		uksort(
			$result,
			static function ( string $left, string $right ) use ( $order ): int {
				$position = ( $order[ $left ] ?? 99 ) <=> ( $order[ $right ] ?? 99 );
				return 0 !== $position ? $position : strcmp( $left, $right );
			}
		);

		return $result;
	}
}
