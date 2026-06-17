# Manatee Bitcoin Payments for WooCommerce

WooCommerce payment gateway for the Manatee Bitcoin Payment API.

## Architecture

The plugin adds a `WC_Payment_Gateway` implementation with ID `manatee_bitcoin`. The checkout flow creates a Manatee Bitcoin payment through the API client, stores the returned payment ID/address/amount metadata on the WooCommerce order, sets the order to `on-hold`, reduces stock, empties the cart, and shows Bitcoin payment instructions inside WooCommerce.

Webhook handling lives in a REST controller at `/wp-json/manatee/v1/webhook`. HMAC validation happens before JSON parsing or order mutation.

## Important Classes

* `Manatee_Plugin` bootstraps includes, gateway registration, REST routes, translations, and Blocks preparation.
* `Manatee_Bitcoin_Gateway` owns WooCommerce settings and classic checkout processing.
* `Manatee_API_Client` wraps `wp_remote_post()` and `wp_remote_get()` for Manatee endpoints.
* `Manatee_Webhook_Controller` verifies signatures, deduplicates events, and updates order status.
* `Manatee_Order_Meta` centralizes all order meta keys.
* `Manatee_Logger` writes WooCommerce logs without exposing secrets.

## API Payload

`POST {api_base_url}/v1/btc/payments`

```json
{
  "amount_sats": 10000,
  "webhook_url": "https://example.com/wp-json/manatee/v1/webhook",
  "required_confirmations": 2,
  "expires_in": 1800,
  "underpayment_tolerance_ppm": 0,
  "reference": "woocommerce_order_123"
}
```

Because the Manatee API expects satoshis, configure `Sats per Currency Unit` in the gateway settings. For example, if the store currency is EUR and the current quote is 1 EUR = 1700 sats, set this value to `1700`.

## Webhook Security

Manatee must send:

* `X-Event-ID`: unique event delivery ID.
* `X-Event-Type`: event type such as `payment.detected`.
* `X-Signature`: `sha256=<hex hmac>`.

The HMAC SHA256 signature is calculated over the exact raw request body.

The plugin rejects missing secrets, invalid signatures, invalid JSON, and missing required fields. Processed `X-Event-ID` values are stored as transients for 7 days.

## Local Installation

1. Copy or symlink `e-commerce-extensions/manatee-bitcoin-payments` into `wp-content/plugins/manatee-bitcoin-payments`.
2. Activate WooCommerce and this plugin.
3. Go to WooCommerce > Settings > Payments > Bitcoin via Manatee.
4. Configure API Base URL, API Key, and Webhook Secret.
5. Configure the displayed webhook URL in the Manatee API.
6. Place a classic checkout order and select Bitcoin.

## Test Flow

1. Use a local Manatee API or stub that accepts `POST /v1/btc/payments` and returns `id`, `address`, `amount_sats`, `status`, and `expires_at`.
2. Submit a WooCommerce checkout with Bitcoin selected.
3. Confirm the order stores `_manatee_payment_intent_id`, `_manatee_bitcoin_address`, and `_manatee_amount_sats`.
4. Confirm WooCommerce shows the Bitcoin payment instructions on the order payment page.
5. Send a signed `payment.detected` webhook and confirm order meta/status updates.
6. Send a signed `payment.confirmed` webhook and confirm the order becomes paid.
7. Send the same `X-Event-ID` again and confirm the response remains 200 without duplicate mutation.

## Coding Standards

Install Composer development dependencies and run:

```sh
composer lint
composer phpcs
```

## Tests

Install Composer development dependencies and run:

```sh
composer test
```

The PHPUnit suite covers the current `/v1/btc/payments` API contract, WooCommerce order meta persistence, recursive log redaction, and the hardened webhook behavior for invalid secrets, unknown events, duplicate events, payment ID mismatches, paid-order terminal events, and late confirmations after cancelled orders.

## Checkout Blocks

`assets/js/blocks.js` and `Manatee_Blocks_Payment_Method` provide an initial payment method registration. For production-grade Blocks support, add a proper `@wordpress/scripts` build, translated React components, and end-to-end tests against WooCommerce Blocks checkout.

## TODO

* Replace placeholder Plugin URI and author metadata.
* Generate a complete POT file with WP-CLI or the WordPress i18n tools.
* Add WooCommerce integration tests against a real WordPress/WooCommerce test environment.
* Expand Checkout Blocks support beyond the initial direct script.
