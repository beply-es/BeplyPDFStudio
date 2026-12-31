# Changelog

## v7.7 - 2026-12-31

- **Diseño `Recuadros` (`bordered`), campos adicionales de documento y columnas personalizadas (`BEP-6274`).**
  - Nuevo diseño `Recuadros` (`bordered`, `Lib/Templates/BeplyBorderedLayout.php` y `Templates/html/bordered.html.twig`): plantilla monocroma con cajas redondeadas, cabecera con texto de aviso, tabla de campos adicionales por documento, recuadro de firma opcional y banner de aviso legal.
  - Campos adicionales configurables por documento (`master_datos_adicionales` y `datos_adicionales_{presupuesto,pedido,albaran,factura}`): gestión maestra en `AdminBeplyPdf`, pestaña nativa en documentos de venta visible solo cuando existen campos maestros configurados (sin alterar instalaciones que no los usen), herencia automática en conversiones (`Presupuesto -> Pedido -> Albarán -> Factura`), exclusión de `/api/3` (`COD20`), índices compuestos e invalidación automática de caché PDF.
  - Etiquetas personalizadas de columna (`beply_pdf_columns.label`), posicionamiento inline de columnas externas (`caracteristica_<id>` vía `BeplyPdfLineColumnProviderInterface`) y campos opcionales en estilo/formato (`company_extra_text`, `header_text`, `extra_fields_width`, `show_signature_box`, `signature_box_text`, `signature_box_height`).
  - Traducciones completas en los 25 idiomas del plugin y tests unitarios (`Tests/BeplyPdfBorderedExtraFieldsTest.php`).
  - **Documentación pospuesta:** tarjeta `BEP-6275` (`BeplyPDFStudio: documentación v7.7`, deuda `D08`), decidida por Tono al autorizar la publicación inmediata para `EGEVIDES` (`BEP-6219`).

## v7.6 - 2026-12-29

- **Miniaturas de producto en documentos y listados PDF (`BEP-6147`).**
  - Nueva columna opcional `imagen` (`line-field-image`) en las líneas de documentos (`BeplyPdfConfig::COLUMNAS`, `XMLView/BpsLineas.xml`, `BeplyHtmlRenderService`), usando los campos `product_image_width` y `product_image_height` ya presentes en `beply_pdf_styles` (expuestos en `XMLView/BpsAvanzado.xml` con límites `16–150 px`).
  - Precarga en lote sin N+1 en `Lib/BeplyPdfProductImageService.php` (resuelve `Variante`, `ProductoImagen` y `AttachedFile` en consultas agrupadas con `Where::in`, redimensionando en memoria para no engordar el PDF y mostrando una miniatura de muestra en `BeplyPdfSampleDoc`).
  - Exportación PDF de listados `ListProducto` y `ListFamilia` (`Lib/Export/PDFExport.php` + `Templates/html/generic-table.html.twig`): cuando la columna de miniatura está activa (p. ej. `WidgetBeplythumb` de `BeplyTheme`), imprime las miniaturas de cada producto/familia con carga en lote sin penalizar el rendimiento del resto de listados.
  - Traducción `line-field-image` en los 25 idiomas del plugin y tests unitarios (`Tests/BeplyPdfProductImageTest.php`).
  - **Documentación pospuesta:** tarjeta `BEP-6148` (`BeplyPDFStudio: documentación v7.6`), decidida por Tono al publicar `v7.6`.

## v7.5 - 2026-12-28

- Optimización interna de base de datos: 10 índices compuestos idempotentes en las 6 tablas de PDFStudio (`Table/*.xml` + `Lib/PdfStudioDatabaseIndexes.php` en `Init::update()`), compatible con PostgreSQL y MySQL/MariaDB.

## v7.4 - 2026-12-28

- Sesiones de soporte (`BEP-5638`, `#84`): reutiliza el `User` ya autenticado (`$actor->user()` en `BeplyToolProvider` y `$this->user`/`$user` en sesión) verificando `enabled` y coincidencia exacta de `nick` (fail-closed) antes de recurrir a `User::load()` / `User::find()`, manteniendo ocultos los usuarios de soporte en `User::load()`.

## v7.3 - 2026-12-22

- Los PDF de documentos salen unas cinco veces más rápido, sin cambiar ni un byte (`BEP-5364`). Con 74 facturas de 1 a 3 líneas en un servicio de DEV, sin caché: de 331 a 63 segundos. Cada petición abre un solo WeasyPrint y un solo Ghostscript (`Lib/Html/weasyprint_worker.py`, gestionado por `WeasyPrintWorker`) en lugar de unos quince procesos por factura. El ajuste de los totales al pie es el mismo.
- Como mucho hay tres de esos procesos a la vez en un servicio, para no quedarse sin memoria, y uno se reserva para descargas sueltas: mientras se hace un ZIP, una factura suelta sale en unos 2 segundos. Quien no encuentra sitio tras una espera usa el camino anterior, de uno en uno.
- Si el proceso falla o tarda más de 30 segundos en un documento, el PDF sale por el camino anterior, documento a documento, y queda un aviso `beplypdf-worker-fallback` en el registro del ERP (canal `beplypdf`). `BEPLY_PDF_WORKER=0` lo desactiva y rehace los PDF guardados.
- Activar, actualizar o sincronizar un plugin borra `MyFiles/Cache`. Si coincidía con un PDF a medias, ese documento salía con los totales descolocados o con el diseño antiguo. Los temporales, también los de cifrar y unir PDF, pasan a `MyFiles/Tmp` (`BEP-5364`).
- Al actualizar, el texto final de tus facturas se sigue imprimiendo a la izquierda, como hasta ahora. Si en tu plantilla elegiste «Centrado» o «Derecha», ahora sí se aplica y verás el texto en ese sitio. Para justificarlo, elige «Justificado» en la plantilla (`BEP-5246`).

## v7.2 - 2026-12-17

- Propagación de `hide_company_data` y `footer_align` en estilos específicos de formato (`BeplyPdfRenderService::applyFormatStyleOverrides()`, `BEP-5246`), corrigiendo que un estilo de formato no sobreescribiera esos dos campos sobre el estilo base de empresa/global.
- Limpieza de caracteres de control ASCII (`0x00–0x08`, `0x0B`, `0x0C`, `0x0E–0x1F`, `0x7F`, p. ej. `0x03`) también en descripciones y referencias de líneas sin formato enriquecido (`BeplyHtmlRenderService::cell()`, columnas externas y `genericTable()`), eliminando definitivamente los cuadraditos `▯` en presupuestos/facturas con texto pegado desde Illustrator/Corel.

