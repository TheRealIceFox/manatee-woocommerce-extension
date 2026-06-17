#!/usr/bin/env bash
set -euo pipefail

for i in $(seq 1 10); do
  PRODUCT_ID=$(docker compose run --rm wpcli post create \
    --post_type=product \
    --post_status=publish \
    --post_title="Bitcoin Test Produkt $i" \
    --post_content="Dummy Produkt für Manatee Bitcoin Checkout Tests" \
    --porcelain)

  PRICE=$((i * 5))

  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _regular_price "$PRICE"
  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _price "$PRICE"
  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _stock_status "instock"
  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _manage_stock "no"
  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _virtual "no"
  docker compose run --rm wpcli post meta update "$PRODUCT_ID" _downloadable "no"

  echo "Created product $PRODUCT_ID - Bitcoin Test Produkt $i - ${PRICE} EUR"
done