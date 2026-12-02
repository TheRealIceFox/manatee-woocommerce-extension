=== Manatee Crypto Gateway for WooCommerce ===
Contributors: manateeapi
Tags: woocommerce, cryptocurrency, bitcoin, monero, payment gateway
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept non-custodial Bitcoin, Bitcoin Cash and Monero payments in WooCommerce with direct wallet settlement.

== Description ==

Accept Bitcoin (BTC), Bitcoin Cash (BCH) and Monero (XMR) through one "Pay with crypto" checkout method. The plugin displays a receiving address, amount and local QR code, then updates the WooCommerce order from signed Manatee webhooks.

Payments go directly to the merchant's receiving wallet. The plugin requires a Manatee account and API credentials; it never asks for wallet seeds or spending keys. Manatee supplies receiving addresses, pricing and payment status.

== Features ==

* Classic checkout, Checkout Blocks and WooCommerce HPOS support.
* Test mode for BTC/BCH Testnet4 and XMR Stagenet; Live mode for Mainnet.
* Exact satoshi/piconero amounts, wallet links, QR codes and payment status polling.
* XMR availability checks for a configured, synchronized receive wallet.
* Timestamped webhook signatures, payment/asset/network checks and per-order update locks.
* Cancellation of pending payments when an order is cancelled.
* Account usage and webhook capacity shown in gateway settings.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin ZIP through Plugins > Add New, or copy `manatee-bitcoin-payments` to `/wp-content/plugins/`.
3. Activate Manatee Crypto Gateway.
4. Open WooCommerce > Settings > Payments > Crypto via Manatee and configure the gateway.

== Setup ==

Before accepting payments, configure the gateway in WooCommerce > Settings > Payments > Crypto via Manatee:

* Environment Mode: choose Test for BTC/BCH Testnet4 plus XMR Stagenet, or Live for BTC/BCH/XMR Mainnet.
* API Base URL: use `https://api.manatee-api.io` unless Manatee support tells you otherwise.
* Environment API Key: enter one Test or Mainnet key for every enabled asset. The Test key maps XMR to Stagenet and BTC/BCH to Testnet4.
* Bitcoin / Bitcoin Cash: choose which configured assets customers may use.
* Monero: enable it after the selected Test or Live view-only receive wallet is configured and synchronized. The plugin checks network-specific readiness before offering XMR at checkout.
* Environment Webhook Secret: enter the single secret used for BTC, BCH, and XMR events in the selected environment.
* Webhook URL Override: leave empty unless Manatee cannot reach the automatically generated WordPress REST endpoint.
* BTC / BCH / XMR Confirmations Required: configure the confirmation target for each asset. XMR accepts 10–60 confirmations.
* Payment Expiry Minutes: define how long new payment requests remain payable.
* Order Status When Detected: choose the status used when a transaction is seen but not fully confirmed.
* Order Status When Confirmed: choose the fallback status used after confirmation if WooCommerce cannot complete the payment automatically.

The settings header shows remaining monthly confirmed mainnet payments and active webhook monitors by network. "Save, refresh and test connection" persists changed settings before sending a read-only `GET /v1/usage` request.

== Test mode ==

Use Test mode with one Test Manatee API key and webhook secret. That credential selects BTC/BCH Testnet4 and XMR Stagenet. Enable each asset only after configuring its receive wallet and wait until the XMR readiness check succeeds. A locally database-re-scoped Regtest credential can likewise be shared by all three assets.

When switching to Live mode, use a mainnet Manatee API key, review the webhook secret, confirm that the webhook URL is reachable from the public internet, and test a low-value payment before opening the payment method to customers.

== FAQ ==

= Why does checkout say that crypto payments are temporarily at capacity? =

Each payment with a webhook occupies one concurrent-payment slot while it is pending or detected. BTC, BCH, and XMR in the same API-key environment share this capacity. A slot is released when the payment is confirmed, expired, or cancelled. Failed webhook delivery attempts do not consume additional slots.

= How many confirmations are required? =

You can configure separate BTC, BCH, and XMR confirmation counts. XMR accepts 10–60 confirmations; BTC/BCH retain their existing 1–6 range. The plugin sends the selected asset's value when creating a payment.

= When does the order become paid? =

Detection applies the configured "Order Status When Detected" status. A signed confirmation event completes or updates the order. Confirmation after cancellation or failure records the payment for manual review without automatically fulfilling the order.

= What happens if a payment expires or fails? =

An expired payment cancels the unpaid order; a failed payment marks it failed. Neither event completes payment.

= What happens if I cancel a WooCommerce order? =

If the payment is still pending, the plugin calls the matching asset cancellation endpoint. Detected or confirmed on-chain payments are not automatically cancelled and require manual review.

= Does this support Lightning payments? =

