// Rendered synthetic Laravel fixtures only; all network traffic is intercepted.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const root=process.cwd(), dir=path.resolve('storage/framework/testing/filter-ui');
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
let cases=0;
try {
 for(const file of (await fs.readdir(dir)).filter(f=>f.endsWith('.html'))) for(const width of [1440,768,390]) for(const theme of ['light','dark']) {
  const context=await browser.newContext({viewport:{width,height:850}});
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(route.request().method()!=='GET')return route.abort();
   if(url.hostname==='filter-pages.test') {
    let html=await fs.readFile(path.join(dir,file),'utf8');
    html=html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
    return route.fulfill({contentType:'text/html',body:html});
   }
   const relative=decodeURIComponent(url.pathname).replace(/^\/+/,''),base=relative.startsWith('resources/')?root:path.join(root,'public'),asset=path.resolve(base,relative);
   if(!asset.startsWith(base+path.sep))return route.abort();
   try{return route.fulfill({body:await fs.readFile(asset),contentType:asset.endsWith('.css')?'text/css':'image/png'});}catch{return route.abort();}
  });
  const page=await context.newPage();await page.goto('https://filter-pages.test/preview');
  await page.evaluate(theme=>{document.documentElement.dataset.theme=theme;document.querySelectorAll('[data-filter-panel]').forEach(panel=>panel.open=true);},theme);
  assert(await page.evaluate(()=>Array.from(document.querySelectorAll('.vx-filter-content')).every(el=>{const box=el.getBoundingClientRect();return box.x>=-1&&box.right<=innerWidth+1;})),`${file} ${width} ${theme}: filter overflow`);
  cases++;await context.close();
 }
 console.log(`Passed ${cases} rendered portal filter viewport/theme cases.`);
} finally {await browser.close();}
