const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
(async () => {
    const dir = process.env.FEATURED_PREVIEW_DIRECTORY;
    assert(dir, 'FEATURED_PREVIEW_DIRECTORY required');
    const root = path.resolve(__dirname, '../../public');
    const browser = await chromium.launch({ headless: true, executablePath: process.env.TEST_BROWSER_PATH });
    try {
        const page = await browser.newPage();
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            const index = url.pathname.indexOf('/assets/');
            if (index < 0) return route.abort();
            const file = path.resolve(root, '.' + url.pathname.slice(index));
            if (!file.startsWith(root + path.sep) || !fs.existsSync(file)) return route.abort();
            await route.fulfill({ body: fs.readFileSync(file), contentType: file.endsWith('.css') ? 'text/css' : file.endsWith('.js') ? 'text/javascript' : file.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream' });
        });
        for (const width of [320, 360, 390]) {
            await page.setViewportSize({ width, height: 844 });
            await page.setContent(fs.readFileSync(path.join(dir, 'onboarding.html'), 'utf8'), { waitUntil: 'networkidle' });
            // Exported forms cannot submit. Enable only the local select to exercise its actual JS.
            const select = page.locator('select[name="trial_offer_plan_id"]');
            await select.evaluate(el => el.disabled = false);
            assert.equal(await select.inputValue(), '');
            await page.addScriptTag({ path: path.join(root, 'assets/admin/plan-selection.js') });
            const id = await select.locator('option').evaluateAll(options => options.find(o => o.textContent.includes('Fidelización')).value);
            await select.selectOption(id);
            assert.equal(await select.inputValue(), id);
            const summary = page.locator('#trial-fields [data-plan-summary]');
            assert.match(await summary.textContent(), /Fidelización/);
            assert.match(await summary.textContent(), /500/);
            await select.focus();
            assert(await select.evaluate(el => document.activeElement === el));
            assert((await select.boundingBox()).height >= 44);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.locator('#trial-fields').screenshot({ path: path.join(dir, `selection-${width}.png`) });
            await select.selectOption('');
            assert.match(await summary.textContent(), /Selecciona una opción/);
            await page.setContent(fs.readFileSync(path.join(dir, 'catalogue.html'), 'utf8'), { waitUntil: 'networkidle' });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert(await page.locator('.plan-feature-action').count() > 0);
            await page.addScriptTag({ path: path.join(root, 'assets/admin/plans.js') });
            assert.equal(await page.locator('.plan-initial.tone-violet').innerText(), 'F');
            assert.equal(await page.locator('.plan-initial.tone-green').innerText(), 'FP');
            await page.locator('#plans-search').fill('fidelizacion');
            assert.equal(await page.locator('.plan-card:visible').count(), 1);
            assert.match(await page.locator('.plan-card:visible').innerText(), /Fidelización/);
            await page.locator('#plans-state').selectOption('inactive');
            assert.equal(await page.locator('.plan-card:visible').count(), 0);
            assert(await page.locator('#plans-empty').isVisible());
            await page.locator('#plans-search').fill('');
            await page.locator('#plans-state').selectOption('');
            assert.equal(await page.locator('.plan-card:visible').count(), 2);
            await page.evaluate(() => document.activeElement?.blur());
            await page.screenshot({ path: path.join(dir, `catalogue-${width}.png`), fullPage: true });
            for (const screen of ['future', 'assisted']) {
                await page.setContent(fs.readFileSync(path.join(dir, screen + '.html'), 'utf8'), { waitUntil: 'networkidle' });
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, screen);
                await page.evaluate(() => document.activeElement?.blur());
                await page.screenshot({ path: path.join(dir, `${screen}-${width}.png`), fullPage: true });
            }
            console.log(`PASS ${width}px: blank selection, explicit ID, live summary, keyboard focus, touch target, no horizontal overflow, catalogue`);
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.setContent(fs.readFileSync(path.join(dir, 'catalogue.html'), 'utf8'), { waitUntil: 'networkidle' });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: path.join(dir, 'catalogue-desktop.png'), fullPage: true });
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
