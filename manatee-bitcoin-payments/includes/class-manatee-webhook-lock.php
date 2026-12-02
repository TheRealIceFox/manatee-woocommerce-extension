<?php
/**
 * Serialize webhook mutations using the shop's primary database connection.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

final class Manatee_Webhook_Lock {

	/**
	 * Acquire without waiting. Contention or database errors require delivery retry.
	 * Named locks are connection-scoped and released if the connection terminates.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function acquire( int $order_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Named locks cannot use the object cache.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::name( $order_id ) ) );
	}

	/**
	 * Release on the same connection used for acquisition, including error paths.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function release( int $order_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release the connection-scoped advisory lock.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::name( $order_id ) ) );
	}

	/**
	 * Keep names below MySQL's 64-character limit and isolate multisite tables.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function name( int $order_id ): string {
		global $wpdb;

		return 'manatee_order_' . hash( 'md5', $wpdb->prefix . ':' . $order_id );
	}
}
