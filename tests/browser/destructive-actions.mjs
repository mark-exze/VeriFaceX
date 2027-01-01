// Synthetic PHP fixtures and intercepted requests only. No application data is mutated.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const root = process.cwd();
const fixtures = path.resolve(process.argv[2] || 'storage/framework/testing/deletion-ui');
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({ channel: 'msedge', headless: true });
const script = (await fs.readFile('resources/js/destructive-actions.js', 'utf8')).replace('export async function', 'async function');
const passwords = (await fs.readFile('resources/js/password-fields.js', 'utf8')).replace('export function', 'function');
const results = [];
const sentinel = 'Synthetic-UI-Only-123!';
try {
    const cases = process.env.SAFETY_CASES?.split(',') || ['room', 'account', 'bulk', 'enrollment'];
    for (const theme of ['light', 'dark']) for (const width of [1440, 768, 390]) for (const name of cases) {
        console.log(`Checking ${name} ${theme} ${width}`);
        const specification = JSON.parse(await fs.readFile(path.join(fixtures, name + '.json'), 'utf8'));
        const context = await browser.newContext({ viewport: { width, height: 800 }, reducedMotion: 'reduce' });
        let submitted = 0;
        const errors = [];
        await context.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() === 'POST' && url.pathname === '/safeguards/preview') {
                const data = request.postDataJSON();
                assert(!JSON.stringify(data).includes(sentinel));
                assert(!Object.hasOwn(data.data, 'current_password'));
                return route.fulfill({ json: specification.preview });
            }
            if (request.method() === 'POST' && url.pathname === new URL(specification.url).pathname) {
                submitted++;
                const body = request.postData();
                assert(!request.url().includes(sentinel));
                if (specification.preview.plan.password_required && !body.includes(sentinel)) {
                    return route.fulfill({ status: 422, json: { errors: { current_password: ['Enter your current account password.'] } } });
                }
                return route.fulfill({ json: { redirect: 'https://safeguards-preview.test/done' } });
            }
            if (request.method() !== 'GET') return route.abort();
            if (url.pathname === '/done') return route.fulfill({ contentType: 'text/html', body: '<p>Action complete</p>' });
            if (url.hostname === 'safeguards-preview.test') {
                let html = await fs.readFile(path.join(fixtures, name + '.html'), 'utf8');
                html = html.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '');
                html = html.replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
                return route.fulfill({ contentType: 'text/html', body: html });
            }
            const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
            const source = relative.startsWith('resources/css/') && relative.endsWith('.css');
            if (source || relative.startsWith('build/') || relative.startsWith('images/')) {
                const base = source ? root : path.join(root, 'public');
                const file = path.resolve(base, relative);
                if (!file.startsWith(base + path.sep)) return route.abort();
                try { return route.fulfill({ body: await fs.readFile(file), contentType: file.endsWith('.css') ? 'text/css' : 'image/png' }); } catch {}
            }
            return route.abort();
        });
        const page = await context.newPage();
        page.on('pageerror', error => errors.push(error.message));
        await page.goto('https://safeguards-preview.test/' + name + '.html');
        await page.evaluate(theme => document.documentElement.dataset.theme = theme, theme);
        await page.addScriptTag({ content: passwords });
        await page.addScriptTag({ content: script });
        if (['archive', 'restore', 'permanent'].includes(name)) {
            await page.locator('#recordSelectAll').check();
            assert.match(await page.locator('#recordSelectedCount').innerText(), /^[1-9]\d* selected$/);
            await page.locator('#recordSelectAll').uncheck();
            assert.equal(await page.locator('#recordSelectedCount').innerText(), '0 selected');
            assert(await page.locator('button[form^="recordAction"]').count() > 0);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
        if (name === 'archive' && [1440,390].includes(width)) await page.screenshot({path:path.join(fixtures, `records-${theme}-${width}.png`),fullPage:true});
        const open = async (single = false) => {
            if (single && name === 'archive') {
                await page.locator('button[form^="recordAction"]').first().click();
                await page.locator('#destructiveActionDialog').waitFor({ state: 'visible' });
                return;
            }
            if (name === 'bulk') {
                for (const box of await page.locator('.student-selector').all()) await box.check();
                await page.locator('#bulkDeactivateButton').click();
            } else if (name === 'enrollment') {
                for (const box of await page.locator('[name="remove_ids[]"]').all()) await box.check();
                await page.locator('#removeSelected').click();
            } else {
                const form = page.locator(`form[action="${specification.form_url || specification.url}"]`).first();
                if (['permanent', 'archive', 'restore'].includes(name)) {
                    await form.locator('[name="record_ids[]"]').first().check();
                }
                const menu = form.locator('xpath=ancestor::details[1]');
                if (await menu.count()) {
                    await menu.locator('summary').scrollIntoViewIfNeeded();
                    await page.waitForTimeout(180);
                    if (!await menu.evaluate(el => el.open)) await menu.locator('summary').click();
                    await menu.locator('[popover]').waitFor({ state: 'visible' });
                }
                await form.locator(specification.button || (name === 'permanent' ? 'button.btn-danger' : 'button')).first().click();
            }
            await page.locator('#destructiveActionDialog').waitFor({ state: 'visible' });
        };
        await open(name === 'archive');
        const dialog = page.locator('#destructiveActionDialog');
        assert.equal(await page.locator('#destructiveActionTitle').innerText(), specification.preview.plan.title);
        assert.equal(await page.locator('#destructivePasswordLabel').isVisible(), specification.preview.plan.password_required);
        assert.equal(await page.locator('#destructivePhraseLabel').isVisible(), Boolean(specification.preview.plan.confirmation_phrase));
        assert.equal(await page.locator('#destructiveActionCancel').evaluate(el => el === document.activeElement), true);
        const box = await dialog.boundingBox();
        assert(box.x >= 0 && box.x + box.width <= width + 1 && box.height <= 780, 'Dialog fits viewport');
        await page.mouse.click(1, 1);
        assert(await dialog.isVisible(), 'Backdrop does not dismiss');
        if (specification.preview.plan.password_required) await page.locator('#destructivePassword').fill(sentinel);
        if (specification.preview.plan.confirmation_phrase) await page.locator('#destructivePhrase').fill(specification.preview.plan.confirmation_phrase);
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        assert.equal(await page.locator('#destructivePassword').inputValue(), '');
        assert.equal(await page.locator('#destructivePhrase').inputValue(), '');
        assert.equal(submitted, 0);
        await open();
        if (specification.preview.plan.confirmation_phrase) await page.locator('#destructivePhrase').fill(specification.preview.plan.confirmation_phrase);
        if (specification.preview.plan.password_required) {
            await page.locator('#destructivePassword').fill('wrong');
            await page.locator('#destructiveActionAccept').click();
            await page.locator('#destructiveActionError').waitFor({ state: 'visible' });
            assert(await dialog.isVisible());
            assert.equal(await page.locator('#destructivePassword').inputValue(), '');
            await page.locator('#destructivePassword').fill(sentinel);
        }
        assert.equal(await page.evaluate(value => JSON.stringify({local: {...localStorage}, session: {...sessionStorage}}).includes(value), sentinel), false);
        if (['account', 'permanent'].includes(name) && [1440, 390].includes(width)) await page.screenshot({ path: path.join(fixtures, `dialog-${theme}-${width}.png`) });
        await page.locator('#destructiveActionAccept').focus();
        await page.keyboard.press('Enter');
        await page.waitForURL('**/done');
        assert.equal(submitted, specification.preview.plan.password_required ? 2 : 1);
        assert.deepEqual(errors, []);
        results.push({ name, theme, width, submitted });
        await context.close();
    }
    await fs.writeFile(path.join(fixtures, 'browser-results.json'), JSON.stringify(results, null, 2));
    console.log(`Passed ${results.length} responsive/theme confirmation states including cancellation, inline errors, password clearing and submission.`);
} finally { await browser.close(); }
