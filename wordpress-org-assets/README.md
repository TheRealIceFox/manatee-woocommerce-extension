# WordPress.org Assets

This directory is the staging area for the WordPress.org plugin directory artwork and screenshots.

Brand artwork supplied by the Manatee brand kit:

- `banner-772x250.png` - Standard plugin-directory banner.
- `banner-1544x500.png` - Retina plugin-directory banner.
- `icon-128x128.png` - Standard plugin icon fallback.
- `icon-256x256.png` - Retina plugin icon fallback.
- `icon.svg` - Preferred vector plugin icon.

Keep these filenames and dimensions unchanged because WordPress.org discovers
them directly from the SVN repository's top-level `assets` directory. They are
directory artwork and must not be included in the installable plugin ZIP.

Expected screenshot files:

1. `screenshot-1.png` - Gateway settings with usage overview, environment mode, BTC/BCH/XMR controls, protected credentials, confirmation settings, expiry, and connection test.
2. `screenshot-2.png` - WooCommerce checkout showing the shared Manatee crypto method and BTC/BCH/XMR selector when the configured Stagenet XMR wallet is ready.
3. `screenshot-3.png` - Customer payment screen with asset-specific address, satoshi or piconero/coin amount, wallet URI button, local QR code, localized expiry, and status.
4. `screenshot-4.png` - WooCommerce order details showing Manatee payment metadata.
5. `screenshot-5.png` - WooCommerce logs and status feedback for Manatee API and webhook events.

Generate screenshots with Playwright from the repository root:

```sh
npm --prefix tools install

WC_BASE_URL=http://localhost:8181 \
WC_ADMIN_USER=admin \
WC_ADMIN_PASSWORD=password \
MANATEE_SCREENSHOT_CART_SETUP_URL="http://localhost:8181/?add-to-cart=33" \
MANATEE_SCREENSHOT_CHECKOUT_URL="http://localhost:8181/?page_id=7" \
MANATEE_SCREENSHOT_PAYMENT_URL="http://localhost:8181/checkout/order-received/..." \
MANATEE_SCREENSHOT_ORDER_URL="http://localhost:8181/wp-admin/admin.php?page=wc-orders&action=edit&id=..." \
node tools/capture-wordpress-org-screenshots.mjs
```

Set `MANATEE_SCREENSHOT_FILES` to a comma-separated list such as
`screenshot-1.png,screenshot-2.png` when only selected assets need to be
regenerated.

`MANATEE_SCREENSHOT_PAYMENT_URL` and `MANATEE_SCREENSHOT_ORDER_URL` are intentionally explicit because they should point at a real test order created through the plugin.

The checkout capture expects the real WooCommerce test product `Handmade Ceramic Pour-Over Set` with a non-placeholder product image and the example location `04109 Leipzig`. Its reusable source image is stored at `tools/fixtures/ceramic-pour-over-set.png`. Override these checks with `MANATEE_SCREENSHOT_PRODUCT_NAME` or `MANATEE_SCREENSHOT_CUSTOMER_LOCATION` when deliberately using other real test data.

The script neutralizes local settings values before capturing `screenshot-1.png`: the public Manatee API base URL is shown as `https://api.manatee-api.io`, and the webhook URL is shown with a shop-specific placeholder. It also replaces the customer IP in `screenshot-4.png` with the reserved documentation address `192.0.2.10`.
