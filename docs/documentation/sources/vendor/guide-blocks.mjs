/**
 * Plantilla nueva de las guías de tarea (prototipo de rediseño, oct. 2026).
 *
 * Convierte el HTML de una guía (core-help.json, CMS o módulo) en bloques con
 * nombre: entradilla, requisitos, pasos, campos, errores, resultado, variantes
 * y siguiente paso. Los componentes de `src/components/help/guide/` pintan cada
 * bloque con su forma (tarjetas, desplegables, aviso, tabla plegada).
 *
 * Todo lo que hace este módulo se puede aplicar sin intervención a cualquier
 * guía que use los encabezados del contrato editorial (Antes de empezar,
 * Pasos, Campos, Si algo falla, Resultado / Comprueba el resultado, Siguiente
 * paso). Lo que NO sale de aquí, porque no existe en el HTML, es la captura
 * recortada de cada paso y la miniatura del menú: esas van en el fichero de
 * enriquecimiento de cada guía (src/data/help-prototype/*.json).
 *
 * Sin dependencias: expresiones regulares sobre HTML ya saneado y generado por
 * nuestras propias herramientas, igual que figures.mjs.
 */

const decode = (value) => String(value ?? '')
  .replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#39;/g, "'")
  .replace(/&lt;/g, '<').replace(/&gt;/g, '>')

/** Texto plano de un fragmento HTML, con espacios normalizados. */
export const plainText = (html) => decode(String(html ?? '').replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim()

/** Primera frase de un texto (para la descripción de una línea). */
export function firstSentence(text, max = 180) {
  const value = plainText(text)
  const match = value.match(/^(.+?[.!?])(?:\s|$)/)
  const sentence = match ? match[1] : value
  if (sentence.length <= max) return sentence
  const cut = sentence.slice(0, max)
  return `${cut.slice(0, cut.lastIndexOf(' ')).replace(/[,;:]$/, '')}…`
}

/**
 * Clasificación de los encabezados H2 por su id o su texto. El orden importa:
 * la primera regla que encaja gana.
 */
const SECTION_RULES = [
  ['requisitos', /^(requisitos|antes)/, /^antes de empezar|^requisitos/i],
  ['resultado', /^(resultado|comprobar|comprueba)/, /^(resultado|comprueba)/i],
  ['errores', /^(errores|problemas|si-algo)/, /^si (algo falla|no puedes)|^problemas|^errores/i],
  ['siguiente', /^(siguiente|despues)/, /^siguiente|^después/i],
  ['campos', /^(campos|referencia)/, /^campos|^referencia/i],
  ['pasos', /^(pasos|alta|procedimiento)/, /^pasos|^dar de alta|^procedimiento/i],
  ['aplicabilidad', /^(aplicabilidad|objetivo)/, /^a qué se aplica|^aplicabilidad|^objetivo/i],
]

export function classifySection(id = '', title = '') {
  for (const [kind, idRule, titleRule] of SECTION_RULES) {
    if (idRule.test(id) || titleRule.test(title)) return kind
  }
  return 'otros'
}

/**
 * Parte un artículo en entradilla + secciones H2.
 * @param {string} html
 * @returns {{lead: string, sections: Array<{id: string, title: string, kind: string, html: string}>}}
 */
export function splitGuideSections(html) {
  const body = String(html ?? '')
    .replace(/^[\s\S]*?<article\b[^>]*>/i, '')
    .replace(/<\/article>[\s\S]*$/i, '')
  const lead = body.match(/<p\b[^>]*class="[^"]*\blead\b[^"]*"[^>]*>([\s\S]*?)<\/p>/i)?.[1] ?? ''
  const parts = body.split(/(?=<h2\b)/i)
  const sections = []
  for (const part of parts) {
    const heading = part.match(/^<h2\b([^>]*)>([\s\S]*?)<\/h2>/i)
    if (!heading) continue
    const id = heading[1].match(/\bid="([^"]*)"/i)?.[1] ?? ''
    const title = plainText(heading[2])
    sections.push({ id, title, kind: classifySection(id, title), html: part.slice(heading[0].length).trim() })
  }
  return { lead, sections }
}

/** Elementos <li> de primer nivel de la primera lista del fragmento. */
export function listItems(html) {
  const source = String(html ?? '')
  const first = /<(ol|ul)\b[^>]*>/i.exec(source)
  if (!first) return []
  const tags = /<(\/?)(ol|ul|li)\b[^>]*>/gi
  tags.lastIndex = first.index
  const items = []
  let depth = 0, start = -1, tag
  while ((tag = tags.exec(source))) {
    const closing = tag[1] === '/'
    if (tag[2].toLowerCase() !== 'li') {
      depth += closing ? -1 : 1
      if (depth === 0) break
      continue
    }
    if (depth !== 1) continue
    if (!closing) start = tags.lastIndex
    else if (start >= 0) {
      items.push(source.slice(start, tag.index).trim())
      start = -1
    }
  }
  return items
}

