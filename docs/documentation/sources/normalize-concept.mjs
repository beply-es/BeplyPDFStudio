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
  title:'Qué estilo se utiliza al imprimir',
  intro:'Se utiliza el primer estilo activo disponible, de izquierda a derecha.',
  label:'Prioridad del estilo del formato, de empresa y general',
  caption:'Un estilo del formato tiene prioridad. Si no existe, se utiliza el de la empresa; si tampoco existe, se hereda el general.',
  modes:[{key:'prioridad',label:'Prioridad',
   docs:[{title:'Formato',state:'Primera opción'},{title:'Empresa',state:'Segunda opción'},{title:'General',state:'Si se hereda'}],
   lanes:[{title:'Se utiliza si',cells:[{text:'El formato tiene estilo activo'},{text:'No hay estilo de formato y sí de empresa'},{text:'No hay estilo de formato ni de empresa'}]},{title:'Cómo comprobarlo',cells:[{text:'Revisar el formato de la impresión'},{text:'Seleccionar la empresa y su diseño'},{text:'La empresa muestra Heredado'}]}]
  }]
 },next
};
fs.writeFileSync(file,JSON.stringify(pages,null,2)+'\n');
console.log('Concepto normalizado con bloques y diagrama compartidos, sin omitir texto ni tablas.');
