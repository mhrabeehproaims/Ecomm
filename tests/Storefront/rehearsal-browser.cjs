const { chromium } = require('../../storefront/node_modules/playwright');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const path = require('node:path');

(async () => {
    const root = path.resolve(__dirname, '../..');
    const apiPort = 8153;
    const webPort = 3153;
    const apiOrigin = `http://127.0.0.1:${apiPort}`;
    const webOrigin = `http://127.0.0.1:${webPort}`;

    const env = {
        ...process.env,
        STOREFRONT_MYSQL_TEST_DATABASE: 'vanthara_checkout_test_20261207130002',
        STOREFRONT_RATE_LIMIT_STORE: 'array',
    };

    const phpServer = spawn('php', ['-S', `127.0.0.1:${apiPort}`, '-t', 'public', 'tests/Storefront/rehearsal-router.php'], {
        cwd: root,
        stdio: 'pipe',
        env,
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
        await waitUp(`${apiOrigin}/__rehearsal/identity`);
        await waitUp(`${webOrigin}/login`);

        // 1. Admin checks migrated legacy & post-migration products and return/exchange screens on MySQL rehearsal DB.
        const adminPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const adminErrors = [];
        adminPage.on('pageerror', e => adminErrors.push(e.message));
        adminPage.on('response', r => { if (r.url().startsWith(apiOrigin) && r.status() >= 400) adminErrors.push(`Admin HTTP ${r.status()} ${r.url()}`); });
        await adminPage.route('**/*', route => route.request().url().startsWith(apiOrigin) ? route.continue() : route.abort());

        await adminPage.goto(`${apiOrigin}/`, { waitUntil: 'domcontentloaded' });
        await adminPage.locator('#username').fill('legacy-admin@example.invalid');
        await adminPage.locator('#password').fill('IsolatedAdminPass123!');
        await Promise.all([adminPage.waitForURL('**/dashboard'), adminPage.locator('button[type=submit]').first().click()]);

        await adminPage.goto(`${apiOrigin}/products`, { waitUntil: 'domcontentloaded' });
        const prodText = await adminPage.locator('body').innerText();
        assert.match(prodText, /Legacy Linen Kurta/);
        assert.match(prodText, /Archived Wool Stole/);
        assert.match(prodText, /Post-Migration Silk Shirt/);

        await adminPage.goto(`${apiOrigin}/products-edit-1`, { waitUntil: 'domcontentloaded' });
        const editText = await adminPage.locator('body').innerText();
        assert.match(editText, /LEGACY-1-DEFAULT/);

        await adminPage.goto(`${apiOrigin}/sales-return`, { waitUntil: 'domcontentloaded' });
        const retText = await adminPage.locator('body').innerText();
        assert.match(retText, /#VAN0000001/);
        assert.match(retText, /Variant Exchange/i);

        // Open return #2 (post-migration exchange) details on migrated MySQL DB.
        await adminPage.goto(`${apiOrigin}/sales-return/2`, { waitUntil: 'domcontentloaded' });
        assert.match(await adminPage.locator('#return-exchange-card').innerText(), /POST-WHT-XL/);
        assert.deepEqual(adminErrors, []);
        await adminPage.close();

        // 2. Storefront customer sees historical legacy order + post-migration fulfilled exchange cleanly.
        const custPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const custErrors = [];
        custPage.on('pageerror', e => custErrors.push(e.message));
        custPage.on('response', r => { if (r.status() >= 500) custErrors.push(`Customer HTTP ${r.status()} ${r.url()}`); });

        await custPage.goto(`${webOrigin}/login`, { waitUntil: 'networkidle' });
        await custPage.getByLabel('Mobile number', { exact: true }).fill('9000000055');
        await custPage.getByLabel('Password', { exact: true }).fill('IsolatedPass123!');
        await custPage.getByRole('button', { name: 'Sign in', exact: true }).click();
        await custPage.waitForURL('**/account');

        await custPage.goto(`${webOrigin}/orders/2`, { waitUntil: 'networkidle' });
        const orderText = await custPage.locator('main').innerText();
        assert.match(orderText, /Post-Migration Silk Shirt/);
        assert.match(orderText, /POST-WHT-XL/);
        assert.match(orderText, /Replacement Order #3/);
        assert.deepEqual(custErrors, []);
        await custPage.close();

        console.log('PASS: Migrated isolated MySQL DB admin + storefront browser journey verified.');
    } finally {
        await browser.close();
        phpServer.kill('SIGTERM');
        nextServer.kill('SIGTERM');
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