/** Párrafos sueltos (sin listas ni tablas) de un fragmento. */
export function paragraphs(html) {
  return [...String(html ?? '').matchAll(/<p\b[^>]*>([\s\S]*?)<\/p>/gi)].map((m) => m[1].trim())
}

/** Figuras de un fragmento: src, alt y pie. */
export function figures(html) {
  return [...String(html ?? '').matchAll(/<figure\b[^>]*>([\s\S]*?)<\/figure>/gi)].map((m) => ({
    src: m[1].match(/\bsrc="([^"]*)"/i)?.[1] ?? '',
    alt: decode(m[1].match(/\balt="([^"]*)"/i)?.[1] ?? ''),
    caption: plainText(m[1].match(/<figcaption\b[^>]*>([\s\S]*?)<\/figcaption>/i)?.[1] ?? ''),
  }))
}

/**
 * Tabla → cabecera y filas (HTML de cada celda). Conserva el id de cada fila,
 * que es destino de enlaces profundos (#campo-nombre).
 */
export function parseTable(html) {
  const table = String(html ?? '').match(/<table\b[\s\S]*?<\/table>/i)?.[0]
  if (!table) return null
  const head = [...(table.match(/<thead\b[\s\S]*?<\/thead>/i)?.[0] ?? '').matchAll(/<th\b[^>]*>([\s\S]*?)<\/th>/gi)].map((m) => plainText(m[1]))
  const tbody = table.match(/<tbody\b[\s\S]*?<\/tbody>/i)?.[0] ?? table
  const rows = [...tbody.matchAll(/<tr\b([^>]*)>([\s\S]*?)<\/tr>/gi)]
    .map((m) => ({
      id: m[1].match(/\bid="([^"]*)"/i)?.[1],
      cells: [...m[2].matchAll(/<t[dh]\b[^>]*>([\s\S]*?)<\/t[dh]>/gi)].map((c) => c[1].trim()),
    }))
    .filter((row) => row.cells.length > 0)
  return { head, rows }
}

/**
 * Ruta de menú de la guía: la primera secuencia «<strong>A</strong> →
 * <strong>B</strong>» (admite →, › y >). Devuelve ['Compras', 'Proveedores'].
 */
export function extractMenuPath(html) {
  const source = String(html ?? '')
  const match = source.match(/<strong>([^<]{1,40})<\/strong>\s*(?:→|›|&gt;|&rarr;)\s*<strong>([^<]{1,40})<\/strong>(?:\s*(?:→|›|&gt;|&rarr;)\s*<strong>([^<]{1,40})<\/strong>)?/)
  if (!match) return null
  return match.slice(1).filter(Boolean).map((part) => decode(part).trim())
}

/**
 * Forma de una captura según su proporción (ancho / alto):
 *  - vertical: más alta que ancha → columna de 360 px como mucho, centrada;
 *  - panoramica: tira muy ancha (> 2,2) → no se encoge por debajo de dos tercios de su
 *    escala legible; si no cabe, desplazamiento horizontal propio;
 *  - horizontal: el resto → ancho de la columna y alto máximo de 560 px.
 */
export function imageShape(width, height) {
  const w = Number(width), h = Number(height)
  if (!(w > 0 && h > 0)) return 'horizontal'
  const ratio = w / h
  if (ratio < 0.95) return 'vertical'
  if (ratio > 2.2) return 'panoramica'
  return 'horizontal'
}

/**
 * Bloques de una guía de tarea listos para la plantilla nueva.
 * Las secciones que no encajan en ningún bloque salen en `otros` y la
 * plantilla las pinta como «Variantes» plegadas: no se pierde contenido.
 */
export function guideBlocks(html) {
  const { lead, sections } = splitGuideSections(html)
  const byKind = (kind) => sections.filter((section) => section.kind === kind)
  const first = (kind) => byKind(kind)[0] ?? null
  const steps = first('pasos')
  const fields = first('campos')
  const prerequisites = first('requisitos')
  return {
    lead,
    description: firstSentence(lead),
    prerequisites,
    prerequisiteItems: prerequisites
      ? (listItems(prerequisites.html).length ? listItems(prerequisites.html) : paragraphs(prerequisites.html))
      : [],
    menuPath: extractMenuPath(steps?.html) ?? extractMenuPath(prerequisites?.html),
    steps,
    stepItems: steps ? listItems(steps.html) : [],
    fields,
    fieldTable: fields ? parseTable(fields.html) : null,
    errors: first('errores'),
    result: first('resultado'),
    next: first('siguiente'),
    // Lo que no ocupa un bloque propio (incluidas las secciones repetidas de un
    // mismo tipo, como una segunda tabla de campos) va a «Variantes».
    others: sections.filter((section) => section.kind === 'otros' || section.kind === 'aplicabilidad'
      || byKind(section.kind)[0] !== section),
    figures: figures(html),
  }
}
