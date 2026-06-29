=== Manatee Bitcoin Payments for WooCommerce ===
Contributors: manatee
Tags: woocommerce, payments, bitcoin, gateway
Requires at least: 6.5
Tested up to: 6.5
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept Bitcoin payments in WooCommerce using the Manatee Bitcoin Payment API.

== Description ==

Manatee Bitcoin Payments for WooCommerce adds a Bitcoin payment method to the classic WooCommerce checkout. It creates Bitcoin payments through the external Manatee Bitcoin Payment API and shows the returned address, satoshi amount, Bitcoin URI, local QR code, payment status, and expiry on the order received page.

The plugin does not run Bitcoin node logic. It stores only WooCommerce order metadata needed to connect orders with Manatee payments and updates order status through signed timestamped webhooks.

== Requirements ==

* WordPress 6.5 or newer.
* PHP 8.1 or newer.
* WooCommerce 8.0 or newer.
* A Manatee API base URL, API key, and webhook secret.

== Installation ==

1. Upload the `manatee-bitcoin-payments` folder to `/wp-content/plugins/`.
2. Activate the plugin in WordPress.
3. Go to WooCommerce > Settings > Payments.
4. Enable "Bitcoin via Manatee".

== Configuration ==

Enter the Environment Mode, Manatee API Base URL, API Key, Webhook Secret, and Sats per Currency Unit in the gateway settings. Use a testnet Manatee API key for test mode and a mainnet Manatee API key for live mode. Leave Webhook URL Override empty to use the default WordPress REST endpoint, or set an absolute HTTP/HTTPS URL that points to `/wp-json/manatee/v1/webhook` when the automatically generated URL is not reachable by Manatee.

After saving the API Base URL and API Key, use "Test API connection" on the gateway settings screen. The test sends a read-only `GET /v1/usage` request and reports whether WooCommerce can reach Manatee with the configured key.

== FAQ ==

= Does this plugin manage a Bitcoin node? =

No. It only calls the external Manatee Bitcoin Payment API.

= Does it support HPOS? =

Yes. The plugin declares WooCommerce custom order tables compatibility and uses WooCommerce CRUD methods for order data.

= Does it support Checkout Blocks? =

The plugin includes an initial Blocks payment method registration. The classic checkout is the MVP target and should be treated as the stable path in version 0.1.0.

== Privacy / Data Sent to Manatee API ==

When a customer selects Bitcoin, the plugin sends the calculated satoshi amount, webhook URL, required confirmation count, expiry window, underpayment tolerance, and a WooCommerce order reference to the configured Manatee API. The WooCommerce order stores the Manatee payment ID, Bitcoin address, satoshi amount, fiat amount, currency, rate timestamp, environment mode, payment status, transaction ID, confirmation count, and expiry timestamp.

Webhook events are verified with the `X-Manatee-Signature`, `X-Manatee-Timestamp`, and `X-Manatee-Event-Id` headers before order mutation. They may store payment ID, payment status, Bitcoin address, satoshi amount, transaction ID, confirmation count, and expiry timestamp on the WooCommerce order.

== Changelog ==

= 0.1.0 =

* Initial MVP with classic WooCommerce checkout support, on-page Bitcoin payment instructions, signed webhooks, HPOS compatibility, and basic Blocks preparation.
* Added local QR codes, a wallet URI button, a read-only API connection test, and clearer gateway setup feedback.
