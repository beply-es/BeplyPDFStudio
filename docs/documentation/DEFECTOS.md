# Defectos y limitaciones observadas — Plantillas PDF

Estado inicial histórico: el runtime no estaba creado y no se habían ejecutado recorridos. Tras la REGLA 25 se creó el entorno propio y se comprobó la primera salida PDF en el core real 2025.71. Las pruebas completas y los medios finales siguen pendientes; el espacio actual vuelve a estar por debajo del umbral vigente de 8 GB. Las contradicciones de importes, interfaz y capturas ya señaladas por BEP-3869 pertenecen a la ayuda existente y motivan esta candidata.

La conexión de IA del entorno está pendiente por regla 14. Los flujos de documento/hoja/presentación y propiedad/versiones no se simulan ni se anuncian como documentados.

La deuda D01–D05 existente en el repo se mantiene pendiente; este PR documental en borrador no la salda.

## Comprobaciones tras REGLA 25
- Observado en Estilo PDF → Logo: la etiqueta visible es «Logo (ruta en MyFiles)», aunque el control usa «Seleccionar archivo» de Biblioteca. Expone un nombre de carpeta en interfaz de usuario. Evidencia: evidence/style-ui.json; también XMLView/BpsLogo.xml y Translation/es_ES.json del tag. No se toca código del plugin. La guía se refiere a Logo y a Seleccionar archivo.
- Incidencia del entorno, resuelta: la imagen de runtime generaba FS_DEBUG=true aunque la variable de entorno decía false. Corregida solo la configuración PHP de la copia propia; valor false verificado y pie de depuración ausente en la inspección posterior.

## Hallazgos del revisor independiente contrastados con el código
- v6.9: la casilla general Imprimir adjuntos no condiciona la anexión final. PDFExport::printableAttachmentPdfs() selecciona las relaciones por beply_pdf_print sin consultar config->printAttachments. Riesgo de incluir un archivo que se pretendía excluir mediante el control general. Se retira ese requisito de la ayuda: la exclusión se hace en la relación de cada archivo y se comprueba un PDF nuevo. Pendiente de prueba funcional completa del caso propio; no se modifica código del plugin. Fuentes: Lib/Export/PDFExport.php:1850 y Extension/View/DocFiles_form{Add,Edit}Body.html.twig.
- v6.9: la ruta alternativa de dibujo no conserva la representación sin IVA igual que el render HTML. No se usará esa ruta para acreditar el resultado del tutorial. Se comprueba Producer=WeasyPrint 62.3 en el PDF real capturado por la acción nativa de 2025.71; no es una toma ni un medio final. La guía exige comprobar neto/impuestos y recibos por separado antes de compartir.
- En Moderno, Ocultar formas de pago también oculta la tabla de recibos, mientras que en Clásico afecta a su columna. Se documenta el efecto real por diseño sin prometer que las tres opciones de pago sean equivalentes. Fuente: Templates/html/azure.html.twig:365 y standard.html.twig:294.

La variante de certificaciones no se documenta en este perfil core: el módulo opcional no está instalado y su opción está oculta. La validación que rechaza certificaciones con salida sin IVA no se presenta como un defecto del plugin ni como una función probada.

## D06 — Integración de anexos con Biblioteca2.0 (contraste estático)
La revisión independiente r3 identifica que AttachmentActionHandler no transfiere beply_pdf_print al subir/elegir/editar y LibraryService no la persiste. Además, la casilla de edición no tiene atributo form y queda fuera del formulario enviado por Guardar. Fuentes del ZIP oficial: View/Tab/DocFiles.html.twig:44,86,96; Lib/AttachmentActionHandler.php:76,85,103; Lib/LibraryService.php:201,292. No se toca código. Se retiran las instrucciones de inclusión/exclusión de anexos de la ayuda candidata; pdf-adjuntos se limita a consultar los archivos asociados y comprobar las páginas generadas. La inclusión solicitada no se declara cubierta. Pendiente confirmar por UI los tres caminos y derivar corrección al propietario del plugin.

D06 confirmado parcialmente en el core2025.71: se sube condiciones-suministro.pdf con la marca activada; al reabrir queda desmarcada. Se vuelve a activar en la fila y guardar; al reabrir sigue desmarcada. Evidencias attach-upload-reopen-r5.json y attach-edit-reopen-r5.json. El PDF nativo de aplicación automática no incluye el texto de condiciones. Falta confirmar por separado la selección desde Biblioteca; no se presenta esa tercera vía como probada.

D06 tercera vía confirmada: se marca Imprimir en documento en el formulario de alta, se elige un logo existente desde Biblioteca y se adjunta. Al reabrir, la nueva relación también está desmarcada (evidence/attach-picker-reopen-r7.json). Los tres caminos nativos confirman el contraste estático. No se toca código ni se cambia la BD para hacer pasar un resultado.
