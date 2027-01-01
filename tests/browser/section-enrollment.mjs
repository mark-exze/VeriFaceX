import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({ channel: 'msedge', headless: true });
try {
    for (const name of ['instructor-enrollment', 'instructor-roster']) {
        let html = (await fs.readFile(`storage/framework/testing/table-ui/${name}.html`, 'utf8'))
            .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
            .replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
        if(name.endsWith('enrollment')) html=html.replace(/<tr data-enrolled-student[\s\S]*?<\/tr>/,row=>row.repeat(23));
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
            assert.equal(await page.getByRole('link', {name:'Back to Section',exact:true}).count(),1);
            assert.equal(await page.getByRole('link', {name:'Back to Dashboard',exact:true}).count(),0);
            if(name.endsWith('enrollment')) {
                const pager=page.locator('[data-page-group="enrolled"]');
                if(await page.locator('[data-enrolled-student]').count()>10){
                    assert.equal(await page.locator('[data-enrolled-student]:visible').count(),10);
                    await page.locator('#enrolledSelectAll').click();
                    await pager.getByRole('button',{name:'Next',exact:true}).click();
                    assert.match(await pager.innerText(),/Page 2/);
                    assert.equal(await page.locator('[name="remove_ids[]"]:checked').count(),10);
                    await pager.getByRole('button',{name:'Previous',exact:true}).click();
                    await page.locator('#enrolledClear').click();
                    assert.equal(await page.locator('[name="remove_ids[]"]:checked').count(),0);
                }
                assert.equal(await page.locator('[name^="schedule_ids"]').count(),0);
                const checks=page.locator('[name="student_ids[]"]');
                if(await checks.count()) {
                    await page.locator('#sectionSelectAll').click();
                    assert(await checks.first().isChecked());
                    await page.getByRole('button',{name:'Add Selected',exact:true}).click();
                    await page.locator('#sectionEnrollConfirm').waitFor({state:'visible'});
                    await page.getByRole('button',{name:'Cancel',exact:true}).click();
                    await page.locator('#sectionClear').click();
                    assert.equal(await checks.first().isChecked(),false);
                }
            }
            assert.deepEqual(errors, []);
            await page.close();
        }
    }
    console.log('Passed 12 roster/enrollment viewport/theme/navigation/batch states.');
} finally { await browser.close(); }
