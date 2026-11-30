# Manatee Crypto Payments for WooCommerce

This repository contains the WooCommerce extension for accepting Bitcoin (BTC), Bitcoin Cash (BCH), and Monero (XMR) payments through Manatee on their test networks and mainnet.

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

1. The customer selects the shared **Pay with crypto** method and chooses BTC, BCH, or a ready XMR option. Test mode combines BTC/BCH Testnet4 with XMR Stagenet.
2. The plugin creates an asset-scoped payment through `POST /v1/btc/payments`, `POST /v1/bch/payments`, or `POST /v1/xmr/payments`.
3. The plugin sends the WooCommerce order total as `fiat_amount` and `fiat_currency` to Manatee.
4. The returned asset, network, payment ID, address, exact atomic amount, pricing metadata, status, expiry, and environment mode are stored through WooCommerce CRUD metadata. BTC/BCH use satoshis; XMR uses piconero strings.
5. The order is moved to `on-hold`, stock is reduced once, and the cart is emptied.
6. The order received page shows asset-specific payment instructions, wallet URI, local QR code, status, amount, address, and expiry.
7. Webhooks update the order asynchronously.
8. The order received page polls the shop for verified status updates using the WooCommerce order ID and order key.

## Important Classes

* `Manatee_Plugin` bootstraps includes, gateway registration, REST routes, translations, and frontend/admin assets.
* `Manatee_Bitcoin_Gateway` owns WooCommerce settings, checkout payment processing, payment instructions, and WooCommerce cancellation sync.
* `Manatee_Assets` centralizes supported asset labels, API paths, exact atomic formatting, and wallet URI schemes.
* `Manatee_Blocks_Payment_Method` registers the Manatee payment method for WooCommerce Checkout Blocks.
* `Manatee_Admin_Actions` handles admin-only actions such as the read-only API connection test.
* `Manatee_Admin_Usage_Overview` isolates cached account usage retrieval and settings rendering from checkout processing.
* `Manatee_API_Client` wraps `wp_remote_post()` and `wp_remote_get()` for Manatee endpoints.
* `Manatee_Webhook_Controller` verifies signatures, deduplicates events, matches payments to orders, and updates order state.
* `Manatee_Order_Meta` centralizes order meta keys and uses WooCommerce CRUD.
* `Manatee_QR_Code` generates local SVG QR codes for payment URIs without calling a third-party QR service.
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

The legacy `X-Event-ID`, `X-Event-Type`, and body-only `X-Signature` headers are still accepted temporarily for backwards compatibility, but only when the timestamped signature headers are absent.

The plugin rejects missing secrets, invalid signatures, invalid JSON, and missing required fields before order mutation. Asset and network data must match the stored order scope, preventing a BCH or XMR event from mutating a different asset's order. Unknown but correctly signed events return `200 ignored` without changing an order. Duplicate event IDs return `200` without duplicate notes or state changes.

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
* Environment API Key and Webhook Secret
* Enabled checkout assets (BTC/BCH/XMR in Test and Live mode)
* Webhook URL Override, if the automatically generated WordPress URL is not reachable by the API
* Environment Mode: Test combines BTC/BCH Testnet4 with XMR Stagenet; Live uses the mainnet of every enabled asset
* Asset-specific confirmation targets and order status mapping

The settings page displays cached plan usage and active webhook monitors at the top. When the configured Live or Test environment has no webhook slots left, shop managers see a warning throughout the WordPress admin area. Usage checks are cached for two minutes, including failed requests; a checkout capacity rejection clears the cache for the next admin visit. Customers receive a message asking them to try again later or contact the shop admin. Negative (unlimited) webhook limits do not trigger a warning. Use `Save, refresh and test connection` to persist any changed settings before running a read-only `GET /v1/usage` request.
All API key and webhook secret fields include reveal controls so an authorized WooCommerce administrator can verify the entered values before saving.

When the Manatee API runs on the host or through the API test Docker stack with port `8080` published, use this API base URL inside WooCommerce:

```text
http://host.docker.internal:8080
```

Do not use `0.0.0.0` as API Base URL. `0.0.0.0` is a server bind address, not a client destination. The WooCommerce container resolves `host.docker.internal` through the Compose `host-gateway` mapping.

For local end-to-end testing with the Manatee API running on the host, configure
the webhook override as:

```text
http://127.0.0.1:8181/index.php?rest_route=/manatee/v1/webhook
```

