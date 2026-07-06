# Manatee Bitcoin Payments for WooCommerce

This repository contains the WooCommerce extension for accepting Bitcoin payments through the Manatee Bitcoin Payment API.

The distributable WordPress plugin lives in `manatee-bitcoin-payments/`. Repository-level files such as Docker, CI, and development documentation live in this root directory.

## Repository Layout

```text
.
├── .gitea/workflows/tests.yml
├── docker-compose.yaml
├── seed-products.sh
├── tools/
├── wordpress-org-assets/
└── manatee-bitcoin-payments/
    ├── assets/
    ├── includes/
    ├── languages/
    ├── tests/
    ├── composer.json
    ├── manatee-bitcoin-payments.php
    ├── phpunit.xml.dist
    └── readme.txt
```

`readme.txt` remains inside the plugin directory because it is the WordPress plugin readme format. This root `README.md` documents development, testing, and CI.

## Plugin Overview

The plugin adds a WooCommerce payment gateway with ID `manatee_bitcoin`.

Checkout flow:

1. The customer selects Bitcoin at checkout.
2. The plugin creates a Manatee Bitcoin payment via `POST /v1/btc/payments`.
3. The plugin sends the WooCommerce order total as `fiat_amount` and `fiat_currency` to Manatee.
4. The returned payment ID, address, satoshi amount, fiat amount, currency, exchange rate, rate timestamp, pricing source, status, expiry, and environment mode are stored on the WooCommerce order through WooCommerce CRUD metadata.
5. The order is moved to `on-hold`, stock is reduced once, and the cart is emptied.
6. The customer is redirected to the WooCommerce order received page and shown local Bitcoin payment instructions with a Bitcoin URI, QR code, status, amount, address, and expiry.
7. Webhooks update the order asynchronously.

## Important Classes

* `Manatee_Plugin` bootstraps includes, gateway registration, REST routes, translations, and Blocks preparation.
* `Manatee_Bitcoin_Gateway` owns WooCommerce settings and classic checkout processing.
* `Manatee_Admin_Actions` handles admin-only actions such as the read-only API connection test.
* `Manatee_API_Client` wraps `wp_remote_post()` and `wp_remote_get()` for Manatee endpoints.
* `Manatee_Webhook_Controller` verifies signatures, deduplicates events, matches payments to orders, and updates order state.
* `Manatee_Order_Meta` centralizes order meta keys and uses WooCommerce CRUD.
* `Manatee_QR_Code` generates local SVG QR codes for Bitcoin payment URIs without calling a third-party QR service.
* `Manatee_Logger` writes WooCommerce logs with recursive secret redaction.

## Webhook Security

Webhook endpoint:

```text
POST /wp-json/manatee/v1/webhook
```

Required headers:

* `X-Manatee-Event-Id`: unique event delivery ID
* `X-Manatee-Event-Type`: event type such as `payment.detected`
* `X-Manatee-Timestamp`: Unix timestamp in seconds
* `X-Manatee-Signature`: `sha256=<hex hmac>`

The HMAC SHA256 signature is calculated over `X-Manatee-Timestamp + "." + raw request body` with the configured webhook secret. The plugin rejects timestamps outside a five-minute clock-skew window.

The legacy `X-Event-ID`, `X-Event-Type`, and body-only `X-Signature` headers are still accepted temporarily for backwards compatibility.

The plugin rejects missing secrets, invalid signatures, invalid JSON, and missing required fields before order mutation. Unknown but correctly signed events return `200 ignored` without changing an order. Duplicate event IDs return `200` without duplicate notes or state changes.

## Local Development

Start the local WordPress/WooCommerce environment from the repository root:

```sh
docker compose up -d
```

The plugin directory is mounted into WordPress:

```text
./manatee-bitcoin-payments:/var/www/html/wp-content/plugins/manatee-bitcoin-payments
```

After WordPress is available, activate WooCommerce and this plugin in the admin area. Configure:

* API Base URL
* API Key
* Webhook Secret
* Webhook URL Override, if the automatically generated WordPress URL is not reachable by the API
* Environment Mode, using a testnet API key for test mode and a mainnet API key for live mode
* Order status mapping

After saving the API Base URL and API Key, use the gateway settings' `Test API connection` button. It sends a read-only `GET /v1/usage` request to verify that WooCommerce can reach Manatee and that the API key is accepted.

When the Manatee API runs on the host or through the API test Docker stack with port `8080` published, use this API base URL inside WooCommerce:

```text
http://host.docker.internal:8080
```

Do not use `0.0.0.0` as API Base URL. `0.0.0.0` is a server bind address, not a client destination. The WooCommerce container resolves `host.docker.internal` through the Compose `host-gateway` mapping.

For local end-to-end testing with the Manatee API test stack, configure the webhook override as:

```text
http://host.docker.internal:8081/wp-json/manatee/v1/webhook
```

This override is sent to the Manatee API as `webhook_url`. It must still point to this WooCommerce webhook endpoint; it only changes the externally reachable host name.

## Tests

Install development dependencies from the plugin directory:

```sh
cd manatee-bitcoin-payments
composer install
composer test
```

Additional checks:

```sh
composer lint
node --check assets/js/blocks.js
```

The PHPUnit suite covers the current `/v1/btc/payments` API contract, the read-only `/v1/usage` connection test, WooCommerce order meta persistence, recursive log redaction, and hardened webhook behavior for invalid secrets, unknown events, duplicate events, payment ID mismatches, paid-order terminal events, and late confirmations after cancelled orders.

## CI

Gitea Actions are configured in `.gitea/workflows/tests.yml` and run on every push.

The workflow performs:

* PHP 8.3 setup
* Composer validation
* Composer dependency installation
* PHP syntax linting
* JavaScript syntax check for `assets/js/blocks.js`
* PHPUnit

## Packaging

The WordPress plugin package should contain the contents of `manatee-bitcoin-payments/`, not this full repository root.

Build the submission ZIP from the repository root:

```sh
sh tools/build-plugin-zip.sh
```

The script writes:

```text
build/manatee-bitcoin-payments.zip
```

Do not include development-only artifacts such as:

* `vendor/`
* `.phpunit.cache/`
* `node_modules/`
* local logs
* Docker volumes

The plugin's `.distignore` is the source of truth for files excluded from the ZIP.

## WordPress.org Screenshots

The plugin directory screenshots are staged in `wordpress-org-assets/` and referenced by `readme.txt`.

Expected files:

* `screenshot-1.png` - gateway settings
* `screenshot-2.png` - checkout payment method
* `screenshot-3.png` - customer payment screen
* `screenshot-4.png` - WooCommerce order details
* `screenshot-5.png` - WooCommerce logs/status

Capture them with Playwright from a configured local WooCommerce shop:

```sh
WC_BASE_URL=http://127.0.0.1:8181 \
WC_ADMIN_USER=admin \
WC_ADMIN_PASSWORD=password \
MANATEE_SCREENSHOT_PAYMENT_URL=http://127.0.0.1:8181/checkout/order-received/... \
MANATEE_SCREENSHOT_ORDER_URL=http://127.0.0.1:8181/wp-admin/admin.php?page=wc-orders&action=edit&id=... \
node tools/capture-wordpress-org-screenshots.mjs
```

## Checkout Blocks

`assets/js/blocks.js` and `Manatee_Blocks_Payment_Method` provide initial payment method registration for WooCommerce Blocks. Classic checkout remains the primary supported path.

Open production tasks for Blocks support:

* Add a proper `@wordpress/scripts` build.
* Replace the direct script with translated React components.
* Add end-to-end tests against WooCommerce Blocks checkout.

## TODO

* Generate a complete POT file with WP-CLI or WordPress i18n tools.
* Add WooCommerce integration tests against a real WordPress/WooCommerce test environment.
* Expand Checkout Blocks support beyond the initial direct script.