## v7.1 - 2026-12-17

- Opción «Ocultar datos del emisor» (`hide_company_data`, `BEP-5246`):
  - Nueva columna booleana `hide_company_data` en `beply_pdf_styles`, `BeplyPdfConfig`, `BeplyPdfStyle`, pestaña *Datos visibles* (`XMLView/BpsDatos.xml`), traducciones y tools IA (`BeplyPdfTemplateToolService`, `BeplyToolProvider`).
  - Oculta el bloque de nombre, CIF, dirección y contacto del emisor en las 9 plantillas HTML, `_base-copy-template.html.twig`, documentos del chat y fallback `HeaderRenderer`, pensado para membretes/banners de cabecera que ya incluyen los datos fiscales.
- Alineación del texto final (`footer_align`, `BEP-5246`): `BeplyHtmlRenderService` y las 9 plantillas HTML respetan ahora `footer_align` en `.end-text`.
- Limpieza de caracteres de control ASCII en textos PDF (`BEP-5246`): `BeplyHtmlRenderService` y `BeplyPdfRichTextLite` eliminan bytes de control no imprimibles (`0x00–0x08`, `0x0B`, `0x0C`, `0x0E–0x1F`, `0x7F`, p. ej. `0x03` pegado desde Illustrator/Corel) evitando cuadraditos `▯` en los PDFs.
- Fusión de PDF (`BEP-2836`, `IMP-01`): comprueba que el resultado conserva todas las páginas de cada parte (Ghostscript descarta una parte ilegible y termina con código 0) y limita la fusión a 120 segundos. Si falla, no entrega ni guarda en caché un documento incompleto.
- **Deuda registrada:** documentación de `hide_company_data` (v7.1) pospuesta por urgencia de cliente en `BEP-5247` (`D06` en `DEUDA.md`, decidió Tono).

## v7.0 - 2026-12-15

- Concurrencia en renders y cachés paralelos (`BEP-5083`, P1):
  - `Lib/BeplyPdfPreviewService.php`: escrituras atómicas (`atomicWriteFile()` con temporal único + `LOCK_EX` + `rename()`) en `realPdfUrl()` / `realPdfUrlForConfig()` (escribiendo primero el PDF y después el sidecar `.hash`), y temporales únicos por ejecución (`uniqueTempPath()`) + `rename()` atómico en `generateRealImage()`, `generate()` y `generatePdf()`.
  - `Lib/BeplyPdfDocumentCacheService.php`: tolera `mkdir()` concurrente (`&& false === is_dir($dir)`) y escribe la metadata `.json` de forma atómica con temporal + `rename()`.
  - `Lib/BeplyPdfBrandingLogoService.php`: tolera `mkdir()` concurrente y cachea logos remotos mediante escritura atómica temporal + `rename()` (`Tests/Bep5083ParallelRenderConcurrencyTest.php`).

## v6.9 - 2026-12-08

- Soporte completo de marca blanca en galería, previsualizaciones y generación de PDF (`BEP-3756`):
  - Corrige el orden invertido de logos de marca (`logo_login_url` para fondos claros y `logo_url` para fondos oscuros) en `BeplyPdfBrandingLogoService`, añade `isWhiteLabel()`, `appName()`, `brandingSignature()`, recarga automática al cambiar `tenant-config.json` y rasterización cacheada a PNG (`rasterLogoPath()`) para motores Cezpdf cuando el logo del partner es SVG/WebP.
  - Elimina cualquier fallback al logo de Beply en modo marca blanca en `BeplyHtmlRenderService`, `HeaderRenderer`, `PDFExport` y `BeplyPdfPreviewService`, y adapta los metadatos `Creator`/`Producer` (PDF y OOXML) al `app_name` del tenant sin modificar el comportamiento por defecto de Beply.
  - Genera previsualizaciones dinámicas (con respaldo SVG embebido) en galería y panel de configuración en marca blanca, impidiendo caer a las miniaturas estáticas `beplypdf_*.webp` o PDFs estáticos con logo de Beply.
  - Incluye la firma de branding en las claves de caché de documentos (`BeplyPdfDocumentCacheService`) y previsualizaciones (`BeplyPdfPreviewService`), y neutraliza las cadenas «Diseño Beply» en las 25 traducciones.

## v6.8 - 2026-12-08

- Fusión de adjuntos antes de aplicar cifrado `pdfPassword` en exportación (`BEP-3448`, `#72`).

## v6.7 - 2026-12-08

- Renderizado de adjuntos imprimibles fail-closed y reconciliación semántica de doble impuesto fijo (`BEP-3301`, `BEP-3373`, `#70`).

## v6.6 - 2026-12-08

- PDF merge fail-closed (`BEP-3219`, `#68`): falla en cerrado en `mergePdfs()` y omite caché cuando falla la fusión de PDFs.

## v6.5 - 2026-12-08

- Fiscal PDF (`BEP-3115`, `#66`): alinea las columnas fiscales de línea con el modo de cálculo reconciliado.

## v6.4 - 2026-12-08

- Concurrencia P1 (`BEP-3063`, `#65`): actualización parcial con CAS de revisión en `DocumentService::saveStyle()` para no sobrescribir versiones concurrentes del documento.

## v6.3 - 2026-12-08

- Fiscal & Concurrency (`BEP-2900`, `BEP-2906`, `#63`): reconcilia subtotales fiscales con las cabeceras persistidas y aplica CAS en la inserción de mensajes de chat.

## v6.2 - 2026-12-07

- Hardening P1 (`BEP-2671`, `#59`): impone alcance obligatorio por `idempresa` y `ownerCanSee()` alineado con `OwnerDataTrait` de Core 2026.8 en `generate_document_pdf` (`PDF-01`), separa el formato explícito del auto-resuelto por documento en exportaciones por lotes de `PDFExport` (`PDF-02`), y envuelve el archivado y actualización de versiones en `ChatDocument/DocumentService` en una transacción atómica (`PDF-03`).

### Pendiente (deuda)

