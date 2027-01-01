// Synthetic fixtures only. Requests never reach the application.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const root=process.cwd(), dir=path.resolve('storage/framework/testing/password-ui');
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
const script=(await fs.readFile('resources/js/password-fields.js','utf8')).replace('export function','function');
let passed=0;
try{
 for(const name of ['students','faculty']) for(const theme of ['light','dark']) for(const width of [1440,768,390]){
 const context=await browser.newContext({viewport:{width,height:820}});
 await context.route('**/*',async route=>{
 const u=new URL(route.request().url());
 if(route.request().method()!=='GET')return route.abort();
 if(u.hostname==='password-ui.test'){
 let html=await fs.readFile(path.join(dir,name+'.html'),'utf8');
 html=html.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi,'');
 return route.fulfill({contentType:'text/html',body:html});}
 const relative=decodeURIComponent(u.pathname).replace(/^\/+/,''),base=relative.startsWith('resources/')?root:path.join(root,'public'),file=path.resolve(base,relative);
 if(!file.startsWith(base+path.sep))return route.abort();
 try{return route.fulfill({body:await fs.readFile(file),contentType:file.endsWith('.css')?'text/css':'image/png'});}catch{return route.abort();}
 });
 const page=await context.newPage();await page.goto('https://password-ui.test/'+name);await page.addScriptTag({content:script});
 await page.evaluate(theme=>{document.documentElement.dataset.theme=theme;document.getElementById('passwordResetName').textContent='Synthetic Account';openManagedModal('passwordResetModal');},theme);
 const input=page.locator('#resetTemporaryPassword'),toggle=page.locator('#passwordResetModal .vx-password-toggle').first();
 await input.fill('Synthetic-Only-123!');assert.equal(await input.getAttribute('type'),'password');
 assert((await toggle.innerHTML()).includes('M3 8c2 4'));assert.equal(await toggle.getAttribute('aria-label'),'Show password');
 await toggle.focus();await page.keyboard.press('Enter');assert.equal(await input.getAttribute('type'),'text');assert(!(await toggle.innerHTML()).includes('M3 8c2 4'));assert.equal(await toggle.getAttribute('aria-label'),'Hide password');
 const box=await page.locator('.password-reset-dialog').boundingBox();assert(box.x>=0&&box.x+box.width<=width+1&&box.height<820);
 await page.mouse.click(1,1);assert(await page.locator('#passwordResetModal').evaluate(el=>el.classList.contains('show')));
 await page.screenshot({path:path.join(dir,`${name}-${theme}-${width}.png`)});
 await page.locator('#passwordResetModal').getByRole('button',{name:'Cancel',exact:true}).click();
 await page.waitForTimeout(40);assert.equal(await input.inputValue(),'');assert.equal(await input.getAttribute('type'),'password');assert((await toggle.innerHTML()).includes('M3 8c2 4'));
 passed++;await context.close();
 }
 console.log(`Passed ${passed} account reset viewport/theme cases, icon state, keyboard toggle and close-time secret clearing.`);
}finally{await browser.close();}
