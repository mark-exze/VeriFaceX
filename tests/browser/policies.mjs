// Synthetic public policy pages. No application writes or external network.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
const root=process.cwd(),dir=path.resolve('storage/framework/testing/policy-ui');let cases=0;
try {for(const policy of ['privacy','terms'])for(const width of [1440,768,390])for(const theme of ['light','dark']){
 const context=await browser.newContext({viewport:{width,height:850}});
 await context.route('**/*',async route=>{const u=new URL(route.request().url());
 if(u.hostname==='policy-preview.test')return route.fulfill({contentType:'text/html',body:await fs.readFile(path.join(dir,policy+'.html'),'utf8')});
 const relative=decodeURIComponent(u.pathname).replace(/^\/+/,''),base=relative.startsWith('resources/')?root:path.join(root,'public'),file=path.resolve(base,relative);
 if(!file.startsWith(base+path.sep))return route.abort();
 try{return route.fulfill({body:await fs.readFile(file),contentType:file.endsWith('.css')?'text/css':file.endsWith('.js')?'text/javascript':'image/png'});}catch{return route.abort();}});
 const page=await context.newPage();await page.goto('https://policy-preview.test/');await page.evaluate(theme=>document.documentElement.dataset.theme=theme,theme);
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 assert.equal(await page.locator('.vx-system-footer').count(),1);
 assert(await page.getByRole('navigation',{name:'Policies'}).getByRole('link',{name:'Privacy Policy'}).isVisible());
 assert(await page.getByRole('navigation',{name:'Policies'}).getByRole('link',{name:'Terms of Use'}).isVisible());
 const footer=await page.locator('.vx-system-footer').boundingBox();assert(footer.x>=0&&footer.x+footer.width<=width+1);
 const link=page.getByRole('navigation',{name:'Policies'}).getByRole('link',{name:'Privacy Policy'});
 const before=page.url();await link.click();const modal=page.locator('#vx-policy-privacy');assert(await modal.isVisible());assert.equal(page.url(),before);
 const box=await modal.boundingBox();assert(box.x>=0&&box.x+box.width<=width+1&&box.height<=850);
 await page.mouse.click(1,1);assert(await modal.isVisible());await page.keyboard.press('Escape');assert(!(await modal.isVisible()));
 assert(await link.evaluate(el=>el===document.activeElement));
 await page.getByRole('navigation',{name:'Policies'}).getByRole('link',{name:'Terms of Use'}).click();
 await page.locator('#vx-policy-terms').getByRole('button',{name:'Close',exact:true}).click();assert(!(await page.locator('#vx-policy-terms').isVisible()));
 await page.screenshot({path:path.join(dir,`${policy}-${theme}-${width}.png`),fullPage:true});cases++;await context.close();
 }console.log(`Passed ${cases} policy/footer viewport and theme cases.`);}finally{await browser.close();}
