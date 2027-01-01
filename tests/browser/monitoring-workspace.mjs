// Synthetic SQLite snapshots only. All network requests are intercepted; no real
// camera, model, student enrollment, database write or external provider is used.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

const root = process.cwd();
const fixtures = path.resolve(process.argv[2] || 'storage/framework/testing/monitoring-ui');
const output = path.join(fixtures, 'monitoring-browser');
await fs.mkdir(output, { recursive: true });
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({ channel: 'msedge', headless: true });
const context = await browser.newContext({ reducedMotion: 'reduce' });
const files = (await fs.readdir(fixtures)).filter(name => name.startsWith('monitoring-') && name.endsWith('.html'));
assert.equal(files.length, 8, 'Export seven module pages, overview and operational room snapshots.');
let failMonitoring = false;
await context.route('**/*', async route => {
    const url = new URL(route.request().url());
    if (route.request().method() !== 'GET') return route.abort();
    if (url.pathname.endsWith('/state') && failMonitoring) return route.fulfill({ status: 503, contentType: 'application/json', body: '{}' });
    if (url.pathname.endsWith('/state')) return route.fulfill({ contentType: 'application/json', body: await fs.readFile(path.join(fixtures, 'live-state.json'), 'utf8') });
    const name = path.basename(url.pathname);
    if (url.hostname === 'monitoring-preview.test' && files.includes(name)) {
        const html = (await fs.readFile(path.join(fixtures, name), 'utf8'))
            .replace(/data-url="[^"]*"/g, 'data-url="/admin/live-monitoring/1/state"')
            .replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi, '')
            .replace(/<link\b[^>]*\brel=["'](?:modulepreload|preload)["'][^>]*>/gi, '');
        return route.fulfill({ contentType: 'text/html', body: html });
    }
    const relative = decodeURIComponent(url.pathname).replace(/^\/+/, '');
    const base = relative.startsWith('resources/css/') ? root : path.join(root, 'public');
    const candidate = path.resolve(base, relative);
    if (candidate.startsWith(base + path.sep) && /^(resources\/css\/|build\/|images\/)/.test(relative)) {
        try { return route.fulfill({ body: await fs.readFile(candidate), contentType: candidate.endsWith('.css') ? 'text/css' : 'application/octet-stream' }); } catch { /* Fail closed. */ }
    }
    return route.abort();
});
const results = [];
try {
    for (const name of files) {
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        for (const theme of ['light', 'dark']) {
            for (const width of [1440, 1024, 390]) {
                await page.setViewportSize({ width, height: 900 });
                await page.goto(`http://monitoring-preview.test/${name}`);
                await page.evaluate(theme => document.documentElement.dataset.theme = theme, theme);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), `${name}/${theme}/${width}: overflow`);
                const hero = page.locator('.vx-page-hero');
                assert(await hero.locator('.vx-page-hero-icon').isVisible(), 'Shared green hero icon must be visible');
                assert(await hero.evaluate(el => getComputedStyle(el).borderLeftWidth !== '0px' && getComputedStyle(el).backgroundImage !== 'none'), 'Shared green hero background/accent must remain');
                if (!name.includes('overview')) {
                    const links = page.locator('.monitoring-navigation a');
                    assert.equal(await links.count(), 6);
                    assert.equal(await page.locator('.monitoring-navigation [aria-current=page]').count(), 1);
                    for (const link of await links.all()) {
                        const box = await link.boundingBox();
                        assert(box, 'Tab must be rendered');
                        await link.scrollIntoViewIfNeeded();
                        const visible = await link.boundingBox();
                        assert(visible && visible.x >= 0 && visible.x + visible.width <= width + 2, 'Each tab must be reachable by horizontal scrolling');
                        assert(await link.getAttribute('href'));
                    }
                    assert.equal(await links.evaluateAll(items => new Set(items.map(item => Math.round(item.getBoundingClientRect().bottom))).size), 1, 'Tabs must remain one row');
                    await links.first().focus();
                    assert(await links.first().evaluate(el => el === document.activeElement));
                }
                for (const filter of await page.locator('[data-filter-panel]').all()) {
                    await filter.locator(':scope > summary').click();
                    assert(await filter.locator('.vx-filter-content').isVisible());
                    assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
                    await filter.locator(':scope > summary').press('Enter');
                    assert(!(await filter.locator('.vx-filter-content').isVisible()));
                }
                if (name === 'monitoring-live-room.html') {
                    const source = (await fs.readFile(path.join(root, 'resources/js/admin-live-monitor.js'), 'utf8')).replaceAll('export function', 'function');
                    await page.addScriptTag({ content: source });
                    await page.waitForFunction(() => document.getElementById('monitorConnection').textContent.startsWith('Updates connected'));
                    assert.equal(await page.locator('#monitorEvents tr').count(), 20);
                    assert.equal(await page.locator('#adminLiveMonitor > .monitoring-metrics > article').count(), 4);
                    assert.equal(await page.locator('#monitorEvents').locator('xpath=../thead/tr/th').count(), 4);
                    assert.equal(await page.locator('.live-technical').evaluate(el => el.open), false);
                    assert(!(await page.locator('.live-panels').isVisible()), 'Camera diagnostics start collapsed');
                    await page.locator('.live-technical > summary').click();
                    assert(await page.locator('.live-panels').isVisible());
                    await page.locator('.live-technical > summary').press('Enter');
                    assert.equal(await page.locator('[data-metric="scans"]').textContent(), '25');
                }
                if (name.includes('face-enrollment')) {
                    await page.evaluate(() => document.getElementById('enrollModal').style.display = 'flex');
                    const modal = page.locator('.enrollment-modal');
                    assert(await modal.isVisible());
                    assert.equal(await modal.locator('[data-pose-step]').count(), 3);
                    const rect = await modal.boundingBox();
                    assert(rect && rect.width <= width && rect.height <= 900, 'Capture dialog must fit the viewport');
                    await page.screenshot({ path: path.join(output, `capture-${theme}-${width}.png`) });
                    await page.evaluate(() => document.getElementById('enrollModal').style.display = 'none');
                }
                await page.screenshot({ path: path.join(output, `${name}-${theme}-${width}.png`) });
                results.push({ name, theme, width });
            }
        }
        await page.emulateMedia({ media: 'print' });
        assert.equal(await page.locator('.monitoring-navigation:visible').count(), 0);
        await page.emulateMedia({ media: 'screen' });
        assert.deepEqual(errors, [], `${name}: browser errors`);
        await page.close();
    }
    const livePage = await context.newPage();
    await livePage.goto('http://monitoring-preview.test/monitoring-live-room.html');
    const liveSource = (await fs.readFile(path.join(root, 'resources/js/admin-live-monitor.js'), 'utf8')).replaceAll('export function', 'function');
    await livePage.addScriptTag({ content: liveSource });
    await livePage.waitForFunction(() => document.getElementById('monitorConnection').textContent.startsWith('Updates connected'));
    await livePage.locator('#monitorNext').click();
    await livePage.waitForFunction(() => document.getElementById('monitorPage').textContent.startsWith('Page 2'));
    await livePage.locator('#monitorPrevious').click();
    await livePage.waitForFunction(() => document.getElementById('monitorPage').textContent.startsWith('Page 1'));
    failMonitoring = true;
    await livePage.evaluate(() => window.dispatchEvent(new Event('online')));
    await livePage.waitForFunction(() => document.getElementById('monitorConnection').textContent.startsWith('Updates disconnected'));
    assert.equal(await livePage.locator('#monitorEvents tr').count(), 20, 'Outage must retain prior records');
    failMonitoring = false;
    await livePage.evaluate(() => window.dispatchEvent(new Event('online')));
    await livePage.waitForFunction(() => document.getElementById('monitorConnection').textContent.startsWith('Updates connected'));
    assert.equal(await livePage.locator('#monitorEvents tr').count(), 20, 'Reconnect must not duplicate records');
    await livePage.close();
    // Exercise the real enrollment UI handler with fake models and failing camera
    // permissions. Never start a camera or execute capture/inference algorithms.
    const page = await context.newPage();
    await page.goto('http://monitoring-preview.test/monitoring-admin-face-enrollment.html');
    await page.evaluate(() => {
        const button = document.createElement('button');
        button.dataset.enrollStudent = '';
        button.dataset.studentName = 'Synthetic UI fixture';
        button.dataset.enrollmentUrl = '/blocked';
        button.textContent = 'Synthetic capture test';
        document.getElementById('facialEnrollmentApp').prepend(button);
    });
    const source = (await fs.readFile(path.join(root, 'resources/js/facial-enrollment.js'), 'utf8')).replace(/^import .*;\r?\n/gm, '');
    await page.addScriptTag({ content: `const ENROLLMENT_POSES=[{label:'Front'},{label:'Left'},{label:'Right'}]; const faceapi={nets:Object.fromEntries(['tinyFaceDetector','faceLandmark68TinyNet','faceRecognitionNet'].map(key=>[key,{loadFromUri:async()=>{}}]))}; const createObstructionDetector=()=>({load:async()=>{}});\n${source}` });
    for (const [errorName, expected] of [['NotAllowedError', 'permission was denied'], ['NotFoundError', 'No camera was found'], ['NotReadableError', 'camera is busy']]) {
        await page.evaluate(errorName => Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: async () => { throw new DOMException('Synthetic test', errorName); } } }), errorName);
        await page.locator('[data-enroll-student]').first().click();
        await page.waitForFunction(expected => document.getElementById('enrollmentMessage').textContent.includes(expected), expected);
        await page.locator('#cancelEnrollment').click();
        assert(!(await page.locator('#enrollModal').isVisible()));
    }
    await page.close();
    await fs.writeFile(path.join(output, 'report.json'), JSON.stringify({ states: results, cameraErrorStates: 3 }, null, 2));
    console.log(`Passed ${results.length} responsive/theme states, navigation/filter checks, capture layout and 3 simulated camera errors.`);
} finally {
    await browser.close();
}
