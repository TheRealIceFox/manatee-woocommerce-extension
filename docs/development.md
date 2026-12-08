# Development

Use PHP 8.1+, Composer 2, Node.js 22, Python 3.12+, Docker and Compose v2.
The locked test dependencies require PHP 8.2+. On PHP 8.1, run
`composer update --prefer-stable` to resolve PHPUnit 10; do not commit the
resulting dependency downgrade.

## Local shop

From the repository root:

```sh
docker compose up -d db wordpress
```

Open <http://localhost:8181>, complete WordPress installation, then install and
activate WooCommerce and Manatee Crypto Gateway. The plugin source is mounted
into WordPress. Run WP-CLI with `docker compose run --rm wpcli`.

HTTP and database ports bind to `127.0.0.1`. The stack uses public development
passwords and enables debug logging. Use it only for a disposable test shop.
No `.env` or tunnel is needed; [.env.example](../.env.example) lists overrides.

To receive public webhooks through a Cloudflare tunnel, set `MANATEE_WP_URL` and
`CLOUDFLARE_TUNNEL_TOKEN` in an ignored `.env`, then run:

```sh
docker compose -f docker-compose.yaml -f docker-compose.tunnel.yaml up -d
```

This publishes the shop even though its host port is loopback-only. Use synthetic
data and a strong admin password. If retaining an existing tunnel hostname,
set `MANATEE_WP_URL` to that hostname.

## API and webhook URLs

Use `https://api.manatee-api.io` with Test credentials for the hosted API.
Test mode selects BTC/BCH Testnet4 and XMR Stagenet. See the
[plugin readme](../manatee-bitcoin-payments/readme.txt) for gateway settings.

For a local API on the host at port 8080, add
`define( 'MANATEE_ALLOW_INSECURE_LOCAL_API', true );` to `wp-config.php`, select
Test mode, and use `http://host.docker.internal:8080` from WordPress. This exception
only permits `localhost`, `127.0.0.1`, and `host.docker.internal`; remove the
constant outside local development. API redirects are not followed. A webhook
worker on the host can reach the shop at
`http://127.0.0.1:8181/index.php?rest_route=/manatee/v1/webhook` through the webhook
URL override. A worker in Docker needs a reachable host address or public tunnel.
With pretty permalinks, use the Default Webhook URL shown in settings.

Local Regtest also uses Test mode, with database-re-scoped Regtest credentials.
All senders must supply timestamped signatures and an event type in the signed
JSON body. Public API and callback URLs must use HTTPS.

## Checks

From the plugin directory:

```sh
cd manatee-bitcoin-payments
composer install
composer validate --strict
composer lint
composer phpcs
composer test
composer audit --locked
npm run check
```

Unit tests use WordPress/WooCommerce doubles. Production PHP uses WordPress-Extra
and PHPCompatibilityWP. Test formatting uses PSR-12 with exceptions for global
API doubles and long fixture strings; see the two PHPCS rulesets.

Run the storage integration suite from the repository root:

```sh
sh tools/test-wordpress-72.sh
```

It installs WordPress 7.2 RC3, WooCommerce 11.3.1 and Plugin Check 2.2.0 in a unique
Compose project, removed on exit. Override `WP_VERSION`, `WC_VERSION` and
`PCP_VERSION` to test other versions. Tests run with HPOS on/off and include
signed/duplicate events and lock contention on separate database connections.
Manatee HTTP responses are fixtures; no API credentials or funds are needed.
Plugin Check errors fail the run; warnings remain in its output.

For QR decoding:

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r tools/qr-requirements.txt
.venv/bin/python tools/test-qr-codes.py
```

CairoSVG needs the system Cairo library (`libcairo2` on Debian/Ubuntu). The test
renders PHP-generated SVGs and decodes them with ZXing, covering QR versions 1–6,
capacity boundaries and BTC/BCH/XMR URIs.

For secret scanning:

```sh
sh tools/install-gitleaks.sh /tmp/manatee-gitleaks
GITLEAKS=/tmp/manatee-gitleaks/gitleaks python3 tools/scan-secrets.py
```

The installer verifies a pinned Linux x86_64 binary; install the same Gitleaks
release yourself on other platforms. The scan covers fetched Git history and
tracked/nonignored source, including new files. It excludes ignored `.env`, build
outputs and dependencies. Review screenshot contents separately.

GitHub CI configures PHP 8.1–8.4 unit/style checks, dependency and secret scans,
QR decoding, packaging and Docker integration. Gitea retains unit/style checks.

## Translations

Regenerate the POT catalog after changing user-facing PHP strings:

```sh
sh tools/update-pot.sh
```

See [releasing](releasing.md) for packaging and version updates.
