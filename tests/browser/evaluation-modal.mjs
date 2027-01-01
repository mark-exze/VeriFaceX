import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const root = process.cwd();
const html = (await fs.readFile('storage/framework/testing/table-ui/instructor-evaluation.html', 'utf8'))
    .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
    .replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
const browser = await chromium.launch({ channel: 'msedge', headless: true });
try {
    for (const width of [1440, 1024, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 768 } });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.hostname === 'evaluation.test') return route.fulfill({ contentType: 'text/html', body: html });
            const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
            const base = relative.startsWith('resources/css/') ? root : path.join(root, 'public');
            const file = path.resolve(base, relative);
            if (file.startsWith(base + path.sep) && file.endsWith('.css')) {
                try { return await route.fulfill({ contentType: 'text/css', body: await fs.readFile(file) }); } catch {}
            }
            return route.abort();
        });
        await page.goto('https://evaluation.test/');
        await page.evaluate(theme => { document.documentElement.setAttribute('data-theme', theme); window.studentEvaluation.beforeLogout(); }, theme);
        const modal = page.locator('#studentEvaluationModal');
        await modal.waitFor({ state: 'visible' });
        const box = await modal.boundingBox();
        assert(box.x >= 0 && box.width <= width && box.height <= 768);
        assert.equal(await page.locator('#skipStudentEvaluation').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Tab');
        assert(await modal.evaluate(el => el.contains(document.activeElement)));
        // Escape in timed mode dismisses; avoid submitting the real logout form.
        await page.evaluate(() => { window.completeInstructorLogout = () => { window.cleanupObserved = true; }; });
        await page.keyboard.press('Escape');
        assert.equal(await modal.evaluate(el => el.open), false);
        assert.equal(await page.evaluate(() => window.cleanupObserved), true);
        await page.close();
    }
    console.log('Passed 6 instructor evaluation desktop/laptop/mobile theme and keyboard states.');
} finally { await browser.close(); }