This override is sent to the host-run Manatee API as `webhook_url`. It must
still point to this WooCommerce webhook endpoint; it only changes the
externally reachable host name. Use `host.docker.internal` instead of
`127.0.0.1` only when the webhook worker itself runs in Docker.
The bundled local stack uses plain permalinks. With pretty permalinks enabled,
copy the **Default Webhook URL** displayed by the plugin; it will normally use
`/wp-json/manatee/v1/webhook`.

For local BTC, BCH, and XMR regtest, select **Test**, enable all three assets,
and enter the database-re-scoped Regtest key and secret in the environment
credential fields. The plugin accepts the resulting `regtest` XMR readiness
response; there is intentionally no customer-facing Regtest mode.

For a shared staging deployment, select **Test** and configure the Test
environment key and webhook secret. The same environment credential maps BTC
and BCH to Testnet4 and XMR to Stagenet while every request and webhook remains
scoped to its asset and network.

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
composer audit --locked
node --check assets/js/blocks.js
node --check assets/js/frontend.js
```

The PHPUnit suite covers BTC, BCH, and XMR API routing, wallet URIs, exact XMR atomic formatting, asset-specific confirmations, XMR readiness gating, pending payment cancellation, usage caching, order-key-protected status polling, order metadata, log redaction, and hardened webhook behavior including asset/network isolation.

## WordPress 7.2 compatibility checks

With Docker and Docker Compose available, run from this repository root:

```sh
sh tools/test-wordpress-72.sh
```

This creates a separate Compose project, installs WordPress 7.2 RC3, WooCommerce
11.3.1 and Plugin Check 2.2.0, and tests the packaged plugin. Versions can be
overridden with `WP_VERSION`, `WC_VERSION` and `PCP_VERSION`. The temporary
containers and volumes are removed on exit; the development shop is untouched.

The runner synchronizes existing test orders before switching order storage and
seeds fixture credentials in a separate WordPress request before webhook tests.
WP-CLI uses a 512 MB PHP memory limit for WooCommerce and Plugin Check.

The integration checks exercise the gateway for BTC/BCH/XMR, persisted orders
and stock with HPOS enabled and disabled, payment instructions and QR markup,
order-key-protected REST polling, signed and invalid webhooks, duplicate events,
settings rendering, and the server-side Blocks integration. Only outbound
Manatee HTTP responses are fixtures, so no API credentials or funds are needed.
Plugin Check then runs with its runtime checks enabled and the published
WordPress.org slug. Its JSON findings are checked explicitly: errors return a
nonzero exit code; warnings remain visible for review. This does not replace browser tests of classic checkout and Checkout
Blocks or an end-to-end payment against the real Manatee API. Do not raise
`Tested up to` based only on syntax checks or an unexecuted test runner.

Release 0.4.2 was validated on 2026-11-30 with WordPress 7.2 RC3 and WooCommerce
11.3.1: 96 unit tests (350 assertions), 56 integration checks per order storage
mode, and six real local Regtest browser/payment cases (BTC/BCH/XMR with classic
and Blocks checkout). Plugin Check 2.2.0 reports no errors and two existing
performance warnings for the payment-ID metadata fallback in the webhook order
lookup. WordPress 7.2 final and public testnet/mainnet payments were not tested.

## CI

Gitea Actions are configured in `.gitea/workflows/tests.yml` and run on every push.

The workflow performs:

* PHP 8.3 setup
* Composer validation
* Composer dependency installation
* Composer dependency audit
* PHP syntax linting
* JavaScript syntax checks for `assets/js/blocks.js` and `assets/js/frontend.js`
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
npm --prefix tools install

WC_BASE_URL=http://127.0.0.1:8181 \
WC_ADMIN_USER=admin \
WC_ADMIN_PASSWORD=password \
MANATEE_SCREENSHOT_PAYMENT_URL=http://127.0.0.1:8181/checkout/order-received/... \
MANATEE_SCREENSHOT_ORDER_URL=http://127.0.0.1:8181/wp-admin/admin.php?page=wc-orders&action=edit&id=... \
node tools/capture-wordpress-org-screenshots.mjs
```

## Checkout Blocks

`assets/js/blocks.js` and `Manatee_Blocks_Payment_Method` register the shared Manatee payment method for WooCommerce Checkout Blocks. The selected asset is sent as payment method data and handled by the same server-side gateway (`manatee_bitcoin`) as classic checkout. In Test mode, XMR is included only after its Stagenet or local Regtest API key reports a configured, synchronized view-only receive wallet.

Before a WordPress.org submission, verify both classic checkout and Checkout Blocks against a real WooCommerce test shop.

## TODO

* Generate a complete POT file with WP-CLI or WordPress i18n tools.
* Consider a proper `@wordpress/scripts` build if the Blocks UI grows beyond the current lightweight direct script.
