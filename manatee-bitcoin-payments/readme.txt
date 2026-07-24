=== Manatee Bitcoin Payment Gateway for WooCommerce ===
Contributors: manateeapi
Tags: woocommerce, bitcoin, payment gateway, btc, crypto payments
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept non-custodial Bitcoin payments in WooCommerce. Manatee verifies incoming Bitcoin transactions and updates your orders automatically.

== Description ==

Manatee Bitcoin Payment Gateway for WooCommerce adds a Bitcoin payment method to WooCommerce checkout. It creates Bitcoin payment requests through the Manatee Bitcoin Payment API, shows customers a Bitcoin address, amount, wallet URI, and local QR code, then updates WooCommerce orders from signed webhook events.

Manatee is non-custodial. The plugin does not hold customer funds, does not ask for wallet seeds or private keys, and does not run Bitcoin node logic inside WordPress. It connects WooCommerce orders with Manatee payment verification so your shop can detect incoming Bitcoin transactions and move orders through your configured order statuses.

The plugin is built for merchants and developers who want to accept on-chain Bitcoin payments in WooCommerce while keeping checkout, order metadata, and webhook handling inside WordPress.

== Features ==

* WooCommerce payment gateway for on-chain Bitcoin payments.
* Non-custodial flow: no wallet seed, private key, or hosted wallet custody is required by the plugin.
* Test and live environment mode setting.
* API key, webhook secret, confirmation count, and payment expiry settings.
* Read-only API connection test from the WooCommerce gateway settings screen.
* Customer payment screen with Bitcoin address, satoshi amount, wallet URI, local QR code, expiry, and automatic status polling.
* Classic checkout and WooCommerce Checkout Blocks support.
* Signed webhook verification with timestamp and event ID handling.
* Automatic WooCommerce order updates after Manatee payment events.
* Pending Manatee payments are cancelled when the WooCommerce order is cancelled.
* Order metadata for payment ID, Bitcoin address, satoshi amount, fiat amount, currency, exchange rate, rate timestamp, pricing source, environment mode, transaction ID, confirmations, status, and expiry.
* WooCommerce logging with secret redaction.
* WooCommerce HPOS compatibility.

== How it works ==

1. A customer selects Bitcoin during WooCommerce checkout.
2. The plugin sends the WooCommerce order total to Manatee as `fiat_amount` and `fiat_currency`.
3. The plugin creates a Manatee Bitcoin payment through the configured API base URL and API key.
4. The customer sees the returned Bitcoin address, amount, wallet link, QR code, expiry, and current status on the order received page.
5. Manatee monitors the Bitcoin payment lifecycle and sends signed webhook events to the shop.
6. The plugin verifies the webhook signature, timestamp, event ID, payment ID, and order mapping before mutating the WooCommerce order.
7. WooCommerce order status and Manatee payment metadata are updated automatically.
8. If a pending WooCommerce order is cancelled, the plugin asks Manatee to cancel the pending payment. Payments already detected on-chain are left for manual review.
9. The order received page polls the shop for verified status updates using the WooCommerce order key.

== Installation ==

1. Upload the `manatee-bitcoin-payments` folder to `/wp-content/plugins/`.
2. Activate the plugin in WordPress.
3. Make sure WooCommerce is installed and active.
4. Go to WooCommerce > Settings > Payments.
5. Enable "Bitcoin via Manatee".

== Setup ==

Before accepting payments, configure the gateway in WooCommerce > Settings > Payments > Bitcoin via Manatee:

* Environment Mode: choose Test or Live.
* API Base URL: use `https://api.manatee-api.io` unless Manatee support tells you otherwise.
* API Key: enter the Manatee API key for the selected environment.
* Webhook Secret: enter the secret used to verify Manatee webhook signatures.
* Webhook URL Override: leave empty unless Manatee cannot reach the automatically generated WordPress REST endpoint.
* Confirmations Required: choose how many Bitcoin confirmations are required before an order is treated as paid.
* Payment Expiry Minutes: define how long new payment requests remain payable.
* Order Status When Detected: choose the status used when a transaction is seen but not fully confirmed.
* Order Status When Confirmed: choose the fallback status used after confirmation if WooCommerce cannot complete the payment automatically.

After saving the API Base URL and API Key, use "Test API connection". The test sends a read-only `GET /v1/usage` request and reports whether WooCommerce can reach Manatee with the configured key.

== Test mode ==

Use Test mode with a testnet Manatee API key before going live. Test mode lets you verify checkout, payment instructions, webhook delivery, order metadata, and order status mapping without using mainnet Bitcoin payments.

When switching to Live mode, use a mainnet Manatee API key, review the webhook secret, confirm that the webhook URL is reachable from the public internet, and test a low-value payment before opening the payment method to customers.

== FAQ ==

= Does Manatee hold customer funds? =

No. The plugin is built for a non-custodial Bitcoin payment flow. It does not hold funds and does not ask for wallet seeds or private keys.

= Do I need to share my wallet seed or private key? =

No. Never enter a wallet seed or private key into this plugin.

= Can I test payments before going live? =

