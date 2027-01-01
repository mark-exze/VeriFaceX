import fs from 'node:fs/promises';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser=await chromium.launch({channel:'msedge',headless:true});
let css='';for(const p of ['resources/css/design-system.css','resources/css/portal-density.css','resources/css/themes.css'])css+=(await fs.readFile(p,'utf8')).replace(/@import[^;]+;/g,'');
let count=0;
try {for(const width of [1920,1440,1366,768,390])for(const theme of ['light','dark']){
const page=await browser.newPage({viewport:{width,height:900}});
await page.setContent(`<html data-theme="${theme}"><head><style>${css}</style></head><body class="portal-ui"><main style="padding:20px">${['Super Administrator','Academic Management','Instructor','Student'].map((role,i)=>`<section class="vx-page-hero ${i?'':'vx-page-hero--compact'}"><div class="vx-page-hero-main"><div class="vx-page-hero-icon">V</div><div class="vx-page-hero-copy"><span class="vx-page-hero-kicker">System overview</span><h1>${role === 'Academic Management' ? role : role+' Dashboard'}</h1><p>${role === 'Academic Management' ? 'Choose an area to open its records and management tools.' : 'Institution-wide oversight of accounts, academic setup, attendance, and monitoring.'}</p></div></div>${i===2?'<div class="vx-page-hero-aside"><button class="btn">Manage schedules</button></div>':''}</section>`).join('')}</main></body></html>`);
const metrics=await page.locator('.vx-page-hero').evaluateAll(els=>els.map(el=>({height:el.getBoundingClientRect().height,bg:getComputedStyle(el).backgroundImage,border:getComputedStyle(el).borderLeftWidth,icon:el.querySelector('.vx-page-hero-icon').getBoundingClientRect().width})));
assert(metrics.every(m=>m.bg.includes('gradient')&&m.border==='5px'&&m.icon===46));
if(width>=1366)assert(metrics.every(m=>m.height===126), JSON.stringify({width,metrics}));
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
await page.screenshot({path:`storage/framework/testing/hero-${theme}-${width}.png`});count++;await page.close();
}console.log(`Passed ${count} viewport/theme states across dashboard, Academics and portal hero variants.`);}finally{await browser.close();}
