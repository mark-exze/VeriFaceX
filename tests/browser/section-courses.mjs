import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({ channel: 'msedge', headless: true });
try {
    for (const name of ['instructor-section-overview', 'instructor-section-details']) {
        const html = (await fs.readFile(`storage/framework/testing/table-ui/${name}.html`, 'utf8'))
            .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
            .replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
        for (const width of [1440, 1024, 390]) for (const theme of ['light', 'dark']) {
            const page = await browser.newPage({ viewport: { width, height: 800 } });
            const errors = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', async route => {
                const url = new URL(route.request().url());
                if (url.hostname === 'section.test') return route.fulfill({ contentType: 'text/html', body: html });
                const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
                const base = relative.startsWith('resources/css/') ? process.cwd() : path.join(process.cwd(), 'public');
                const file = path.resolve(base, relative);
                if (file.startsWith(base + path.sep) && file.endsWith('.css')) {
                    try { return await route.fulfill({ contentType: 'text/css', body: await fs.readFile(file) }); } catch {}
                }
                return route.abort();
            });
            await page.goto('https://section.test/');
            await page.evaluate(theme => document.documentElement.setAttribute('data-theme', theme), theme);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${name} ${width} overflow`);
            if (name.endsWith('overview')) {
                const card = page.locator('.section-overview-card').first();
                await card.focus();
                assert(await card.evaluate(el => document.activeElement === el));
                assert.match(await card.getAttribute('href'), /courses\/sections\//);
            } else {
                const manage = page.getByRole('button', { name: /^Manage / }).first();
                await manage.click();
                const menu = page.locator('.course-manage-menu:popover-open');
                await menu.waitFor({ state: 'visible' });
                const box = await menu.boundingBox();
                assert(box.x >= 0 && box.x + box.width <= width + 1 && box.y + box.height <= 800);
                assert(await menu.getByRole('link', { name: 'Enroll Students', exact: true }).isVisible());
                assert.match(await menu.getByRole('link', { name: 'View Roster' }).getAttribute('href'), /class-roster/);
                assert.match(await menu.getByRole('link', { name: 'Edit Schedule' }).getAttribute('href'), /courses\/.*edit/);
                await page.keyboard.press('ArrowDown');
                assert.equal(await menu.getByRole('link', { name: 'Enroll Students' }).evaluate(el => el === document.activeElement), true);
                await page.keyboard.press('Escape');
                assert.equal(await manage.evaluate(el => el === document.activeElement), true);
                assert(await page.getByText('Laboratory', { exact: true }).count() > 0);
            }
            assert.deepEqual(errors, []);
            await page.close();
        }
    }
    console.log('Passed 12 section overview/detail viewport and theme states.');
} finally { await browser.close(); }
