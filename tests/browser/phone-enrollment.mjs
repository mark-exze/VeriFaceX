// Isolated synthetic HTML exported by BiometricSynchronizationTest. No real camera or network.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
const root=process.cwd();
let cases=0;
try {
 for(const width of [1440,768,390])for(const theme of ['light','dark']) {
  const context=await browser.newContext({viewport:{width,height:850}});
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.hostname==='phone-preview.test') {
    const html=(await fs.readFile(process.env.PHONE_ENROLLMENT_FIXTURE,'utf8')).replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
    return route.fulfill({contentType:'text/html',body:html});
   }
   const relative=decodeURIComponent(url.pathname).replace(/^\/+/,''),base=relative.startsWith('resources/')?root:path.join(root,'public'),file=path.resolve(base,relative);
   if(!file.startsWith(base+path.sep))return route.abort();
   try{return route.fulfill({body:await fs.readFile(file),contentType:file.endsWith('.css')?'text/css':'image/png'});}catch{return route.abort();}
  });
  const page=await context.newPage();await page.goto('https://phone-preview.test/');
  await page.evaluate(theme=>document.documentElement.dataset.theme=theme,theme);
  assert.equal(await page.locator('#facialEnrollmentApp').getAttribute('data-cloud-enrollment'),'true');
  assert(await page.locator('[data-enroll-student]').isDisabled());
  assert.notEqual(await page.locator('#enrollmentVideo').getAttribute('playsinline'),null);
  const html=await fs.readFile(process.env.PHONE_ENROLLMENT_FIXTURE,'utf8');
  const consentScript=[...html.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)].map(m=>m[1]).find(s=>s.includes("getElementById('selfEnrollmentConsent')"));
  await page.addScriptTag({content:consentScript});await page.locator('#selfEnrollmentConsent').check();
  assert(await page.locator('[data-enroll-student]').isEnabled());
  await page.evaluate(()=>document.getElementById('enrollModal').style.display='flex');
  assert(await page.locator('.enrollment-modal').evaluate(el=>{const b=el.getBoundingClientRect();return b.left>=-1&&b.right<=innerWidth+1;}));
  cases++;await context.close();
 }
 console.log(`Passed ${cases} synthetic phone enrollment layout/theme, consent gate and inline-video cases. Physical capture remains unverified.`);
} finally {await browser.close();}
