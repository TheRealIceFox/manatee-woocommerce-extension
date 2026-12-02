<?php
/**
 * Order meta helper.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

class Manatee_Order_Meta {
	public const PAYMENT_INTENT_ID        = '_manatee_payment_intent_id';
	public const BITCOIN_ADDRESS          = '_manatee_bitcoin_address';
	public const PAYMENT_ADDRESS          = self::BITCOIN_ADDRESS;
	public const AMOUNT_SATS              = '_manatee_amount_sats';
	public const AMOUNT_ATOMIC            = '_manatee_amount_atomic';
	public const ATOMIC_UNIT              = '_manatee_atomic_unit';
	public const PAYMENT_ASSET            = '_manatee_payment_asset';
	public const PAYMENT_NETWORK          = '_manatee_payment_network';
	public const PAYMENT_STATUS           = '_manatee_payment_status';
	public const EXPIRES_AT               = '_manatee_expires_at';
	public const TXID                     = '_manatee_txid';
	public const CONFIRMATIONS            = '_manatee_confirmations';
	public const FIAT_AMOUNT              = '_manatee_fiat_amount';
	public const CURRENCY                 = '_manatee_currency';
	public const EXCHANGE_RATE            = '_manatee_exchange_rate';
	public const RATE_TIMESTAMP           = '_manatee_rate_timestamp';
	public const PRICING_SOURCE           = '_manatee_pricing_source';
	public const ENVIRONMENT_MODE         = '_manatee_environment_mode';
	public const STOCK_REDUCED            = '_manatee_stock_reduced';
	public const STOCK_RESTORED           = '_manatee_stock_restored';
	public const CANCEL_REVIEW_NOTE_ADDED = '_manatee_cancel_review_note_added';

	public static function get_payment_intent_id( WC_Order $order ): string {
		return (string) $order->get_meta( self::PAYMENT_INTENT_ID, true );
	}

	public static function set_payment_intent( WC_Order $order, array $intent, string $requested_asset = Manatee_Assets::BTC ): void {
		if ( isset( $intent['id'] ) ) {
			$order->update_meta_data( self::PAYMENT_INTENT_ID, sanitize_text_field( (string) $intent['id'] ) );
		}

		if ( isset( $intent['address'] ) ) {
			$order->update_meta_data( self::BITCOIN_ADDRESS, sanitize_text_field( (string) $intent['address'] ) );
		} elseif ( isset( $intent['bitcoin_address'] ) ) {
			$order->update_meta_data( self::BITCOIN_ADDRESS, sanitize_text_field( (string) $intent['bitcoin_address'] ) );
		}

		if ( Manatee_Assets::XMR !== Manatee_Assets::normalize( $requested_asset ) && isset( $intent['amount_sats'] ) ) {
			$order->update_meta_data( self::AMOUNT_SATS, absint( $intent['amount_sats'] ) );
		}
		if ( Manatee_Assets::XMR === Manatee_Assets::normalize( $requested_asset ) && isset( $intent['amount_atomic'] ) ) {
			$amount_atomic = trim( (string) $intent['amount_atomic'] );
			if ( 1 === preg_match( '/^[1-9][0-9]*$/', $amount_atomic ) ) {
				$order->update_meta_data( self::AMOUNT_ATOMIC, $amount_atomic );
			}
		}

		$asset = isset( $intent['asset'] ) ? (string) $intent['asset'] : $requested_asset;
		$order->update_meta_data( self::PAYMENT_ASSET, Manatee_Assets::normalize( $asset, Manatee_Assets::normalize( $requested_asset ) ) );
		if ( Manatee_Assets::XMR === Manatee_Assets::normalize( $asset, Manatee_Assets::normalize( $requested_asset ) ) ) {
			$order->update_meta_data( self::ATOMIC_UNIT, 'piconero' );
		}

		if ( isset( $intent['network'] ) ) {
			$order->update_meta_data( self::PAYMENT_NETWORK, sanitize_key( (string) $intent['network'] ) );
		}

		if ( isset( $intent['status'] ) ) {
			self::set_status( $order, (string) $intent['status'] );
		}

		if ( isset( $intent['expires_at'] ) ) {
			$order->update_meta_data( self::EXPIRES_AT, sanitize_text_field( (string) $intent['expires_at'] ) );
		}
	}

	public static function get_asset( WC_Order $order ): string {
		return Manatee_Assets::normalize( (string) $order->get_meta( self::PAYMENT_ASSET, true ) );
	}

	public static function set_status( WC_Order $order, string $status ): void {
		$order->update_meta_data( self::PAYMENT_STATUS, sanitize_text_field( $status ) );
	}

	public static function set_txid( WC_Order $order, string $txid ): void {
		$order->update_meta_data( self::TXID, sanitize_text_field( $txid ) );
	}

	public static function set_confirmations( WC_Order $order, int $confirmations ): void {
		$order->update_meta_data( self::CONFIRMATIONS, max( 0, $confirmations ) );
	}

	public static function set_checkout_context( WC_Order $order, string $fiat_amount, string $currency, string $exchange_rate, string $rate_timestamp, string $pricing_source, string $environment_mode ): void {
		$order->update_meta_data( self::FIAT_AMOUNT, sanitize_text_field( $fiat_amount ) );
		$order->update_meta_data( self::CURRENCY, sanitize_text_field( strtoupper( $currency ) ) );
		$order->update_meta_data( self::EXCHANGE_RATE, sanitize_text_field( $exchange_rate ) );
		$order->update_meta_data( self::RATE_TIMESTAMP, sanitize_text_field( $rate_timestamp ) );
		$order->update_meta_data( self::PRICING_SOURCE, sanitize_text_field( $pricing_source ) );
		$order->update_meta_data( self::ENVIRONMENT_MODE, sanitize_text_field( $environment_mode ) );
	}

	public static function set_stock_reduced( WC_Order $order, bool $reduced ): void {
		$order->update_meta_data( self::STOCK_REDUCED, $reduced ? 'yes' : 'no' );
	}

	public static function was_stock_reduced( WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::STOCK_REDUCED, true );
	}

	public static function set_stock_restored( WC_Order $order, bool $restored ): void {
		$order->update_meta_data( self::STOCK_RESTORED, $restored ? 'yes' : 'no' );
	}

	public static function was_stock_restored( WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::STOCK_RESTORED, true );
	}

	public static function set_cancel_review_note_added( WC_Order $order, bool $added ): void {
		$order->update_meta_data( self::CANCEL_REVIEW_NOTE_ADDED, $added ? 'yes' : 'no' );
	}

	public static function was_cancel_review_note_added( WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::CANCEL_REVIEW_NOTE_ADDED, true );
	}
}
