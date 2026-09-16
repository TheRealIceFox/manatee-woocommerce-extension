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
	public const XMR = 'xmr';

	/**
	 * Return all assets supported by this plugin version.
	 *
	 * @return array<int,string>
	 */
	public static function all(): array {
		return array( self::BTC, self::BCH, self::XMR );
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
		switch ( self::normalize( $asset ) ) {
			case self::BCH:
				return __( 'Bitcoin Cash', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case self::XMR:
				return __( 'Monero', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
			case self::BTC:
			default:
				return __( 'Bitcoin', 'manatee-bitcoin-payment-gateway-for-woocommerce' );
		}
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
	 * Format an XMR piconero amount without casting it to PHP integer or float.
	 * Atomic values may exceed the platform integer range.
	 *
	 * @param string $amount_atomic Decimal piconero value.
	 */
	public static function xmr_coin_amount( string $amount_atomic ): string {
		$amount_atomic = self::normalize_atomic_amount( $amount_atomic );
		if ( '' === $amount_atomic ) {
			return '';
		}

		$padded = str_pad( $amount_atomic, 13, '0', STR_PAD_LEFT );
		return substr( $padded, 0, -12 ) . '.' . substr( $padded, -12 );
	}

	/**
	 * Build an asset-specific display value without treating piconero as sats.
	 *
	 * @param string $asset Payment asset.
	 * @param string $amount Atomic payment amount.
	 */
	public static function display_amount( string $asset, string|int $amount ): string {
		$asset = self::normalize( $asset );
		if ( self::XMR === $asset ) {
			$atomic = self::normalize_atomic_amount( (string) $amount );
			$coin   = self::xmr_coin_amount( $atomic );
			if ( '' === $atomic || '' === $coin ) {
				return '';
			}
			return sprintf(
				/* translators: 1: localized piconero amount, 2: decimal XMR amount. */
				__( '%1$s piconero (%2$s XMR)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
				self::group_decimal_digits( $atomic ),
				$coin
			);
		}

		$amount_sats = absint( $amount );
		return sprintf(
			/* translators: 1: localized satoshi amount, 2: decimal coin amount, 3: asset ticker. */
			__( '%1$s sats (%2$s %3$s)', 'manatee-bitcoin-payment-gateway-for-woocommerce' ),
			number_format_i18n( $amount_sats ),
			self::coin_amount( $amount_sats ),
			self::ticker( $asset )
		);
	}

	/**
	 * Build a wallet URI using the canonical address returned by Manatee.
	 *
	 * @param string $asset       Payment asset identifier.
	 * @param string $address     Canonical receive address.
	 * @param string $amount Atomic amount: satoshis for BTC/BCH or piconero for XMR.
	 */
	public static function payment_uri( string $asset, string $address, string|int $amount ): string {
		$asset  = self::normalize( $asset );
		if ( self::XMR === $asset ) {
			$xmr_amount = self::xmr_coin_amount( (string) $amount );
			if ( '' === $xmr_amount ) {
				return '';
			}
			return 'monero:' . rawurlencode( trim( $address ) ) . '?tx_amount=' . rawurlencode( $xmr_amount );
		}

		$coin_amount = self::coin_amount( absint( $amount ) );

		if ( self::BCH === $asset ) {
			$normalized_address = strtolower( trim( $address ) );
			if ( ! preg_match( '/^(bitcoincash|bchtest|bchreg):/', $normalized_address ) ) {
				$normalized_address = 'bitcoincash:' . $normalized_address;
			}

			return $normalized_address . '?amount=' . rawurlencode( $coin_amount );
		}

		return 'bitcoin:' . rawurlencode( trim( $address ) ) . '?amount=' . rawurlencode( $coin_amount );
	}

	/**
	 * Protocols used by supported wallet links.
	 *
	 * @return array<int,string>
	 */
	public static function wallet_protocols(): array {
		return array( 'bitcoin', 'bitcoincash', 'bchtest', 'bchreg', 'monero' );
	}

	private static function normalize_atomic_amount( string $amount ): string {
		$amount = trim( $amount );
		if ( 1 !== preg_match( '/^[0-9]+$/', $amount ) ) {
			return '';
		}
		$amount = ltrim( $amount, '0' );
		return '' === $amount ? '0' : $amount;
	}

	private static function group_decimal_digits( string $digits ): string {
		return preg_replace( '/\\B(?=(?:\\d{3})+(?!\\d))/', ',', $digits ) ?? $digits;
	}
}
