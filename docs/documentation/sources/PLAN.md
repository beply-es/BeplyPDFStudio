# Plantillas PDF — plan documental aprobado por encargo

- Tarjeta: BEP-3879; auditoría antecedente BEP-3869, `core-help-audit/AUDITORIA.md`, sección 3 y anexo D.
- Producto: beply-es/BeplyPDFStudio v6.9 (5510c4a5), FacturaScripts 2025.71, BeplyTheme 8.6. GitHub marca erróneamente v4.4 como latest; v6.9 es la release estable publicada más reciente y la versión expresamente solicitada.
- Entrega local sin publicar; PR documental del plugin contra su rama por defecto. Medios solo en staging y RustFS por el orquestador. No ejecutar ship-module.sh.
- Fuente documental: docs/documentation/; fuentes web por claves. Preservar rutas existentes y editabilidad CMS; probar regeneración antes de cerrar.
- Narrador: Natalia, recursos aprobados y estilo Recordly de la referencia core. Cierre literal del contrato. Presupuesto de caracteres se calculará antes del lote.

## Auditoría inicial

La auditoría global existente tiene 3/10; no es una auditoría de producto en verde. Para este ámbito identifica errores de importes, pestañas, captura de Líneas ajena al estilo y términos internos en complementos. Tres vídeos core tienen acciones y resultado reales y son candidatos, no aprobados. Se aplican las reglas 2 y 3 del orquestador: documentar el tag solicitado y los flujos funcionales, registrar defectos sin tocar código.

## Organización y secuencia

Organización → texto contrastado → capturas inspeccionadas → ensayo/voz/ASR/toma/montaje → gates/revisión/entrega. No aprobar fases con material sin revisar. Preparar runtime aislado en devtono-e2e, puerto 18502, contenedores bdm-core-plantillas-pdf-{fs,pg}; no tocar contenedores de plantilla. Playwright/restauración/render dentro del lock global, tandas finitas ≤30 min.

## Matriz de guías y cobertura

| Ruta / clave | Plantilla | Cambios y evidencia | Vídeo |
|---|---|---|---|
| plantillas-pdf | Recorrido | Orientación real, menú entero, capítulos canónicos, sin contratación | Prohibido |
| programa/documentos-correo-archivos/disenar-plantilla-pdf | Tarea | Galería 8 diseños, configurar, pestañas horizontales, guardar y PDF coherente. Capturas galería/logo/colores/papel/datos/líneas/textos/resultado | Actualizar diseño, validar o sustituir candidato |
| programa/documentos-correo-archivos/formatos-impresion | Tarea | Crear formato, ámbito, cuatro pestañas, uso automático/manual, resultado final numerado; permisos/protegidos | Validar o sustituir candidato |
| programa/documentos-correo-archivos/pdf | Tarea | Descargar factura guardada y comprobar todos los datos e importes del mismo caso | Validar candidato |
| plantillas-pdf/primeros-pasos | Tarea | Elegir diseño para empresa propia o heredada; selector/acción/resultado; sin activación manual | Nuevo |
| plantillas-pdf/formatos-y-estilos | Concepto | Canónico formato → empresa → global, diagrama único, formato/empresa/heredada y PDFs comparados | Nuevo |
| plantillas-pdf/exportacion-adjuntos-e-informes | Recorrido | Índice de PDF, adjuntos e informes; enlazar tareas canónicas | Prohibido |
| programa/documentos-correo-archivos/pdf-adjuntos | Tarea | Archivos, Imprimir en el documento, PDF con páginas anexas y comprobación | Nuevo |
| programa/documentos-correo-archivos/pdf-proteger | Tarea | Avanzado, contraseña no mostrada, guardar, PDF exige clave, abrir y comprobar | Nuevo |
| programa/informes-tableros/exportar-informe-pdf | Tarea | Filtros/columnas, imprimir, resultado del listado o informe filtrado | Nuevo |
| plantillas-pdf/glosario-y-preguntas-frecuentes | Problemas | Avisos literales solo comprobados, permisos públicos, apariencia/datos/adjuntos, sin identificadores técnicos | Prohibido |
| plantillas-pdf/asistente-ia-y-documentos-chat | Recorrido | Retirar catálogo técnico; orientación solo a funciones comprobables, sin prometer IA | Prohibido |

Textos enriquecidos: integrar descripción de producto/línea/observaciones con ejemplo y PDF en guías existentes de este ámbito; no modificar claves de otros workers. IBAN: explicar regla de presentación y enlazar forma de pago canónica; no modificar datos contables.

## Caso y siembra

Suministros Levante, SL; cliente ficticio coherente con la plantilla; factura guardada del entorno. No imponer número, importe ni fecha al cliente: los ejemplos se identifican como ejemplos. Comparar valores reales de ficha y PDF al cerrar el texto. Mantener el mismo documento en capturas/vídeos. Siembra reproducible y resultados esperados en seed/; sin credenciales versionadas.

