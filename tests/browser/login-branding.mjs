// Isolated synthetic fixtures; all network requests are intercepted and no forms are submitted.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const root = process.cwd();
const directory = path.resolve(process.argv[2] || 'storage/framework/testing/branding-ui');
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({ channel: 'msedge', headless: true });
const context = await browser.newContext({ reducedMotion: 'reduce' });
await context.route('**/*', async route => {
    const url = new URL(route.request().url());
    if (route.request().method() !== 'GET') return route.abort();
    if (url.hostname === 'branding-preview.test' && /^\/(login|admin|instructor|student)\.html$/.test(url.pathname)) {
        let html = await fs.readFile(path.join(directory, path.basename(url.pathname)), 'utf8');
        html = html.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '');
        html = html.replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
        return route.fulfill({ contentType: 'text/html', body: html });
    }
    const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
    const sourceCss = relative.startsWith('resources/css/') && relative.endsWith('.css');
    if (sourceCss || relative.startsWith('build/') || relative.startsWith('images/')) {
        const base = sourceCss ? root : path.join(root, 'public');
        const file = path.resolve(base, relative);
        if (!file.startsWith(base + path.sep)) return route.abort();
        try {
            return route.fulfill({ body: await fs.readFile(file), contentType: file.endsWith('.css') ? 'text/css' : 'image/png' });
        } catch {}
    }
    return route.abort();
});
const script = (await fs.readFile(path.join(root, 'resources/js/password-fields.js'), 'utf8')).replace('export function', 'function');
const results = [];
try {
    for (const theme of ['light', 'dark']) for (const width of [1920, 1440, 1366, 768, 390]) for (const name of ['login', 'admin', 'instructor', 'student']) {
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setViewportSize({ width, height: 900 });
        await page.goto('https://branding-preview.test/' + name + '.html');
        await page.evaluate(theme => document.documentElement.dataset.theme = theme, theme);
        await page.addScriptTag({ content: script });
        await page.waitForTimeout(80);
        await page.evaluate(() => { enhancePasswordFields(); enhancePasswordFields(); });
        const buttons = page.locator('.vx-password-toggle');
        const fields = await buttons.count();
        for (let i = 0; i < fields; i++) {
            const button = buttons.nth(i);
            if (!await button.isVisible()) continue;
            const input = button.locator('..').locator('input');
            await input.fill('Synthetic-Only-123!');
            const { fieldBox, buttonBox } = await input.evaluate(el => ({fieldBox: el.getBoundingClientRect().toJSON(), buttonBox: el.parentElement.querySelector('button').getBoundingClientRect().toJSON()}));
            assert(Math.abs((buttonBox.y + buttonBox.height / 2) - (fieldBox.y + fieldBox.height / 2)) < 2, JSON.stringify({name, width, theme, fieldBox, buttonBox}));
            assert(buttonBox.x >= fieldBox.x && buttonBox.x + buttonBox.width <= fieldBox.x + fieldBox.width + 1, name + ': inside input');
            assert(Number.parseFloat(await input.evaluate(el => getComputedStyle(el).paddingRight)) >= 50, JSON.stringify({name, width, theme, padding: await input.evaluate(el => getComputedStyle(el).paddingRight)}));
            await button.focus();
            await page.keyboard.press('Enter');
            assert.equal(await input.getAttribute('type'), 'text');
            assert.equal(await button.getAttribute('aria-label'), 'Hide password');
            assert.equal(await button.getAttribute('aria-pressed'), 'true');
            await button.click();
            assert.equal(await input.getAttribute('type'), 'password');
            assert.equal(await input.inputValue(), 'Synthetic-Only-123!');
            assert.equal(await button.getAttribute('aria-label'), 'Show password');
        }
        if (name !== 'login') {
            const back = page.locator('.dashboard-return');
            assert.equal(await back.count(), 1);
            assert.equal(await back.isVisible(), width <= 768, name + ': dashboard return breakpoint');
            assert.match(await back.locator('a').getAttribute('href'), /\/(admin|instructor|student)\/dashboard$/);
        } else assert.equal(fields, 1);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
        assert.equal(overflow, false, name + ': horizontal overflow');
        assert.deepEqual(errors, [], name + ': script errors');
        await page.evaluate(() => window.scrollTo({top: 0, behavior: 'instant'}));
        await page.waitForTimeout(50);
        if (name !== 'login' && width <= 768) {
            const geometry = await page.evaluate(() => ({header: document.querySelector('.top-bar').getBoundingClientRect().toJSON(), back: document.querySelector('.dashboard-return').getBoundingClientRect().toJSON()}));
            assert(geometry.back.top >= geometry.header.bottom - 1, name + ': mobile navigation clears header');
        }
        if ([1440, 390].includes(width)) await page.screenshot({ path: path.join(directory, `${name}-${theme}-${width}.png`), fullPage: true });
        results.push({ name, theme, width, fields, errors });
        await page.close();
    }
    await fs.writeFile(path.join(directory, 'results.json'), JSON.stringify(results, null, 2));
    console.log(`Passed ${results.length} responsive/theme states with keyboard toggles, retained values and dashboard navigation checks.`);
} finally { await browser.close(); }
