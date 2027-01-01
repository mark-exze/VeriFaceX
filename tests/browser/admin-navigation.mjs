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
            html = html.replace('</head>', '<link rel="stylesheet" href="/resources/css/design-system.css"></head>');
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
 const page=await context.newPage();
 for(const width of [1440,390]) {
  await page.setViewportSize({width,height:900});
  await page.goto('http://table-preview.test/admin-students-empty.html');
  assert.equal(await page.locator('.admin-breadcrumbs').innerText(),'Home\n>\nUsers\n>\nStudents');
  assert.equal((await page.locator('#profileBtn').innerText()).trim(),'SA');
  assert((await page.locator('.admin-back-link').boundingBox()).height<=32);
  await page.locator('#profileBtn').click();
  assert(await page.locator('#profileDropdown').isVisible());
  await page.locator('#profileBtn').click();
  await page.screenshot({path:path.join(output,`admin-navigation-${width}.png`)});
 }
 console.log('Compact back button, breadcrumbs, initials dropdown: desktop/mobile passed');
} finally { await browser.close(); }