Deuda registrada en `DEUDA.md` (responsable: Tono): `D01`–`D05` (documentación de ayuda, vídeos, marketing, prueba IA real y matriz secundaria de tools).

## v6.1 - 2026-12-07

- Elimina el modificador `final` de clases `Lib` para compatibilidad con proxies `Dinamic` de FacturaScripts (`BEP-875.3`, `#56`).
- Endurece en modo fail-closed el cifrado con contraseña de PDF cuando falla la protección (`W22-DOCAPI-01`, `#54`).
- Añade matriz de FacturaScripts `v2026.8` (PHP 8.4) y actualiza documentación y referencias (`#55`, `BEP-2452`).

### Pendiente (deuda)

Deuda registrada en `DEUDA.md` (responsable: Tono): `D01`–`D05` (documentación de ayuda, vídeos, marketing, prueba IA real y matriz secundaria de tools).

## v6.0 - 2026-12-05

- Corrige la selección del estilo PDF tras modificar una plantilla: `BeplyPdfRenderService::styleRows()` y `BeplyPdfStyleResolver::resolve()` ordenan ahora siempre por `id ASC`, evitando que en PostgreSQL un `UPDATE` sobre la plantilla principal mueva su tupla detrás de una fila duplicada y haga imprimir el diseño anterior (incidente `nachotech`).
- Alinea `AdminBeplyPdf::styleForEmpresa()` y `BeplyPdfTemplateToolService::styleForCompany()` para priorizar estilos activos por `id ASC` (con respaldo a empresa única en modo monoempresa).
- Serializa la siembra inicial en `Init::update()` mediante bloqueo advisory en base de datos para impedir que cargas concurrentes en altas nuevas creen estilos globales o formatos por defecto duplicados.
- Añade cabeceras `Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache` y `Expires: 0` en `PDFExport::show()` para impedir caché del navegador o visor PDF al reimprimir un documento tras cambiar su plantilla.
- Limpia la caché interna de `BeplyPdfRenderService` al guardar o borrar `BeplyPdfFormatoDocumento` y amplía `BeplyPdfDocumentCacheService::engineSignature()`.

### Pendiente (deuda)

Deuda registrada en `DEUDA.md` (responsable: Tono): `D01`–`D05` (documentación de ayuda, vídeos, marketing, prueba IA real y matriz secundaria de tools).

## v5.9 - 2026-12-04

