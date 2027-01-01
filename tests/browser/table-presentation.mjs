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
    for (const name of filenames) {
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        for (const width of (process.env.TABLE_WIDTHS ? process.env.TABLE_WIDTHS.split(',').map(Number) : [1440, 1024, 390])) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`http://table-preview.test/${name}`, { waitUntil: 'load' });
            await page.addScriptTag({ content: `${printScript}\ninitializeTableDetailDialogs(document); const printController = createTablePrintController(document); window.addEventListener('beforeprint', () => printController.expand()); window.addEventListener('afterprint', () => printController.restore());` });
            for (const search of await page.locator('input[name="search"], input[name="audit_search"], [data-roster-search]').all()) {
                assert(await search.isVisible(), `${name}: Search must remain visible while filters are closed`);
                assert(await search.evaluate((input) => !input.closest('[data-filter-panel]')), `${name}: Search must be outside the filter disclosure`);
                if (await search.getAttribute('name')) {
                    assert(await search.evaluate((input) => Boolean(input.form && input.form.elements.namedItem(input.name) === input && new FormData(input.form).get(input.name) === input.value)), `${name}: Search must submit with its existing filter form`);
                }
            }
            for (const panel of await page.locator('[data-filter-panel]').all()) {
                assert(!(await panel.evaluate((element) => element.open)), `${name}: Filters must start closed`);
                assert(!(await panel.locator('.vx-filter-content').isVisible()), `${name}: Filter fields must start hidden`);
                await panel.locator(':scope > summary').click();
                assert(await panel.locator('.vx-filter-content').isVisible(), `${name}: Filters must open`);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 2), `${name} at ${width}: expanded filters overflow`);
                await page.screenshot({ path: path.join(output, `${name.replace('.html', '')}-${width}-filters.png`) });
                await panel.locator(':scope > summary').press('Enter');
                assert(!(await panel.evaluate((element) => element.open)), `${name}: Filters must close with keyboard`);
            }
            const summaryRow = page.locator('[data-student-summary-row]').first();
            if (await summaryRow.count()) {
                const detailsRow = page.locator('[data-student-details-row]').first();
                const toggle = summaryRow.locator('[data-student-row-toggle]');
                if (width >= 821 && await page.evaluate(() => matchMedia('(pointer: fine)').matches)) {
                    const height = (await summaryRow.boundingBox()).height;
                    assert(height <= 40, `Student directory row should be compact: ${height}px`);
                    assert((await toggle.boundingBox()).height >= 24, 'Student detail target must remain usable');
                    assert((await page.locator('.student-table > table').boundingBox()).width >= (await page.locator('.student-table').boundingBox()).width - 2, 'Student directory must fill the card without unused space');
                    assert(Math.abs((await page.locator('.student-table > table').boundingBox()).x - (await page.locator('.student-table').boundingBox()).x) <= 2, 'Student directory must align left');
                }
                assert(!(await detailsRow.isVisible()), 'Student details must start hidden');
                await summaryRow.locator('td[data-label="Section"]').click();
                const dialog = page.getByRole('dialog', { name: 'Student Details', exact: true });
                assert(await dialog.isVisible(), 'Clicking a student row must open its details dialog');
                assert(!(await detailsRow.isVisible()), 'The student table must stay compact');
                assert(await dialog.getByText('University ID', { exact: true }).isVisible());
                await page.screenshot({ path: path.join(output, `${name.replace('.html', '')}-${width}-details.png`) });
                await page.keyboard.press('Escape');
                assert(!(await dialog.isVisible()), 'Escape closes the details dialog');
                assert(await toggle.evaluate(element => document.activeElement === element), 'Closing restores focus');
                await summaryRow.locator('.student-selector').check();
                assert(!(await dialog.isVisible()), 'Selection must not open the details dialog');
                await summaryRow.locator('.student-selector').uncheck();
            }
            const detailTrigger = page.locator('[data-detail-source]:visible, summary[aria-haspopup="dialog"]:visible').first();
            if (await detailTrigger.count()) {
                const row = detailTrigger.locator('xpath=ancestor::tr[1]');
                const rowHeight = await row.count() ? (await row.boundingBox()).height : null;
                await detailTrigger.click();
                const dialog = page.locator('.table-detail-dialog[open]');
                assert(await dialog.isVisible(), `${name}: Details must open a dialog`);
                const bounds = await dialog.boundingBox();
                assert(bounds.x >= 0 && bounds.x + bounds.width <= width, `${name}: Dialog must fit the viewport`);
                if (rowHeight !== null) assert.equal((await row.boundingBox()).height, rowHeight, `${name}: Details must not resize the row`);
                await dialog.getByRole('button', { name: 'Close' }).click();
                assert.equal(await dialog.count(), 0);
            }
            const breadcrumb = page.getByRole('navigation', { name: 'Breadcrumb', exact: true });
            if (await breadcrumb.count()) {
                assert(await breadcrumb.evaluate(el => Boolean(el.closest('.page-content'))), `${name}: Breadcrumb must share the page inset`);
            }
            if (name === 'instructor-reports-populated.html') {
                for (const theme of ['light', 'dark']) {
                    const colors = await page.evaluate(theme => {
                        document.documentElement.dataset.theme = theme;
                        return [...document.querySelectorAll('.activity-metric')].flatMap(card =>
                            [...card.querySelectorAll('span, strong, small')].map(text =>
                                [getComputedStyle(text).color, getComputedStyle(card).backgroundColor]));
                    }, theme);
                    const luminance = color => color.match(/\d+/g).slice(0, 3).map(Number)
                        .map(value => value / 255)
                        .map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
                        .reduce((total, value, index) => total + value * [0.2126, 0.7152, 0.0722][index], 0);
                    assert(colors.length > 0);
                    for (const [foreground, background] of colors) {
                        const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
                        assert((values[0] + 0.05) / (values[1] + 0.05) >= 4.5, `${theme}: report card text must be readable`);
                    }
                }
                await page.evaluate(() => { document.documentElement.dataset.theme = 'light'; });
            }
            if (name.startsWith('admin-reports-')) {
                assert.equal(await page.locator('.report-tabs a').count(), 3);
                assert.equal(await page.locator('.report-tabs [aria-current="page"]').count(), 1);
                assert.equal(await page.locator('h1').textContent(), 'VeriFaceX Reports');
                const grid = await page.locator('.report-metrics').evaluate(el => ({ display: getComputedStyle(el).display, columns: getComputedStyle(el).gridTemplateColumns.split(' ').length }));
                assert.equal(grid.display, 'grid');
                assert(grid.columns >= (width > 340 ? 2 : 1), 'Report metrics must not stack vertically');
                await page.emulateMedia({ media: 'print' });
                assert.equal(await page.locator('.report-tabs:visible,.sidebar:visible,.top-bar:visible').count(), 0);
                assert(await page.locator('.print-filter-summary').isVisible());
                assert((await page.locator('.report-scope').textContent()).includes('Print includes this page only'));
                await page.emulateMedia({ media: 'screen' });
            }
            const geometry = await page.evaluate(() => {
                const viewport = document.documentElement.clientWidth;
                const tables = [...document.querySelectorAll('table')].filter((table) => table.getClientRects().length);
                return {
                    viewport,
                    documentWidth: document.documentElement.scrollWidth,
                    tables: tables.map((table) => {
                        const rect = table.getBoundingClientRect();
                        let container = table.parentElement;
                        while (container && !['auto', 'scroll'].includes(getComputedStyle(container).overflowX)) container = container.parentElement;
                        return {
                            label: table.getAttribute('aria-label'),
                            columns: table.querySelectorAll('thead tr:first-child > th').length,
                            contained: rect.right <= viewport + 2 || Boolean(container && container.getBoundingClientRect().right <= viewport + 2),
                        };
                    }),
                };
            });
            assert(geometry.documentWidth <= width + 2, `${name} at ${width}px: page overflows`);
            for (const table of geometry.tables) assert(table.contained, `${name} at ${width}px: uncontained table ${table.label}`);
            const firstTable = page.locator('table:visible').first();
            if (await firstTable.count()) await firstTable.evaluate((table) => window.scrollTo(0, window.scrollY + table.getBoundingClientRect().top - 90));
            await page.screenshot({ path: path.join(output, `${name.replace('.html', '')}-${width}.png`) });
            report.push({ name, width, ...geometry });
        }
        const detail = page.locator('details.table-row-details').first();
        if (await detail.count()) {
            await detail.locator('summary').click();
            const dialog = page.locator('.table-detail-dialog');
            assert(await dialog.isVisible(), `${name}: Details must open a dialog`);
            assert(!(await detail.evaluate((element) => element.open)), `${name}: Details must keep the row collapsed`);
            await dialog.getByRole('button', { name: 'Close' }).click();
            assert(!(await dialog.isVisible()), `${name}: Details dialog must close`);
            await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
            assert.equal(await page.locator('details.table-row-details:not([open])').count(), 0, `${name}: Print must expose details`);
            await page.emulateMedia({ media: 'print' });
            await page.emulateMedia({ media: 'screen' });
            await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
            assert.equal(await page.locator('details.table-row-details[open]').count(), 0, `${name}: Print must restore collapsed details`);
        }
        if (name.includes('students') && await page.locator('#selectAllStudents').count()) {
            const selectors = page.locator('.student-selector');
            if (await selectors.count()) {
                await page.setViewportSize({ width: 1440, height: 1000 });
                await page.locator('#selectAllStudents').check();
                assert.equal(await page.locator('.student-selector:checked').count(), await selectors.count());
                assert.equal(await page.locator('#bulkUpdateButton').isEnabled(), true);
                await page.locator('#selectAllStudents').uncheck();
                assert.equal(await page.locator('.student-selector:checked').count(), 0);
                const menu = page.locator('details.action-menu').first();
                await menu.locator('summary').click();
                assert.equal(await page.locator('.table-detail-dialog[open]').count(), 0, 'More actions must stay separate from details');
                assert(await menu.evaluate((element) => element.open), 'Student More menu must open');
                await menu.getByRole('button', { name: 'Edit', exact: true }).click();
                assert(await page.locator('#studentEditModal').evaluate((modal) => modal.classList.contains('show')), 'Student edit modal must open');
                await page.evaluate(() => closeManagedModal('studentEditModal'));
                if (await menu.evaluate((element) => element.open)) await menu.locator('summary').click();
                await page.locator('[data-student-row-toggle]').first().click();
                await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
                assert.equal(await page.locator('[data-student-details-row][hidden]').count(), 0, 'Print must reveal student details');
                await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
                assert.equal(await page.locator('[data-student-details-row]:not([hidden])').count(), 0, 'Print must restore student disclosure state');
            }
        }
        if (name === 'instructor-enrollment-populated.html') {
            await page.setViewportSize({ width: 1440, height: 1000 });
            for (const selector of ['.remove-choice', '.add-choice']) {
                const choice = page.locator(selector).first();
                const checkbox = choice.locator('input');
                await choice.click();
                assert(await checkbox.isChecked(), `${selector}: selection must toggle on`);
                // Icon fonts are deliberately offline; verify the selected icon's
                // display state without requiring its remotely loaded glyph.
                assert.notEqual(await choice.locator('.choice-selected-icon').evaluate((icon) => getComputedStyle(icon).display), 'none', `${selector}: checkmark must show`);
                if (selector === '.add-choice') assert(await page.locator('[data-student-schedule]').first().isEnabled(), 'Selecting a student must enable their meeting choice');
                await choice.click();
                assert(!(await checkbox.isChecked()), `${selector}: selection must toggle off`);
            }
            await page.locator('[data-roster-search]').fill('no-matching-student-xyz');
            assert.equal(await page.locator('[data-roster-row]:visible').count(), 0, 'Shared roster search must filter both tables');
            await page.locator('[data-roster-search]').fill('');
            assert((await page.locator('[data-roster-row]:visible').count()) > 0, 'Clearing roster search must restore students');
        }
        if (name === 'admin-faculty-populated.html') {
            const result = await page.evaluate(() => {
                const form = document.getElementById('admin-instructor-filters');
                const search = form.elements.namedItem('search');
                const status = form.elements.namedItem('status');
                search.value = 'test instructor';
                status.selectedIndex = 1;
                let submitted = null;
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    submitted = Object.fromEntries(new FormData(form));
                }, { once: true });
                status.dispatchEvent(new Event('change', { bubbles: true }));
                return { submitted, status: status.value };
            });
            assert.equal(result.submitted?.search, 'test instructor', 'Instructor filters must retain external search');
            assert.equal(result.submitted?.status, result.status, 'Instructor status changes must submit');
        }
        // Store script errors for inspection, since stripped optional camera/chart
        // modules are intentionally unavailable in these offline snapshots.
        if (errors.length) report.push({ name, errors: [...new Set(errors)] });
        await page.close();
        if ((filenames.indexOf(name) + 1) % 10 === 0) console.log(`Checked ${filenames.indexOf(name) + 1}/${filenames.length} page states`);
    }
    await fs.writeFile(path.join(output, pageFilter ? 'report-focused.json' : 'report.json'), JSON.stringify(report, null, 2));
    console.log(`Verified ${filenames.length} pages across configured viewport widths; snapshots in ${output}`);
} finally {
    await browser.close();
}
