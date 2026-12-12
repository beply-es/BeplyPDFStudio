import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {splitGuideSections,plainText,parseTable,figures} from './vendor/guide-blocks.mjs';
const B=path.dirname(fileURLToPath(import.meta.url)),file=path.join(B,'web/core-pages.json');
const pages=JSON.parse(fs.readFileSync(file,'utf8'));
const p=pages.find(p=>p.id==='documentos-correo-archivos.plantillas-herencia');
const {lead,sections}=splitGuideSections(p.content),kept=sections.filter(s=>s.kind!=='siguiente');
const withoutFigures=s=>s.replace(/<figure\b[\s\S]*?<\/figure>/gi,'');
const withoutTables=s=>s.replace(/<table\b[\s\S]*?<\/table>/gi,'');
const media=s=>figures(s).map(({src,alt,caption})=>({image:src,alt,caption}));
const body=s=>({id:/<table\b/i.test(s.html)?s.id+'-explicacion':s.id,title:s.title,html:withoutFigures(withoutTables(s.html)).trim(),figures:media(s.html)});
const next=p.guide.next;
p.guide={
 introHtml:plainText(lead)===plainText(p.description)?'':lead,
 elements:kept.filter(s=>!['resultado','campos','errores'].includes(s.kind)).map(s=>({...body(s),states:[]})).filter(s=>s.html||s.figures.length),
 referenceTables:kept.flatMap(s=>[...s.html.matchAll(/<table\b[\s\S]*?<\/table>/gi)].map((m,i)=>({id:i?s.id+'-'+(i+1):s.id,title:s.title,...parseTable(m[0])}))),
 disclosures:kept.filter(s=>s.kind==='errores').map(body),
 flow:{
  title:'Del formato al diseño final',
  intro:'Primero se elige el formato. El PDF combina sus ajustes con la base de empresa o general.',
  label:'Formato elegido y ajustes sobre la base de empresa o general',
  caption:'El formato aporta los campos que controla. Diseño, papel, colores, tipografía y contraseña permanecen en la base de empresa o en la general heredada.',
  modes:[{key:'combinacion',label:'Cómo se combina',
   docs:[{title:'Formato elegido',state:'Manual o automático'},{title:'Base',state:'Empresa o general'},{title:'PDF combinado',state:'Base más ajustes del formato'}],
   lanes:[{title:'De la base',cells:[null,{text:'Diseño, papel, colores, tipografía y contraseña'},{text:'Diseño propio o heredado'}]},{title:'Del formato',cells:[{text:'Título y ámbito; logo y texto si se configuran'},null,{text:'Visibilidad, agradecimiento y columnas; imagen de pie si se configura'}]},{title:'Comprobación',cells:[{text:'Tipo, empresa y serie'},{text:'Empresa emisora y estado Heredado'},{text:'Datos y aspecto del mismo documento'}]}]
  }]

 },next
};
fs.writeFileSync(file,JSON.stringify(pages,null,2)+'\n');
console.log('Concepto normalizado con bloques y diagrama compartidos, sin omitir texto ni tablas.');
