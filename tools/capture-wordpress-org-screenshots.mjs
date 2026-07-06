import { chromium } from 'playwright';
import fs from 'node:fs/promises';
import path from 'node:path';

const baseUrl = process.env.WC_BASE_URL || 'http://127.0.0.1:8181';
const adminUser = process.env.WC_ADMIN_USER || '';
const adminPassword = process.env.WC_ADMIN_PASSWORD || '';
const outputDir = process.env.WP_ORG_ASSETS_DIR || path.resolve('wordpress-org-assets');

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
  await page.waitForURL(/wp-admin|wp-login/, { waitUntil: 'networkidle' });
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

  await page.goto(shot.url, { waitUntil: 'networkidle' });
  await page.screenshot({
    path: path.join(outputDir, shot.file),
    fullPage: true,
  });
  console.log(`Captured ${shot.file}: ${shot.label}`);
}

await browser.close();
