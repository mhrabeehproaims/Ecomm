const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');

(async () => {
    const run = process.env.STOREFRONT_TEST_RUN || '';
    if (!run.startsWith('clothing-admin-')) throw new Error('Dedicated clothing-admin run required');
    const browser = await chromium.launch({ headless: true, ...(process.env.CLOTHING_BROWSER_PATH ? { executablePath: process.env.CLOTHING_BROWSER_PATH } : {}) });
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error' && message.location().url.startsWith('http://127.0.0.1:8143/')) errors.push(`Console: ${message.text()}`); });
    page.on('requestfailed', request => { if (request.url().startsWith('http://127.0.0.1:8143/') && request.failure()?.errorText !== 'net::ERR_ABORTED') errors.push(`Request failed ${request.url()}: ${request.failure()?.errorText}`); });
    page.on('response', response => { if (response.url().startsWith('http://127.0.0.1:8143/') && response.status() >= 400) errors.push(`HTTP ${response.status()} ${response.url()}`); });
    await page.route('**/*', route => /^http:\/\/127\.0\.0\.1:8143\//.test(route.request().url()) ? route.continue() : route.abort());
    const visit = route => page.goto(`http://127.0.0.1:8143${route}`, { waitUntil: 'domcontentloaded' });
    try {
        assert.deepEqual(await (await visit('/__clothing-admin-test/identity')).json(), { environment: 'isolated-clothing-admin', run });
        await visit('/');
        await page.locator('#username').fill('clothing-admin@example.test');
        await page.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type=submit]').click()]);
        await visit('/products');
        const row = page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' });
        assert.match(await row.innerText(), /BROWSER-SHIRT/);
        assert.match(await row.innerText(), /Black/);
        assert.match(await row.innerText(), /13/);
        await row.locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('input[name^="images_meta"][name$="[image_id]"]').count(), 1);
        await page.locator('#product_images').setInputFiles({ name: 'bad.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
        await Promise.all([page.waitForURL('**/products-edit-*'), page.locator('#save-product').click()]);
        await page.locator('.catalogue-form .alert-danger').waitFor();
        assert.match(await page.locator('.catalogue-form .alert-danger').innerText(), /image|file|png|jpeg/i);
        assert.equal(await page.locator('input[name^="images_meta"][name$="[image_id]"]').count(), 1);
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        await page.locator('#product_images').setInputFiles(path.resolve('public/assets/logo/vantara_logo.png'));
        await page.locator('[aria-label="New image alt text"]').fill('Second image');
        await page.locator('[aria-label="New image colour"]').selectOption({ label: 'White' });
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('input[name^="images_meta"][name$="[image_id]"]').count(), 2);
        await page.locator('input[name="images_meta[0][alt_text]"]').fill('Removed with metadata');
        await page.locator('input[name="remove_images[]"]').first().check();
        await page.locator('input[name="primary_image_id"]').nth(1).check();
        await page.locator('input[name="images_meta[1][display_order]"]').fill('2');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('input[name^="images_meta"][name$="[image_id]"]').count(), 1);
        assert.equal(await page.locator('input[name="images_meta[0][alt_text]"]').inputValue(), 'Second image');
        assert.equal(await page.locator('input[name="primary_image_id"]').isChecked(), true);
        await page.locator('select[name="variants[4][status]"]').selectOption('0');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('select[name="variants[4][status]"]').inputValue(), '0');
        await page.locator('select[name="variants[4][status]"]').selectOption('1');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        const bytes = fs.readFileSync(path.resolve('public/assets/logo/vantara_logo.png'));
        await page.locator('#product_images').setInputFiles([
            { name: 'front.png', mimeType: 'image/png', buffer: bytes },
            { name: 'back.png', mimeType: 'image/png', buffer: bytes },
        ]);
        assert.equal(await page.locator('[aria-label="New image alt text"]').count(), 2);
        await page.locator('[aria-label="New image alt text"]').nth(0).fill('Front image');
        await page.locator('[aria-label="New image alt text"]').nth(1).fill('Back image');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('input[name^="images_meta"][name$="[image_id]"]').count(), 3);
        assert.deepEqual(errors, []);
        console.log('PASS: Chromium image validation, upload, metadata, primary selection, deletion and variant status.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