- Compatibilidad con FacturaScripts 2026.8 (`TAREA-875.3`, PR #50): modernización de APIs deprecadas (`COD18`), endurecimiento de Ghostscript y API, y matriz de cores actualizada (`v2025.71`, `v2026.72` y `v2026.8` beta-canary).

### Pendiente (deuda)

Deuda registrada en `DEUDA.md` (responsable: Tono): `D01`–`D05` (documentación de ayuda, vídeos, marketing, prueba IA real y matriz secundaria de tools).

## v5.8 - 2026-12-03

- Compatibilidad con FacturaScripts 2026.72 y BeplyTheme 8: evita colisión de `escapeHtml` con `BaseWidget` de FacturaScripts 2026, corrige importes con impuesto fijo en 2026.72 y añade guardas de BeplyTheme 8 y 2026.72 en las pantallas del plugin.
- Interfaz BeplyTheme 8: vista previa en el panel lateral del tema, avisos nativos en las fichas, pestañas traducidas, botones visibles y del tema en el editor enriquecido, galería de plantillas sin formularios anidados y con permiso de edición, descripciones sin doble escape.
- Ajustes: «Diseñador de plantillas» pasa a llamarse «Plantillas PDF».
- Tools de puentes: aplica empresa por defecto cuando el usuario no tiene asignada.
- Tests de idiomas adaptados a los 6 locales obligatorios (España + inglés).
- Deuda registrada: documentación de ayuda y vídeos de versión aplazados por autorización expresa de Tono (2026-12-03). Ver `DEUDA.md` (`D05`).

## v5.7 - 2026-11-30

- Bep y el conector MCP pueden consultar y marcar para impresión los PDF e imágenes que ya están
  adjuntos a facturas, presupuestos, albaranes y pedidos de venta o compra. La caché vuelve
  a generar el PDF al cambiar la marca de impresión del adjunto.
- Las nuevas tools leen y editan la descripción enriquecida de productos, las observaciones de
  documentos de venta y compra y las descripciones de sus líneas de venta.
- Los editores de plantilla y formato por ChatAI permiten configurar el desglose de certificaciones
  y garantías cuando BeplyObras está activo.
- Los cambios requieren confirmación, permisos de PDF Studio y de la ficha, y respetan la empresa y
  la opción «solo sus datos» del usuario. Los textos de un documento cerrado quedan bloqueados.

### Pendiente (deuda)

Decidió Tono (30-11-2026) para esta entrega sin rollout. Detalle en `DEUDA.md`.

- D01 Ayuda pública y vídeo de las tools de PDF Studio, incluidos los puentes. Plazo: promoción a oficial.
- D02 Contenido de marketing. Plazo: promoción a oficial.
- D03 Prueba con IA real en un servicio de pruebas (17b L6).
- D04 Matriz de FacturaScripts en la última estable.

## v5.6 - 2026-11-30

- Bep y el conector MCP gestionan las plantillas PDF de punta a punta con 17 tools
  `beply.tools/v1` nuevas (dominio `pdf_design`), con los mismos modelos, validaciones y
  bloqueos que las pantallas: ver los diseños de la galería; listar, ver, aplicar un diseño
  (crear la plantilla de una empresa), copiar a otra empresa, editar (página y márgenes, logo,
  colores, tipografía, datos visibles, textos, imagen y pie), cambiar las columnas de las líneas
  y borrar plantillas; listar, ver, crear, editar, activar o desactivar y borrar formatos de
  impresión y su diseño propio; saber qué formato y plantilla se aplican a un tipo de documento,
  empresa y serie; previsualizar una plantilla o formato y generar el PDF de un documento de
  venta o compra (como archivo del usuario).
- Lecturas sin confirmación; cambios con confirmación del usuario y huella (si la plantilla o el
  formato cambian antes de confirmar, no se aplica); borrados marcados como destructivos.
  Permisos con las páginas del plugin (`AdminBeplyPdf`, `EditBeplyPdfStyle`,
  `EditBeplyPdfFormat`) y su nivel (acceso, editar, borrar). Generar el PDF de un documento
  exige poder exportarlo y respeta «solo sus datos», como el botón Imprimir.
- Las 9 tools del modo Documentos del chat no cambian; su esquema deja de depender de otras
  clases del plugin para que el kit de contrato de BeplyChatAI lo valide sin el core.
- Textos de las tools en castellano, catalán, valenciano, gallego, euskera e inglés.
- Sin cambios de tablas, menú ni pantallas.

### Pendiente (deuda)

Decidió: Tono (30-11-2026), versión no oficial. Detalle en `DEUDA.md`.

- D01 Ayuda pública y vídeo de las tools de plantillas (16). Plazo: al promocionar a oficial.
- D02 Contenido de marketing (18). Plazo: al promocionar a oficial.
- D03 Prueba con IA real en un servicio de pruebas (17b L6). Plazo: 5.7.
- D04 Batería en la última estable de FacturaScripts. Plazo: 5.7.

## v5.5 - 2026-11-24

- La descripción del plugin está en español y ya no menciona FacturaScripts.
- Presupuestos, pedidos y albaranes (de venta y de compra) ya no se imprimen con el
  rótulo «Número de factura»: cada documento muestra el número con su tipo
  (presupuesto, pedido, albarán, factura o factura rectificativa) en las
  plantillas Corporativa, Prisma y Azure. Las rectificativas se titulan
  «Factura rectificativa» y los documentos sin tipo conocido usan «Documento».
- El título de los pedidos vuelve a ser «Pedido»: el plugin deja de pisar la
  clave `order` del core y la columna de orden del editor de líneas usa su propia
  clave. Se mantiene la opción de ocultar el número del documento.

## v5.4 - 2026-10-28

- El instalador opcional de fuentes fija y comprueba Noto Sans; no modifica las fuentes ya instaladas en los servicios.

## v5.3 - 2026-10-27

- Los informes con diseño Marco aprovechan mejor cada página sin reducir el tamaño de letra.

## v5.2 - 2026-10-26

- Oculta la impresión de documentos de compra y venta cuando el usuario no
  puede exportarlos. La URL directa muestra una denegación con vuelta a la ficha.
- Traduce la etiqueta de IVA mixto y el aviso de desglose a los 25 idiomas y
  añade las 105 claves que faltaban en turco.

## v5.1 - 2026-10-26

- Hojas de cálculo del chat (`beply.spreadsheet/v1`, BeplyChatAI capacidad
  `spreadsheet_canvas_v1`): el asistente vuelca datos ya consultados al ERP en
  hojas con columnas tipadas (texto, número, entero, moneda, porcentaje, fecha) y
  totales. Se guardan versionadas en `beply_pdf_chat_documents` (`kind`
  `spreadsheet`, columna ampliada a 20 caracteres) con la regla de propietario.
- Escritor XLSX propio (`SpreadsheetXlsxWriter`, OOXML con ZipArchive como el
  DOCX): cabecera con el color primario del estilo de PDF Studio, fuente, cebra
  suave, formatos españoles de moneda/fecha/porcentaje, fila de totales con
  `SUBTOTAL` (respeta el autofiltro) y valor cacheado, cabecera congelada y
  repetida al imprimir, logo y pie con la empresa. CSV para Excel en español
  (`SpreadsheetCsvWriter`: UTF-8 con BOM, `;`, coma decimal, sin inyección de
  fórmulas).
- Tool `beplypdfstudio.spreadsheet_save` (dominio `office_canvas`): además de la
  especificación guarda el XLSX (o CSV) como archivo adjunto en la misma petición,
  que BeplyChatAI liga al usuario y archiva en «Documentos del chat»; por WhatsApp
  sale como documento. `document_get`/`document_list` también las leen.
- Presentaciones del chat (`beply.presentation/v1`, capacidad `presentation_canvas_v1`):
  portada, sección, viñetas, tabla, gráfico (barras, columnas, líneas, tarta) y cifras
  clave. PPTX propio (`PresentationPptxWriter`: tema con los colores y la fuente del
  estilo, logo, tablas y gráficos nativos) y PDF 16:9 por WeasyPrint
  (`PresentationHtmlRenderer`, gráficos SVG). Tool `beplypdfstudio.presentation_save`.
- `PdfStudioChatDocument?id=N&format=json|xlsx|csv|pptx|pdf|logo`: datos del visor nativo
  del chat (`beply.office-view/v1`: especificación + tema, sin rutas), descargas y
  logo del estilo.

## v4.8 - 2026-10-16

- Documentos del chat (modo Documentos de BeplyChatAI e informes de auditoría):
  PDF Studio guarda, valida y renderiza los documentos que redacta el asistente
  (`beply.document/v1`: cartas, contratos, propuestas, memorias, actas…) con el
  estilo configurado de la empresa o el global — papel, márgenes, logo, colores,
  fuente, pie y numeración — mediante su motor HTML → WeasyPrint
  (`Templates/html/chat-document.html.twig`). Firmas consecutivas en una fila y
  cabecera de tabla repetida en cada página.
- Tools `beplypdfstudio.document_catalog|list|get|save|append` en la pasarela
  neutra del chat (`beply.tools/v1`, permiso `ChatAPI`, regla de propietario);
  `document_append` construye documentos largos (hasta 10 páginas) por secciones.
- `PdfStudioChatDocument`: el PDF en línea (vista previa del panel del chat) y
  descargas PDF y DOCX. Tabla nueva `beply_pdf_chat_documents`.
- Versiones de los documentos del chat: cada reescritura completa es la versión
  siguiente y la anterior se conserva (tabla `beply_pdf_chat_document_versions`);
  `PdfStudioChatDocument?…&version=N` sirve cualquiera de ellas.
- Tope de extensión de 10 páginas (60 000 caracteres de texto) por documento.
- Estilos por tipo de documento del chat (`beply_pdf_chat_styles`, tools
  `document_style_list|document_style_save`): colores, fuente, tamaños y logo
  sobre el estilo de la empresa, sin tocar facturas ni otros formatos.
- Contrato completo: `docs/chat-documents.md`. BeplyChatAI sólo ofrece el modo
  Documentos con este plugin habilitado.

## v5.0 - 2026-10-26

- Los PDF muestran los impuestos y el total calculados por FacturaScripts,
  incluidos impuestos fijos, recargos, suplidos y retenciones de varios tipos.
  Los errores fiscales impiden generar o reutilizar un PDF incoherente.
- La impresión manual de documentos de venta y compra respeta el permiso de
  exportación. Las fichas genéricas resuelven el exportador PDF nativo.
- El diseño Resumen separa los importes de los tipos de impuesto. Se conservan
  los totales ocultos y los colores de los formatos Clásico de la versión 4.9.

## v4.9 - 2026-10-21

- Clásico respeta la opción nativa de ocultar totales del formato de impresión.
  Los presupuestos configurados sin importes conservan sus líneas y texto final
  sin mostrar el bloque de impuestos ni el total. Los formatos ordinarios siguen
  mostrando sus totales y la exportación no modifica los documentos.
- Los formatos Clásico migrados conservan también su color explícito de
  PlantillasPDF; cuando no hay uno, heredan la paleta configurada en PDF Studio.

## v4.8 - 2026-10-19

- Los documentos cortos (presupuestos, facturas, albaranes y pedidos) se imprimen
  en una sola página en todos los diseños. Solo Clásico medía el PDF real; el resto
  rellenaba un hueco estimado que, con fuentes propias, el bloque de vehículo de
  Taller o la barra final de Moderno, empujaba los totales o el cierre a una
  segunda página casi vacía. Ahora todos usan el anclaje medido y nunca añaden
  páginas respecto al documento sin anclar. Los documentos largos paginan igual.
- Moderno: la barra inferior acompaña a los totales.
- Los servicios nuevos creados desde el warm pool quedan con la plantilla global
  por defecto (Resumen): si el plugin se activa antes de que el core cree sus
  tablas, la siembra se completa en la primera carga. Los servicios existentes sin
  ninguna plantilla la reciben al actualizar. Nunca se cambia una plantilla elegida.

## v4.7 - 2026-10-07

- BeplyPDFStudio se instala en MySQL 8: `beply_pdf_columns` declara su clave
  primaria `beply_pdf_columns_pkey (id)`, igual que `beply_pdf_styles`. Sin
  ella MySQL rechaza la columna AUTO_INCREMENT (ERROR 1075) y falla la
  inicialización del plugin.
- PostgreSQL: las instalaciones nuevas crean la clave. En las existentes, Core
  no añade claves primarias al actualizar: la tabla sigue igual y sin cambios
  en sus filas.
- Test de contrato: toda columna serial es la clave primaria y ninguna columna
  TEXT/BLOB/JSON declara un default literal.

## v4.6 - 2026-10-03

- Incluye las correcciones de domiciliación, descripciones y cabecera legacy
  revisadas para 4.5. La nueva versión permite publicar el candidato final
  sin sustituir el artefacto 4.5 ya sellado en el catálogo DEV.
- Publicación e instalación dirigidas; no se promueve a latest ni stable.
- Las transferencias conservan una sola cuenta si su descripción ya incluye
  el mismo IBAN compacto o separado por espacios, incluidos los inseparables.

## v4.5 - 2026-10-02

- Las formas de pago domiciliadas muestran el IBAN del recibo o, si falta, la
  cuenta principal del cliente con IBAN. Se imprime enmascarado y nunca se
  añade la cuenta bancaria de la empresa. Con Imprimir desactivado se conserva
  solo la descripción, sin cuenta bancaria ni texto de providers.
- Las transferencias no repiten el IBAN si ya está en la descripción. Las
  cuentas de menos de 15 caracteres ocultan el prefijo y solo muestran los
  cuatro últimos, precedidos por asteriscos.
- Los providers de información de recibos conservan el contenido completo de
  su celda; el texto se escapa antes de añadir saltos de línea. La regla se
  comparte entre HTML/WeasyPrint y el renderer legacy.
- Los cambios de IBAN o prioridad de las cuentas del cliente invalidan la
  caché del documento, sin conservar PDFs con datos bancarios anteriores.
- Las descripciones de pago conservan apóstrofos y comillas tras guardarse,
  también con Imprimir desactivado; el marcado literal se imprime como texto.
- Ocultar las formas de pago también oculta su cabecera en los recibos legacy.
  Si la descripción está vacía, la cuenta se muestra sin un separador inicial.

## v4.4 - 2026-09-29

- Certificaciones de obra y retención por garantía pasan al módulo BeplyObras («Obras y
  certificaciones»). PDFStudio ya no añade columnas a `facturascli`, ni la pestaña de la
  factura, ni reparte recibos.
- PDFStudio solo dibuja el desglose (mismas etiquetas, hueco y formato que 4.3) con los datos
  del contrato de lectura de BeplyObras, y solo si ese módulo está activo. Sin el módulo no se
  dibuja nada y el PDF es igual que antes. Se mantiene la opción «Mostrar certificaciones y
  garantías» del formato y las guardas que impiden imprimir un desglose incoherente.
- Las columnas `bpf_*` que crearon 4.2/4.3 se quedan sin uso; no se borran.
- La opción del desglose aparece también en «Datos visibles» de la plantilla general, y se oculta
  en la plantilla y en los formatos mientras BeplyObras no está activo (guardar conserva su valor).
- Abrir el diseño de un formato que aún no tenía diseño propio parte de lo que ese formato imprime
  (plantilla general activa), no de los valores por defecto: abrirlo ya no cambia sus documentos.
  La imagen de pie no se copia: el formato sigue usando la de la plantilla general mientras no
  elija una propia.
- El ZIP publicado solo lleva `README.md` y `CHANGELOG.md` como Markdown; se retiran las notas
  internas del repositorio.

## v4.3 - 2026-09-28

- Invalida los metadatos de campos de `FacturaCliente` tras migrar sus columnas y relee lo
  guardado antes de confirmar el reparto de recibos.

## v4.2 - 2026-09-28

- Certificaciones anteriores y garantías en facturas de venta y en el PDF.

## v4.1 - 2026-09-03

- Sin cambios funcionales respecto a 4.0. Versión dedicada a la aprobación cerrada
  (`availability_scope=service`) de Osmosis: una versión sólo admite UNA fila de
  disponibilidad cerrada (la aprobación borra las demás filas de esa versión), y 4.0
  queda reservada al servicio aprobado por el PR #25.

## v4.0 - 2026-09-03

- Los formatos internos protegidos, como el borrador de TicketBAI, ya no pueden
  duplicar columnas cuando dos peticiones intentan asegurar el formato a la vez:
  la regeneración se serializa con bloqueo de fila, se ejecuta dentro de una
  transacción y revierte completa si falla cualquier borrado o inserción.
- La regeneración es idempotente y no toca la tabla cuando las filas ya coinciden.
  En formatos internos, la configuración escalar protegida es el origen canónico,
  por lo que una instalación que ya tenga columnas duplicadas se autorrepara en el
  siguiente acceso sin conservar la corrupción.
- El render recupera el último snapshot coherente si encuentra filas duplicadas,
  incompletas o con metadatos desalineados, evitando que una tabla dañada altere el
  PDF mientras se repara.
- La pestaña de columnas de un formato interno se marca además como solo lectura;
  el bloqueo de backend existente sigue rechazando guardados y borrados manuales.

## v3.9 - 2026-09-03

- Nueva columna de líneas `pvpunitarioiva` («Precio con IVA»): el precio unitario con IVA
  y recargo (`pvpunitario` × (1 + IVA % + RE %)), pensada para facturas B2C en las que el
  comprador espera ver en la línea el precio que paga (7,43 € al 21 % → 8,99 €). Sólo cambia
  la presentación de la línea: la base imponible, las cuotas y el total siguen saliendo de
  la cabecera del documento. Se elige desde el editor de columnas (`BpsLineas`), está en los
  dos motores (WeasyPrint y el de respaldo), traducida en los 25 idiomas del plugin, y en el
  motor HTML «Documento sin IVA» la retira como al resto de columnas fiscales.
- La última columna de la tabla de líneas ya no sale del recuadro cuando el editor deja los
  anchos a 0: el suelo de cada columna incluye el padding real de la celda (12 px por lado),
  no sólo el texto. Medido en Osmosis (diseño Enmarcado, 12 px, seis columnas a 0):
  «21,00%» terminaba en 557,0 pt con el margen útil en 552,8 pt; ahora en 543,0 pt. Las
  configuraciones cuyas celdas ya tenían sitio para texto y padding conservan sus
  proporciones exactas; en las demás la columna corta crece a costa de la descripción
  (configuración por defecto de seis columnas a 10 px: descripción 49,5 % → 44,9 %, dto e
  IVA 7,2 % → ~9,3 %).
- En densidad normal la cabecera de una columna nativa va en una sola línea, así que reclama
  su ancho entero («PRECIO CON IVA»), no sólo su palabra más larga; en `compact`/`dense`,
  donde las cabeceras parten por palabras, sigue bastando la palabra más larga.
- Si en densidad normal o `compact` la descripción quedara por debajo de un cuarto de la
  tabla y de su propia cuota (siete u ocho columnas a 12 px), el motor pasa a la densidad
  siguiente (`compact`, `dense`) antes que estrujarla; nunca a `wrap`, que parte los
  números. Una descripción configurada estrecha a propósito no fuerza el cambio, y la
  comparación se hace en puntos, antes de redondear los porcentajes (con pesos iguales el
  residuo del redondeo la daba por estrujada). Configuración por defecto a 12 px:
  descripción 48,8 % → 41,6 %.
- `Tests/run-format-template.php`: los umbrales de anchos automáticos pasan de absolutos
  (descripción > 35 %, dto/IVA < 10 %) a relativos con medida: hasta ahora se cumplían
  porque el texto de dto/IVA invadía el padding (38 pt de celda para 52,5 pt necesarios).
- `Tests/run-plantillas.php`: dos casos nuevos por diseño con la línea real de
  `FAC2026LYM36` a 12 px, seis columnas a ancho 0 (con `pvpunitario` y con `pvpunitarioiva`):
  «21,00%» dentro del recuadro y «8,99 €» / «7,43 €» presentes.

## v3.8 - 2026-09-03

- Se niega a imprimir un documento que se contradice a si mismo: cabecera
  integramente a cero (`total`, `neto` y `netosindto`) mientras sus lineas suman
  un importe. Es el patron medido en la auditoria fiscal de Osmosis, donde
  `FAC2026LYM25` tiene factura, pedido, asiento y recibo a 17,98 y su PDF -local
  y el subido al proveedor- muestra 0,00.
- La negativa no degrada al motor del core: el resto de fallos de render si lo
  hacen, y esa degradacion volveria a emitir el mismo documento falso.
- No bloquea un documento legitimo con descuento del 100 %, ni afirma
  contradiccion cuando falta un importe de cabecera o no se pueden leer las
  lineas.

## v3.7 - 2026-09-02

- Las columnas de la tabla de líneas ya no se salen del recuadro en ninguno de los nueve
  diseños: el reparto del ancho (`BeplyPdfLineTableLayout`) da a cada columna al menos el
  ancho real de su contenido y su cabecera, incluye en el 100% las columnas añadidas sin
  ancho en el editor y las columnas externas de extensiones (antes quedaban a 0% y se
  imprimían fuera de la tabla), y cuando el contenido no cabe con la densidad normal pasa
  a `compact`/`dense` (letra y padding menores, cabeceras que parten por palabras) y en
  último recurso parte líneas en vez de salirse. Una configuración que ya cabía conserva
  exactamente sus proporciones.
- Diseño Enmarcado: el recuadro del cliente lleva SOLO la identidad fiscal del cliente (una
  vez, en su bloque). Desaparece la fila `CIF/NIF` de los metadatos, que en 2.x imprimía el
  CIF del emisor dentro del recuadro del cliente y desde 3.4 repetía el del cliente. El CIF
  del emisor sigue en la cabecera. Se retira `BeplyPdfMetadataFiscalIdentity`, que sólo
  alimentaba esa fila.
- Diseño Azure: el bloque de pago sólo se parte en dos columnas cuando hay recibos Y
  observaciones/pie; con sólo recibos (o sólo observaciones) ocupa todo el ancho, en vez de
  dejar media página en blanco a la derecha de la tabla de recibos.
- Nuevo contrato de render real `Tests/run-plantillas.php` (WeasyPrint + poppler, en
  `scripts/run-tests.sh`): por diseño, 12 columnas con 40 líneas, sin observaciones y con
  observaciones largas en A4 vertical; ninguna palabra fuera del margen, cabeceras sin
  pisarse, sin páginas en blanco, CIF del cliente una sola vez en Enmarcado y tabla de
  recibos a todo el ancho en Azure. Contra `v3.6` da 56 rojos de 298; con 3.7, 0.
- Contratos existentes actualizados a la nueva realidad: la columna externa de
  `run-template.php` ya no queda a 0%, y `showWithoutVat` mira el texto visible (un
  `width:21.3%` no es un tipo de IVA).
- Tras la revisión independiente: las celdas de columnas no flexibles llevan `nowrap`
  explícito (la regla `td:first-child` de las plantillas, pensada para la descripción,
  partía el número de línea dígito a dígito en Prisma y Estudio cuando `#` iba primero); las
  columnas externas reservan su ancho con padding real (en Estudio apaisado «L-2040»
  partía en «L-204»/«0»); las cabeceras se miden en mayúsculas y negrita, como se imprimen.
  El contrato añade A5 vertical y A4 apaisado con 12 columnas y comprueba que cada número de
  línea es una palabra entera bajo la cabecera `#` (v3.6: 151 rojos de 510; 3.7: 0).
- A5: el título/total de cabecera (`title_font_size`) se escala con el papel compacto
  («3 913,09 €» se salía del margen en Resumen/Enmarcado) y en Prisma la etiqueta de los
  metadatos («Número de factura») puede partir por palabras. Ambos preexistentes en 3.6.

## v3.6 - 2026-09-01

- Retira el paso legado de subida a produccion de `release.yml`. La ingesta en el
  catalogo de produccion es del workflow canonico
  `beply-es/beply-k3s` `prod-plugin-artifact-ingest.yml`, y en su lugar queda un
  aviso que imprime ese camino con sus pines exactos, para que un verde signifique
  "release inmutable publicada" y nunca "fila ingestada en produccion".
- Version nueva porque `3.5` ya tenia bytes de artefacto en el catalogo: el
  contrato es inmutable y no se sobrescribe.

## v3.5 - 2026-09-01

- Cierra en falso la subida del candidato al catálogo de producción: una
  credencial ausente ya no produce un release verde sin fila ingestada, sino un
  fallo explícito con el artefacto inmutable preservado.
- La subida a producción reutiliza el mismo helper verificado que la de
  desarrollo, con checksum y tamaño fijados y relectura del testigo de la fila
  del catálogo, en lugar de un `curl` sin readback.
- Adopta el nombre de secreto canónico de la flota `BEPLY_PROD_CI_TOKEN` y la
  URL de producción por defecto, en vez de nombres que ningún repositorio tenía
  configurados.

## v3.4 - 2026-08-31

- Corrige el campo `CIF/NIF` del bloque de metadatos del diseño Enmarcado con
  roles explícitos: cliente comprador en ventas y empresa compradora en compras,
  sin duplicar allí la identidad del proveedor.
- Hace visible en toda factura rectificativa la referencia persistida a la
  original y etiqueta como motivo sus observaciones persistidas, incluso cuando
  los documentos padre o las notas estén ocultos; si falta cualquiera de esos
  datos se omite sin derivarlo ni inventarlo.
- Normaliza y deduplica la referencia original en una única frontera compartida
  por HTML y Cezpdf, incluidos los fallbacks Clásico, Banda, Resumen, Corporativo
  y Cajas con documentos padre ocultos o visibles.
- Reserva dinámicamente en el fallback Corporativo la altura de sus metadatos,
  manteniendo `Original`, `Número 2` y documentos padre por encima del separador
  y del bloque de empresa/contraparte.
- Añade un contrato sintético HTML/PDF real para identidades válidas, vacías,
  espacios, placeholders y prefijos de integración, además de base, IVA y total
  exactos en facturas ordinarias y rectificativas negativas.

## v3.3 - 2026-08-27

- Evita imprimir como identidad fiscal del comprador los placeholders de
  cliente compartido y los identificadores de integración de ALI, LYM, MAI,
  MIR, MIRR y SHP.
- Conserva el fallback desde una factura con espacios o identidad sintética al
  NIF autoritativo del cliente; cuando ambos son sintéticos, no imprime ninguno.

## v3.2 - 2026-08-27

- Trata un `cifnif` de factura compuesto sólo por espacios como ausente y
  recupera la identidad fiscal del cliente en los dos motores PDF.
- Añade un rojo unitario con la preimagen literal `"   "` y valida el efecto
  generando un PDF real, extrayendo su texto y comprobando la columna del
  comprador.

## v3.1 - 2026-08-26

- Trata un CIF/NIF compuesto sólo por espacios como ausente en ambos motores
  PDF y evita caer al CIF del cliente compartido para documentos de venta de
  marketplace.
- Conserva el fallback fiscal habitual de los documentos de proveedor y añade
  contrato unitario y prueba de efecto sobre el texto extraído del PDF real.

## v3.0 - 2026-08-26

- La plantilla de factura por defecto desglosa por línea base, porcentaje de
  IVA y total con IVA, que el render HTML calcula con el mismo criterio que el
  motor nativo.
- El reparto de 520 puntos conserva al menos 62 puntos para importes y 48 para
  el resto de columnas.
- El contrato genera el PDF real y verifica en el texto extraído el IVA, el
  total bruto, un nombre completo sintético y la ausencia de una identidad
  fiscal sintética.
- El canario focal neutraliza tanto comprador como emisor y rechaza cualquier
  etiqueta o patrón de identidad fiscal en el texto completo del PDF.
- Mantiene la fecha dentro de la caja de metadatos cuando una extensión añade
  una tercera caja, compactando únicamente esa variante del diseño Cajas.
- Añade las traducciones turcas exigidas por el catálogo actual de FacturaScripts.

## v2.9 - 2026-08-20

- Evita que la fecha y el número se recorten cuando Taller añade la tercera caja de vehículo al diseño `legacy_boxes`.
- Mantiene las tres cajas dentro del ancho útil A4 y reserva más espacio para los metadatos del documento.

## v2.8 - 2026-08-20

- Restores the four-column currency, net, taxes and grand-total summary in the legacy Boxes invoice layout.
- Renders long native `FormatoDocumento` legal footers as a wrapping running element inside the reserved page margin, instead of silently dropping the text.
- Extends the framed line area through the measured blank space and aligns the legacy header, party boxes, tax summary and warranty text with PlantillasPDF documents.
- Adds HTML and real-PDF regression contracts for complete long legal footers, lower-margin placement, legacy summary columns and dynamic bottom anchoring.

## v2.6 - 2026-08-14

- Preserves every table section when FacturaScripts reports combine a parameter page with tabular results, instead of returning only the styled report header.
- Renders trial balance, balance sheet and general ledger reports inside the active PDFStudio design, keeping its logo, colors and table styling.
- Keeps report sections in their original order and automatically uses landscape orientation for wide accounting tables such as the general ledger.
- Adds end-to-end PDF text assertions for all three BeplyInformes accounting report flows across the complete template gallery.

## v2.5 - 2026-08-14

- Places the optional total-units value before every monetary subtotal, tax breakdown and grand total in all nine PDF layouts.
- Keeps the grand total in euros as the final/rightmost summary value, including the horizontal Boxes layout.
- Adds a semantic ordering contract across every template so future layout changes cannot silently move units behind monetary totals.

## v2.3 - 2026-08-12

- Applies the configured logo position (left / center / right) in every template. Boxes, Framed and Banner were locked to the right, while Corporate, Azure, Prisma and Studio were locked to the left, so the setting was silently ignored in 7 of 9 designs.
- Centers the logo over the printable width instead of inside its own column, so "center" no longer looks right-aligned in the Classic design.
- Stops the Prisma totals from being clipped on the right: the totals column was pinned to 45% of a fixed-layout table while the amount was `nowrap`, pushing the currency outside the right margin.
- Keeps the Prisma header contact columns inside the sheet on narrow paper (A5), where the auto-layout table could not shrink below its minimum width and overflowed the page.
- Retires the Studio design from the gallery without removing it: companies that already use it keep rendering, but it is no longer offered.
- Logs a warning when the HTML engine returns nothing and a document falls back to the drawing engine, which flattens line markdown to plain text. This used to happen silently.
- Adds `Tests/run-contract.php`, a visual contract suite that measures the real PDF geometry (logo placement, margin overflow, blank pages, markdown bold/italic/lists in lines, observations and footer, across A4/A5 and both orientations).
- Wires `run-contract.php` and the previously orphaned `run-visual.php` into `scripts/run-tests.sh`, so a green suite now means the documents actually look right.
- Fixes three long-standing false failures that made the suite unusable as a signal: the A5 bottom-anchor probe only understood `padding-top` and reported `-1` for designs using `translateY`; `run-e2e` and `run-format-template` aborted with a fatal error on any environment where the global style had not been seeded; and the "render under 2s" guard charged the first design with the one-off Twig/WeasyPrint warm-up.

## v2.2 - 2026-07-29

- Uses the selected `AttachedFile` logo in the SVG fallback preview shown by the style editor, before tenant-branding or packaged Beply fallbacks.
- Invalidates cached style previews so previously generated Beply-logo thumbnails are rebuilt with the selected logo.

## v2.1 - 2026-07-29

- Shows `.jpeg` uploads in the style logo library and automatically selects the newly uploaded file.
- Resolves the selected `AttachedFile` logo in the real PDF header before legacy, tenant-branding and packaged fallbacks, while rejecting paths outside `MyFiles`.

## v2.0 - 2026-07-23

- Reorganiza la cabecera de Clásico en dos bloques alineados desde el borde superior: logo y bloque fiscal completo, intercambiando ambos al mover el logo.
- Reduce a la mitad el espacio vertical del bloque cliente/fecha/número/serie y elimina el separador redundante sobre los totales.
- Ancla dinámicamente totales, recibos y bloques finales al pie útil del documento Clásico, con cobertura PDF para facturas cortas, medias y multipágina.

## v1.25 - 2026-07-14

- Keeps totals on the same page for short corporate invoices, quotes, orders and delivery notes by applying one shared bottom-spacing safety calculation to every customer and supplier document type.
- Adds real PDF regression coverage for orphaned totals across all supported business document flows.

## v1.24 - 2026-07-06

- Adds the rich Markdown editor for document lines, observations, product descriptions and template legal text, while keeping listings/search results rendered as clean plain text.
- Improves dynamic PDF block placement, fiscal QR slots, preview generation and Studio Quote template rendering.
- Adds document PDF caching and expands local browser/PHP test coverage for rich text, templates and document layouts.

## v1.23 - 2026-06-26

- Shows IRPF in the rendered tax breakdown, with negative withholding amounts, across all HTML/PDF templates.
- Prints the IBAN of the bank account assigned to the payment method, regardless of the payment method name.
- Keeps compact A5 totals rendering valid for the Azure layout after the tax-breakdown rows became explicit.

## v1.21 - 2026-06-22

- Keeps PDFStudio line-column configuration authoritative over native `FormatoDocumento.linecols`, preventing unconfigured `RE`/`IRPF` columns from leaking into rendered documents.
- Hides configured optional percentage columns (`% Dto.`, `IVA`, `RE`, `IRPF`) when every document line has a zero value for that column.
- Adds default and content-based automatic line-column widths so description-heavy documents get more usable space when widths are left automatic.

## v1.20 - 2026-06-15

- Adds tenant white-label logo fallback for previews, HTML rendering and PDF exports.
- Keeps the admin template gallery on cached/static previews so opening `AdminBeplyPdf` does not render all previews synchronously.

## v1.18 - 2026-06-09

- Replaces packaged design fallback thumbnails and legacy aliases with real renderer previews so the gallery remains styled even before dynamic previews are available.
- Adds cache busting to static fallback thumbnail URLs used by the template gallery and side preview.

## v1.17 - 2026-06-09

- Invalidates BeplyPDFStudio preview cache after switching previews to the real HTML/PDF renderer.
- Restores the declared minimum PHP version to 8.1 so the plugin remains installable on current production runtimes.

## v1.16 - 2026-06-08

- Adds a GitHub-hosted fallback for PHP 8.4 CI and release jobs when `BEPLY_GHA_RUNNER` is not available for the repository.
- Supersedes the cancelled `v1.15` validation run without moving the existing immutable tag.

## v1.15 - 2026-06-08

- Enables tag-based GitHub releases for the PHP 8.4 validation workflow.

## v1.14 - 2026-06-08

- Adds a Tests workflow for the PHP 8.4 scanner.

- Declares PHP 8.4 as the minimum supported runtime.
- Adds a PHP 8.4 compatibility scan across plugin source files in CI.
- Aligns release metadata for the PHP 8.4 validation pass.
