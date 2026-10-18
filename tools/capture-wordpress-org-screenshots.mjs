import { chromium } from 'playwright';
import fs from 'node:fs/promises';
import path from 'node:path';

const baseUrl = process.env.WC_BASE_URL || 'http://127.0.0.1:8181';
const adminUser = process.env.WC_ADMIN_USER || '';
const adminPassword = process.env.WC_ADMIN_PASSWORD || '';
const outputDir = process.env.WP_ORG_ASSETS_DIR || path.resolve('wordpress-org-assets');
const frontendDelayMs = Number.parseInt(process.env.MANATEE_SCREENSHOT_FRONTEND_DELAY_MS || '2500', 10);
const publicApiBaseUrl = process.env.MANATEE_SCREENSHOT_PUBLIC_API_BASE_URL || 'https://api.manatee-api.io';
const publicWebhookUrl =
  process.env.MANATEE_SCREENSHOT_PUBLIC_WEBHOOK_URL || 'https://store.example.com/wp-json/manatee/v1/webhook';
const expectedProductName =
  process.env.MANATEE_SCREENSHOT_PRODUCT_NAME || 'Handmade Ceramic Pour-Over Set';
const expectedCustomerLocation =
  process.env.MANATEE_SCREENSHOT_CUSTOMER_LOCATION || '04109 Leipzig';
const requestedFiles = new Set(
  (process.env.MANATEE_SCREENSHOT_FILES || '')
    .split(',')
    .map(file => file.trim())
    .filter(Boolean)
);

const screenshots = [
  {
    file: 'screenshot-1.png',
    label: 'Gateway settings',
    url: `${baseUrl}/wp-admin/admin.php?page=wc-settings&tab=checkout&section=manatee_bitcoin`,
    admin: true,
  },
  {
    file: 'screenshot-2.png',
    label: 'Checkout payment method',
    url: process.env.MANATEE_SCREENSHOT_CHECKOUT_URL || `${baseUrl}/checkout/`,
    setupUrl: process.env.MANATEE_SCREENSHOT_CART_SETUP_URL || '',
    requiresLogin: true,
  },
  {
    file: 'screenshot-3.png',
    label: 'Customer payment screen',
    url: process.env.MANATEE_SCREENSHOT_PAYMENT_URL || '',
  },
  {
    file: 'screenshot-4.png',
    label: 'Order details',
    url: process.env.MANATEE_SCREENSHOT_ORDER_URL || '',
    admin: true,
  },
  {
    file: 'screenshot-5.png',
    label: 'Logs and status',
    url: process.env.MANATEE_SCREENSHOT_LOGS_URL || `${baseUrl}/wp-admin/admin.php?page=wc-status&tab=logs`,
    admin: true,
  },
];

async function login(page) {
  if (!adminUser || !adminPassword) {
    throw new Error('Set WC_ADMIN_USER and WC_ADMIN_PASSWORD to capture admin screenshots.');
  }

  await page.goto(`${baseUrl}/wp-login.php`, { waitUntil: 'networkidle' });
  await page.locator('#user_login').fill(adminUser);
  await page.locator('#user_pass').fill(adminPassword);
  await page.locator('#wp-submit').click();
  await page.waitForLoadState('networkidle');

  if (page.url().includes('wp-login.php')) {
    const loginError = await page.locator('#login_error').textContent().catch(() => '');
    const errorDetail = loginError ? `: ${loginError.trim().replace(/\s+/g, ' ')}` : '';
    throw new Error(`WordPress login failed${errorDetail}`);
  }

  await page.waitForSelector('#wpadminbar, #adminmenu', { timeout: 10000 });
}

async function hideAdminBar(page) {
  await page.addStyleTag({
    content: '#wpadminbar{display:none!important}html{margin-top:0!important}',
  });
}

async function hideStoreVisibilityBanner(page) {
  await page.evaluate(() => {
    const textNodeWalker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

    while (textNodeWalker.nextNode()) {
      const node = textNodeWalker.currentNode;
      if (!node.textContent?.includes('This page is in "Coming soon" mode')) {
        continue;
      }

      let banner = node.parentElement;
      while (banner && banner !== document.body) {
        const position = window.getComputedStyle(banner).position;
        if (position === 'fixed' || position === 'sticky') {
          banner.style.setProperty('display', 'none', 'important');
          return;
        }
        banner = banner.parentElement;
      }

      node.parentElement?.style.setProperty('display', 'none', 'important');
      return;
    }
  });
}

async function hideAdminNotices(page) {
  await page.addStyleTag({
    content: '.notice,.updated,.error,.woocommerce-message,.woocommerce-error,.woocommerce-info{display:none!important}',
  });
}

