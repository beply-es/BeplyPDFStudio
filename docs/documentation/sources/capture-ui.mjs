// Capturas Fase A core-plantillas-pdf. Uso: node capture-ui.mjs <plan.json> [shot1,shot2,...]
// Salidas en <R>/shots-raw/: <name>.png + <name>.json (cajas CSS px), <name>.pdf si hay accion pdf.
import fs from 'node:fs';
import crypto from 'node:crypto';
import path from 'node:path';
import {admitNativePdf,assertNativePdfFields,verifyNativePdfResponse,isolatedNativeFetchOptions,nativePdfFulfillHeaders} from '/home/ubuntu/.cache/beply-doc-pipeline-3.5.2/toolkit/record/pdf-request.mjs';
import {enableImageFaviconRouting} from '/home/ubuntu/.cache/beply-doc-pipeline-3.5.2/toolkit/record/favicon-routing.mjs';
import {chromium} from '/home/ubuntu/.cache/beply-doc-pipeline-3.5.2/toolkit/node_modules/playwright/index.mjs';
const R='/home/ubuntu/beply-docs-mod-20261209/core-plantillas-pdf';
const RAW=R+'/shots-raw'; fs.mkdirSync(RAW,{recursive:true});
const cred=JSON.parse(fs.readFileSync(R+'/credentials.json')); const u=cred.users.Natalia;
const plan=JSON.parse(fs.readFileSync(path.resolve(process.argv[2]||'shots-plan.json'),'utf8'));
const only=process.argv[3]?new Set(process.argv[3].split(',')):null;
enableImageFaviconRouting();
const browser=await chromium.launch({headless:true,executablePath:'/home/ubuntu/.cache/ms-playwright/chromium-1208/chrome-linux/chrome',args:['--no-sandbox','--disable-dev-shm-usage','--lang=es-ES','--host-resolver-rules=MAP empresa.beply.es 127.0.0.1']});
const results=[];
async function makeCtx(mobile){
 const ctx=await browser.newContext({locale:'es-ES',timezoneId:'Europe/Madrid',viewport:mobile?{width:390,height:844}:{width:1600,height:900},deviceScaleFactor:2,isMobile:!!mobile,hasTouch:!!mobile});
 ctx.addInitScript(()=>{try{localStorage.setItem('beply.keepSession','1')}catch{}});
 const state={pdfs:[],pendingPost:null,nativePdfError:null,currentPdfName:null};
 ctx.on('request',()=>{});
 await ctx.route('**/*',async route=>{
  const req=route.request(); const uu=new URL(req.url()); const body=req.postData()||'';
  const post=req.method()==='POST'&&state.pendingPost&&uu.pathname===state.pendingPost.path&&new URLSearchParams(body).get('action')==='export'&&new URLSearchParams(body).get('option')==='PDF';
  const get=req.method()==='GET'&&uu.searchParams.get('action')==='export'&&uu.searchParams.get('option')==='PDF';
  if(uu.hostname==='empresa.beply.es'&&(get||post)){
   let response;
   try{
    if(post){admitNativePdf({url:req.url(),method:req.method(),contentType:req.headers()['content-type'],body,origin:'http://empresa.beply.es:18502',path:state.pendingPost.path,expectedMethod:'POST',readOnlyPostExports:[{path:state.pendingPost.path,action:'export'}]});assertNativePdfFields(state.pendingPost.fields,body);}
    response=await route.fetch(isolatedNativeFetchOptions({runtimeUrl:'http://127.0.0.1:18502',requestUrl:req.url(),headers:await req.allHeaders()}));
   }catch(e){state.nativePdfError=String(e).split('Call log:')[0].trim(); await route.abort().catch(()=>{}); return;}
   if((response.headers()['content-type']||'').includes('application/pdf')){
    const bytes=await response.body(); verifyNativePdfResponse({status:response.status(),contentType:response.headers()['content-type'],bytes});
    const sha256=crypto.createHash('sha256').update(bytes).digest('hex');
    const file=(state.currentPdfName||'pdf')+'.pdf'; fs.writeFileSync(RAW+'/'+file,bytes);
    state.pdfs.push({file,sha256,bytes:bytes.length});
    await route.fulfill({response,headers:nativePdfFulfillHeaders(response.headers(),bytes),body:bytes}); return;
   }
   await route.fulfill({response}); return;
  }
  await route.continue();
 });
 const page=await ctx.newPage(); page.setDefaultTimeout(25000);
 await page.goto('http://empresa.beply.es:18502/login');
 await page.locator('[name=fsNick]:visible').fill(typeof u==='string'?'Natalia':u.user);
 await page.locator('[name=fsPassword]:visible').fill(typeof u==='string'?u:u.password);
 await Promise.all([page.waitForURL(x=>!x.pathname.toLowerCase().includes('login')),page.locator('button[type=submit]:visible').first().click()]);
 return {ctx,page,state};
}
// Contexto por toma: la sesión única de FacturaScripts expulsa a la anterior,
// así que cada toma abre y cierra su contexto con su propio login.
async function rectOf(page,shot,key){
 const sel=key==='crop'?shot.cropSel:shot.redSel;
 const fn=key==='crop'?shot.cropFn:shot.redFn;
 if(fn) return await page.evaluate(`(${fn})()`);
 if(!sel) return null;
 return await page.evaluate((s)=>{const el=document.querySelector(s); if(!el) return null; const r=el.getBoundingClientRect(); return {x:r.x,y:r.y,width:r.width,height:r.height};},sel);
}
async function runActions(page,state,actions,pdfName){
 for(const a of actions||[]){
  if(a.do==='goto'){await page.goto('http://empresa.beply.es:18502/'+a.route,{waitUntil:'networkidle'}); continue;}
  if(a.do==='press'){await page.keyboard.press(a.key); await page.waitForTimeout(250); continue;}
  const l=page.locator(a.sel).first();
  if(a.optional&&!(await l.isVisible().catch(()=>false))) continue;
  if(a.do==='click'){await l.click(); }
  else if(a.do==='pdf'){
   const before=state.pdfs.length; state.currentPdfName=pdfName; state.nativePdfError=null;
   state.pendingPost=await l.evaluate((n,a)=>{const f=a.form?document.querySelector(a.form):(n.form||n.closest('form')); if(!f||f.method.toUpperCase()!=='POST')return null; const fields=[...new FormData(f)].map(([k,v])=>[k,String(v)]); if(a.nativeAppend)for(const[k,v]of Object.entries(a.nativeAppend)){if(fields.some(x=>x[0]===k))throw Error('Append field already exists'); fields.push([k,v]);} return {path:new URL(f.getAttribute('action')||location.href,document.baseURI).pathname,fields};},a);
   await l.click();
   for(let n=0;n<160&&state.pdfs.length===before&&!state.nativePdfError;n++) await page.waitForTimeout(250);
   if(state.nativePdfError) throw new Error(state.nativePdfError);
   if(state.pdfs.length===before) throw new Error('No se recibio el PDF nativo.');
  }
  else if(a.do==='select') await l.selectOption(a.value);
  else if(a.do==='fill') await l.fill(a.value);
  else if(a.do==='fillPrivate'){if(!a.file.endsWith('.private'))throw Error('Private fixture required'); await l.fill(fs.readFileSync(path.join(R,path.basename(a.file)),'utf8').trim());}
  else if(a.do==='check') await l.setChecked(a.value);
  else throw new Error('Accion no admitida: '+a.do);
  await page.waitForTimeout(350);
  await page.waitForLoadState('networkidle').catch(()=>{});
 }
}
for(const shot of plan){
 if(only&&!only.has(shot.name)) continue;
 const env=await makeCtx(!!shot.mobile);
 const {page,state}=env;
 try{
  if(shot.pdfviewer){
   const p2=await env.ctx.newPage();
   await p2.goto('file://'+RAW+'/'+shot.pdfviewer,{waitUntil:'load'}).catch(e=>{});
   await p2.waitForTimeout(2500);
   await p2.screenshot({path:RAW+'/'+shot.name+'.png'});
   const txt=await p2.locator('body').innerText().catch(()=>'');
   fs.writeFileSync(RAW+'/'+shot.name+'.json',JSON.stringify({name:shot.name,pdfviewer:shot.pdfviewer,boxes:{crop:null,red0:null},pad:14,brokenImages:[],url:p2.url(),viewerText:txt.slice(0,800)},null,2));
   await p2.close();
   results.push({name:shot.name,status:'ok-pdfviewer'});
   continue;
  }
  if(shot.route) await page.goto('http://empresa.beply.es:18502/'+shot.route,{waitUntil:'networkidle'});
  if(/login/i.test(page.url())){
   const uu=cred.users.Natalia;
   await page.locator('[name=fsNick]:visible').fill(typeof uu==='string'?'Natalia':uu.user).catch(()=>{});
   await page.locator('[name=fsPassword]:visible').fill(typeof uu==='string'?uu:uu.password).catch(()=>{});
   await Promise.all([page.waitForURL(x=>!x.pathname.toLowerCase().includes('login'),{timeout:15000}).catch(()=>{}),page.locator('button[type=submit]:visible').first().click().catch(()=>{})]);
   if(shot.route&&!/login/i.test(page.url())) await page.goto('http://empresa.beply.es:18502/'+shot.route,{waitUntil:'networkidle'});
  }
  await runActions(page,state,shot.actions,shot.name);
  await page.waitForTimeout(shot.waitMs||600);
  await page.waitForFunction(()=>!window.jQuery||window.jQuery.active===0,null,{timeout:8000}).catch(()=>{});
  const broken=await page.evaluate(()=>[...document.images].filter(i=>i.getBoundingClientRect().width>0&&!(i.complete&&i.naturalWidth>0)).map(i=>i.src));
  if(shot.full){ await page.evaluate(()=>window.scrollTo(0,0)); await page.waitForTimeout(300); }
  else if(shot.cropSel&&!shot.fixed){ await page.locator(shot.cropSel).first().scrollIntoViewIfNeeded().catch(()=>{}); await page.evaluate((s)=>{document.querySelector(s)?.scrollIntoView({block:'start'});},shot.cropSel); await page.waitForTimeout(400); }
  if(shot.scrollFn){ await page.evaluate(`(${shot.scrollFn})()`).catch(()=>{}); await page.waitForTimeout(700); }
  await page.evaluate(()=>{ try{document.activeElement?.blur()}catch{}; document.querySelectorAll('textarea,input').forEach(e=>e.setAttribute('spellcheck','false')); }).catch(()=>{});
  const boxes={crop:await rectOf(page,shot,'crop'),red0:await rectOf(page,shot,'red')};
  await page.screenshot({path:RAW+'/'+shot.name+'.png',fullPage:!!shot.full});
  fs.writeFileSync(RAW+'/'+shot.name+'.json',JSON.stringify({name:shot.name,full:!!shot.full,mobile:!!shot.mobile,boxes,pad:shot.pad||14,brokenImages:broken,url:page.url(),title:await page.title()},null,2));
  if(broken.length) throw new Error('Imagenes rotas: '+broken.join(','));
  if(shot.cropSel&&!boxes.crop) throw new Error('Crop no encontrado: '+shot.cropSel);
  if(shot.redSel&&!boxes.red0) throw new Error('Red no encontrado: '+shot.redSel);
  if(shot.cropFn&&!boxes.crop) throw new Error('cropFn sin resultado');
  if(shot.redFn&&!boxes.red0) throw new Error('redFn sin resultado');
  results.push({name:shot.name,status:'ok',boxes});
 }catch(e){
  results.push({name:shot.name,status:'FAIL',error:String(e).split('Call log:')[0].slice(0,400)});
  try{ await page.screenshot({path:RAW+'/'+shot.name+'-FAIL.png',fullPage:true}); }catch{}
 }
 try{ await env.ctx.close(); }catch{}
 console.log(JSON.stringify(results[results.length-1]));
}
fs.writeFileSync(RAW+'/results.json',JSON.stringify(results,null,2));
await browser.close();
console.log('DONE',results.filter(r=>r.status.startsWith('ok')).length+'/'+results.length);