No. The plugin focuses on supported on-chain BTC, BCH, and XMR payments.

== Screenshots ==

1. Gateway settings with usage, environment, protected API credentials, BTC/BCH/XMR controls, confirmations, and expiry.
2. WooCommerce checkout showing the shared crypto method and asset selector.
3. Customer payment screen with asset-specific address, amount, wallet URI, QR code, expiry, and status.
4. WooCommerce order details showing Manatee payment metadata.
5. WooCommerce logs and status feedback for Manatee API and webhook events.

== External services ==

This plugin connects to the Manatee Payment API. Payment requests send the fiat amount and currency, webhook URL, confirmation count, expiry, underpayment tolerance and order reference. Billing names, customer email/postal addresses and cart contents are not sent by the plugin.

Manatee returns the receiving address, payment ID, asset/network, exact amount, pricing metadata, expiry and status. These are stored in WooCommerce order metadata, along with transaction IDs and confirmations from webhooks. BTC/BCH use satoshis; XMR uses piconero. Uninstall retains order metadata.

The plugin also reads account usage and XMR wallet readiness, and sends cancellation requests for pending payments. XMR readiness returns configuration/synchronization state, not a view key. QR codes are generated locally.

API keys and webhook secrets are stored in WordPress gateway settings without plugin-level encryption. Protect database access and backups. Use HTTPS for public API and webhook URLs; HTTP is accepted for local development and is not blocked automatically in Live mode.

Service provider: Manatee
Privacy Policy: https://manatee-api.io/privacy-policy

== Changelog ==

= 0.4.3 =

* Fixes QR format placement and Reed-Solomon error correction so payment QR codes decode correctly.
* Requires timestamped webhook signatures; legacy body-only signatures are rejected.
* Serializes webhook updates per order and requests retries while an order is busy.
* Requires the webhook event type in the signed JSON body.
* Adds the complete GPL license to the plugin package.

= 0.4.2 =

* Tested with WordPress 7.2 RC3 and WooCommerce 11.3.1.
* Added admin warnings when the selected environment has no active webhook-monitor slots available.
* Refreshes cached usage after a checkout capacity rejection and caches failed usage lookups to avoid repeated requests.
* Returns actionable checkout feedback when payment capacity is exhausted.

= 0.4.1 =

* Updated the plugin website URL to the WooCommerce crypto payment gateway landing page for BTC, BCH, and XMR.

= 0.4.0 =

* Added production XMR Mainnet checkout when the selected Live API key reports a ready view-only receive wallet.
* Enforced environment-specific XMR readiness so Stagenet wallets cannot appear in Live checkout.
* Updated merchant setup and production guidance for BTC, BCH, and XMR.

= 0.3.0 =

* Added XMR Stagenet checkout, payment creation, `monero:` QR wallet links, exact piconero formatting, cancellation, polling, and signed webhook handling.
* Added XMR wallet readiness checks so XMR is hidden until the selected Test or local Regtest API key has a configured, synchronized receive wallet.
* Unified BTC/BCH Testnet4 and XMR Stagenet under one Test credential and webhook secret.
* Added XMR-specific confirmation controls and documentation.

= 0.2.0 =

* Added Bitcoin Cash payment creation, instructions, cancellation, and webhook handling.
* Grouped BTC and BCH under one customer-facing crypto payment method.
* Added BTC/BCH selection to classic checkout and Checkout Blocks.
* Added asset and network isolation for stored orders and signed webhook events.
* Added a cached settings overview for monthly plan usage and active webhook monitors.
* Added separate BTC and BCH confirmation settings.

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

= 0.4.3 =

Fixes payment QR codes and serializes webhook updates. Custom webhook senders must supply timestamped signatures and the event type in the signed JSON body. Delivery workers must retry HTTP 503 responses.

= 0.4.2 =

Tested with WordPress 7.2 RC3 and improves admin capacity warnings and checkout feedback.

= 0.4.1 =

Updates the plugin website link to the new WooCommerce crypto payment gateway URL.

= 0.4.0 =

Adds XMR Mainnet support to Live mode with environment-specific receive-wallet readiness checks.

= 0.3.0 =

Adds Monero (XMR) Stagenet support. Test mode presents BTC/BCH Testnet4 and XMR Stagenet with one environment-scoped credential; local Regtest uses the same model.

= 0.2.0 =

Adds Bitcoin Cash support and a shared BTC/BCH crypto checkout, with asset-specific receive-wallet and confirmation settings.
Improves credential setup with reveal controls and connection tests that save changed gateway settings first.

= 0.1.2 =

Improves customer guidance for Bitcoin payments received after an order was cancelled.

= 0.1.1 =

Improves checkout recovery and feedback when the concurrent Bitcoin payment limit is reached.

= 0.1.0 =

Initial release candidate for WordPress.org submission.
