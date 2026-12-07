const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');

(async () => {
    const run = process.env.STOREFRONT_TEST_RUN || '';
    if (!run.startsWith('clothing-admin-')) throw new Error('Dedicated clothing-admin run required');
    const browser = await chromium.launch({ headless: true, ...(process.env.CLOTHING_BROWSER_PATH ? { executablePath: process.env.CLOTHING_BROWSER_PATH } : {}) });
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('requestfailed', request => { if (request.url().startsWith('http://127.0.0.1:8143/') && request.failure()?.errorText !== 'net::ERR_ABORTED') errors.push(`Request failed ${request.url()}`); });
    page.on('console', message => { if (message.type() === 'error' && message.location().url.startsWith('http://127.0.0.1:8143/')) errors.push(`Console: ${message.text()}`); });
    page.on('response', response => { if (response.url().startsWith('http://127.0.0.1:8143/') && response.status() >= 400) errors.push(`HTTP ${response.status()} ${response.url()}`); });
    await page.route('**/*', route => /^http:\/\/127\.0\.0\.1:8143\//.test(route.request().url()) ? route.continue() : route.abort());
    const visit = route => page.goto(`http://127.0.0.1:8143${route}`, { waitUntil: 'domcontentloaded' });
    try {
        assert.deepEqual(await (await visit('/__clothing-admin-test/identity')).json(), { environment: 'isolated-clothing-admin', run });
        await visit('/');
        await page.locator('#username').fill('clothing-admin@example.test');
        await page.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type=submit]').click()]);
        await visit('/clothing-masters/colours');
        await page.locator('tr').filter({ hasText: 'White' }).getByRole('button', { name: 'Deactivate' }).click();
        await visit('/clothing-masters/sizes');
        await page.locator('tr').filter({ has: page.getByText('S', { exact: true }) }).getByRole('button', { name: 'Deactivate' }).click();
        await visit('/products');
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.match(await page.locator('#variant-rows').innerText(), /White \/ S/);
        assert.equal(await page.locator('#variant-colours option').filter({ hasText: 'White' }).count(), 0);
        assert.equal(await page.locator('#variant-sizes option').filter({ hasText: /^S$/ }).count(), 0);
        assert.equal(await page.locator('select[name="images_meta[0][colour_id]"] option:checked').textContent(), 'White');
        await page.locator('#product_name').fill('Browser dependency retained');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        assert.match(await page.locator('body').innerText(), /Browser dependency retained/);
        assert.deepEqual(errors, []);
        console.log('PASS: Chromium retained existing inactive colour, size and image assignment after metadata edit.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
