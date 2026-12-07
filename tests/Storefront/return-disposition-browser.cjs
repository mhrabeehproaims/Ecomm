const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const path = require('node:path');

(async () => {
    const root = path.resolve(__dirname, '../..');
    const run = `clothing-admin-p2d-${Date.now()}`;
    const apiPort = 8149;
    const webPort = 3149;
    const apiOrigin = `http://127.0.0.1:${apiPort}`;
    const webOrigin = `http://127.0.0.1:${webPort}`;

    const fixtureJson = execFileSync('php', ['tests/Storefront/return-disposition-setup.php'], {
        cwd: root,
        encoding: 'utf8',
        env: { ...process.env, STOREFRONT_TEST_RUN: run, STOREFRONT_RATE_LIMIT_STORE: 'array' },
    });
    const fixture = JSON.parse(fixtureJson.trim());
    const outputDir = path.resolve(root, 'storage/framework/testing', `vanthara-checkout-${run}`);

    const phpServer = spawn('php', ['-S', `127.0.0.1:${apiPort}`, '-t', 'public', 'tests/Storefront/clothing-admin-router.php'], {
        cwd: root,
        stdio: 'pipe',
        env: { ...process.env, STOREFRONT_TEST_RUN: run, STOREFRONT_RATE_LIMIT_STORE: 'array' },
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

        const adminPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const adminErrors = [];
        adminPage.on('pageerror', e => adminErrors.push(e.message));
        adminPage.on('response', r => { if (r.url().startsWith(apiOrigin) && r.status() >= 400) adminErrors.push(`Admin HTTP ${r.status()} ${r.url()}`); });
        await adminPage.route('**/*', route => route.request().url().startsWith(apiOrigin) ? route.continue() : route.abort());

        await adminPage.goto(`${apiOrigin}/`, { waitUntil: 'domcontentloaded' });
        await adminPage.locator('#username').fill('clothing-admin@example.test');
        await adminPage.locator('#password').fill('IsolatedClothingTest123!');
        await Promise.all([adminPage.waitForURL('**/dashboard'), adminPage.locator('button[type=submit]').click()]);

        await adminPage.goto(`${apiOrigin}/sales-return`, { waitUntil: 'domcontentloaded' });
        await adminPage.getByRole('link', { name: 'Return details' }).first().click();
        await adminPage.waitForLoadState('domcontentloaded');
        assert.match(await adminPage.locator('body').innerText(), /P2D-BRW-BLK-S/);

        // Transition Requested -> Accepted via modal
        await adminPage.locator('.statusBtn').click();
        await adminPage.locator('#statusSelect').selectOption('accepted');
        await Promise.all([
            adminPage.waitForResponse(r => r.url().includes('/update-return-status/') && r.status() === 200),
            adminPage.locator('#changeStatusForm button[type=submit]').click(),
        ]);
        await adminPage.reload({ waitUntil: 'domcontentloaded' });

        // Partial receipt 1 of 2
        await adminPage.locator('#return-receipt-card input[type=number]').fill('1');
        await adminPage.locator('#receipt-notes').fill('Internal note: first parcel intact');
        await Promise.all([adminPage.waitForNavigation({ waitUntil: 'domcontentloaded' }), adminPage.locator('#submit-receipt').click()]);
        assert.match(await adminPage.locator('body').innerText(), /Physical return receipt recorded/);
        assert.match(await adminPage.locator('.curStatus').innerText(), /Accepted/);

        // Complete receipt 1 of remaining 1 -> advances to Collected
        await adminPage.locator('#return-receipt-card input[type=number]').fill('1');
        await Promise.all([adminPage.waitForNavigation({ waitUntil: 'domcontentloaded' }), adminPage.locator('#submit-receipt').click()]);
        assert.match(await adminPage.locator('.curStatus').innerText(), /Collected/);

        // Inspection: 1 sellable, 1 damaged
        await adminPage.locator('#return-inspection-card input[name*="[sellable_quantity]"]').fill('1');
        await adminPage.locator('#return-inspection-card input[name*="[damaged_quantity]"]').fill('1');
        await adminPage.locator('#return-inspection-card input[name*="[rejected_quantity]"]').fill('0');
        await adminPage.locator('#inspection-notes').fill('Internal note: 1 torn cuff');
        await Promise.all([adminPage.waitForNavigation({ waitUntil: 'domcontentloaded' }), adminPage.locator('#submit-inspection').click()]);
        assert.match(await adminPage.locator('body').innerText(), /Quality inspection recorded/);
        assert.match(await adminPage.locator('body').innerText(), /Mixed/);

        // Restock 1 sellable unit
        await adminPage.locator('#restock-notes').fill('Shelf B2');
        await Promise.all([adminPage.waitForNavigation({ waitUntil: 'domcontentloaded' }), adminPage.locator('#submit-restock').click()]);
        assert.match(await adminPage.locator('body').innerText(), /Sellable returned stock added/);
        assert.match(await adminPage.locator('body').innerText(), /1 \/ 1/);

        await adminPage.screenshot({ path: path.join(outputDir, 'admin-return-details-1440.png'), fullPage: true });
        await adminPage.setViewportSize({ width: 393, height: 844 });
        assert.equal(await adminPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'Admin mobile overflow');
        assert.deepEqual(adminErrors, []);
        await adminPage.close();

        // Customer storefront journey: sees clean progress without internal notes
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
        const bodyText = await custPage.locator('main').innerText();
        assert.match(bodyText, /2 of 2 received/);
        assert.match(bodyText, /Inspection: mixed/i);
        assert.doesNotMatch(bodyText, /torn cuff/i);
        assert.doesNotMatch(bodyText, /first parcel intact/i);
        assert.doesNotMatch(bodyText, /Shelf B2/i);
        await custPage.screenshot({ path: path.join(outputDir, 'customer-return-progress-1440.png'), fullPage: true });
        assert.deepEqual(custErrors, []);
        await custPage.close();

        console.log('PASS: Admin receipt/inspection/restock + customer privacy-safe return progress verified in browser.');
    } finally {
        await browser.close();
        phpServer.kill('SIGTERM');
        nextServer.kill('SIGTERM');
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
