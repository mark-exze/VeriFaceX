// Offline UI check. Fixtures come from PortalTablePresentationTest in an
// in-memory database; every browser request is intercepted (no live app writes).
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

const root = process.cwd();
const fixtures = path.resolve(process.argv[2] || 'storage/framework/testing/table-ui');
const output = path.join(fixtures, 'browser');
await fs.mkdir(output, { recursive: true });
const modulePath = process.env.PLAYWRIGHT_MODULE;
const { chromium } = await import(modulePath ? pathToFileURL(modulePath).href : 'playwright');
const browser = await chromium.launch({ channel: 'msedge', headless: true });
const context = await browser.newContext({ reducedMotion: 'reduce' });
const pageFilter = process.env.TABLE_PAGE_FILTER ? new RegExp(process.env.TABLE_PAGE_FILTER) : null;
const filenames = (await fs.readdir(fixtures)).filter((name) => name.endsWith('.html') && (!pageFilter || pageFilter.test(name)));
assert(filenames.length > 0, 'Export the isolated PHP fixtures before browser verification.');

await context.route('**/*', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (request.method() !== 'GET') return route.abort();
    if (url.hostname === 'table-preview.test') {
        const name = path.basename(url.pathname);
        if (filenames.includes(name)) {
            let html = await fs.readFile(path.join(fixtures, name), 'utf8');
            // Keep page interaction scripts, but never load camera or HMR modules.
            html = html.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '');
            html = html.replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
            return route.fulfill({ contentType: 'text/html', body: html });
        }
    }
    const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
    const sourceCss = relative.startsWith('resources/css/') && relative.endsWith('.css');
    const publicAsset = relative.startsWith('build/') || relative.startsWith('images/');
    if (sourceCss || publicAsset) {
        const base = sourceCss ? root : path.join(root, 'public');
        const candidate = path.resolve(base, relative);
        if (!candidate.startsWith(base + path.sep)) return route.abort();
        try {
            const body = await fs.readFile(candidate);
            const type = candidate.endsWith('.css') ? 'text/css' : 'image/png';
            return route.fulfill({ contentType: type, body });
        } catch { /* No remote fallback: fixtures must stay isolated. */ }
    }
    return route.abort();
});

const targets = filenames.filter(name => /^(admin|instructor|student)-(dashboard|students|users|operations|academics|enrollments|reports|schedule).*populated/.test(name));
assert(targets.length > 0, 'No representative theme fixtures found.');
try {
 for(const name of targets) {
  const page=await context.newPage();
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.emulateMedia({colorScheme:'dark'});
  await page.goto(`http://table-preview.test/${name}`);
  const toggle=page.locator('[data-theme-toggle]');
  assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
  assert.equal(await toggle.getAttribute('aria-pressed'),'true');
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:900});
   await page.screenshot({path:path.join(output,`dark-${name}-${width}.png`)});
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),`${name}: overflow`);
   assert.equal(await page.locator('.top-bar').first().evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(25, 36, 31)');
  }
  await toggle.click();
  assert.equal(await page.locator('html').getAttribute('data-theme'),'light');
  await page.reload();
  assert.equal(await page.locator('html').getAttribute('data-theme'),'light');
  await toggle.press('Enter');
  assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
  await page.reload();
  assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
  await page.emulateMedia({media:'print'});
  assert.equal(await page.locator('html').evaluate(el=>getComputedStyle(el).getPropertyValue('--vx-surface').trim()),'#ffffff');
  assert(!(await toggle.isVisible()));
  assert.deepEqual(errors,[],`${name}: script errors`);
  await page.evaluate(()=>localStorage.removeItem('verifacex.theme'));
  await page.close();
  console.log(`${name}: dark/light, persistence, keyboard, responsive and print passed`);
 }
} finally { await browser.close(); }
