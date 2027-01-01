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
const report = [];
const printScript = (await fs.readFile(path.join(root, 'resources/js/table-details.js'), 'utf8'))
    .replace('export function', 'function');
const rowScript = (await fs.readFile(path.join(root, 'resources/js/student-row-details.js'), 'utf8'))
    .replaceAll('export function', 'function');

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
            html = html.replace('</head>', '<link rel="stylesheet" href="/resources/css/design-system.css"><link rel="stylesheet" href="/resources/css/portal-density.css"></head>');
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

try {
 for (const name of filenames.filter(n => /^(admin|instructor|student)-dashboard-populated/.test(n))) {
  const page = await context.newPage();
  const errors=[]; page.on('pageerror', e=>errors.push(e.message));
  for (const width of [1440,1024,390]) {
   await page.setViewportSize({width,height:800});
   await page.goto(`http://table-preview.test/${name}`);
   const toggle=page.locator('#menuToggle');
   if(width<=768) await toggle.click();
   assert.equal(await toggle.getAttribute('aria-expanded'),'true');
   const handle = await toggle.boundingBox();
   const drawer = await page.locator('#sidebar').boundingBox();
   assert(Math.abs(handle.x - (drawer.x + drawer.width)) < 2, 'Handle follows sidebar edge');
   assert(Math.abs(handle.y + handle.height / 2 - 400) < 2, 'Handle is vertically centered');
   const logout=page.locator('.sidebar-logout');
   assert(await logout.isVisible());
   const metrics=await logout.evaluate(el=>({color:getComputedStyle(el).color,bottom:el.getBoundingClientRect().bottom,sidebar:el.closest('aside').getBoundingClientRect().bottom}));
   assert.equal(metrics.color,'rgb(252, 165, 165)');
   assert(metrics.sidebar-metrics.bottom<35,'Logout must stay at bottom');
   if(width<=768) await page.keyboard.press('Escape');
   else await toggle.click();
   assert.equal(await toggle.getAttribute('aria-expanded'),'false');
   const clearance = await page.locator('.page-content').evaluate(el => {
    const contentLeft = el.getBoundingClientRect().left + parseFloat(getComputedStyle(el).paddingLeft);
    return contentLeft - document.getElementById('menuToggle').getBoundingClientRect().right;
   });
   assert(clearance >= 12, 'Collapsed/mobile handle must leave at least 12px before page content');
   assert(await page.locator('#sidebar').evaluate(el=>el.inert));
   if(width>768) {
    assert.equal(await page.locator('.main-content').evaluate(el=>Math.round(el.getBoundingClientRect().left)),0);
    await page.reload();
    assert.equal(await toggle.getAttribute('aria-expanded'),'false');
   }
   await toggle.click();
   await logout.click();
   assert(await page.locator('#logoutModal').isVisible());
   await page.locator('#logoutModal button').filter({hasText:'Cancel'}).click();
   if(width<=768) await page.keyboard.press('Escape');
   await page.screenshot({path:path.join(output,`sidebar-${name}-${width}.png`)});
  }
  await page.setViewportSize({width:1440,height:800});
  await page.emulateMedia({reducedMotion:'no-preference'});
  await page.reload();
  const animatedToggle=page.locator('#menuToggle');
  if(await animatedToggle.getAttribute('aria-expanded') === 'false') await animatedToggle.click();
  await page.waitForTimeout(350);
  assert.equal(await page.locator('#sidebar').evaluate(el=>getComputedStyle(el).transitionDuration),'0.32s');
  await animatedToggle.click();
  await page.waitForTimeout(350);
  assert.equal(Math.round((await animatedToggle.boundingBox()).x),0);
  await animatedToggle.click();
  await page.waitForTimeout(350);
  await page.screenshot({path:path.join(output,`edge-toggle-${name}.png`)});
  assert.deepEqual(errors,[]);
  console.log(`${name}: desktop/mobile collapse, persistence, bottom red logout and modal passed`);
  await page.close();
 }
} finally { await browser.close(); }
