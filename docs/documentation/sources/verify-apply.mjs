import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import crypto from 'node:crypto';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
const B=path.dirname(fileURLToPath(import.meta.url));
const source=process.argv[2];if(!source)throw new Error('Uso: node verify-apply.mjs <web-worktree>');
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'pdf-apply-'));
const files=['core-help.json','core-help-guides.json','help-guide-registry.json','plugin-help-plantillas-pdf.json','help-videos.json','help-media-manifest.json','core-help-step-captures.json'];
const baseline=JSON.parse(fs.readFileSync(path.join(B,'baseline.json'),'utf8'));
const root=path.join(tmp,'src/data');fs.mkdirSync(root,{recursive:true});
const read=f=>JSON.parse(fs.readFileSync(path.join(root,f),'utf8'));
const write=(f,d)=>fs.writeFileSync(path.join(root,f),JSON.stringify(d,null,2)+'\n');
const snapshot=()=>Object.fromEntries(fs.readdirSync(root,{recursive:true}).filter(f=>fs.statSync(path.join(root,f)).isFile()).map(f=>[f,crypto.createHash('sha256').update(fs.readFileSync(path.join(root,f))).digest('hex')]));
const run=()=>execFileSync(process.execPath,[path.join(B,'apply-to-web.mjs'),'--worktree',tmp,'--allow-draft'],{encoding:'utf8',stdio:['ignore','pipe','pipe']});
try{
 for(const f of files){const raw=execFileSync('git',['-C',source,'show',baseline.revision+':src/data/'+f],{maxBuffer:32*1024*1024});fs.writeFileSync(path.join(root,f),raw);}
 let core=read('core-help.json');core.unrelatedWorker={sentinel:42};write('core-help.json',core);
 run();const first=snapshot();run();assert.deepEqual(snapshot(),first);assert.deepEqual(read('core-help.json').unrelatedWorker,{sentinel:42});
 core=read('core-help.json');core.pages.find(p=>p.id==='documentos-correo-archivos.pdf').content+='<p>Corrección editorial del panel</p>';write('core-help.json',core);
 const before=snapshot();let rejected=false;try{run();}catch(e){rejected=String(e.stderr).includes('Conflicto editorial');}assert.ok(rejected);assert.deepEqual(snapshot(),before);
 const result={status:'PASS-mechanical-only',idempotent:true,unrelatedKeysPreserved:true,editorialConflictRejected:true,noWritesOnConflict:true,finalDelivery:'NOT_READY'};
 fs.writeFileSync(path.join(B,'evidence/apply-verification.json'),JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));
}finally{fs.rmSync(tmp,{recursive:true,force:true});}
