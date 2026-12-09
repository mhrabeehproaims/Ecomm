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
    page.on('requestfailed', request => { if (request.url().startsWith('http://127.0.0.1:8143/') && request.failure()?.errorText !== 'net::ERR_ABORTED') errors.push(`Request failed ${request.url()}: ${request.failure()?.errorText}`); });
    page.on('response', response => { if (response.url().startsWith('http://127.0.0.1:8143/') && response.status() >= 400) errors.push(`HTTP ${response.status()} ${response.url()}`); });
    await page.route('**/*', route => /^http:\/\/127\.0\.0\.1:8143\//.test(route.request().url()) ? route.continue() : route.abort());
    const visit = async route => page.goto(`http://127.0.0.1:8143${route}`, { waitUntil: 'domcontentloaded' });
    try {
        const identity = await (await visit('/__clothing-admin-test/identity')).json();
        assert.deepEqual(identity, { environment: 'isolated-clothing-admin', run });
        await visit('/');
        await page.locator('#username').fill('clothing-admin@example.test');
        await page.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type=submit]').click()]);
        await visit('/products_create');
        await page.locator('#product_name').fill('Browser matrix shirt');
        await page.locator('#style_code').fill('BROWSER-SHIRT');
        await page.locator('#category').selectOption({ label: 'Test category' }, { force: true });
        await page.locator('#subcategory').selectOption({ label: 'Browser Shirts' }, { force: true });
        await page.locator('#product_brand').selectOption({ label: 'TEST' }, { force: true });
        for (const [id, label] of Object.entries({ target_group_id: 'Women', fabric_id: 'Cotton', pattern_id: 'Solid', fit_type_id: 'Regular', sleeve_type_id: 'Full sleeve', neck_type_id: 'Collar', occasion_id: 'Casual', size_group_id: 'Alphabetic', size_chart_id: 'Browser Initial Chart', product_unit: 'Browser Pieces', package_type: 'Browser Box', product_weight: 'Browser Kilograms' })) {
            await page.locator(`#${id}`).selectOption({ label }, { force: true });
        }
        for (const [id, value] of Object.entries({ material_composition: 'Browser material', 'spec-waist': '31 cm', 'spec-rise': '24 cm', 'spec-inseam': '76 cm', 'spec-length': '95 cm', product_desc: 'Browser description', product_highlights: 'Browser highlights', care_instructions: 'Browser care', country_of_origin: 'India', manufacturer_information: 'Browser maker', hsn_code: '620520', package_weight: '0.75', 'dimension-length': '11', 'dimension-width': '22', 'dimension-height': '33' })) {
            await page.locator(`#${id}`).fill(value);
        }
        assert.equal(await page.locator('#section-seo').count(), 0);
        assert.equal(await page.locator('#meta_title').count(), 0);
        await page.locator('#dimension-unit').selectOption('inches');
        await page.locator('summary').filter({ hasText: 'Wholesale' }).click();
        await page.locator('#wholesale_price').fill('75');
        await page.locator('#discount_type').selectOption('percentage', { force: true });
        await page.locator('#product_discount').fill('12');
        await page.locator('#product_mrp').fill('150');
        await page.locator('#retail_price').fill('100');
        await page.locator('#primary_price').selectOption('retail', { force: true });
        await page.locator('#tax_schedule').selectOption({ label: 'TEST 18%' }, { force: true });
        await page.locator('#variant-colours').selectOption([{ label: 'Black' }, { label: 'White' }], { force: true });
        await page.locator('#variant-sizes').selectOption([{ label: 'S' }, { label: 'M' }], { force: true });
        await page.locator('#generate-variants').click();
        assert.equal(await page.locator('#variant-rows tr').count(), 4);
        await page.locator('#generate-variants').click();
        assert.equal(await page.locator('#variant-rows tr').count(), 4);
        await page.locator('#bulk-stock').fill('3');
        await page.locator('[data-bulk=opening_stock]').click();
        assert.equal(await page.locator('#variant-total').innerText(), '12');
        await page.locator('#bulk-minimum').fill('1');
        await page.locator('[data-bulk=minimum_stock]').click();
        await page.locator('input[name="variants[0][sku]"]').fill('BROWSER-MANUAL');
        await page.locator('input[name="variants[0][barcode]"]').fill('BROWSER-BARCODE');
        await page.locator('input[name="variants[0][retail]"]').fill('95');
        await page.locator('#product_images').setInputFiles(path.resolve('public/assets/logo/vantara_logo.png'));
        await page.locator('[aria-label="New image alt text"]').fill('Browser test shirt');
        await page.locator('[aria-label="New image colour"]').selectOption({ label: 'Black' });
        const output = path.resolve('storage/framework/testing', `vanthara-checkout-${run}`);
        await page.screenshot({ path: path.join(output, 'create.png'), fullPage: true });
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        assert.match(await page.locator('body').innerText(), /Browser matrix shirt/);
        const row = page.locator('tr').filter({ hasText: 'Browser matrix shirt' });
        await row.locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 4);
        assert.equal(await page.locator('#variant-rows tr').count(), 4);
        assert.equal(await page.locator('#variant-total').innerText(), '12');
        assert.equal(await page.locator('input[name="variants[0][sku]"]').inputValue(), 'BROWSER-MANUAL');
        assert.equal(await page.locator('input[name="variants[0][barcode]"]').inputValue(), 'BROWSER-BARCODE');
        assert.equal(Number(await page.locator('input[name="variants[0][retail]"]').inputValue()), 95);
        for (const [id, value] of Object.entries({ material_composition: 'Browser material', 'spec-waist': '31 cm', 'spec-rise': '24 cm', 'spec-inseam': '76 cm', 'spec-length': '95 cm', product_desc: 'Browser description', product_highlights: 'Browser highlights', care_instructions: 'Browser care', country_of_origin: 'India', manufacturer_information: 'Browser maker', hsn_code: '620520' })) {
            assert.equal(await page.locator(`#${id}`).inputValue(), value, id);
        }
        assert.equal(await page.locator('#section-seo').count(), 0);
        for (const [id, label] of Object.entries({ subcategory: 'Browser Shirts', target_group_id: 'Women', fabric_id: 'Cotton', pattern_id: 'Solid', fit_type_id: 'Regular', sleeve_type_id: 'Full sleeve', neck_type_id: 'Collar', occasion_id: 'Casual', size_group_id: 'Alphabetic', size_chart_id: 'Browser Initial Chart', product_unit: 'Browser Pieces', package_type: 'Browser Box', product_weight: 'Browser Kilograms' })) {
            assert.equal(await page.locator(`#${id} option:checked`).textContent(), label, id);
        }
        assert.equal(await page.locator('#dimension-unit').inputValue(), 'inches');
        for (const [id, value] of Object.entries({ package_weight: 0.75, 'dimension-length': 11, 'dimension-width': 22, 'dimension-height': 33, wholesale_price: 75, product_discount: 12 })) assert.equal(Number(await page.locator(`#${id}`).inputValue()), value, id);
        await page.screenshot({ path: path.join(output, 'edit.png'), fullPage: true });
        await page.locator('#product_name').fill('Browser matrix shirt updated');
        await page.locator('#material_composition').fill('');
        await page.locator('#product_unit').selectOption('', { force: true });
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 4);
        assert.equal(await page.locator('#material_composition').inputValue(), '');
        assert.equal(await page.locator('#product_unit').inputValue(), '');
        assert.equal(await page.locator('#care_instructions').inputValue(), 'Browser care');
        assert.equal(await page.locator('#variant-total').innerText(), '12');
        assert.equal(await page.locator('#variant-rows tr').count(), 4);
        const adjust = page.locator('form').filter({ has: page.locator('[aria-label="Quantity adjustment for BROWSER-MANUAL"]') });
        await adjust.locator('[name=delta]').fill('2');
        await adjust.locator('[name=reason]').fill('Browser stock addition');
        await Promise.all([page.waitForURL('**/products-edit-*'), adjust.locator('button').click()]);
        await page.waitForFunction(() => document.querySelector('#variant-total')?.textContent.trim() === '14');
        const deduct = page.locator('form').filter({ has: page.locator('[aria-label="Quantity adjustment for BROWSER-MANUAL"]') });
        await deduct.locator('[name=delta]').fill('-1');
        await deduct.locator('[name=reason]').fill('Browser stock deduction');
        await Promise.all([page.waitForURL('**/products-edit-*'), deduct.locator('button').click()]);
        await page.waitForFunction(() => document.querySelector('#variant-total')?.textContent.trim() === '13');
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 4);
        await page.locator('#variant-colours').selectOption([{ label: 'Navy' }], { force: true });
        await page.locator('#variant-sizes').selectOption([{ label: 'S' }], { force: true });
        await page.locator('#generate-variants').click();
        assert.equal(await page.locator('#variant-rows tr').count(), 5);
        const newSku = page.locator('input[name="variants[4][sku]"]');
        await newSku.fill('BROWSER-MANUAL');
        await Promise.all([page.waitForURL('**/products-edit-*'), page.locator('#save-product').click()]);
        await page.waitForSelector('.catalogue-form .alert-danger[role=alert]');
        assert.match(await page.locator('.catalogue-form .alert-danger[role=alert]').innerText(), /sku|distinct|duplicate/i);
        assert.equal(await page.locator('#product_name').inputValue(), 'Browser matrix shirt updated');
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        await page.locator('input[name="variants[4][sku]"]').fill('BROWSER-NEW');
        await Promise.all([page.waitForURL('**/products'), page.locator('#save-product').click()]);
        await page.locator('tr').filter({ hasText: 'Browser matrix shirt updated' }).locator('a[title="Edit Product"]').click();
        await page.waitForFunction(() => document.querySelectorAll('#variant-rows tr').length === 5);
        assert.equal(await page.locator('#variant-total').innerText(), '13');
        assert.equal(await page.locator('input[name="variants[4][sku]"]').inputValue(), 'BROWSER-NEW');
        for (const kind of ['colours', 'fabrics', 'patterns', 'fit-types', 'sleeve-types', 'neck-types', 'occasions', 'target-groups', 'size-groups', 'sizes', 'size-charts', 'category-profiles']) {
            const response = await visit(`/clothing-masters/${kind}`);
            assert.equal(response.status(), 200, `master ${kind}`);
        }
        await page.setViewportSize({ width: 390, height: 844 });
        await visit('/products_create');
        await page.screenshot({ path: path.join(output, 'create-mobile.png'), fullPage: true });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'mobile page overflows');
        const restricted = await browser.newPage();
        await restricted.goto('http://127.0.0.1:8143/', { waitUntil: 'domcontentloaded' });
        await restricted.locator('#username').fill('clothing-restricted@example.test');
        await restricted.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([restricted.waitForURL('**/dashboard'), restricted.locator('button[type=submit]').click()]);
        assert.equal((await restricted.goto('http://127.0.0.1:8143/products_create', { waitUntil: 'domcontentloaded' })).status(), 403);
        await restricted.close();
        assert.deepEqual(errors, []);
        console.log('PASS: Chromium create, matrix, image upload, edit, validation, stock adjustment, master page loading, authorization and mobile overflow.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
