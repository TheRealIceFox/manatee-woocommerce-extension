<?php
/**
 * Supported payment asset definitions.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central asset metadata used across checkout and API operations.
 */
class Manatee_Assets {
	public const BTC = 'btc';
	public const BCH = 'bch';

	/**
	 * Return all assets supported by this plugin version.
	 *
	 * @return array<int,string>
	 */
	public static function all(): array {
		return array( self::BTC, self::BCH );
	}

	/**
	 * Check whether an asset has a supported Manatee API route.
	 *
	 * @param string $asset Asset identifier.
	 */
	public static function is_supported( string $asset ): bool {
		return in_array( sanitize_key( $asset ), self::all(), true );
	}

	/**
	 * Normalize an asset identifier, falling back for legacy BTC orders.
	 *
	 * @param string $asset    Asset identifier.
	 * @param string $fallback Fallback for missing legacy metadata.
	 */
	public static function normalize( string $asset, string $fallback = self::BTC ): string {
		$asset = sanitize_key( $asset );

		return self::is_supported( $asset ) ? $asset : $fallback;
	}

	/**
	 * Return the customer-facing asset name.
	 *
	 * @param string $asset Asset identifier.
	 */
	public static function label( string $asset ): string {
		return self::BCH === self::normalize( $asset )
			? __( 'Bitcoin Cash', 'manatee-bitcoin-payment-gateway-for-woocommerce' )
			: __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
	}

	/**
	 * Return the uppercase exchange ticker.
	 *
	 * @param string $asset Asset identifier.
	 */
	public static function ticker( string $asset ): string {
		return strtoupper( self::normalize( $asset ) );
	}

	/**
	 * Return the versioned payment collection route for an asset.
	 *
	 * @param string $asset Asset identifier.
	 */
	public static function payments_path( string $asset ): string {
		return '/v1/' . self::normalize( $asset ) . '/payments';
	}

	/**
	 * Format an integer satoshi amount as an eight-decimal coin amount.
	 *
	 * @param int $amount_sats Amount in the asset's satoshi unit.
	 */
	public static function coin_amount( int $amount_sats ): string {
		$whole_units      = intdiv( $amount_sats, 100000000 );
		$fractional_units = $amount_sats % 100000000;

		return sprintf( '%d.%08d', $whole_units, $fractional_units );
	}

	/**
	 * Build a wallet URI using the canonical address returned by Manatee.
	 *
	 * @param string $asset       Payment asset identifier.
	 * @param string $address     Canonical receive address.
	 * @param int    $amount_sats Amount in the asset's satoshi unit.
	 */
	public static function payment_uri( string $asset, string $address, int $amount_sats ): string {
		$amount = self::coin_amount( $amount_sats );
		$asset  = self::normalize( $asset );

		if ( self::BCH === $asset ) {
			$normalized_address = strtolower( trim( $address ) );
			if ( ! preg_match( '/^(bitcoincash|bchtest|bchreg):/', $normalized_address ) ) {
				$normalized_address = 'bitcoincash:' . $normalized_address;
			}

			return $normalized_address . '?amount=' . rawurlencode( $amount );
		}

		return 'bitcoin:' . rawurlencode( trim( $address ) ) . '?amount=' . rawurlencode( $amount );
	}

	/**
	 * Protocols used by supported wallet links.
	 *
	 * @return array<int,string>
	 */
	public static function wallet_protocols(): array {
		return array( 'bitcoin', 'bitcoincash', 'bchtest', 'bchreg' );
	}
}
