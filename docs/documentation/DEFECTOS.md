# Defectos y limitaciones observadas — Plantillas PDF

BeplyPDFStudio v6.9 (5510c4a5), FacturaScripts 2025.71, BeplyTheme 8.6. Entorno propio de
captura en devtono-e2e (puerto 18502); recorridos verificados el 2026-12-14.

La deuda D01–D05 preexistente del repo se mantiene pendiente; el PR documental no la salda.
La conexión de IA del entorno sigue pendiente por regla 14: los flujos de
documento/hoja/presentación y propiedad/versiones no se simulan ni se anuncian como
documentados. Incidencia de entorno resuelta (no es defecto del plugin): la imagen de
runtime generaba FS_DEBUG=true aunque la variable decía false; corregida solo la
configuración PHP de la copia propia y verificado false.

### D01 · La etiqueta del logo expone «ruta en MyFiles»

- Versión: v6.9. Pantalla: Estilo PDF → Logo.
- Pasos: abrir un estilo PDF y entrar en la pestaña Logo.
- Esperado: una etiqueta orientada al usuario («Logotipo»). Obtenido: «Logo (ruta en
  MyFiles)», aunque el control es «Seleccionar archivo» de Biblioteca. Expone un nombre
  de carpeta interna en la interfaz.
- Gravedad: baja. Evidencia: `evidence/style-ui.json`; XMLView/BpsLogo.xml y
  Translation/es_ES.json del tag. Captura móvil `movil-editor` también lo muestra.
- Documentación afectada: la guía dice «Logo» y «Seleccionar archivo», sin reproducir la
  etiqueta; sin pendiente funcional.

### D02 · La casilla general «Imprimir adjuntos» no condiciona la anexión

- Versión: v6.9. Pantalla: Estilo PDF → Avanzado / Archivos del documento.
- Pasos: contrastado en código (PDFExport::printableAttachmentPdfs() selecciona las
  relaciones por `beply_pdf_print` sin consultar la configuración general).
- Esperado: desmarcar el control general excluye los anexos. Obtenido: riesgo de incluir
  un archivo que se pretendía excluir con el control general.
- Gravedad: media. Evidencia: Lib/Export/PDFExport.php:1850 y
  Extension/View/DocFiles_form{Add,Edit}Body.html.twig del tag.
- Documentación afectada: ninguna instrucción promete el control general; la inclusión
  individual queda además bloqueada por D06.

### D03 · La ruta alternativa de dibujo no conserva la salida sin IVA

- Versión: v6.9. Pantalla: exportación PDF (ruta de dibujo alternativa).
- Pasos: contrastado en código contra el render HTML; no se usa esa ruta en la ayuda.
- Esperado: «Ocultar IVA» presenta el neto como total y omite impuestos en ambas rutas.
  Obtenido: la ruta alternativa no conserva esa representación igual que el HTML.
- Gravedad: media. Evidencia: PDF real por la acción nativa con Producer WeasyPrint 62.3
  (total 371,03 €; sin IVA: neto 294,00 € como total).
- Documentación afectada: las guías exigen comprobar neto, impuestos y recibos por
  separado antes de compartir; sin pendiente de capturas.

### D04 · «Ocultar formas de pago» también oculta los recibos en Moderno

- Versión: v6.9. Pantalla: Estilo PDF → Datos visibles; plantillas Moderno y Clásico.
- Pasos: activar «Ocultar formas de pago» en Moderno.
- Esperado: se oculta solo la columna o el bloque de formas de pago. Obtenido: en Moderno
  también desaparece la tabla de recibos; en Clásico solo afecta a su columna.
- Gravedad: baja. Evidencia: Templates/html/azure.html.twig:365 y
  standard.html.twig:294 del tag.
- Documentación afectada: se documenta el efecto real sin prometer equivalencia entre
  diseños; sin pendiente.

### D05 · (resuelta en entorno) FS_DEBUG=true pese a la variable false

