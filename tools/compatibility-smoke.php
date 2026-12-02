<?php
/**
 * Integration smoke checks, run with WP-CLI in a disposable WordPress database.
 * WordPress/WooCommerce are real; only outbound Manatee responses are fixtures.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
if ( 'http://compatibility.invalid' !== get_option( 'home' ) ) {
	WP_CLI::error( 'Run only in the disposable compatibility.invalid test site.' );
}

$fixture_settings = array(
	'enabled' => 'yes',
	'environment_mode' => 'test',
	'api_base_url' => 'https://manatee-compatibility.invalid',
	'api_key' => 'fixture-key',
	'webhook_secret' => 'fixture-secret',
	'enable_btc' => 'yes',
	'enable_bch' => 'yes',
	'enable_xmr' => 'yes',
);
if ( 'setup' === ( $args[0] ?? '' ) ) {
	update_option( 'woocommerce_manatee_bitcoin_settings', $fixture_settings );
	WP_CLI::success( 'Compatibility settings seeded before the next WordPress bootstrap.' );
	return;
}

$checks = 0;
$check = static function ( bool $ok, string $message ) use ( &$checks ): void {
	if ( ! $ok ) {
		WP_CLI::error( $message );
	}
	++$checks;
	WP_CLI::log( 'PASS: ' . $message );
};
$check( str_starts_with( get_bloginfo( 'version' ), '7.2' ), 'WordPress 7.2 runtime' );
$check( class_exists( 'Manatee_Bitcoin_Gateway' ), 'Plugin bootstraps with WooCommerce' );
WC_Install::install();
wp_set_current_user( get_user_by( 'login', 'compatibility' )->ID );
WC()->initialize_session();
WC()->initialize_cart();
update_option( 'woocommerce_currency', 'EUR' );
update_option( 'woocommerce_manage_stock', 'yes' );
update_option( 'woocommerce_manatee_bitcoin_settings', $fixture_settings );
// Prevent network side effects, including transactional emails.
add_filter( 'pre_wp_mail', '__return_true' );
$requests = array();
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$requests ) {
	if ( ! str_starts_with( $url, 'https://manatee-compatibility.invalid/' ) ) {
		return new WP_Error( 'test_external_request', 'External HTTP blocked during smoke test.' );
	}
	$requests[] = array( 'url' => $url, 'args' => $args );
	$path = wp_parse_url( $url, PHP_URL_PATH );
	$data = null;
	if ( '/v1/xmr/receive-wallet-status' === $path ) {
		$data = array( 'asset' => 'xmr', 'network' => 'stagenet', 'configured' => true, 'ready' => true );
	} elseif ( '/v1/usage' === $path ) {
		$data = array( 'plan' => 'test', 'limits' => array( 'max_active_webhooks' => 10, 'payments_confirmed_monthly' => 100 ), 'plan_usage' => array( 'payments_confirmed' => 1 ), 'active_payments_with_webhook' => array( 'testnet' => 0 ) );
	} elseif ( preg_match( '#^/v1/(btc|bch|xmr)/payments$#', $path, $match ) ) {
		$asset = $match[1];
		$data = array( 'id' => 'fixture-' . wp_generate_uuid4(), 'asset' => $asset, 'network' => 'xmr' === $asset ? 'stagenet' : 'testnet', 'address' => 'xmr' === $asset ? '5AmoneroAddress' : 'tb1qfixtureaddress', 'amount_sats' => 10000, 'amount_atomic' => '9007199254740993', 'atomic_unit' => 'piconero', 'status' => 'pending', 'expires_at' => gmdate( 'c', time() + 1800 ) );
	} elseif ( str_ends_with( $path, '/cancel' ) ) {
		$data = array( 'status' => 'cancelled' );
	}
	if ( null === $data ) {
		return new WP_Error( 'test_unexpected_request', 'Unexpected fixture request: ' . $path );
	}
	return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
}, 10, 3 );

$gateway = new Manatee_Bitcoin_Gateway();
$check( array( 'btc', 'bch', 'xmr' ) === $gateway->get_enabled_assets(), 'All three test assets available' );
ob_start();
$gateway->payment_fields();
$fields = ob_get_clean();
foreach ( array( 'btc', 'bch', 'xmr' ) as $asset ) {
	$check( str_contains( $fields, 'value="' . $asset . '"' ), 'Classic selector: ' . $asset );
}
ob_start();
$gateway->admin_options();
$admin = ob_get_clean();
$check( str_contains( $admin, 'woocommerce_manatee_bitcoin_api_key' ), 'Gateway settings render' );
$check( str_contains( $admin, 'manatee-usage-grid' ), 'Usage overview renders through WordPress HTTP API fixture' );

$check( class_exists( 'Manatee_Blocks_Payment_Method' ), 'WooCommerce Blocks integration loads' );
$blocks = new Manatee_Blocks_Payment_Method();
$blocks->initialize();
$data = $blocks->get_payment_method_data();
$check( array( 'btc', 'bch', 'xmr' ) === array_column( $data['assets'], 'id' ), 'Blocks receives asset data' );
$check( in_array( 'manatee-bitcoin-payments-blocks', $blocks->get_payment_method_script_handles(), true ), 'Blocks script registered' );
$check( wp_script_is( 'manatee-bitcoin-payments-blocks', 'registered' ), 'WordPress script registry includes Blocks script' );

// Initialize the real REST server, then make requests as an unauthenticated customer.
rest_get_server();
wp_set_current_user( 0 );
$poll = static function ( WC_Order $order, string $key ): WP_REST_Response {
	$request = new WP_REST_Request( 'GET', '/manatee/v1/order-payment-status' );
	$request->set_param( 'order_id', $order->get_id() );
	$request->set_param( 'key', $key );
	return rest_do_request( $request );
};
$event = static function ( WC_Order $order, string $asset, string $type, string $event_id, bool $valid = true ): WP_REST_Response {
	$payload = array( 'type' => $type, 'data' => array( 'order_id' => $order->get_id(), 'payment_id' => Manatee_Order_Meta::get_payment_intent_id( $order ), 'asset' => $asset, 'network' => 'xmr' === $asset ? 'stagenet' : 'testnet', 'status' => substr( $type, 8 ), 'txid' => str_repeat( 'a', 64 ), 'confirmations' => 12 ) );
	// Exercise payment-ID fallback lookup in the real data store for BTC.
	if ( 'btc' === $asset ) {
		unset( $payload['data']['order_id'] );
	}
	$body = wp_json_encode( $payload );
	$timestamp = (string) time();
	$request = new WP_REST_Request( 'POST', '/manatee/v1/webhook' );
	$request->set_body( $body );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_header( 'x-manatee-event-id', $event_id );
	$request->set_header( 'x-manatee-event-type', $type );
	$request->set_header( 'x-manatee-timestamp', $timestamp );
	$request->set_header( 'x-manatee-signature', 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $valid ? 'fixture-secret' : 'incorrect-secret' ) );
	return rest_do_request( $request );
};

foreach ( array( 'btc', 'bch', 'xmr' ) as $asset ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'Compatibility fixture ' . $asset );
	$product->set_regular_price( '51.00' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 5 );
	$product->save();
	$order = wc_create_order();
	$order->add_product( $product, 1 );
	$order->set_currency( 'EUR' );
	$order->set_payment_method( 'manatee_bitcoin' );
	$order->calculate_totals();
	$_POST['manatee_asset'] = $asset;
	$result = $gateway->process_payment( $order->get_id() );
	$order = wc_get_order( $order->get_id() );
	$check( 'success' === ( $result['result'] ?? '' ) && $order->has_status( 'on-hold' ), $asset . ': gateway creates payment and holds order' );
	$check( 4 === wc_get_product( $product->get_id() )->get_stock_quantity(), $asset . ': stock reduced once' );
	$check( $asset === Manatee_Order_Meta::get_asset( $order ), $asset . ': order metadata persists' );
	if ( 'xmr' === $asset ) {
		$check( '9007199254740993' === $order->get_meta( Manatee_Order_Meta::AMOUNT_ATOMIC, true ), 'XMR atomic amount persists without rounding' );
	}
	ob_start();
	$gateway->thankyou_page( $order->get_id() );
	$html = ob_get_clean();
	$check( str_contains( $html, 'data-manatee-payment-status' ) && str_contains( $html, 'data:image/svg+xml' ), $asset . ': payment instructions, polling and QR render' );
	$check( 403 === $poll( $order, 'wrong-key' )->get_status(), $asset . ': polling rejects incorrect order key' );
	$check( 'pending' === ( $poll( $order, $order->get_order_key() )->get_data()['payment_status'] ?? '' ), $asset . ': authenticated polling reports pending' );
	$id = wp_generate_uuid4();
	$check( 401 === $event( $order, $asset, 'payment.confirmed', $id, false )->get_status(), $asset . ': invalid signature rejected' );
	$check( ! wc_get_order( $order->get_id() )->is_paid(), $asset . ': invalid webhook leaves order unpaid' );
	// A separate database connection represents a concurrent webhook worker.
	$lock_name = Manatee_Webhook_Lock::name( $order->get_id() );
	$other_db = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$check( '1' === (string) $other_db->get_var( $other_db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) ), $asset . ': competing connection holds order lock' );
	try {
		$check( 503 === $event( $order, $asset, 'payment.confirmed', $id )->get_status(), $asset . ': concurrent delivery requests retry' );
		$check( ! wc_get_order( $order->get_id() )->is_paid(), $asset . ': busy order remains unpaid' );
	} finally {
		$other_db->get_var( $other_db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		$other_db->close();
	}
	$confirmed_response = $event( $order, $asset, 'payment.confirmed', $id );
	$check( 200 === $confirmed_response->get_status(), $asset . ': signed confirmation accepted (' . $confirmed_response->get_status() . ': ' . wp_json_encode( $confirmed_response->get_data() ) . ')' );
	$order = wc_get_order( $order->get_id() );
	$check( $order->is_paid(), $asset . ': confirmation completes WooCommerce payment' );
	$check( true === ( $poll( $order, $order->get_order_key() )->get_data()['is_terminal'] ?? false ), $asset . ': polling reports terminal state' );
	$count = count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) );
	$check( 200 === $event( $order, $asset, 'payment.confirmed', $id )->get_status(), $asset . ': duplicate webhook acknowledged' );
	$check( $count === count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) ), $asset . ': duplicate adds no order notes' );
	$check( 4 === wc_get_product( $product->get_id() )->get_stock_quantity(), $asset . ': confirmation does not reduce stock twice' );
}
unset( $_POST['manatee_asset'] );
$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
$check( $hpos === ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ), 'Requested order storage is active' );
WP_CLI::success( $checks . ' integration checks; HPOS=' . ( $hpos ? 'yes' : 'no' ) . '; WooCommerce=' . WC_VERSION );
