const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');
const path = require('node:path');

(async () => {
    const run = process.env.STOREFRONT_TEST_RUN || '';
    if (!run.startsWith('clothing-admin-')) throw new Error('Dedicated clothing-admin run required');
    const browser = await chromium.launch({ headless: true, ...(process.env.CLOTHING_BROWSER_PATH ? { executablePath: process.env.CLOTHING_BROWSER_PATH } : {}) });
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error' && message.location().url.startsWith('http://127.0.0.1:8143/')) errors.push(`Console: ${message.text()}`); });
    page.on('response', response => { if (response.url().startsWith('http://127.0.0.1:8143/') && response.status() >= 400) errors.push(`HTTP ${response.status()} ${response.url()}`); });
    page.on('requestfailed', request => { if (request.url().startsWith('http://127.0.0.1:8143/') && request.failure()?.errorText !== 'net::ERR_ABORTED') errors.push(`Request failed ${request.url()}`); });
    await page.route('**/*', route => /^http:\/\/127\.0\.0\.1:8143\//.test(route.request().url()) ? route.continue() : route.abort());
    const visit = route => page.goto(`http://127.0.0.1:8143${route}`, { waitUntil: 'domcontentloaded' });
    try {
        assert.deepEqual(await (await visit('/__clothing-admin-test/identity')).json(), { environment: 'isolated-clothing-admin', run });
        await visit('/');
        await page.locator('#username').fill('clothing-admin@example.test');
        await page.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type=submit]').click()]);
        await visit('/products');
        await page.locator('tr').filter({ hasText: 'Browser dependency retained' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('#variant-total').innerText(), '13');
        assert.equal(await page.locator('#variant-available').innerText(), '13');
        await page.locator('select[name="variants[0][status]"]').selectOption('0');
        assert.equal(await page.locator('#variant-total').innerText(), '13');
        assert.equal(await page.locator('#variant-available').innerText(), '9');
        await page.locator('#status').selectOption('0', { force: true });
        assert.equal(await page.locator('#variant-available').innerText(), '0');
        await page.locator('#status').selectOption('1', { force: true });
        await page.locator('select[name="variants[0][status]"]').selectOption('1');
        await page.screenshot({ path: path.resolve('storage/framework/testing', `vanthara-checkout-${run}`, 'matrix.png'), fullPage: true });
        await visit('/products');
        await page.locator('tr').filter({ hasText: 'Test bag' }).locator('a[title="Edit Product"]').click();
        assert.equal(await page.locator('#variant-total').innerText(), '20');
        assert.equal(await page.locator('#variant-available').innerText(), '20');
        assert.deepEqual(errors, []);
        console.log('PASS: Chromium live total and available inventory, including legacy products.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
