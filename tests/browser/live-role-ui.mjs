import fs from 'node:fs/promises';
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
const base='http://127.0.0.1:8011';
const output='storage/framework/testing/live-ui';
const roles={admin:['dashboard','users','students','faculty','academics','courses','rooms','course-offerings','enrollments','schedules','operations','attendance-logs','verification-activity','occupancy-logs','operational-attention','reports','reports?report=audit','reports?report=sessions'],instructor:['dashboard','courses','class-roster/1','enrollment','attendance-sessions','reports','profile'],student:['dashboard','schedule','attendance-history','profile']};
const results=[];
try {
 for(const [role,paths] of Object.entries(roles)) {
  const context=await browser.newContext({reducedMotion:'reduce'});
  const page=await context.newPage();
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await context.route('**/*',route=>new URL(route.request().url()).hostname==='127.0.0.1'?route.continue():route.abort());
  await page.goto(base+'/login');
  await page.locator('[name="login"]').fill(`dev.${role==='student'?'student1':role}@vsu.edu.ph`);
  await page.locator('[name="password"]').fill('development-only-password');
  await Promise.all([page.waitForURL(url=>!url.pathname.endsWith('/login')),page.locator('button[type="submit"]').click()]);
  if(page.url().includes('privacy-consent')) {
   for(const name of ['privacy_consent','biometric_consent','monitoring_consent']) await page.locator(`[name="${name}"]`).check();
   await Promise.all([page.waitForURL('**/student/dashboard'),page.getByRole('button',{name:'Confirm and Continue'}).click()]);
  }
  for(const path of paths) {
   for(const width of [1440,390]) {
    await page.setViewportSize({width,height:900});
    const response=await page.goto(`${base}/${role}/${path}`,{waitUntil:'domcontentloaded'});
    assert(response.status()<400,`${role}/${path}: ${response.status()}`);
    assert(!page.url().includes('/login'),'Authenticated session must persist');
    await page.locator('.page-content').waitFor();
    await page.waitForTimeout(100);
    const geometry=await page.evaluate(()=>({width:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth}));
    assert(geometry.scroll<=geometry.width+2,`${role}/${path} at ${width}: page overflow ${geometry.scroll}`);
    if(['students','academics','operations','reports','dashboard'].includes(path)) await page.screenshot({path:`${output}/${role}-${path}-${width}.png`});
    results.push({role,path,width,status:response.status()});
   }
  }
  assert.deepEqual(errors,[],`${role} script errors`);
  await context.close();
  console.log(`${role}: ${paths.length} authenticated pages passed at desktop/mobile widths`);
 }
 await fs.writeFile(`${output}/report.json`,JSON.stringify(results,null,2));
} finally {await browser.close();}
