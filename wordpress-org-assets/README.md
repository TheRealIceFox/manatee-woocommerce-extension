# WordPress.org assets

Copy these files to the WordPress.org SVN repository's top-level `assets/`
directory. They are excluded from the installable plugin ZIP.

| File | Purpose |
| --- | --- |
| `banner-772x250.png` | Standard banner |
| `banner-1544x500.png` | Retina banner |
| `icon.svg` | Vector plugin icon |
| `icon-128x128.png`, `icon-256x256.png` | PNG icon fallbacks |
| `screenshot-1.png` | Gateway settings |
| `screenshot-2.png` | Checkout asset selection |
| `screenshot-3.png` | Payment instructions |
| `screenshot-4.png` | Order payment metadata |
| `screenshot-5.png` | WooCommerce logs |

## Capture screenshots

From the repository root, install Playwright with `npm --prefix tools ci`.
Export `WC_ADMIN_USER` and `WC_ADMIN_PASSWORD` for a disposable local shop, then
run the capture script with URLs for your test product and order:

```sh
WC_BASE_URL=http://localhost:8181 \
MANATEE_SCREENSHOT_CART_SETUP_URL="http://localhost:8181/?add-to-cart=33" \
MANATEE_SCREENSHOT_CHECKOUT_URL="http://localhost:8181/?page_id=7" \
MANATEE_SCREENSHOT_PAYMENT_URL="http://localhost:8181/checkout/order-received/..." \
MANATEE_SCREENSHOT_ORDER_URL="http://localhost:8181/wp-admin/admin.php?page=wc-orders&action=edit&id=..." \
node tools/capture-wordpress-org-screenshots.mjs
```

Replace the product/page/order URLs with those from the test shop. Set
`MANATEE_SCREENSHOT_FILES=screenshot-1.png,screenshot-2.png` to capture a subset.

The checkout capture expects `Handmade Ceramic Pour-Over Set`, a product image,
and `04109 Leipzig`. The image is in `tools/fixtures/ceramic-pour-over-set.png`.
Override the checks with `MANATEE_SCREENSHOT_PRODUCT_NAME` and
`MANATEE_SCREENSHOT_CUSTOMER_LOCATION` when using other synthetic data.

The script replaces the displayed API URL with `https://api.manatee-api.io`, the
webhook URL with a shop placeholder, and the order's customer IP with `192.0.2.10`.
Review every image before committing: automatic substitutions do not remove all
possible credentials, order keys or customer data.
