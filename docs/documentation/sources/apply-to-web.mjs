#!/usr/bin/env node
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {isDeepStrictEqual as equal} from 'node:util';
const B=path.dirname(fileURLToPath(import.meta.url));
const ix=process.argv.indexOf('--worktree');
if(ix<0||!process.argv[ix+1])throw new Error('Uso: node apply-to-web.mjs --worktree <wt> [--allow-draft]');
const draft=process.argv.includes('--allow-draft');
if(!draft&&(!fs.existsSync(path.join(B,'READY'))||!fs.existsSync(path.join(B,'review-PASS.md'))))throw new Error('Bundle NO READY: faltan medios y revisión independiente. --allow-draft solo para probar en un worktree desechable.');
if(!draft&&!/^PASS$/m.test(fs.readFileSync(path.join(B,'review-PASS.md'),'utf8')))throw new Error('Falta PASS literal de la revisión independiente.');
const W=fs.realpathSync(process.argv[ix+1]);
if(!draft){
 const loader=fs.readFileSync(path.join(W,'src/content.config.ts'),'utf8');
 if(!/\[\s*['"]plugin-help-plantillas-pdf\.json['"]\s*,\s*['"]BeplyPDFStudio['"]/.test(loader))throw new Error('Falta el cableado del PR #472: el cargador debe aceptar BeplyPDFStudio antes de aplicar la entrega. No se ha escrito ningún fichero.');
}
const read=f=>JSON.parse(fs.readFileSync(path.join(W,f),'utf8'));
const own=f=>JSON.parse(fs.readFileSync(path.join(B,f),'utf8'));
const baseline=own('baseline.json').files;
const pending=new Map();
const put=(f,x)=>pending.set(f,JSON.stringify(x,null,2)+'\n');
const conflict=(file,key,current,wanted)=>{
 const previous=key===null?baseline[file]:baseline[file]?.[key];
 const alternate=file==='src/data/plugin-help-plantillas-pdf.json'?{...previous,plugin:'BeplyPDFStudio'}:undefined;
 if(!equal(current,previous)&&!equal(current,wanted)&&!(alternate&&equal(current,alternate)))throw new Error(`Conflicto editorial: ${file} ${key||''}. Comparar revisión CMS y repo antes de sobrescribir.`);
};
const pages=own('web/core-pages.json'),suite=own('web/plugin-help-plantillas-pdf.json');
const overlay=fs.existsSync(path.join(B,'web/overlays.json'))?own('web/overlays.json'):{};
const allowedIds=new Set(pages.map(p=>p.id)),allowedRoutes=new Set([...pages,...suite.pages].map(p=>p.path.replace(/^programa-facturacion\//,'programa/')));
for(const group of ['videos','registry'])for(const key of Object.keys(overlay[group]||{}))if(!allowedRoutes.has(key))throw new Error('Clave fuera de ámbito: '+group+' '+key);
for(const group of ['captures','menus'])for(const key of Object.keys(overlay[group]||{}))if(!allowedIds.has(key))throw new Error('Clave fuera de ámbito: '+group+' '+key);
for(const key of Object.keys(overlay.media||{}))if(!/^core-plantillas-pdf\/[^/]+-[a-f0-9]{12}\.(?:mp4|vtt|webp|png)$/.test(key))throw new Error('Medio fuera de ámbito: '+key);
const videoFile='src/data/help-videos.json',videos=read(videoFile);
for(const[key,value]of Object.entries(overlay.videos||{})){conflict(videoFile,key,videos[key],value);videos[key]=value;}
if(Object.keys(overlay.videos||{}).length)put(videoFile,videos);
const mediaFile='src/data/help-media-manifest.json',manifest=read(mediaFile);
for(const[key,value]of Object.entries(overlay.media||{})){conflict(mediaFile,key,manifest.files[key],value);manifest.files[key]=value;}
if(Object.keys(overlay.media||{}).length)put(mediaFile,manifest);
const captureFile='src/data/core-help-step-captures.json',captures=read(captureFile);
for(const[key,value]of Object.entries(overlay.captures||{})){conflict(captureFile,key,captures.guides[key],value);captures.guides[key]=value;}
if(Object.keys(overlay.captures||{}).length)put(captureFile,captures);

const coreFile='src/data/core-help.json',core=read(coreFile);
for(const page of pages){
 const at=core.pages.findIndex(p=>p.id===page.id);
 conflict(coreFile,page.id,at<0?undefined:core.pages[at],page);
 const group=core.areas.find(a=>a.id===page.area)?.groups.find(g=>g.title===page.group);
 if(!group)throw new Error('Grupo inexistente: '+page.id+' / '+page.group);
 if(at<0)core.pages.push(page);else core.pages[at]=page;
 if(!group.pageIds.includes(page.id))group.pageIds.push(page.id);
 core.withheld=(core.withheld||[]).filter(p=>p.id!==page.id);
}
put(coreFile,core);
put('src/data/core-help-extra/plantillas-pdf.json',{schema:1,source:'BeplyPDFStudio v6.9; BEP-3879; docs/documentation',pages});
const suiteFile='src/data/plugin-help-plantillas-pdf.json';
conflict(suiteFile,null,read(suiteFile),suite);put(suiteFile,suite);
const guidesFile='src/data/core-help-guides.json',guides=read(guidesFile);
for(const p of pages){const wanted={...guides.guides[p.id],template:p.template||'tarea',...(p.guide?{guide:p.guide}:{}),...(overlay.menus?.[p.id]?{menu:overlay.menus[p.id]}:{})};conflict(guidesFile,p.id,guides.guides[p.id],wanted);guides.guides[p.id]=wanted;}
put(guidesFile,guides);
const registryFile='src/data/help-guide-registry.json',registry=read(registryFile);
for(const p of [...pages,...suite.pages]){
 const key=p.path.replace(/^programa-facturacion\//,'programa/');
 const template=p.template||'tarea';
 const previous=baseline[registryFile][key]||{};
 const entry={...previous,family:p.area?'core':'docs:plantillas-pdf',title:p.title,status:'vigente',template,fictionalExamples:true,version:'6.9',releaseTag:'v6.9',verificationBasis:'Borrador contrastado con fuentes v6.9; recorrido funcional y revisión audiovisual pendientes. No acredita entrega terminada.',captures:{decision:'required',images:0,reason:'Capturas pendientes por capacidad del servidor de grabación.'}};
 delete entry.functionalTestAt;delete entry.verifiedAt;
 Object.assign(entry,overlay.registry?.[key]||{});
 if(['tarea','concepto'].includes(template)&&!videos[key])entry.missingVideo=true;else delete entry.missingVideo;
 conflict(registryFile,key,registry.guides[key],entry);registry.guides[key]=entry;
}
put(registryFile,registry);
// Validate every conflict before the first write. Unrelated keys and media stay intact.
for(const [f,s]of pending){const p=path.join(W,f);fs.mkdirSync(path.dirname(p),{recursive:true});fs.writeFileSync(p,s);}
console.log(`Aplicadas ${pages.length} claves core y ${suite.pages.length} complementarias${draft?'; BORRADOR, no publicar':''}.`);
