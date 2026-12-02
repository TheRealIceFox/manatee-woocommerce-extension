#!/usr/bin/env sh
set -eu
ROOT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
docker run --rm --user "$(id -u):$(id -g)" \
  -e HOME=/tmp -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache \
  -v "$ROOT_DIR/manatee-bitcoin-payments:/plugin" \
  wordpress:cli-php8.3 i18n make-pot /plugin \
  /plugin/languages/manatee-bitcoin-payments.pot \
  --domain=manatee-bitcoin-payment-gateway-for-woocommerce \
  --exclude=vendor,tests,node_modules