## Exclusión autorizada de entorno

REGLA 14: no existe conexión real de IA en el entorno de grabación. Las tres tareas de documento/hoja/presentación y el concepto propiedad/versiones de Bep quedan pendientes de entorno, no se simulan ni se prometen. Registrar en ORQUESTADOR.md; no bloquear el resto.

## Gates y recibos

Perfil real con excepción autorizada si el catálogo va detrás; OCR marcadores 0, detector avisos limpio; cada captura inspeccionada. Vídeos: intro/portada/entrada/cuerpo/resultado/cierre, 1920×1080 30/1 CFR, LUFS −16±1, VTT sin solapes, póster WebP1280×720; ASR y sync, revisión independiente por SHA256. Quality gate sin cambios. Bundle apply-to-web idempotente por claves con prueba en origin/main fresco y batería completa del encargo. No READY hasta PASS independiente y PR documental.

## Registro de capacidad
Preflight inicial: 17 GB; al retomar producción: 14 GB (14.838.857.728 bytes), debajo del mínimo. No existe trabajo pesado propio que limpiar. Medio pendiente por capacidad compartida; se conserva el orden de fases y se sigue con texto.

## REGLA 25 aplicada
El umbral vigente es 8 GB. Con 12.939.993.088 bytes disponibles, queda retirado el bloqueo de disco anterior. Docker verificado con sudo -n. Narrador/estilo aprobados; se retoma el runtime propio en 18502. Las entradas previas describen comprobaciones históricas, no bloqueos vigentes.

## Perfil y revisión estática tras REGLA 25
Runtime propio creado, core 2025.71, PDF 6.9 y tema 8.6. Biblioteca 2.0 y Escáner 22.6 sustituyen las copias anteriores de la plantilla para coincidir con catálogo; el resto conserva el perfil autorizado. Gate real: OK, ocho plugins. La imagen escribía FS_DEBUG=true; se corrige únicamente la configuración del runtime propio a false y se comprueba su valor real. Se conservan los ZIP originales localmente; se retiraron las copias remotas comprimidas ya extraídas para recuperar espacio.

La candidata consta de siete páginas core (incluido el Concepto canónico plantillas-herencia) y seis complementarias: 13 en total. Ocho requieren vídeo. El inventario mecánico independiente no aprueba cobertura: el productor ha contrastado modelos, validadores y render para ampliar unidades, límites y efectos de Datos visibles/Líneas/Textos. Se rechazan falsos positivos del inventario sobre el noveno diseño no seleccionable y traducciones heredadas del core.

Punto financiero a comprobar en UI/PDF: Ocultar IVA presenta neto como total de la salida y omite impuestos; no altera factura ni impuestos guardados. Las guías ya explican la comparación con neto para esta variante. No basta inferirlo de la etiqueta.

## Orden de capítulos y fixtures
Capítulos únicos del ámbito: 01 elegir diseño para la empresa; 02 diseñar plantilla; 03 formatos; 04 imprimir documento; 05 prioridad y herencia; 06 adjuntos; 07 contraseña; 08 imprimir listado. Narradora fija Natalia, aprobada por regla 25.

La segunda empresa Levante Servicios, SL ya está creada con modelos del core; el estilo global tiene nombre público «Resumen general». Las fuentes vectoriales propias fixtures/logo-levante.svg y fixtures/condiciones-suministro.svg generan únicamente archivos de entrada del caso (PNG y PDF), nunca un vídeo simulado. No son recursos de intro/cierre/música. Se guardarán sus fuentes y hashes en seed; no se versionan los binarios.

El recurso favicon.ico responde 200 y existe en el tag. La imagen visible fallaba al activar routing en Playwright 1.58.2: se aplica el helper oficial favicon-routing.mjs del kit (el helper comprueba versión y hash del clasificador antes de actuar), sin sustituir DOM, URL ni bytes del producto. Se repetirá el chequeo de imágenes cargadas antes de usar ninguna captura.

## Primera revisión independiente de textos y corrección
Codex independiente leyó las trece candidatas contra v6.9 y detectó correcciones de dinero, composición base/formato, guardado por fila, reinicio de valores al personalizar, impresión de listados y adjuntos. Informe: review-text-resume.txt. Se contrastan las fuentes y se aplica repair-review.py; normalize-concept.mjs construye el mismo diagrama compartido con dos decisiones (selección de formato y base empresa/general), sin presentar el formato como sustituto del diseño completo. Segunda revisión de texto en ejecución; no equivale a aprobación audiovisual.

Las funciones de IA siguen excluidas por la regla 14. Es una exclusión autorizada por entorno, no una tarea hecha ni una promesa pública. No se reintroduce el catálogo técnico para aparentar cobertura.