async function neutralizeGatewaySettings(page) {
  await page.evaluate(
    ({ apiBaseUrl, webhookUrl }) => {
      const setInputValue = (selector, value) => {
        const input = document.querySelector(selector);
        if (input instanceof HTMLInputElement) {
          input.value = value;
          input.setAttribute('value', value);
        }
      };

      setInputValue('#woocommerce_manatee_bitcoin_api_base_url', apiBaseUrl);
      setInputValue('#woocommerce_manatee_bitcoin_webhook_url_override', webhookUrl);

      for (const code of document.querySelectorAll('code')) {
        if (code.textContent?.includes('/manatee/v1/webhook')) {
          code.textContent = webhookUrl;
        }
      }
    },
    { apiBaseUrl: publicApiBaseUrl, webhookUrl: publicWebhookUrl }
  );
}

async function verifyCurrentGatewaySettings(page) {
  await page.locator('#woocommerce_manatee_bitcoin_enable_btc').waitFor();
  await page.locator('#woocommerce_manatee_bitcoin_enable_bch').waitFor();
  await page.locator('#woocommerce_manatee_bitcoin_enable_xmr').waitFor();
  await page.locator('#woocommerce_manatee_bitcoin_connection_test').waitFor();
  await page.locator('.manatee-secret-toggle[aria-controls="woocommerce_manatee_bitcoin_api_key"]').waitFor();
  await page.locator('.manatee-secret-toggle[aria-controls="woocommerce_manatee_bitcoin_webhook_secret"]').waitFor();
}

async function verifyAssetSelector(page) {
  await page.locator('input[name="manatee_asset"][value="btc"]').waitFor();
  await page.locator('input[name="manatee_asset"][value="bch"]').waitFor();
  await page.locator('input[name="manatee_asset"][value="xmr"]').waitFor();
  await page.getByText('Bitcoin Cash', { exact: true }).waitFor();
  await page.getByText('Monero', { exact: true }).waitFor();
}

async function verifyCheckoutProduct(page) {
  await page.getByText(expectedProductName, { exact: true }).waitFor();

  const productImage = page.locator('.wc-block-components-order-summary-item__image img').first();
  await productImage.waitFor();

  const source = await productImage.getAttribute('src');
  if (!source || source.includes('woocommerce-placeholder')) {
    throw new Error('Checkout screenshot requires a non-placeholder product image.');
  }
}

async function verifyCustomerLocation(page) {
  await page.getByText(expectedCustomerLocation, { exact: false }).first().waitFor();
}

async function neutralizeOrderDetails(page) {
  await page.evaluate(() => {
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

    while (walker.nextNode()) {
      const node = walker.currentNode;
      if (!node.textContent) {
        continue;
      }

      node.textContent = node.textContent.replace(/(?:\d{1,3}\.){3}\d{1,3}/g, '192.0.2.10');
    }

    for (const note of document.querySelectorAll('#woocommerce-order-notes li, ul.order_notes li')) {
      if (note.textContent?.includes('failed to send')) {
        note.remove();
      }
    }
  });
}

await fs.mkdir(outputDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({
  viewport: { width: 1440, height: 1100 },
  deviceScaleFactor: 1,
});
const page = await context.newPage();
let isLoggedIn = false;

for (const shot of screenshots) {
  if (requestedFiles.size > 0 && !requestedFiles.has(shot.file)) {
    continue;
  }

  if (!shot.url) {
    console.warn(`Skipping ${shot.file} (${shot.label}): URL not configured.`);
    continue;
  }

  if ((shot.admin || shot.requiresLogin) && !isLoggedIn) {
    await login(page);
    isLoggedIn = true;
  }

  if (shot.setupUrl) {
    await page.goto(shot.setupUrl, { waitUntil: 'networkidle' });
    await page.goto(shot.url, { waitUntil: 'networkidle' });
  }

  await page.goto(shot.url, { waitUntil: 'networkidle' });
  if (shot.admin) {
    await hideAdminNotices(page);
  }
  if (shot.file === 'screenshot-1.png') {
    await neutralizeGatewaySettings(page);
    await verifyCurrentGatewaySettings(page);
  }
  if (shot.file === 'screenshot-2.png') {
    await verifyAssetSelector(page);
    await verifyCheckoutProduct(page);
  }
  if (['screenshot-2.png', 'screenshot-3.png', 'screenshot-4.png'].includes(shot.file)) {
    await verifyCustomerLocation(page);
  }
  if (shot.file === 'screenshot-4.png') {
    await neutralizeOrderDetails(page);
  }
  if (!shot.admin) {
    await hideAdminBar(page);
    await hideStoreVisibilityBanner(page);
    await page.waitForTimeout(frontendDelayMs);
  }
  await page.screenshot({
    path: path.join(outputDir, shot.file),
    fullPage: true,
  });
  console.log(`Captured ${shot.file}: ${shot.label}`);
}

await browser.close();
