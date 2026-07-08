# WordPress.org Assets

This directory is the staging area for WordPress.org plugin directory screenshots.

Expected screenshot files:

1. `screenshot-1.png` - Gateway settings with environment mode, API credentials, webhook secret, confirmation settings, expiry, and connection test.
2. `screenshot-2.png` - WooCommerce checkout showing Bitcoin via Manatee as a payment method.
3. `screenshot-3.png` - Customer payment screen with Bitcoin address, satoshi amount, wallet URI button, local QR code, expiry, and status.
4. `screenshot-4.png` - WooCommerce order details showing Manatee payment metadata.
5. `screenshot-5.png` - WooCommerce logs and status feedback for Manatee API and webhook events.

Generate screenshots with Playwright from the repository root:

```sh
WC_BASE_URL=http://localhost:8181 \
WC_ADMIN_USER=admin \
WC_ADMIN_PASSWORD=password \
MANATEE_SCREENSHOT_CART_SETUP_URL="http://localhost:8181/?add-to-cart=33" \
MANATEE_SCREENSHOT_CHECKOUT_URL="http://localhost:8181/?page_id=7" \
MANATEE_SCREENSHOT_PAYMENT_URL="http://localhost:8181/checkout/order-received/..." \
MANATEE_SCREENSHOT_ORDER_URL="http://localhost:8181/wp-admin/admin.php?page=wc-orders&action=edit&id=..." \
node tools/capture-wordpress-org-screenshots.mjs
```

`MANATEE_SCREENSHOT_PAYMENT_URL` and `MANATEE_SCREENSHOT_ORDER_URL` are intentionally explicit because they should point at a real test order created through the plugin.

The script neutralizes local settings values before capturing `screenshot-1.png`: the public Manatee API base URL is shown as `https://api.manatee-api.io`, and the webhook URL is shown with a shop-specific placeholder.
