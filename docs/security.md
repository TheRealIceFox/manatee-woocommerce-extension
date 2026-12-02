# Security details

## Data sent and stored

The plugin calls the Manatee API to create payments, read payment status, cancel
pending payments, check account usage and check XMR wallet readiness.

Payment requests contain the fiat amount and currency, confirmation count,
expiry, underpayment tolerance, webhook URL and an order reference. Manatee also
sees the shop's source IP. The plugin does not send billing names, email/postal
addresses, cart contents, seeds or spending keys.

WooCommerce order metadata stores the returned address, amount, payment ID,
asset/network, pricing metadata, expiry and status. Webhooks add transaction IDs
and confirmations. BTC/BCH amounts use satoshis; XMR amounts use exact piconero
strings. XMR readiness checks return configuration and synchronization state,
not a view key. QR codes are generated locally.

## Credentials and deployment

The API key and webhook secret are stored in the WordPress option
`woocommerce_manatee_bitcoin_settings`, **without plugin-level encryption**.
Password inputs hide their display; they do not protect against database readers,
backups or privileged plugins. WooCommerce managers can administer the gateway.
Use separate Test and Live credentials and rotate exposed keys and secrets in
Manatee and the shop.

Use HTTPS for public API and webhook URLs. The plugin also accepts HTTP for
local development and does not block it in Live mode. TLS must be enforced by
the deployment.

Status polling requires an order ID and its WooCommerce order key. Treat the
order key and order-received URL as private credentials. Keep them out of public
screenshots, analytics and shared caches; review proxy/access logs for exposure.

## Webhooks

`POST /wp-json/manatee/v1/webhook` requires:

- `X-Manatee-Event-Id`: delivery ID, used for deduplication.
- `X-Manatee-Timestamp`: Unix time in seconds, within five minutes of the shop's clock.
- `X-Manatee-Signature`: `sha256=<hex HMAC-SHA256>` over `timestamp + "." + raw body`.

The event type must be in the signed JSON body. If a type header is supplied,
it must match. Legacy body-only signatures are rejected. Keep clocks synchronized
and sign retries with a fresh timestamp.

Authentication runs before order lookup. The payment ID, asset, stored network
and optional payload status must match the order/event. Older BTC orders can
lack asset metadata; BTC compatibility fallbacks remain. Existing XMR-only
secrets are still accepted for signed XMR events during migration to a shared
environment secret.

A MySQL/MariaDB named lock serializes webhook updates per order, including events
with different delivery IDs. Order state is loaded after acquiring the lock.
Contention or lock failure returns HTTP 503 for retry. The lock is released in
`finally`, or when the database connection terminates.

Lock operations and order writes must use the same primary database connection.
Named locks do not span database servers. Database proxies, connection
multiplexing and multi-primary setups need separate validation. Manual changes
and other plugins do not participate in this lock.

Delivery IDs are cached for one week through WordPress transients. Repeated
payment states also avoid duplicate notes. The cache is not an exactly-once
guarantee: a crash during WooCommerce hooks can leave external actions partly
completed. Fulfillment integrations must tolerate retries.

Late detection or expiry events cannot roll back a confirmed payment.
Confirmation after cancellation/failure records the payment for manual review
without automatically fulfilling the order.

## What the plugin trusts

The plugin trusts Manatee for addresses, prices, amounts and payment status. It
does not verify the blockchain itself. A compromised API can change payment
instructions; a stolen webhook secret can authenticate false events. A privileged
shop administrator can also change the gateway settings. Direct wallet settlement
does not remove these dependencies.

Logs redact common secret keys and token patterns, but may still contain payment
identifiers or other sensitive data. Leave debug logging off unless needed and
review logs before sharing. Uninstall deletes gateway settings but retains order
metadata. Orders, logs and backups remain subject to the merchant's retention
policy.

See [development tests](development.md#checks) for coverage and
[SECURITY.md](../SECURITY.md) for private vulnerability reporting.
