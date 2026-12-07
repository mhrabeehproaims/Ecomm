import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';

const root = path.resolve(process.cwd(), '..');
const apiOrigin = process.env.LARAVEL_API_ORIGIN || 'http://127.0.0.1:8139';
const artifacts = 'artifacts/clothing-2c';
const runLabel = process.env.STOREFRONT_TEST_RUN || '';
if (!runLabel.startsWith('clothing-storefront-')) {
  throw new Error('Dedicated clothing-storefront-* STOREFRONT_TEST_RUN is required.');
}

function fixtureCli(action: string) {
  return JSON.parse(execFileSync('php', ['tests/Storefront/clothing-storefront-setup.php', action], {
    cwd: root,
    encoding: 'utf8',
    windowsHide: true,
    env: { ...process.env, STOREFRONT_TEST_RUN: runLabel },
  }).trim());
}

async function noOverflow(page: Page) {
  const measure = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, inner: window.innerWidth }));
  expect(measure.scroll).toBeLessThanOrEqual(measure.inner + 1);
}

async function login(page: Page, mobile: string, password: string) {
  await page.goto('/login');
  await page.getByLabel('Mobile number', { exact: true }).fill(mobile);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(/\/account$/);
}

const pageErrors = new WeakMap<Page, string[]>();
const serverErrors = new WeakMap<Page, string[]>();
let allowExpected503 = false;

test.beforeAll(async ({ request }) => {
  const identity = await request.get(`${apiOrigin}/__storefront-test/identity`);
  expect((await identity.json()).environment).toBe('isolated-storefront-test');
  await fs.mkdir(artifacts, { recursive: true });
});

test.beforeEach(async ({ page }) => {
  const pErr: string[] = [];
  const sErr: string[] = [];
  pageErrors.set(page, pErr);
  serverErrors.set(page, sErr);
  page.on('pageerror', err => pErr.push(err.message));
  page.on('console', msg => {
    if (msg.type() === 'error' && !msg.text().includes('401') && !msg.text().includes('422') && !msg.text().includes('409') && !msg.text().includes('400') && !(allowExpected503 && msg.text().includes('503'))) {
      pErr.push(`Console: ${msg.text()}`);
    }
  });
  page.on('response', res => {
    if (res.status() >= 500 && !(allowExpected503 && res.status() === 503 && res.url().includes('/api/customer/payment-start'))) sErr.push(`${res.status()} ${res.url()}`);
  });
});

test.afterEach(async ({ page }) => {
  expect(pageErrors.get(page)).toEqual([]);
  expect(serverErrors.get(page)).toEqual([]);
});

