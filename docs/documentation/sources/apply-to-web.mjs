#!/usr/bin/env node
// Aplica la ayuda de Plantillas PDF (core + suite) sobre un worktree de beply-web
// desde origin/main. Quirúrgico e idempotente por clave (baseline.json).
// FASE A (regla 26): sin vídeos nuevos; las guías Tarea/Concepto quedan con
// missingVideo:true y sin registro de vídeo (el texto nuevo no tiene vídeo
// validado). Las capturas de paso se hornean en el contenido (runner del repo)
// y se registran en core-help-step-captures para regenerarlas igual.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {isDeepStrictEqual as equal} from 'node:util';
const B = path.dirname(fileURLToPath(import.meta.url));
const ix = process.argv.indexOf('--worktree');
if (ix < 0 || !process.argv[ix + 1]) throw new Error('Uso: node apply-to-web.mjs --worktree <wt> [--allow-draft]');
const draft = process.argv.includes('--allow-draft');
if (!draft && (!fs.existsSync(path.join(B, 'READY')) || !fs.existsSync(path.join(B, 'review-PASS.md')))) throw new Error('Bundle NO READY: faltan capturas y revisión independiente. --allow-draft solo para probar en un worktree desechable.');
if (!draft && !/^PASS$/m.test(fs.readFileSync(path.join(B, 'review-PASS.md'), 'utf8'))) throw new Error('Falta PASS literal de la revisión independiente.');
const W = fs.realpathSync(process.argv[ix + 1]);
if (!draft) {
  const loader = fs.readFileSync(path.join(W, 'src/content.config.ts'), 'utf8');
  if (!/\[\s*['"]plugin-help-plantillas-pdf\.json['"]\s*,\s*['"]BeplyPDFStudio['"]/.test(loader)) throw new Error('Falta el cableado del PR #472: el cargador debe aceptar BeplyPDFStudio antes de aplicar la entrega. No se ha escrito ningún fichero.');
}
const {applyTemplate, addStepCaptures} = await import(pathToFileURL(path.join(W, 'scripts/core-help-apply-templates.mjs')).href);
const {splitGuideSections, plainText, figures: gbFigures, parseTable} = await import(pathToFileURL(path.join(W, 'src/lib/help/guide-blocks.mjs')).href);
// Réplica de concept()/nextCards() de scripts/build-core-help-guides.mjs para la
// única guía Concepto nueva (herencia): el generador la produciría igual tras
// registrar su id en CONCEPTS (parche más abajo).
const withoutFigures = h => String(h).replace(/<figure\b[\s\S]*?<\/figure>/gi, '');
const withoutTables = h => String(h).replace(/<table\b[\s\S]*?<\/table>/gi, '');
const mediaFigures = h => gbFigures(h).map(({src, alt, caption}) => ({image: src, alt, caption}));
const tableSectionsOf = sections => sections.flatMap(section => [...section.html.matchAll(/<table\b[\s\S]*?<\/table>/gi)].map((match, i) => ({id: i ? `${section.id}-${i + 1}` : section.id, title: section.title, ...parseTable(match[0])})));
const disclosureSection = sec => sec.kind === 'errores' || ['permisos', 'que-necesitas', 'regla'].includes(sec.id) || /^Si sigue|^Si el bloqueo/i.test(sec.title);
const sectionBody = sec => ({id: /<table\b/i.test(sec.html) ? `${sec.id}-explicacion` : sec.id, title: sec.title, html: withoutFigures(withoutTables(sec.html)).trim(), figures: mediaFigures(sec.html)});
function nextCardsOf(page, corePages) {
  const following = splitGuideSections(page.content).sections.filter(x => x.kind === 'siguiente').map(x => x.html).join('');
  const links = [...following.matchAll(/<a\b[^>]*href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/gi)].map(m => ({href: m[1], title: plainText(m[2]), description: ''}));
  const seen = new Set(links.map(l => l.href));
  for (const related of corePages.filter(x => x.area === page.area && x.id !== page.id && x.slug !== 'inicio')) {
    const href = `/help/programa/${related.area}/${related.slug}/`;
    if (!seen.has(href)) { links.push({href, title: related.title, description: related.description}); seen.add(href); }
    if (links.length >= 2) break;
  }
  return links.slice(0, 2);
}
function conceptGuideOf(page, corePages) {
  const {lead, sections} = splitGuideSections(page.content);
  const kept = sections.filter(x => x.kind !== 'siguiente');
  const result = kept.find(x => x.kind === 'resultado');
  const guide = {
    introHtml: plainText(lead) === plainText(page.description) ? '' : lead,
    elements: kept.filter(x => !['resultado', 'campos'].includes(x.kind) && !disclosureSection(x))
      .map(x => ({...sectionBody(x), id: /<table\b/i.test(x.html) ? `${x.id}-explicacion` : x.id, states: []}))
      .filter(x => x.html || x.figures.length),
    referenceTables: tableSectionsOf(kept),
    disclosures: kept.filter(disclosureSection).map(sectionBody),
    ...(result ? {check: plainText(result.html), checkHtml: withoutFigures(result.html), checkFigures: mediaFigures(result.html)} : {}),
    next: nextCardsOf(page, corePages),
  };
  // Sin claves undefined: la igualdad profunda debe coincidir tras escribir el JSON.
  return JSON.parse(JSON.stringify(guide));
}
const read = f => JSON.parse(fs.readFileSync(path.join(W, f), 'utf8'));
const own = f => JSON.parse(fs.readFileSync(path.join(B, f), 'utf8'));
const baseline = own('baseline.json').files;
const overlay = own('web/captures-overlay.json');
const SUITE_IDS = new Set(['-977000', '-977001', '-977002', '-977003', '-977004', '-977005']);
const CORE_TAREA = ['documentos-correo-archivos.disenar-plantilla-pdf', 'documentos-correo-archivos.formatos-impresion', 'documentos-correo-archivos.pdf', 'documentos-correo-archivos.pdf-adjuntos', 'documentos-correo-archivos.pdf-proteger', 'informes-tableros.exportar-informe-pdf'];
const esc = t => String(t).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const figHtml = f => `<figure><img src="/help-media/${f.path}" alt="${esc(f.alt)}" loading="lazy"><figcaption>${esc(f.caption)}</figcaption></figure>`;
// Inserciones por sección (Concepto/Recorrido/Texto enriquecido): figuras al final
// de la sección del heading indicado, idempotentes por ruta.
function insertEmbeds(page, embeds) {
  let content = page.content;
  for (const e of embeds.filter(x => String(x.pageId) === String(page.id))) {
    const figs = e.figures.filter(f => !content.includes(`/help-media/${f.path}`));
    if (!figs.length) continue;
    const headRe = new RegExp(`<h[23] id="${e.afterHeadingId}"`);
    const m = content.match(headRe);
    if (!m) throw new Error(`Heading no encontrado: ${page.id} #${e.afterHeadingId}`);
    const after = m.index;
    const next = content.indexOf('<h2', after + 4);
    const at = next < 0 ? content.length : next;
    content = content.slice(0, at) + figs.map(figHtml).join('') + content.slice(at);
  }
  return {...page, content};
}
function countImages(pageId) {
  let n = 0;
  for (const f of Object.values(overlay.guides[pageId] || {})) n += 1 + (f.additional?.length || 0);
  for (const e of overlay.embeds.filter(x => x.pageId === pageId)) n += e.figures.length;
  return n;
}
const pending = new Map();
const put = (f, x) => pending.set(f, JSON.stringify(x, null, 2) + '\n');
const conflict = (file, key, current, wanted) => {
  const previous = key === null ? baseline[file] : baseline[file]?.[key];
  const alternate = file === 'src/data/plugin-help-plantillas-pdf.json' ? {...previous, plugin: 'BeplyPDFStudio'} : undefined;
  if (!equal(current, previous) && !equal(current, wanted) && !(alternate && equal(current, alternate))) throw new Error(`Conflicto editorial: ${file} ${key || ''}. Comparar revisión CMS y repo antes de sobrescribir.`);
};
const rawPages = own('web/core-pages.json'), rawSuite = own('web/plugin-help-plantillas-pdf.json');
// Validación de ámbito de medios/capturas.
for (const key of Object.keys(overlay.files)) {
  if (!/^core-plantillas-pdf\/[^/]+-[a-f0-9]{12}\.webp$/.test(key)) throw new Error('Medio fuera de ámbito: ' + key);
}
const sid = p => String(p.id);
const allIds = new Set([...rawPages.map(p => p.id), ...rawSuite.pages.map(p => p.id)].map(String));
const touchedRoutes = new Set();
for (const gid of Object.keys(overlay.guides)) if (!allIds.has(gid)) throw new Error('Capturas fuera de ámbito: ' + gid);
for (const e of overlay.embeds) if (!allIds.has(String(e.pageId))) throw new Error('Inserción fuera de ámbito: ' + e.pageId);
// Cada figura declarada debe tener medio.
for (const figs of Object.values(overlay.guides)) for (const f of Object.values(figs)) for (const x of [f, ...(f.additional || [])]) if (!overlay.files[x.path]) throw new Error('Captura sin medio declarado: ' + x.path);
for (const e of overlay.embeds) for (const f of e.figures) if (!overlay.files[f.path]) throw new Error('Inserción sin medio declarado: ' + f.path);
// Páginas producidas (con inserciones por sección) y finales (con plantilla).
const guidesNow = read('src/data/core-help-guides.json').guides;
const produced = new Map(rawPages.map(p => [sid(p), insertEmbeds(p, overlay.embeds)]));
const finals = new Map();
for (const p of rawPages) {
  const template = guidesNow[p.id]?.template || p.template || (CORE_TAREA.includes(p.id) ? 'tarea' : 'concepto');
  const withCaps = {...produced.get(sid(p)), content: addStepCaptures(produced.get(sid(p)), overlay.guides[sid(p)], {})};
  const out = applyTemplate(withCaps, template);
  let content = out.content;
  for (const [a, b] of out.renamed) content = content.replaceAll('href="#' + a + '"', 'href="#' + b + '"');
  finals.set(sid(p), {...produced.get(sid(p)), content});
}
const suiteProduced = rawSuite.pages.map(p => {
  let pg = insertEmbeds(p, overlay.embeds);
  if (overlay.guides[sid(p)]) pg = {...pg, content: addStepCaptures(pg, overlay.guides[sid(p)], {})};
  return pg;
});
const routeOf = p => p.path.replace(/^programa-facturacion\//, 'programa/');
const templateOf = p => sid(p).startsWith('-') ? p.template : (guidesNow[sid(p)]?.template || p.template || (CORE_TAREA.includes(sid(p)) ? 'tarea' : 'concepto'));
// Conflictos antes de escribir (páginas).
const core = read('src/data/core-help.json');
for (const p of rawPages) {
  const at = core.pages.findIndex(x => x.id === p.id);
  conflict('src/data/core-help.json', p.id, at < 0 ? undefined : core.pages[at], finals.get(sid(p)));
}
const suiteFile = 'src/data/plugin-help-plantillas-pdf.json';
const suiteWanted = {...rawSuite, pages: suiteProduced};
conflict(suiteFile, null, read(suiteFile), suiteWanted);
// Manifiesto de medios.
const mediaFile = 'src/data/help-media-manifest.json', manifest = read(mediaFile);
for (const [key, value] of Object.entries(overlay.files)) {
  const prev = manifest.files[key];
  if (prev && (prev.sha256 !== value.sha256 || prev.bytes !== value.bytes)) throw new Error('Objeto inmutable en conflicto: ' + key);
  conflict(mediaFile, key, prev, value);
  manifest.files[key] = {...prev, ...value};
}
put(mediaFile, manifest);
// Capturas por paso (solo guías core Tarea: el runner las reinserta tras regenerar).
const captureFile = 'src/data/core-help-step-captures.json', captures = read(captureFile);
for (const id of CORE_TAREA) {
  conflict(captureFile, id, captures.guides[id], overlay.guides[id]);
  captures.guides[id] = overlay.guides[id];
}
captures.media = captures.media || [];
for (const [keyRow, row] of Object.entries(overlay.files)) {
  const at = captures.media.findIndex(x => x.path === keyRow);
  const entry = {path: keyRow, source: 'core-plantillas-pdf', sha256: row.sha256, bytes: row.bytes};
  if (at >= 0) captures.media[at] = entry; else captures.media.push(entry);
}
put(captureFile, captures);
// Páginas core finales + extra producido.
for (const p of rawPages) {
  const fin = finals.get(sid(p));
  const at = core.pages.findIndex(x => x.id === p.id);
  if (at < 0) core.pages.push(fin); else core.pages[at] = fin;
  const group = core.areas.find(a => a.id === p.area)?.groups.find(g => g.title === p.group);
  if (!group) throw new Error('Grupo inexistente: ' + p.id + ' / ' + p.group);
  if (!group.pageIds.includes(p.id)) group.pageIds.push(p.id);
  core.withheld = (core.withheld || []).filter(x => x.id !== p.id);
}
core.media = core.media || [];
for (const [keyRow, row] of Object.entries(overlay.files)) {
  const at = core.media.findIndex(x => x.path === keyRow);
  const entry = {path: keyRow, source: 'core-plantillas-pdf', sha256: row.sha256, bytes: row.bytes};
  if (at >= 0) core.media[at] = entry; else core.media.push(entry);
}
put('src/data/core-help.json', core);
put('src/data/core-help-extra/plantillas-pdf.json', {schema: 1, plugin: 'BeplyPDFStudio', source: 'beply-es/BeplyPDFStudio docs/documentation', sourceRepository: 'beply-es/BeplyPDFStudio', releaseTag: 'v6.9', version: '6.9', themeVersion: '8.6', pages: rawPages.map(p => produced.get(sid(p)))});
put(suiteFile, suiteWanted);
// Guías (plantilla).
const guidesFile = 'src/data/core-help-guides.json', guides = read(guidesFile);
for (const p of rawPages) {
  const wanted = {...guides.guides[p.id], template: templateOf(p), ...(p.guide ? {guide: p.guide} : {})};
  if (templateOf(p) === 'concepto') wanted.guide = conceptGuideOf(finals.get(sid(p)), core.pages); // generada desde el contenido final (la escrita en la suite no lleva las figuras)
  conflict(guidesFile, p.id, guides.guides[p.id], wanted);
  guides.guides[p.id] = wanted;
}
put(guidesFile, guides);
// Vídeos: el texto nuevo no tiene vídeo validado; se retira el registro de
// Tarea/Concepto (los MP4 candidatos quedan en RustFS, sin anunciar).
const videosFile = 'src/data/help-videos.json', videos = read(videosFile);
for (const p of [...rawPages, ...rawSuite.pages]) {
  const template = templateOf(p), route = routeOf(p);
  if (['tarea', 'concepto'].includes(template)) { delete videos[route]; touchedRoutes.add(route); }
}
for (const route of touchedRoutes) conflict(videosFile, route, read(videosFile)[route], undefined);
put(videosFile, videos);
// Registro de guías.
const registryFile = 'src/data/help-guide-registry.json', registry = read(registryFile);
for (const p of [...rawPages, ...rawSuite.pages]) {
  const key = routeOf(p), template = templateOf(p);
  const previous = baseline[registryFile][key] || {};
  const entry = {
    ...previous,
    family: p.area ? 'core' : 'docs:plantillas-pdf',
    title: p.title,
    status: 'vigente',
    template,
    fictionalExamples: true,
    version: '6.9',
    releaseTag: 'v6.9',
    verifiedAt: '2026-12-14',
    verificationBasis: 'Recorrido funcional en entorno propio (FacturaScripts 2025.71, BeplyPDFStudio v6.9, BeplyTheme 8.6) el 2026-12-14; textos contrastados con el tag v6.9 y revisión independiente de textos y capturas.',
    captures: countImages(sid(p)) > 0
      ? {decision: 'required', images: countImages(sid(p))}
      : {decision: 'required', images: 0, reason: 'Guía de orientación o consulta sin capturas propias: enlaza las guías prácticas del módulo.'},
    pending: ['tarea', 'concepto'].includes(template) ? 'Vídeo pendiente (FASE B, regla 26); la publicación la ejecuta el orquestador.' : undefined,
  };
  if (entry.pending === undefined) delete entry.pending;
  if (['tarea', 'concepto'].includes(template)) entry.missingVideo = true; else delete entry.missingVideo;
  conflict(registryFile, key, registry.guides[key], entry);
  registry.guides[key] = entry;
}
put(registryFile, registry);
// Contadores centrales que cambian por esta entrega (delta exacto e idempotente
// con marca BEP-3879; main puede haber avanzado desde la base):
// +4 páginas core (entran 4 guías de Plantillas PDF) y +1 Concepto/Problemas
// (herencia). Se suma sobre el valor vigente del assert, no sobre un fijo.
function bumpDelta(rel, regex, delta, label) {
  const pp = path.join(W, rel);
  let text = pending.get(rel) ?? fs.readFileSync(pp, 'utf8');
  if (text.includes('BEP-3879')) { console.log(`Contador ${label}: ya ajustado (BEP-3879)`); return; }
  const m = text.match(regex);
  if (!m) throw new Error(`Contador no encontrado (${label}) en ${rel}; revisar ancla antes de aplicar`);
  const next = Number(m[1]) + delta;
  text = text.replace(regex, (mm, n1) => mm.replace(n1, String(next)));
  pending.set(rel, text);
  console.log(`Contador ${label}: ${m[1]} → ${next} en ${rel}.`);
}
bumpDelta('scripts/test-core-help.mjs', /pages\.length, (\d+)\)/, 4, 'test-core-help páginas');
bumpDelta('scripts/test-core-help.mjs', /: (\d+) guides in 11 areas/, 4, 'test-core-help nombre');
bumpDelta('scripts/test-help-guide-blocks.mjs', /selected\.length, (\d+)\)/, 1, 'guide-blocks Concepto/Problemas');
for (const rel of ['scripts/test-core-help.mjs', 'scripts/test-help-guide-blocks.mjs']) {
  const pp = path.join(W, rel);
  const text = pending.get(rel) ?? fs.readFileSync(pp, 'utf8');
  if (!text.includes('BEP-3879')) pending.set(rel, `// BEP-3879 Fase A Plantillas PDF: contadores ajustados por esta entrega.\n` + text);
}
// El test del diseñador describía la guía anterior (5 pasos). La guía vigente
// (revisada r8) tiene 7 pasos: se reescribe el test conservando su intención
// (las figuras de addStepCaptures cierran su paso; la publicada conserva las suyas).
{
  const rel = 'scripts/test-help-guide-blocks.mjs';
  const pp = path.join(W, rel);
  let text = pending.get(rel) ?? fs.readFileSync(pp, 'utf8');
  if (!text.includes('el diseñador conserva sus siete pasos')) {
    const start = text.indexOf("test('el diseñador conserva sus cinco pasos");
    if (start < 0) throw new Error('Test del diseñador no encontrado; revisar ancla antes de aplicar');
    const end = text.indexOf("\n})\n", start);
    if (end < 0) throw new Error('Fin del test del diseñador no encontrado');
    const block = `test('el diseñador conserva sus siete pasos y las figuras al final de cada paso', () => {
  const source = page('documentos-correo-archivos', 'disenar-plantilla-pdf')
  const capture = { path: 'core/pasos/prueba/disenador.webp', alt: 'Editor', caption: 'Pestañas del editor' }
  const content = addStepCaptures(source, { 4: capture, 6: { ...capture, path: 'core/pasos/prueba/guardar.webp' } }, {})
  const steps = guideBlocks(content).stepItems
  assert.equal(steps.length, 7)
  assert.match(steps[3], /disenador[.]webp/)
  assert.match(steps[5], /guardar[.]webp/)
  assert.ok(steps[3].trim().endsWith('</figure>'), 'la figura de prueba cierra el paso 4')
  assert.ok(steps[5].trim().endsWith('</figure>'), 'la figura de prueba cierra el paso 6')
  const publishedStep = guideBlocks(source.content).stepItems[3]
  assert.equal((publishedStep.match(/<figure>/g) ?? []).length, 2)
})`;
    text = text.slice(0, start) + block + text.slice(end + 3);
    pending.set(rel, text);
    console.log('Test del diseñador actualizado a la guía vigente (7 pasos).');
  }
}
// Registrar herencia como Concepto en el generador (si se regenera, no vuelve a Tarea).
{
  const rel = 'scripts/build-core-help-guides.mjs';
  const pp = path.join(W, rel);
  let text = fs.readFileSync(pp, 'utf8');
  const id = 'documentos-correo-archivos.plantillas-herencia';
  if (!text.includes(id)) {
    const anchor = "const CONCEPTS = new Set([\n";
    if (!text.includes(anchor)) throw new Error('CONCEPTS no encontrado en build-core-help-guides.mjs');
    text = text.replace(anchor, anchor + `  '${id}',\n`);
    pending.set(rel, text);
    console.log('Generador: herencia registrada como Concepto.');
  }
}
// Batería de búsqueda: la guía de contraseña del PDF es relevante para
// «contraseña olvidda» y debe poder aparecer en el top 3.
{
  const rel = 'src/data/help-search-acceptance.json';
  const data = read(rel);
  const cases = data.cases || data.battery?.cases || [];
  const found = cases.find(c => c.query === 'contraseña olvidda');
  if (!found) throw new Error('Caso de batería «contraseña olvidda» no encontrado');
  const url = '/help/programa/documentos-correo-archivos/pdf-proteger/';
  if (!found.expect.includes(url)) { found.expect.push(url); put(rel, data); console.log('Batería de búsqueda: pdf-proteger añadida a «contraseña olvidda».'); }
}
// Escribir solo tras validar todo.
for (const [f, s] of pending) { const pp = path.join(W, f); fs.mkdirSync(path.dirname(pp), {recursive: true}); fs.writeFileSync(pp, s); }
const nCaps = Object.values(overlay.files).length;
console.log(`Aplicadas ${rawPages.length} claves core y ${rawSuite.pages.length} complementarias; ${nCaps} capturas Fase A; missingVideo en Tarea/Concepto${draft ? '; BORRADOR, no publicar' : ''}.`);