- Versión: imagen de runtime del entorno de captura, no el plugin.
- Pasos: arrancar el runtime propio y comprobar el pie de depuración.
- Esperado/Obtenido: la imagen escribía FS_DEBUG=true aunque el entorno decía false.
  Corregida solo la configuración PHP de la copia propia; verificado false.
- Gravedad: baja (entorno). Evidencia: comprobación tras REGLA 25 (2026-12-12).
- Documentación afectada: ninguna.

### D06 · La marca «Imprimir en el documento» de un adjunto no persiste (Biblioteca 2.0)

- Versión: v6.9 con BeplyBiblioteca 2.0. Pantalla: ficha de documento → Archivos.
- Pasos (tres caminos, todos pierden la marca al reabrir): (1) subir un PDF marcando
  «Imprimir en el documento»; (2) activar la casilla en la fila y Guardar; (3) marcarla en
  el alta y elegir un archivo existente desde Biblioteca.
- Esperado: la relación guarda la marca y el PDF incluye las páginas del archivo.
  Obtenido: al reabrir, la marca está desmarcada en los tres caminos; el PDF generado no
  incluye el anexo. Además, la casilla de edición no tiene atributo `form` y queda fuera
  del formulario enviado por Guardar.
- Gravedad: alta. Evidencia: `evidence/attach-upload-reopen-r5.json`,
  `evidence/attach-edit-reopen-r5.json`, `evidence/attach-picker-reopen-r7.json`;
  View/Tab/DocFiles.html.twig:44,86,96; Lib/AttachmentActionHandler.php:76,85,103;
  Lib/LibraryService.php:201,292 (contraste r3 y confirmación nativa r5/r7).
- Documentación afectada: **pendiente por D06** en PLAN.md — `pdf-adjuntos` se limita a
  consultar archivos asociados y revisar las páginas del PDF; la inclusión/exclusión de
  anexos no se declara cubierta y su captura `adjunto-pdf` no se publica. Se completará
  tras corregir el defecto, antes de la FASE B de vídeos.

### D07 · «Contraseña del PDF» se aplica por estilo y protege también exportaciones posteriores

- Versión: v6.9. Pantalla: Estilo PDF → Avanzado.
- Pasos: guardar una contraseña en el estilo y exportar cualquier documento con ese
  estilo (también listados y presupuestos).
- Esperado: podría esperarse que la clave afecte solo a lo que se protege a propósito.
  Obtenido: todo PDF posterior del estilo nace protegido hasta borrar la clave; las
  capturas de la Fase A tuvieron que recapturarse tras limpiarla.
- Gravedad: baja. Evidencia: `pdfinfo` Encrypted en exportaciones de las sondas
  (2026-12-14, entorno propio) y captura `proteger-control`.
- Documentación afectada: `pdf-proteger` explica que la clave vive en el estilo
  Avanzado; sin pendiente. Se anota por exhaustividad (regla 27).

La variante de certificaciones no se documenta en este perfil core: el módulo opcional no
está instalado y su opción está oculta. La validación que rechaza certificaciones con
salida sin IVA no se presenta como defecto del plugin ni como función probada.

### D08 · El widget de fecha de la ficha pinta formato EE. UU. pese al idioma es_ES

- Versión: v6.9 con BeplyTheme 8.6. Pantalla: ficha de factura → campo Fecha.
- Pasos: abrir F2026A4 (fecha real 2026-12-06) con un usuario en es_ES.
- Esperado: «06/12/2026». Obtenido: «12/06/2026» (mm/dd), mientras el listado y el PDF
  usan «06-12-2026» y el aviso de vencimiento «6 ene 2027». Mismo patrón horario en
  Estilo PDF → Avanzado («12/14/2026, 08:11:43 PM», corregido por recorte en la captura).
- Gravedad: baja. Evidencia: captura anterior `factura-ficha-fe8f9efd53bf` (r1/r2) y
  campos readonly de Avanzado; usuario Natalia con langcode es_ES en la BD del entorno.
- Documentación afectada: la captura de la guía de PDF se recorta a líneas/totales para
  no mostrar la fecha contradictoria; el texto no cita ese formato. Pendiente del tema.
