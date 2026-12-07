const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const path = require('node:path');

(async () => {
    const root = path.resolve(__dirname, '../..');
    const run = `clothing-admin-p2d2-${Date.now()}`;
    const apiPort = 8151;
    const webPort = 3151;
    const apiOrigin = `http://127.0.0.1:${apiPort}`;
    const webOrigin = `http://127.0.0.1:${webPort}`;

    const serverEnv = {
        ...process.env,
        STOREFRONT_TEST_RUN: run,
        STOREFRONT_RATE_LIMIT_STORE: 'array',
        STOREFRONT_TEST_CHECKOUT: 'true',
        STOREFRONT_TEST_COD: 'true',
        STOREFRONT_TEST_VARIANT_EXCHANGE: 'true',
    };

    const fixtureJson = execFileSync('php', ['tests/Storefront/variant-exchange-setup.php'], {
        cwd: root,
        encoding: 'utf8',
        env: serverEnv,
    });
    const fixture = JSON.parse(fixtureJson.trim());
    const outputDir = path.resolve(root, 'storage/framework/testing', `vanthara-checkout-${run}`);

    const phpServer = spawn('php', ['-S', `127.0.0.1:${apiPort}`, '-t', 'public', 'tests/Storefront/variant-exchange-router.php'], {
        cwd: root,
        stdio: 'pipe',
        env: serverEnv,
    });
    phpServer.stdout.resume();
    phpServer.stderr.resume();
    const nextServer = spawn(process.execPath, ['node_modules/next/dist/bin/next', 'start', '--hostname', '127.0.0.1', '--port', String(webPort)], {
        cwd: path.join(root, 'storefront'),
        stdio: 'pipe',
        env: {
            ...process.env,
            LARAVEL_API_ORIGIN: apiOrigin,
            STOREFRONT_URL: webOrigin,
            STOREFRONT_SESSION_SECRET: 'isolated-test-session-secret-at-least-32-characters',
            STOREFRONT_SANDBOX_TRANSACTIONS: 'true',
        },
    });
    nextServer.stdout.resume();
    nextServer.stderr.resume();

    async function waitUp(url) {
        for (let i = 0; i < 60; i++) {
            try { const r = await fetch(url); if (r.ok) return; } catch {}
            await new Promise(r => setTimeout(r, 500));
        }
        throw new Error(`Timed out waiting for ${url}`);
    }

    const browser = await chromium.launch({
        headless: true,
        ...(process.env.CLOTHING_BROWSER_PATH ? { executablePath: process.env.CLOTHING_BROWSER_PATH } : {}),
    });

    try {
        await waitUp(`${apiOrigin}/__clothing-admin-test/identity`);
        await waitUp(`${webOrigin}/login`);

        // 1. Customer submits a different-colour/different-size exchange & checks unavailable/price-diff controls.
        const custPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const custErrors = [];
        custPage.on('pageerror', e => custErrors.push(e.message));
        custPage.on('response', r => { if (r.status() >= 500) custErrors.push(`Customer HTTP ${r.status()} ${r.url()}`); });

        await custPage.goto(`${webOrigin}/login`, { waitUntil: 'networkidle' });
        await custPage.getByLabel('Mobile number', { exact: true }).fill(fixture.customer_phone);
        await custPage.getByLabel('Password', { exact: true }).fill('FixturePassword123!');
        await custPage.getByRole('button', { name: 'Sign in', exact: true }).click();
        await custPage.waitForURL('**/account');

        await custPage.goto(`${webOrigin}/orders/${fixture.order_id}`, { waitUntil: 'networkidle' });
        await custPage.getByLabel('Return type').selectOption('replacement');
        await custPage.locator('.exchange-picker button[data-colour="White"]').click();

        // Unavailable OOS variant and higher-priced variant are disabled with clear unsupported price-diff message.
        assert.equal(await custPage.locator(`.exchange-picker button[data-variant-id="${fixture.oos_variant_id}"]`).isDisabled(), true);
        assert.equal(await custPage.locator(`.exchange-picker button[data-variant-id="${fixture.higher_variant_id}"]`).isDisabled(), true);
        assert.match(await custPage.locator('.exchange-price-warning').innerText(), /additional payment/i);

        // Select equal-value White / M variant.
        await custPage.locator(`.exchange-picker button[data-variant-id="${fixture.target_variant_id}"]`).click();
        assert.match(await custPage.locator('.exchange-summary').innerText(), /P2D2-WHT-M/);
        assert.match(await custPage.locator('.exchange-summary').innerText(), /Equal-value/i);

        await custPage.getByLabel('Reason').fill('Switch to White M for better fit');
        await custPage.getByRole('button', { name: 'Submit return request' }).click();
        await custPage.waitForSelector('.form-success');
        assert.match(await custPage.locator('.return-progress-note').innerText(), /P2D2-WHT-M/);

        await custPage.screenshot({ path: path.join(outputDir, 'customer-exchange-request-1440.png'), fullPage: true });
        await custPage.setViewportSize({ width: 393, height: 852 });
        assert.equal(await custPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'Customer mobile overflow');

        // 2. Admin approves/reserves, receives, inspects, restocks original, fulfills exchange, records delivery, and tests cancel+release.
        const adminPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const adminErrors = [];
        adminPage.on('pageerror', e => adminErrors.push(e.message));
        adminPage.on('response', r => { if (r.url().startsWith(apiOrigin) && r.status() >= 400) adminErrors.push(`Admin HTTP ${r.status()} ${r.url()}`); });
        await adminPage.route('**/*', route => route.request().url().startsWith(apiOrigin) ? route.continue() : route.abort());

        await adminPage.goto(`${apiOrigin}/`, { waitUntil: 'domcontentloaded' });
        await adminPage.locator('#username').fill('clothing-admin@example.test');
        await adminPage.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([adminPage.waitForURL('**/dashboard'), adminPage.locator('button[type=submit]').click()]);

        async function submitForm(selector, expectedText) {
            const [res] = await Promise.all([
                adminPage.waitForResponse(r => r.url().startsWith(apiOrigin) && r.request().method() === 'GET' && r.url().includes('/sales-return/')),
                adminPage.locator(selector).click(),
            ]);
            await res.finished();
            await adminPage.locator('.alert-success').filter({ hasText: expectedText }).waitFor({ state: 'visible' });
        }

        // First test cancel + release on cancel_return_id.
        await adminPage.goto(`${apiOrigin}/sales-return/${fixture.cancel_return_id}`, { waitUntil: 'domcontentloaded' });
        await submitForm('#submit-exchange-reserve', /stock reserved/i);
        await adminPage.locator('#exchange-cancel-reason').fill('Customer cancelled before dispatch');
        await submitForm('#submit-exchange-cancel', /released/i);

        // Now complete the customer's exchange request (latest return row on /sales-return).
        await adminPage.goto(`${apiOrigin}/sales-return`, { waitUntil: 'domcontentloaded' });
        await adminPage.getByRole('link', { name: 'Return details' }).first().click();
        await adminPage.waitForLoadState('domcontentloaded');
        assert.match(await adminPage.locator('#return-exchange-card').innerText(), /P2D2-BLK-S/);
        assert.match(await adminPage.locator('#return-exchange-card').innerText(), /P2D2-WHT-M/);

        await submitForm('#submit-exchange-reserve', /stock reserved/i);
        assert.match(await adminPage.locator('#return-exchange-card').innerText(), /Reserved/);

        await adminPage.locator('#return-receipt-card input[type=number]').fill('1');
        await adminPage.locator('#receipt-notes').fill('Internal note: parcel clean');
        await submitForm('#submit-receipt', /Physical return receipt recorded/i);

        await adminPage.locator('#return-inspection-card input[name*="[sellable_quantity]"]').fill('1');
        await adminPage.locator('#inspection-notes').fill('Internal note: tags attached');
        await submitForm('#submit-inspection', /Quality inspection recorded/i);

        await adminPage.locator('#restock-notes').fill('Shelf C4');
        await submitForm('#submit-restock', /Sellable returned stock added/i);

        await submitForm('#submit-exchange-fulfill', /Replacement order fulfilled/i);

        await adminPage.locator('#exchange-tracking-id').fill('VAN-BRW-2D2');
        await adminPage.locator('#exchange-delivery-status').selectOption('delivered');
        await submitForm('#submit-exchange-delivery', /Replacement delivery evidence recorded/i);

        await adminPage.screenshot({ path: path.join(outputDir, 'admin-exchange-details-1440.png'), fullPage: true });
        await adminPage.setViewportSize({ width: 393, height: 852 });
        assert.equal(await adminPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'Admin exchange mobile overflow');
        assert.deepEqual(adminErrors, []);
        await adminPage.close();

        // 3. Customer views final fulfilled exchange progress without internal notes leaked.
        await custPage.setViewportSize({ width: 1440, height: 900 });
        await custPage.goto(`${webOrigin}/orders/${fixture.order_id}`, { waitUntil: 'networkidle' });
        const finalText = await custPage.locator('main').innerText();
        assert.match(finalText, /Replacement Order #/);
        assert.match(finalText, /P2D2-WHT-M/);
        assert.doesNotMatch(finalText, /parcel clean/i);
        assert.doesNotMatch(finalText, /tags attached/i);
        assert.doesNotMatch(finalText, /Shelf C4/i);
        assert.deepEqual(custErrors, []);
        await custPage.close();

        console.log('PASS: Customer & Admin Phase 2D.2 variant exchange workflow verified in browser.');
    } finally {
        await browser.close();
        phpServer.kill('SIGTERM');
        nextServer.kill('SIGTERM');
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
