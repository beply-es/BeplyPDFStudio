import fs from 'node:fs';
import crypto from 'node:crypto';
import {isolatedNativeFetchOptions,nativePdfFulfillHeaders} from '/home/ubuntu/.cache/beply-doc-pipeline-3.5.2/toolkit/record/pdf-request.mjs';
import {enableImageFaviconRouting} from '/home/ubuntu/.cache/beply-doc-pipeline-3.5.2/toolkit/record/favicon-routing.mjs';
import path from 'node:path';
import {chromium} from '/home/ubuntu/beply-e2e/projects/sabea-performance-20261004/tools/node_modules/playwright/index.mjs';
const R='/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf';
const cred=JSON.parse(fs.readFileSync(R+'/credentials.json'));const u=cred.users.Natalia;
const out=R+'/work/inspect';fs.mkdirSync(out,{recursive:true});
const routing=enableImageFaviconRouting();fs.writeFileSync(out+'/favicon-routing.json',JSON.stringify(routing));
const browser=await chromium.launch({headless:true,executablePath:'/home/ubuntu/.cache/ms-playwright/chromium-1208/chrome-linux/chrome',args:['--no-sandbox','--disable-dev-shm-usage','--lang=es-ES','--host-resolver-rules=MAP empresa.beply.es 127.0.0.1']});
try{
 const ctx=await browser.newContext({locale:'es-ES',timezoneId:'Europe/Madrid',viewport:{width:1600,height:900},deviceScaleFactor:2});
 const pdfs=[];await ctx.route('**/*',async route=>{const u=new URL(route.request().url());if(route.request().method()==='GET'&&u.searchParams.get('action')==='export'&&u.searchParams.get('option')==='PDF'&&u.hostname==='empresa.beply.es'){const response=await route.fetch(isolatedNativeFetchOptions({runtimeUrl:'http://127.0.0.1:18502',requestUrl:route.request().url(),headers:await route.request().allHeaders()}));if((response.headers()['content-type']||'').includes('application/pdf')){const bytes=await response.body();if(bytes.subarray(0,5).toString()!=='%PDF-')throw new Error('Respuesta no es PDF');const sha256=crypto.createHash('sha256').update(bytes).digest('hex');const file='probe-'+sha256.slice(0,12)+'.pdf';fs.writeFileSync(out+'/'+file,bytes);pdfs.push({file,sha256,bytes:bytes.length,status:response.status()});await route.fulfill({response,headers:nativePdfFulfillHeaders(response.headers(),bytes),body:bytes});return;}await route.fulfill({response});return;}await route.continue();});
 const page=await ctx.newPage();page.setDefaultTimeout(20000);
 await page.goto('http://empresa.beply.es:18502/login');
 await page.locator('[name=fsNick]:visible').fill(typeof u==='string'?'Natalia':u.user);
 await page.locator('[name=fsPassword]:visible').fill(typeof u==='string'?u:u.password);
 await Promise.all([page.waitForURL(x=>!x.pathname.toLowerCase().includes('login')),page.locator('button[type=submit]:visible').first().click()]);
 const args=process.argv.slice(2); const plan=args[0]?.startsWith('@')?JSON.parse(fs.readFileSync(path.join(R,path.basename(args[0].slice(1))))):args.map(route=>({route}));
 for(const [i,step] of plan.entries()){ const route=step.route; const name=step.name||String(i);
  const response=route?await page.goto('http://empresa.beply.es:18502/'+route,{waitUntil:'networkidle'}):null;
 for(const a of step.actions||[]){if(a.do==='press'){await page.keyboard.press(a.key);continue;}const l=page.locator(a.sel).first();if(a.optional&&!(await l.isVisible()))continue;if(a.do==='click')await l.click();else if(a.do==='select')await l.selectOption(a.value);else if(a.do==='fill')await l.fill(a.value);else if(a.do==='check')await l.setChecked(a.value);else if(a.do==='upload')await l.setInputFiles(a.path);else throw new Error('Acción no admitida');await page.waitForTimeout(350);}
 await page.waitForTimeout(500);
  if(process.env.INSPECT_SHOTS==='1') await page.screenshot({path:out+'/'+name+'.png',fullPage:true});
  const data=await page.evaluate(()=>({title:document.title,text:document.body.innerText,controls:[...document.querySelectorAll('input,select,textarea,button,a')].filter(n=>n.getBoundingClientRect().width>0).map(n=>({tag:n.tagName,text:(n.innerText||n.getAttribute('aria-label')||'').trim().slice(0,120),name:n.name,type:n.type,id:n.id,value:!/(password|token|key|secret)/i.test(n.name||'')&&n.type!=='hidden'&&['INPUT','TEXTAREA','SELECT'].includes(n.tagName)?n.value:undefined,href:n.getAttribute('href'),options:n.tagName==='SELECT'?[...n.options].map(x=>({text:x.text,value:x.value})):undefined})),brokenImages:[...document.images].filter(n=>n.getBoundingClientRect().width>0&&(!n.complete||!n.naturalWidth)).map(n=>n.src)}));
  const safe=JSON.stringify({route,url:page.url(),status:response?.status(),pdfs,...data},null,2).replace(/([?&](?:myft|token|key|nonce|apikey|multireqtoken)=)[^&\s"'<>]+/gi,'$1[redacted]');fs.writeFileSync(out+'/'+name+'.json',safe);
 }
 await ctx.storageState({path:R+'/browser-state.private.json'});fs.chmodSync(R+'/browser-state.private.json',0o600);
}finally{await browser.close();}
