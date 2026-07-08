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

await fs.mkdir(outputDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({
  viewport: { width: 1440, height: 1100 },
  deviceScaleFactor: 1,
});
const page = await context.newPage();
let isLoggedIn = false;

for (const shot of screenshots) {
  if (!shot.url) {
    console.warn(`Skipping ${shot.file} (${shot.label}): URL not configured.`);
    continue;
  }

  if (shot.admin && !isLoggedIn) {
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
  }
  if (!shot.admin) {
    await hideAdminBar(page);
    await page.waitForTimeout(frontendDelayMs);
  }
  await page.screenshot({
    path: path.join(outputDir, shot.file),
    fullPage: true,
  });
  console.log(`Captured ${shot.file}: ${shot.label}`);
}

await browser.close();