test('Phase 2C: catalog browsing, combined variant filters, variant selection, galleries, pricing & responsive quality', async ({ page }) => {
  // 1. Homepage & category navigation
  await page.goto('/', { waitUntil: 'networkidle' });
  await noOverflow(page);
  await expect(page.locator('main h1')).toHaveCount(1);
  await page.screenshot({ path: `${artifacts}/home-1440.png`, fullPage: true });

  await page.locator('.category-card').filter({ hasText: 'Shirts & Tops' }).click();
  await expect(page).toHaveURL(/\/categories\/Shirts/);
  await expect(page.locator('.product-card').filter({ hasText: 'Linen Collar Shirt' })).toHaveCount(1);
  await expect(page.locator('.product-card').filter({ hasText: 'Tailored Chino Trouser' })).toHaveCount(0);

  // Browser history check
  await page.goBack();
  await expect(page).toHaveURL(/\/$/);
  await page.goForward();
  await expect(page).toHaveURL(/\/categories\/Shirts/);

  // 2. Listing filters: Brand, Fabric, Fit, Price, Search, Combined Colour+Size+Stock
  await page.goto('/products', { waitUntil: 'networkidle' });
  await expect(page.locator('.product-card')).toHaveCount(4);
  const oosCard = page.locator('.product-card').filter({ hasText: 'Archival Silk Scarf' });
  await expect(oosCard).toContainText('Out of Stock');
  await expect(oosCard).toContainText('Currently unavailable');

  // Filter by Brand + Fabric + Fit + Price
  await page.getByRole('button', { name: 'Filter', exact: true }).click();
  const drawer = page.getByRole('dialog', { name: 'Refine your collection' });
  await drawer.getByRole('combobox', { name: 'Brand', exact: true }).selectOption('Heritage Loom');
  await drawer.getByRole('combobox', { name: 'Fabric', exact: true }).selectOption('Linen');
  await drawer.getByRole('combobox', { name: 'Fit', exact: true }).selectOption('Slim');
  await drawer.getByLabel('Minimum price').fill('2000');
  await drawer.getByLabel('Maximum price').fill('2400');
  await drawer.getByRole('button', { name: 'Apply filters' }).click();
  await expect(page.locator('.product-card')).toHaveCount(1);
  await expect(page.locator('.product-card')).toContainText('Tailored Chino Trouser');

  // Combined colour + size + stock must match the SAME available variant
  await page.goto('/products');
  await page.getByRole('button', { name: 'Filter', exact: true }).click();
  await drawer.getByRole('combobox', { name: 'Colour', exact: true }).selectOption('Black');
  await drawer.getByRole('combobox', { name: 'Size', exact: true }).selectOption('M');
  await drawer.getByRole('combobox', { name: 'Availability', exact: true }).selectOption('in');
  await drawer.getByRole('button', { name: 'Apply filters' }).click();
  // Linen Collar Shirt has Black/S and White/M in stock, NOT Black/M -> empty state!
  await expect(page.locator('.product-card')).toHaveCount(0);
  await expect(page.getByText('Nothing here just yet.')).toBeVisible();

  // Now Black + S + In stock -> matches Linen Collar Shirt
  await page.getByRole('button', { name: 'Filter', exact: true }).click();
  await drawer.getByRole('combobox', { name: 'Size', exact: true }).selectOption('S');
  await drawer.getByRole('button', { name: 'Apply filters' }).click();
  await expect(page.locator('.product-card')).toHaveCount(1);
  await expect(page.locator('.product-card')).toContainText('Linen Collar Shirt');

  // Search modal keyboard flow
  await page.getByRole('button', { name: 'Open search' }).click();
  const searchBox = page.getByRole('dialog', { name: 'Find your next piece' }).getByRole('combobox');
  await expect(searchBox).toBeFocused();
  await searchBox.fill('Chino');
  await expect(page.getByRole('option', { name: 'Tailored Chino Trouser' })).toBeVisible();
  await page.keyboard.press('Escape');

  // 3. Quick view on Linen Collar Shirt
  await page.goto('/products');
  await page.getByRole('button', { name: 'Quick view Linen Collar Shirt' }).click();
  const quickView = page.getByRole('dialog', { name: 'A closer look' });
  await expect(quickView.getByRole('heading', { name: 'Linen Collar Shirt' })).toBeVisible();
  await quickView.getByRole('button', { name: 'Black', exact: true }).click();
  await quickView.getByRole('button', { name: 'S', exact: true }).click();
  await expect(quickView.locator('.variant-identity')).toContainText('VNT-LIN-BLK-S · 3 available');
  await page.keyboard.press('Escape');

  // 4. Product detail page: variant selection, size revalidation, colour gallery vs parent fallback, price override, size chart
  await page.locator('.product-card').filter({ hasText: 'Linen Collar Shirt' }).getByRole('link', { name: 'View Linen Collar Shirt', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Linen Collar Shirt' })).toBeVisible();

  // Clicking primary action before selection focuses choice & prevents invalid add
  await page.getByRole('button', { name: 'Select a colour', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Choose an available colour and size to continue.' })).toBeVisible();

  // Select Black -> M disabled, S enabled -> Black gallery image loaded & inherited ₹1,200 price
  await page.getByRole('button', { name: 'Black', exact: true }).click();
  await expect(page.getByRole('button', { name: 'M', exact: true })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'S', exact: true })).toBeEnabled();
  await page.getByRole('button', { name: 'S', exact: true }).click();
  await expect(page.locator('.variant-identity')).toContainText('VNT-LIN-BLK-S · 3 available');
  await expect(page.locator('.detail-price')).toContainText('1,200');
  await expect(page.locator('.gallery-main img')).toHaveAttribute('src', /black-shirt\.png/);

  // Switch colour to White -> S becomes deselected & disabled, M enabled -> falls back to parent gallery & shows ₹1,350 override!
  await page.getByRole('button', { name: 'White', exact: true }).click();
  await expect(page.getByRole('button', { name: 'S', exact: true })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'M', exact: true })).toBeEnabled();
  await expect(page.locator('.gallery-main img')).toHaveAttribute('src', /parent-shirt\.png/);
  await page.getByRole('button', { name: 'M', exact: true }).click();
  await expect(page.locator('.variant-identity')).toContainText('VNT-LIN-WHT-M · 4 available');
  await expect(page.locator('.detail-price')).toContainText('1,350');

  // Verify quantity stepper max respects variant stock (4)
  const qtyInput = page.getByRole('spinbutton', { name: 'Product quantity' });
  await expect(qtyInput).toHaveAttribute('max', '4');

  // Verify Size Chart modal
  await page.getByRole('button', { name: 'Size chart', exact: true }).click();
  const chartModal = page.getByRole('dialog', { name: 'Relaxed Shirt Chart' });
  await expect(chartModal).toContainText('Measurements in cm');
  await expect(chartModal).toContainText('98');
  await expect(chartModal).toContainText('104');
  await page.keyboard.press('Escape');

  // Verify all rendered images decoded cleanly
  const brokenImages = await page.locator('main img').evaluateAll(imgs =>
    imgs.map(el => el as HTMLImageElement).filter(img => img.complete && img.naturalWidth === 0).map(img => img.src)
  );
  expect(brokenImages).toEqual([]);
  await page.screenshot({ path: `${artifacts}/pdp-variant-1440.png`, fullPage: true });

  // 5. Default-variant product & Out-of-stock product
  await page.goto('/products');
  await page.locator('.product-card').filter({ hasText: 'Everyday Cotton Tee' }).getByRole('link', { name: 'View Everyday Cotton Tee', exact: true }).click();
  await expect(page.locator('.variant-identity')).toContainText('VNT-TEE-DEF · 5 available');
  await expect(page.getByRole('button', { name: 'Add to bag', exact: true })).toBeEnabled();

  await page.goto('/products');
  await page.locator('.product-card').filter({ hasText: 'Archival Silk Scarf' }).getByRole('link', { name: 'View Archival Silk Scarf', exact: true }).click();
  await expect(page.locator('.detail-stock')).toContainText('Currently out of stock');
  await expect(page.getByRole('button', { name: 'Unavailable', exact: true })).toBeDisabled();

  // 6. Tablet & Mobile responsive checks on catalog + PDP
  for (const [label, vp] of [['tablet-768', { width: 768, height: 1024 }], ['mobile-393', { width: 393, height: 852 }]] as const) {
    await page.setViewportSize(vp);
    await page.goto('/products', { waitUntil: 'networkidle' });
    await noOverflow(page);
    await page.locator('.product-card').filter({ hasText: 'Linen Collar Shirt' }).getByRole('link', { name: 'View Linen Collar Shirt', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Linen Collar Shirt' })).toBeVisible();
    await noOverflow(page);
    await page.screenshot({ path: `${artifacts}/pdp-${label}.png`, fullPage: true });
  }
});

test('Phase 2C: variant cart separation/merge, stale cart, wishlist, expired quote, stock failure, COD & Razorpay UI, delivered order & returns', async ({ page, request }) => {
  // Auth redirect guard
  await page.goto('/cart');
  await expect(page).toHaveURL(/\/login\?next=%2Fcart/);

  await login(page, '9000000022', 'ClothingPass123!');

  // Wishlist: out-of-stock item cannot quick-add; default-variant item can quick-add
  await page.goto('/products');
  await page.locator('.product-card').filter({ hasText: 'Archival Silk Scarf' }).getByRole('button', { name: 'Save Archival Silk Scarf to wishlist' }).click();
  await expect(page.getByRole('button', { name: 'Remove Archival Silk Scarf from wishlist' })).toHaveAttribute('aria-pressed', 'true');
  await page.locator('.product-card').filter({ hasText: 'Everyday Cotton Tee' }).getByRole('button', { name: 'Save Everyday Cotton Tee to wishlist' }).click();
  await expect(page.getByRole('button', { name: 'Remove Everyday Cotton Tee from wishlist' })).toHaveAttribute('aria-pressed', 'true');

  await page.goto('/wishlist');
  const scarfSaved = page.locator('.saved-fashion-card').filter({ hasText: 'Archival Silk Scarf' });
  await expect(scarfSaved).toBeVisible();
  await expect(scarfSaved.getByRole('button', { name: 'Add to bag' })).toHaveCount(0);
  const teeSaved = page.locator('.saved-fashion-card').filter({ hasText: 'Everyday Cotton Tee' });
  await teeSaved.getByRole('button', { name: 'Add to bag', exact: true }).click();
  await expect(page.getByRole('status')).toContainText('Added to your bag');

  // Stale / inactive variant in cart
  fixtureCli('deactivate-tee-variant');
  await page.goto('/cart');
  const staleTee = page.locator('.bag-item').filter({ hasText: 'Everyday Cotton Tee' });
  await expect(staleTee).toContainText('Currently unavailable');
  await expect(staleTee.getByRole('button', { name: 'Update quantity' })).toHaveCount(0);
  await staleTee.getByRole('button', { name: 'Remove item', exact: true }).click();
  await expect(staleTee).toHaveCount(0);
  fixtureCli('reactivate-tee-variant');

  // Separate cart lines for Black/S and White/M + identical variant merge + stock cap + persistence
  await page.goto('/products');
  await page.locator('.product-card').filter({ hasText: 'Linen Collar Shirt' }).getByRole('link', { name: 'View Linen Collar Shirt', exact: true }).click();
  await page.getByRole('button', { name: 'Black', exact: true }).click();
  await page.getByRole('button', { name: 'S', exact: true }).click();
  await page.getByRole('button', { name: 'Add to bag', exact: true }).click();
  await expect(page.locator('.purchase-message')).toContainText('Added to your bag');
  // Add identical Black/S again -> merges to 2
  await page.getByRole('button', { name: 'Add to bag', exact: true }).click();
  await expect(page.locator('.purchase-message')).toContainText('Added to your bag');

  // Add White/M -> separate line!
  await page.getByRole('button', { name: 'White', exact: true }).click();
  await page.getByRole('button', { name: 'M', exact: true }).click();
  await page.getByRole('button', { name: 'Add to bag', exact: true }).click();
  await expect(page.locator('.purchase-message')).toContainText('Added to your bag');

  await page.goto('/cart');
  await expect(page.locator('.bag-item').filter({ hasText: 'VNT-LIN-BLK-S' })).toHaveCount(1);
  await expect(page.locator('.bag-item').filter({ hasText: 'VNT-LIN-WHT-M' })).toHaveCount(1);
  const blkLine = page.locator('.bag-item').filter({ hasText: 'VNT-LIN-BLK-S' });
  await expect(blkLine.getByRole('spinbutton')).toHaveValue('2');
  await expect(blkLine.getByRole('spinbutton')).toHaveAttribute('max', '3');
  await blkLine.getByRole('spinbutton').fill('1');
  await blkLine.getByRole('button', { name: 'Update quantity' }).click();
  await expect(page.getByRole('status')).toContainText('Bag updated');
  await page.reload();
  await expect(page.locator('.bag-item').filter({ hasText: 'VNT-LIN-BLK-S' }).getByRole('spinbutton')).toHaveValue('1');
  await page.screenshot({ path: `${artifacts}/cart-variants-1440.png`, fullPage: true });

  // Coupon & Checkout: expired quote handling + client price tampering rejected + COD order creation
  await page.getByLabel('Coupon code', { exact: true }).fill('CLOTH20');
  await page.getByRole('button', { name: 'Validate coupon' }).click();
  await expect(page.getByRole('status').first()).toContainText('Coupon is valid');
  await page.getByRole('link', { name: 'Continue to checkout' }).click();
  await expect(page.locator('.sandbox-notice')).toBeVisible();

  await page.getByLabel('Payment method', { exact: true }).selectOption('cod');
  await page.getByRole('button', { name: 'Review final quote' }).click();
  // 1200 + 1350 - 100 coupon = 2450
  await expect(page.locator('.verified-quote')).toContainText('2,450');
  await expect(page.locator('.verified-quote')).toContainText('VNT-LIN-BLK-S');
  await expect(page.locator('.verified-quote')).toContainText('VNT-LIN-WHT-M');

  // Expire quote on server -> submission fails clearly and clears quote
  fixtureCli('expire-latest-quote');
  await page.getByRole('button', { name: 'Place isolated test order' }).click();
  await expect(page.locator('main .form-error')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Place isolated test order' })).toBeDisabled();

  // Re-quote and tamper with client payload; server must enforce ₹2,450
  await page.getByRole('button', { name: 'Review final quote' }).click();
  await expect(page.locator('.verified-quote')).toContainText('2,450');
  await page.route('**/api/customer/checkout', route =>
    route.continue({ postData: JSON.stringify({ ...route.request().postDataJSON(), total_amount: 1, payment_status: 'paid' }) })
  );
  await page.getByRole('button', { name: 'Place isolated test order' }).click();
  await expect(page).toHaveURL(/\/orders\/\d+$/);
  await page.unroute('**/api/customer/checkout');
  await expect(page.locator('.order-totals')).toContainText('2,450');
  await expect(page.locator('.saved-list')).toContainText('VNT-LIN-BLK-S');
  await expect(page.locator('.saved-list')).toContainText('VNT-LIN-WHT-M');
  await expect(page.getByText('Payment: unpaid · cod', { exact: true })).toBeVisible();
  await page.screenshot({ path: `${artifacts}/order-cod-1440.png`, fullPage: true });

  // Insufficient stock at checkout check using Tailored Chino Trouser
  await page.goto('/products');
  await page.locator('.product-card').filter({ hasText: 'Tailored Chino Trouser' }).getByRole('link', { name: 'View Tailored Chino Trouser', exact: true }).click();
  await page.getByRole('button', { name: 'Navy', exact: true }).click();
  await page.getByRole('button', { name: 'S', exact: true }).click();
  await page.getByRole('button', { name: 'Add to bag', exact: true }).click();
  await expect(page.locator('.purchase-message')).toContainText('Added to your bag');
  await page.goto('/checkout');
  await page.getByLabel('Payment method', { exact: true }).selectOption('online');
  await page.getByRole('button', { name: 'Review final quote' }).click();
  await expect(page.locator('.verified-quote')).toContainText('2,200');
  fixtureCli('deplete-chino');
  await page.getByRole('button', { name: 'Place isolated test order' }).click();
  await expect(page.locator('main .form-error')).toBeVisible();
  fixtureCli('restore-chino');

  // Online reservation, Razorpay unconfigured 503 guard, mocked Razorpay failure UI & cancellation
  await page.getByRole('button', { name: 'Review final quote' }).click();
  await expect(page.locator('.verified-quote')).toContainText('2,200');
  await page.getByRole('button', { name: 'Place isolated test order' }).click();
  await expect(page).toHaveURL(/\/orders\/\d+$/);
  await expect(page.getByText('Payment: unpaid · online', { exact: true })).toBeVisible();
  allowExpected503 = true;
  await page.getByRole('button', { name: 'Pay in Razorpay test mode' }).click();
  await expect(page.locator('.payment-panel')).toContainText('No payment was initiated');
  allowExpected503 = false;

  // Mocked Razorpay failure handling without claiming payment
  await page.addInitScript(`window.Razorpay = class {
    constructor(opts) { this.opts = opts; this.handlers = {}; }
    on(evt, fn) { this.handlers[evt] = fn; }
    open() { this.handlers['payment.failed']?.({ error: { metadata: { payment_id: 'pay_Phase2CFail' } } }); }
  };`);
  await page.reload({ waitUntil: 'networkidle' });
  await page.route('**/api/customer/payment-start', r => r.fulfill({ json: { key: 'rzp_test_phase2c', orderId: 'order_Phase2CFail', amount: 220000, currency: 'INR', customer: { name: 'Asha', email: 'asha@example.test', contact: '9000000022' } } }));
  await page.route('**/api/customer/payment-failed', r => r.fulfill({ status: 202, json: { paid: false } }));
  await page.getByRole('button', { name: 'Pay in Razorpay test mode' }).click();
  await expect(page.locator('.payment-panel')).toContainText('Payment was not confirmed');
  await expect(page.getByText('Payment: unpaid · online', { exact: true })).toBeVisible();
  await page.unroute('**/api/customer/payment-start');
  await page.unroute('**/api/customer/payment-failed');

  await page.getByRole('button', { name: 'Cancel unpaid reservation' }).click();
  await expect(page.getByText('Reservation cancelled. Your bag is saved.', { exact: true })).toBeVisible();
  await page.goto('/cart');
  await page.locator('.bag-item').filter({ hasText: 'Tailored Chino Trouser' }).getByRole('button', { name: 'Remove item' }).click();
  await expect(page.getByText('Your bag is empty.')).toBeVisible();

  // Order history, delivered order snapshot, invoice PDF & return/replacement + unsupported different-variant check
  await page.goto('/orders');
  await expect(page.getByRole('heading', { name: 'Order history', exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Order #1', exact: true }).click();
  await expect(page.locator('.saved-list')).toContainText('S / Black / VNT-LIN-BLK-S');
  const dlPromise = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Download invoice', exact: true }).click();
  const dl = await dlPromise;
  const pdfPath = `${artifacts}/invoice-order-1.pdf`;
  await dl.saveAs(pdfPath);
  expect((await fs.readFile(pdfPath)).subarray(0, 5).toString()).toBe('%PDF-');

  await page.getByLabel('Return type', { exact: true }).selectOption('replacement');
  await page.getByLabel('Reason', { exact: true }).fill('Requesting same-variant replacement for stitching.');
  await page.getByLabel('Product condition', { exact: true }).selectOption('unused');
  await page.getByRole('button', { name: 'Submit return request' }).click();
  await expect(page.getByRole('status')).toContainText('Return request submitted for review');
  await page.screenshot({ path: `${artifacts}/delivered-order-return-1440.png`, fullPage: true });

  // Mobile check on cart, checkout & orders while signed in
  await page.setViewportSize({ width: 393, height: 852 });
  await page.goto('/cart', { waitUntil: 'networkidle' });
  await noOverflow(page);
  await page.goto('/checkout', { waitUntil: 'networkidle' });
  await noOverflow(page);
  await page.goto('/orders/1', { waitUntil: 'networkidle' });
  await expect(page.getByRole('heading', { level: 1, name: 'Order #1' })).toBeVisible();
  await expect(page.locator('.saved-list')).toContainText('S / Black / VNT-LIN-BLK-S');
  await noOverflow(page);
  await page.screenshot({ path: `${artifacts}/orders-mobile-393.png`, fullPage: true });

  // Unsupported different-variant replacement rejection (409) & API validation
  const unsupported = fixtureCli('verify-unsupported-replacement');
  expect(unsupported.status).toBe(409);
  expect(unsupported.message).toMatch(/different|changing replacement variants/i);
  const shirtApi = (await (await request.get(`${apiOrigin}/api/api-products`)).json()).data.find((p: { product_name: string }) => p.product_name === 'Linen Collar Shirt');
  const loginRes = await request.post(`${apiOrigin}/api/login`, { data: { mobile: '9000000022', password: 'ClothingPass123!' } });
  const token = (await loginRes.json()).token as string;
  const overQtyReturn = await request.post(`${apiOrigin}/api/sales-return/save`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    data: {
      order_id: 1,
      return_type: 'replacement',
      return_reason: 'Exceeding remaining returnable quantity',
      product_condition: 'unused',
      request_key: '11111111-1111-4111-8111-111111111111',
      items: [{ product_id: shirtApi.product_id, order_item_id: 1, quantity: 5 }],
    },
  });
  expect(overQtyReturn.status()).toBe(422);
});
