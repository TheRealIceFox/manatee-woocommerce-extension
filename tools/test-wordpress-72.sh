#!/usr/bin/env sh
set -eu

ROOT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$ROOT_DIR"
WP_VERSION="${WP_VERSION:-7.2-RC3}"
WC_VERSION="${WC_VERSION:-11.3.1}"
PCP_VERSION="${PCP_VERSION:-2.2.0}"
# A unique project prevents collisions with the development shop and other test runs.
PROJECT="manatee-wp72-$(date +%s)-$$"
dc() { docker compose -p "$PROJECT" -f docker-compose.compatibility.yaml "$@"; }
# WP-CLI 3 defaults plugin commands to admin context, triggering WooCommerce's onboarding redirect.
wp() { dc run --rm -T wpcli --context=cli "$@"; }
cleanup() { dc down --volumes --remove-orphans; }
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

docker info >/dev/null
sh tools/build-plugin-zip.sh
python3 tools/check-plugin-package.py
dc up -d --wait db
wp cli version
wp core download --version="$WP_VERSION"
wp config create --dbname=wordpress --dbuser=wordpress --dbpass=compatibility-only --dbhost=db:3306 --extra-php <<'PHP'
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('DISABLE_WP_CRON', true);
PHP
wp core install --url=http://compatibility.invalid --title='Manatee compatibility test' --admin_user=compatibility --admin_password=local-test-only --admin_email=compatibility@example.invalid --skip-email
wp plugin install woocommerce --version="$WC_VERSION" --activate
wp plugin install /build/manatee-bitcoin-payments.zip --activate
wp plugin is-installed manatee-bitcoin-payments
wp plugin is-active manatee-bitcoin-payments
wp plugin install plugin-check --version="$PCP_VERSION" --activate
wp core version
wp plugin list --fields=name,status,version

# Separate requests are required so WooCommerce selects the requested data store at bootstrap.
for storage in no yes; do
  # WooCommerce requires existing orders to be synchronized before switching stores.
  wp wc hpos sync
  wp option update woocommerce_custom_orders_table_enabled "$storage"
  # Seed credentials in a separate request before the webhook controller boots.
  wp eval-file /tests/compatibility-smoke.php setup
  wp eval-file /tests/compatibility-smoke.php
done

# Plugin Check checks the packaged plugin, including runtime checks.
# The development folder differs from the published WordPress.org slug.
# Plugin Check reports findings with exit code 0; enforce errors explicitly.
check_results="$(wp plugin check manatee-bitcoin-payments \
  --slug=manatee-bitcoin-payment-gateway-for-woocommerce --mode=update \
  --format=strict-json --fields=file,line,column,type,code,message \
  --require=/var/www/html/wp-content/plugins/plugin-check/cli.php)"
printf '%s\n' "$check_results"
printf '%s\n' "$check_results" | dc run --rm -T --entrypoint php wpcli -r '
$findings = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($findings)) { fwrite(STDERR, "Invalid Plugin Check result.\n"); exit(1); }
$errors = count(array_filter($findings, static fn($item) => "ERROR" === ($item["type"] ?? "")));
$warnings = count(array_filter($findings, static fn($item) => "WARNING" === ($item["type"] ?? "")));
printf("Plugin Check: %d errors, %d warnings.\n", $errors, $warnings);
exit($errors > 0 ? 1 : 0);
'