Yes. Configure Test mode with a testnet Manatee API key, then create a WooCommerce test order and verify that payment instructions and webhook updates work.

= Why does checkout say that Bitcoin is temporarily at capacity? =

Each payment with a webhook occupies one concurrent-payment slot while it is pending or detected. Beta accounts have three slots per API key. A slot is released when the payment is confirmed, expired, or cancelled. You can cancel an abandoned WooCommerce order while its Manatee payment is still pending, or wait for an unpaid payment to expire. Failed webhook delivery attempts do not consume additional slots.

= How many confirmations are required? =

You can configure the required confirmation count in the gateway settings. The plugin sends this value to Manatee when creating a payment.

= What happens when a transaction is first detected? =

Manatee sends a signed event when a transaction is detected. The plugin verifies the event and applies the configured "Order Status When Detected" status.

= What happens when a payment is confirmed? =

Manatee sends a signed confirmation event. The plugin verifies the event, stores transaction metadata, and completes or updates the WooCommerce order.

= What happens if a payment expires or fails? =

The plugin handles signed terminal events and can move the order to the configured unpaid or failed state without completing the payment.

= What happens if I cancel a WooCommerce order? =

If the Manatee payment is still pending, the plugin calls the Manatee cancellation endpoint and stores the cancelled status on the order. If a Bitcoin transaction was already detected or confirmed, the plugin does not automatically cancel the payment and adds an order note for manual review.

= Does this support Lightning payments? =

No. The plugin focuses on on-chain Bitcoin payments.

= Does this plugin support WooCommerce HPOS? =

Yes. The plugin declares WooCommerce custom order tables compatibility and uses WooCommerce CRUD methods for order metadata.

= Does this plugin support Checkout Blocks? =

Yes. The plugin registers the Manatee Bitcoin payment method for both classic checkout and WooCommerce Checkout Blocks.

== Screenshots ==

1. Gateway settings with environment mode, API credentials, webhook secret, confirmation settings, expiry, and connection test.
2. WooCommerce checkout showing Bitcoin via Manatee as a payment method.
3. Customer payment screen with Bitcoin address, satoshi amount, wallet URI button, local QR code, expiry, and status.
4. WooCommerce order details showing Manatee payment metadata.
5. WooCommerce logs and status feedback for Manatee API and webhook events.

== Privacy / Data Sent to Manatee API ==

When a customer selects Bitcoin, the plugin sends the WooCommerce fiat amount, currency, webhook URL, required confirmation count, expiry window, underpayment tolerance, and a WooCommerce order reference to the configured Manatee API.

The WooCommerce order stores the Manatee payment ID, Bitcoin address, satoshi amount, fiat amount, currency, exchange rate, rate timestamp, pricing source, environment mode, payment status, transaction ID, confirmation count, and expiry timestamp.

Webhook events are verified with the `X-Manatee-Signature`, `X-Manatee-Timestamp`, and `X-Manatee-Event-Id` headers before order mutation.

== External services ==

This plugin connects to the Manatee Bitcoin Payment API to create and verify non-custodial Bitcoin payments for WooCommerce orders.

When a customer selects Bitcoin at checkout, the plugin sends the WooCommerce order amount, currency, webhook URL, required confirmation count, payment expiry window, underpayment tolerance, and an order reference to the configured Manatee API. The API returns a Bitcoin payment ID, receiving address, satoshi amount, exchange-rate metadata, expiry timestamp, and payment status.

The plugin also sends read-only API requests when the merchant runs the connection test from the WooCommerce gateway settings screen. When a pending WooCommerce order is cancelled, the plugin may send a cancellation request for the related Manatee payment. Manatee sends signed webhook events back to the shop so the plugin can update the WooCommerce order status after payment detection or confirmation.

This service is provided by Manatee.

Privacy Policy: https://manatee-api.io/privacy-policy

== Changelog ==

= 0.1.2 =

* Added customer-facing guidance when a detected or confirmed Bitcoin payment belongs to a cancelled order.
* Fixed the cancellation warning being visible before an order was cancelled.

= 0.1.1 =

* Added structured handling for concurrent payment limit responses.
* Added a clear customer-facing message when Bitcoin checkout capacity is reached.
* Added detailed payment capacity information to WooCommerce order notes.
* Added unit tests for API limit responses and checkout handling.

= 0.1.0 =

* Initial WordPress.org submission candidate.
* Added classic WooCommerce checkout support.
* Added WooCommerce Checkout Blocks support.
* Added Manatee API payment creation.
* Added pending payment cancellation when WooCommerce orders are cancelled.
* Added customer Bitcoin payment instructions with wallet URI, local QR code, and automatic status polling.
* Added signed timestamped webhook verification.
* Added WooCommerce order metadata and status updates.
* Added API connection test and setup feedback.
* Added WooCommerce HPOS compatibility.

== Upgrade Notice ==

= 0.1.2 =

Improves customer guidance for Bitcoin payments received after an order was cancelled.

= 0.1.1 =

Improves checkout recovery and feedback when the concurrent Bitcoin payment limit is reached.

= 0.1.0 =

Initial release candidate for WordPress.org submission.
