// Synthetic browser responses only; no application data or real submissions.
import fs from 'node:fs/promises';import path from 'node:path';import assert from 'node:assert/strict';import {pathToFileURL} from 'node:url';
const root=process.cwd(),dir=path.resolve('storage/framework/testing/activity-ui');
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});const script=await fs.readFile('resources/js/activity.js','utf8'),adminScript=await fs.readFile('resources/js/activity-admin.js','utf8');
const fixtures=JSON.parse(await fs.readFile(path.join(dir,'states.json'),'utf8'));let passed=0;
try{for(const theme of ['light','dark'])for(const width of [1440,768,390]){
 const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce'});let phase='locked',saved=0,eventCount=0,offline=false;let last;
 await context.route('**/*',async route=>{const req=route.request(),u=new URL(req.url());
 if(req.method()==='POST'&&u.pathname.includes('/activity/attempts/')){
 const action=u.pathname.split('/').pop(),data=req.postDataJSON();assert(data.tab);if(offline&&action==='save')return route.abort();
 if(action==='unlock'){if(data.name!=='Synthetic Owner')return route.fulfill({status:422,json:{message:'Incorrect answer. Please try again.'}});phase='ready'+data.stage;}
 if(action==='start')phase='active'+data.stage;
 if(action==='save')saved++;
 if(action==='event')eventCount++;
 if(action==='submit')phase=data.stage===3?'complete':'locked'+(data.stage+1);
 const result=structuredClone(fixtures[phase]);result.server_time=new Date().toISOString();if(result.current?.deadline)result.current.deadline=new Date(Date.now()+300000).toISOString();result.interruptions=eventCount;
 last=result;return route.fulfill({json:result});}
 if(req.method()!=='GET')return route.abort();
 if(u.hostname==='activity-preview.test') {let html=await fs.readFile(path.join(dir,u.pathname.includes('admin')?'admin.html':u.pathname.includes('results')?'results.html':'participant.html'),'utf8');html=html.replace(/<script\b[^>]*\bsrc=["'][^"']+["'][^>]*>[\s\S]*?<\/script>/gi,'');return route.fulfill({contentType:'text/html',body:html});}
 const rel=decodeURIComponent(u.pathname).replace(/^\/+/,''),base=rel.startsWith('resources/')?root:path.join(root,'public'),file=path.resolve(base,rel);if(!file.startsWith(base+path.sep))return route.abort();try{return route.fulfill({body:await fs.readFile(file),contentType:file.endsWith('.css')?'text/css':'image/png'});}catch{return route.abort();}
 });
 const page=await context.newPage();let errors=[];page.on('pageerror',e=>errors.push(e.message));await page.goto('https://activity-preview.test/participant');await page.evaluate(t=>document.documentElement.dataset.theme=t,theme);await page.addScriptTag({content:script});
 await page.getByRole('heading',{name:'Identify the Student',exact:true}).waitFor();
 await page.getByLabel('Owner’s full name').fill('Wrong');await page.getByRole('button',{name:'Verify identity'}).click();await page.getByRole('alert').filter({hasText:'Incorrect answer'}).waitFor();
 for(let n=1;n<=3;n++){
 await page.getByLabel('Owner’s full name').fill('Synthetic Owner');await page.getByRole('button',{name:'Verify identity'}).click();await page.getByRole('button',{name:'Start Stage',exact:true}).click();await page.locator('[data-question]').first().waitFor();
 await page.getByLabel('Time remaining').waitFor({state:'visible'});
 const inputs=page.locator('[data-question]');for(let i=0;i<await inputs.count();i++)await inputs.nth(i).fill(n===1?(i===0?'red':'blue'):n===2?'code':'puzzle');
 await page.waitForTimeout(850);assert(saved>=n);
 if(n===1){await page.evaluate(()=>window.dispatchEvent(new Event('blur')));await page.evaluate(()=>window.dispatchEvent(new Event('focus')));}
 if(width===390||width===1440)await page.screenshot({path:path.join(dir,`stage-${n}-${theme}-${width}.png`)});
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 await page.getByRole('button',{name:'Submit Stage',exact:true}).click();await page.getByRole('button',{name:'Keep answering',exact:true}).click();assert(!(await page.locator('#activitySubmitDialog').evaluate(el=>el.open)));
 await page.getByRole('button',{name:'Submit Stage',exact:true}).click();await page.getByRole('button',{name:'Submit stage',exact:true}).click();
 if(n<3)await page.getByRole('heading',{name:'Identify the Student',exact:true}).waitFor();
 }
 await page.getByRole('heading',{name:'Activity results',exact:true}).waitFor();assert(await page.getByText('Total: 6 / 6',{exact:true}).isVisible());assert.deepEqual(errors,[]);
 await page.goto('https://activity-preview.test/admin');await page.evaluate(t=>document.documentElement.dataset.theme=t,theme);await page.addScriptTag({content:adminScript});await page.getByRole('button',{name:'Add question',exact:true}).first().click();assert(await page.locator('.activity-question-builder').first().locator('fieldset').count()===2);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 await page.screenshot({path:path.join(dir,`admin-${theme}-${width}.png`),fullPage:true});passed++;await context.close();
}console.log(`Passed ${passed} viewport/theme activity flows with identity errors, all stages, autosave, submit confirmation, results and admin question builder.`);}finally{await browser.close();}