Prueba nativa de 2025.71: factura F2026A4, PDF HTTP200, una página A4, Producer WeasyPrint 62.3, SHA256 4849e912e033c54078e2773cd7c79e550fc0489ae26409fe5b76b6d5d64c7551. Comprobados neto294, IVA61.74, recargo15.29 y total371.03, dos líneas de cuatro unidades y texto final guardado. Falta logo persistido y variantes. El picker asigna automáticamente una subida nueva; no se debe esperar además un botón Seleccionar después de esa subida.

## Correcciones tras la segunda revisión
Aplicadas las seis observaciones de review-text-r2.txt: control individual de anexos, comprobación de neto/columnas fiscales y recibos, base general con una sola empresa y prioridad manual, advertencia de reinicio en ambas acciones de galería, guardado de nueva columna y reapertura de ficha, distinción entre columnas de pantalla y PDF. La ruta real es Más → Avanzado. Logo guardado y presente al reabrir Estilo PDF id2 de empresa1 (evidence/logo-reopen-r3.json); no es captura final. El caso sigue siendo F2026A4 de la empresa1.

Capacidad vigente: 5.797.511.168 bytes libres en devtono-e2e, mínimo8GB. Directorio propio532MB; ZIP y anterior copia del core ya retirados. Bloqueo de capturas/ensayo/render registrado en ORQUESTADOR.md; no hay autorización para borrar material ajeno. Las pruebas sin capturas continúan bajo lock.

## Alcance afectado por la integración de anexos
La tercera revisión detecta que Biblioteca2.0 no persiste la marca individual de impresión. No se toca código del plugin. La Tarea pdf-adjuntos se acota a revisar archivos asociados y páginas del PDF; todos los enlaces usan el título nuevo. La inclusión/exclusión solicitada queda sin cubrir por defecto, registrada en DEFECTOS.md D06 y ORQUESTADOR.md. No se producirá un vídeo que aparente un resultado imposible. La comprobación nativa está en cola del lock.

La revisión también corrige variantes de serie, rectificativas y referencias de IVA, más la rama Heredado de contraseña. El transformador se comprueba estable al repetir. Cuarta revisión de texto en ejecución, sin pedir PASS audiovisual.

## FASE A (regla 26) — textos + capturas + PASS + PR, sin vídeos

- Textos: 13 guías contrastadas con v6.9 (r8 aceptado estáticamente; se añade en esta
  fase la revisión independiente Claude de textos+capturas por SHA).
- Capturas: 32 WebP finales inspeccionadas (recorte con recuadro rojo, BeplyTheme 8.6),
  en staging plano para RustFS (regla 28: solo .webp). Sin usar: `formato-aplicar` y
  `adjunto-pdf` (esta última bloqueada por D06).
- Registro: `missingVideo: true` en las 8 guías prácticas (6 Tarea core + herencia
  Concepto + primeros-pasos). Sin registro de vídeo para el texto nuevo.
- Vídeos pendientes (FASE B, desde el 19-12, deuda BEP-3820): guion listo sin locutar en
  el PR del plugin (`docs/documentation/guiones/` + `scenarios/prepared/`):
  primeros-pasos, disenar-plantilla-pdf, formatos-impresion, pdf, plantillas-herencia,
  pdf-adjuntos, pdf-proteger, exportar-informe-pdf. Narradora Natalia, eleven_v4_turbo.
- Pendiente por D06: inclusión/exclusión de anexos en `pdf-adjuntos` (hoy solo consulta
  de archivos y revisión de páginas). Completar tras corregir Biblioteca 2.0, antes de
  grabar su vídeo en FASE B.
- Pendiente por D02/D03/D04: sin cambios de documentación (se documenta el efecto real);
  se completarán las comprobaciones si el propietario corrige el comportamiento.
- Pendiente CMS: la prueba de edición/regeneración desde el panel sigue sin sesión CMS
  autorizada (CMS-ROUNDTRIP.md); el aplicador conserva claves ajenas y rechaza conflictos,
  pero la ida y vuelta editorial no está acreditada.
- Cableado web: PR #472 sigue abierto y su rama trae cableado de otros módulos ya
  superado en main; el orquestador debe rebasarlo/mergearlo antes del PR de datos
  (el ship lo exige). Este módulo no lo mergea ni le pone `help-design`.
- Dry-run en devtono-e2e (regla 30/31, slot): apply idempotente sobre origin/main fresco
  (7e826d2) con la línea de loader de #472 solo en el worktree desechable; build 1428
  páginas, guardrails 0, prepublish 0 incidencias, editorial OK, tests 179/179. Logs en
  `evidence/dryrun-fasea/`. Contadores centrales ajustados dentro del aplicador
  (delta +4 páginas y +1 Concepto/Problemas sobre el valor vigente en main, con marca BEP-3879), test del diseñador actualizado a los 7
  pasos vigentes y batería de búsqueda con pdf-proteger para «contraseña olvidda» —
  todo ello solo para las claves de este módulo y documentado en ORQUESTADOR.md.
