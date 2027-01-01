import fs from 'node:fs/promises';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
let css='';for(const file of ['design-system','portal-density','themes'])css+=(await fs.readFile(`resources/css/${file}.css`,'utf8')).replace(/@import[^;]+;/g,'');
const script=(await fs.readFile('resources/js/filter-forms.js','utf8')).replace('export function','function');let cases=0;
try{for(const width of [1440,768,390])for(const theme of ['light','dark']){
const page=await browser.newPage({viewport:{width,height:850}});let urls=[];
await page.route('https://filter-preview.test/**',route=>{urls.push(route.request().url());return route.fulfill({contentType:'text/html',body:'Filters applied'});});
await page.setContent(`<html data-theme="${theme}"><head><style>${css}</style></head><body class="portal-ui"><main style="padding:20px"><div class="vx-filter-shell vx-filter-shell--search"><div class="vx-filter-search"><label>Search<input class="form-input" form="filters" name="search" value="sample"></label></div><details class="vx-filter-panel" open><summary class="vx-filter-toggle">Filters <span class="vx-filter-applied">Applied</span></summary><div class="vx-filter-content"><form id="filters" method="GET" action="https://filter-preview.test/results"><input type="hidden" name="offering_id" value="8"><input type="hidden" name="page" value="5"><label>From<input class="form-input" type="date" name="date_from" value="2026-11-08"></label><label>To<input class="form-input" type="date" name="date_to" value="2026-11-09"></label><button type="submit" class="btn btn-primary">Apply filters</button></form></div></details></div></main></body></html>`);
await page.addScriptTag({content:script+';initializeFilterForms();'});
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
await page.getByRole('group').count();
await page.getByRole('button',{name:'Apply filters'}).click();await page.waitForURL('https://filter-preview.test/**');const url=new URL(urls[0]);assert.equal(url.searchParams.get('search'),'sample');assert.equal(url.searchParams.get('offering_id'),'8');assert.equal(url.searchParams.has('page'),false);cases++;await page.close();
}console.log(`Passed ${cases} filter viewport/theme cases: external search association, context preservation, pagination reset, Apply and overflow.`);}finally{await browser.close();}
