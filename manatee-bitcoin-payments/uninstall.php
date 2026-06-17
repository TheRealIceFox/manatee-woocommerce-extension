<?php
/**
 * Plugin uninstall cleanup.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_manatee_bitcoin_settings' );

// Order meta is intentionally retained so merchants keep payment and audit history.

