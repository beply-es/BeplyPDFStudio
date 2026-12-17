# Plan de documentación: Plantillas PDF 6.9

Aplicación de templates/DOCUMENTACION.md de beply-doc. Candidata BEP-3879; antecedente BEP-3869. **FASE A READY** (textos + 32 capturas + revisión independiente PASS + esta PR documental, reglas 26–34). Publica el orquestador tras mergear el cableado #472; los vídeos son FASE B (BEP-3820).

## 0. Auditoría previa

Auditoría: core-help-audit/AUDITORIA.md, apartado 3, contrato del worker y anexo D. Nota global de la ayuda existente: 3/10; no es una nota del producto. Tag v6.9, commit 5510c4a5bbcd6d514af041a44e8745b7fce69356. El usuario autoriza documentar el resto cuando un defecto del plugin impide un flujo. D06 bloquea inclusión/exclusión de anexos y se conserva fuera de cobertura; IA queda pendiente por regla14. No se inventan una nota de producto ni aprobación de medios.

## 0b. Resumen

- Nombre público: Plantillas PDF. Raíz plantillas-pdf; media core-plantillas-pdf; ids complementarios -977000 a -977005.
- 13 guías candidatas: {'tarea': 7, 'concepto': 1, 'recorrido': 4, 'problemas': 1}; 8 requieren vídeo (FASE B). 32 capturas WebP finales inspeccionadas (`media.json`); cero vídeos nuevos.
- Natalia, usuario Natalia; narradora y Recordly aprobados por regla25.
- Caso: Suministros Levante, SL; Clínica Alameda, SL; factura guardada F2026A4.
- 11781 caracteres de narración preparados; 0 créditos consumidos. Saldo no consultable por permiso user_read; TTS no probado.
- Entorno: capturas producidas en devtono-e2e sobre el runtime propio (18502); prueba CMS de ida y vuelta aún pendiente por falta de sesión autorizada. Véase STATUS.md.

## 1. Identidad y entorno

| Campo | Valor |
| --- | --- |
| Producto | BeplyPDFStudio v6.9, 5510c4a5bbcd6d514af041a44e8745b7fce69356 |
| Core | 2025.71 real, release oficial; evidence/core-provenance.json |
| Tema / perfil | BeplyTheme8.6; ocho plugins contrastados; evidence/recording-profile-observed.json |
| Gate de perfil | OK; evidence/recording-profile-gate-2025.log; no acredita el audiovisual |
| Runtime | devtono-e2e, propio core-plantillas-pdf, 127.0.0.1:18502; sudo -n docker |
| Web de prueba | origin/main 166198f854c4903878c6b5bff6f3d2fc608f43c6; build combinado con el cargador del PR472 |
| Campaña | modules/core-plantillas-pdf; recursos aprobados de beply-videos-bt8; ningún medio anterior aprobado de nuevo |

## 2. Matriz de impacto

| Pantalla / acción | Cambio documentado | Rol / guía |
| --- | --- | --- |
| Galería y empresa | Estilo propio/heredado y reinicio de valores | Usuario con modificación; primeros-pasos, plantillas-herencia |
| Editor de estilo | Logo, colores, papel, datos, líneas, textos, contraseña | Usuario con modificación; disenar-plantilla-pdf, pdf-proteger |
| Formatos | Ámbito, selección manual/automática y ajustes parciales | Usuario con modificación; formatos-impresion |
| Documento guardado | Impresión, Más/Avanzado y revisión de importes | Usuario con acceso; pdf |
| Archivos | Consulta y revisión de páginas; inclusión bloqueada por D06 | Usuario con acceso; pdf-adjuntos y Problemas |
| Listado de facturas | Filtros, sin selección y Exportar o imprimir/Imprimir | Usuario con acceso; exportar-informe-pdf |
| Descripciones y pago | Texto enriquecido, recibos e IBAN | Problemas, con enlaces canónicos; variantes visuales pendientes |

Funcionalidad base: no se añade promoción de módulo contratable. docs/docs-sync/impact-map.json conserva las rutas y dimensiones de impacto.

## 3. Guías

| id | path | Título | Plantilla | Vídeo / capítulo | Grupo |
| --- | --- | --- | --- | --- | --- |
| documentos-correo-archivos.pdf | programa/documentos-correo-archivos/pdf | Descargar e imprimir un documento en PDF | tarea | pendiente / 04 | Imprimir, descargar y exportar |
| documentos-correo-archivos.disenar-plantilla-pdf | programa/documentos-correo-archivos/disenar-plantilla-pdf | Diseñar la plantilla PDF de tus documentos | tarea | pendiente / 02 | Personalización de documentos |
| documentos-correo-archivos.formatos-impresion | programa/documentos-correo-archivos/formatos-impresion | Crear y editar formatos de impresión | tarea | pendiente / 03 | Personalización de documentos |
| documentos-correo-archivos.pdf-adjuntos | programa/documentos-correo-archivos/pdf-adjuntos | Revisar los archivos asociados y las páginas del PDF | tarea | pendiente / 06 | Imprimir, descargar y exportar |
| documentos-correo-archivos.pdf-proteger | programa/documentos-correo-archivos/pdf-proteger | Proteger un PDF con contraseña | tarea | pendiente / 07 | Personalización de documentos |
| informes-tableros.exportar-informe-pdf | programa/informes-tableros/exportar-informe-pdf | Imprimir un listado filtrado en PDF | tarea | pendiente / 08 | Informes del core |
| documentos-correo-archivos.plantillas-herencia | programa/documentos-correo-archivos/plantillas-herencia | Cómo se combinan formato y estilo en un PDF | concepto | pendiente / 05 | Personalización de documentos |
| -977000 | plantillas-pdf | Plantillas PDF | recorrido | no aplica | suite |
| -977001 | plantillas-pdf/primeros-pasos | Elegir un diseño PDF para una empresa | tarea | pendiente / 01 | suite |
| -977002 | plantillas-pdf/formatos-y-estilos | Formatos y estilos de impresión | recorrido | no aplica | suite |
| -977003 | plantillas-pdf/exportacion-adjuntos-e-informes | Imprimir documentos y listados y revisar archivos asociados | recorrido | no aplica | suite |
| -977004 | plantillas-pdf/asistente-ia-y-documentos-chat | Orientarse entre documentos y archivos | recorrido | no aplica | suite |
| -977005 | plantillas-pdf/glosario-y-preguntas-frecuentes | Resolver problemas al imprimir un PDF | problemas | no aplica | suite |

Grupos complementarios: [{"id": "diseno", "title": "Diseño y formatos", "paths": ["primeros-pasos", "formatos-y-estilos"]}, {"id": "impresion", "title": "Impresión y archivos", "paths": ["exportacion-adjuntos-e-informes", "asistente-ia-y-documentos-chat", "glosario-y-preguntas-frecuentes"]}]

Canónicos: plantillas-herencia explica base+formato; Formas de pago y Biblioteca se enlazan sin modificar sus claves. La antigua entrada de IA queda como índice de documentos, sin prometer funciones desconectadas.

## 4. Contenido por guía

### programa/documentos-correo-archivos/pdf · tarea

Descarga un documento guardado y comprueba su número, destinatario, líneas, impuestos y total.

1. Abre Ventas → Facturas y localiza la factura que necesitas. Puedes buscar por su número o cliente. Para otros documentos, abre su listado de ventas o compras.
2. Abre la factura y revisa la empresa emisora, el cliente, la fecha, el estado, las líneas, los impuestos y el total. El PDF se obtiene del documento guardado: termina cualquier cambio y guarda antes de imprimir.
3. Pulsa Imprimir. El navegador abre el PDF. Si bloquea la ventana, permite las ventanas emergentes para el programa y vuelve a pulsar el botón.
4. Comprueba el resultado: compara el número, la empresa, el destinatario, las cantidades, los precios y los importes del PDF con la ficha. Con Ocultar IVA desactivado, compara los impuestos y el total. Con Ocultar IVA, comprueba que el PDF muestra el neto como total y que omite el desglose y las columnas fiscales. Si aparecen recibos, compara sus importes por separado con los recibos de la ficha. Revisa también los datos y vencimientos de pago que hayas decidido mostrar. Descarga o imprime el archivo desde el visor del navegador.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/documentos-correo-archivos/disenar-plantilla-pdf · tarea

Elige un diseño y ajusta logotipo, colores, página, datos visibles, columnas y textos.

1. Abre Ajustes → Plantillas PDF. En Plantillas revisa la galería. Si aparece Empresa, selecciona la que vas a configurar.
2. En el diseño activo, pulsa Configurar. Si aparece Heredado, pulsa Personalizar para esta empresa para crear primero su configuración propia. Para elegir otro diseño, pulsa Usar esta plantilla. Tanto Personalizar para esta empresa como Usar esta plantilla parten de los valores iniciales del diseño elegido: anota antes los ajustes que quieras volver a introducir.
3. En Logo, elige el logotipo, la posición y el tamaño. En Colores, ajusta los colores del documento. Guarda cada pestaña modificada y revisa la vista previa.
4. Abre las pestañas horizontales Página y tipografía y Datos visibles. Configura papel, orientación, márgenes y fuente; marca solo los datos que quieres imprimir. Guarda los cambios.
5. En Líneas, revisa las columnas que necesitas: campo, orden, alineación, tipo y ancho relativo. Ajusta los anchos para que la descripción y los importes sean legibles. Pulsa Guardar en cada fila modificada. Añadir abre el formulario de una columna nueva; guárdala, vuelve a abrir la ficha y comprueba el orden en Líneas.
6. En Textos, prepara el texto final, el pie, la imagen de pie y el agradecimiento que necesites. Guarda y comprueba la vista previa. La contraseña se configura aparte en proteger un PDF.
7. Comprueba el resultado: abre una factura guardada y pulsa Imprimir. Revisa en el PDF el diseño, el logotipo, los textos y las columnas con los datos reales del documento. Si hay un formato específico, comprueba también sus ajustes porque pueden prevalecer.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/documentos-correo-archivos/formatos-impresion · tarea

Prepara un formato con sus textos, datos visibles y columnas para un documento, empresa o serie.

1. Abre Ajustes → Plantillas PDF y entra en Formatos. Pulsa Nuevo o abre un formato existente que puedas editar.
2. En Formato de impresión, completa el Nombre y el Título que aparecerá en el PDF, con un máximo de treinta caracteres cada uno. Puedes elegir un Logotipo y escribir un Texto adicional.
3. En Aplicar, elige el Tipo de documento, la Empresa cuando aparezca: es obligatoria si gestionas varias empresas y la Serie si quieres limitarlo. Marca Aplicar automáticamente a si quieres usarlo al imprimir los documentos que coincidan. Guarda.
4. Revisa Datos visibles, Textos y Líneas. Decide qué bloques se imprimen, prepara el agradecimiento o la imagen de pie y ajusta las columnas. Guarda cada pestaña de ficha modificada. En Líneas, pulsa Guardar en cada fila que cambies; Añadir abre la ficha de una columna nueva: guárdala, vuelve a abrir la ficha del formato y comprueba el orden en Líneas.
5. Abre una factura u otro documento guardado que coincida con el ámbito del formato. Para probarlo manualmente, abre Más → Avanzado, selecciona el Formato, elige Imprimir en Opción y pulsa Aceptar. La selección manual prevalece sobre la aplicación automática.
6. Comprueba el resultado: el PDF muestra el título, los textos, los bloques visibles y las columnas aplicables; Ocultar IVA también retira las columnas fiscales. Con Ocultar IVA desactivado, compara los impuestos y el total con la ficha. Con Ocultar IVA, comprueba que el PDF muestra el neto como total y que omite el desglose y las columnas fiscales. Si aparecen recibos, compara sus importes por separado con los recibos de la ficha. Si marcaste el uso automático, repite con Imprimir y comprueba que se aplica sin elegirlo manualmente.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/documentos-correo-archivos/pdf-adjuntos · tarea

Consulta los archivos de un documento y comprueba qué páginas contiene su PDF antes de compartirlo.

1. Abre el documento guardado que quieres compartir y entra en Archivos.
2. Comprueba el nombre de cada archivo asociado. Abre el que necesites revisar y confirma que corresponde al documento. Vuelve a la ficha.
3. Pulsa Imprimir para generar un PDF nuevo.
4. Comprueba el resultado: revisa todas las páginas del PDF, su orden y legibilidad. Confirma qué archivos aparecen antes de compartirlo. Con Ocultar IVA desactivado, compara los impuestos y el total con la ficha. Si está activado, comprueba el neto como total y la ausencia del desglose y las columnas fiscales; compara por separado los importes de los recibos si aparecen.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/documentos-correo-archivos/pdf-proteger · tarea

Configura una contraseña en el estilo y comprueba que el PDF la solicita al abrirse.

1. Abre Ajustes → Plantillas PDF y elige la empresa si aparece. Si el diseño está En uso, pulsa Configurar. Si muestra Heredado, consulta cómo se combinan formato y estilo y anota los ajustes que quieras conservar. Pulsa Personalizar para esta empresa: se abre el editor con los valores iniciales del diseño y tendrás que volver a introducir esos ajustes.
2. Entra en Avanzado. Escribe una clave en Contraseña del PDF y pulsa Guardar. Evita que otras personas vean la clave mientras la escribes.
3. Abre una factura guardada de esa empresa que use el estilo y pulsa Imprimir. Descarga el archivo si el visor del navegador lo requiere.
4. Abre el PDF. Comprueba que pide una contraseña antes de mostrar su contenido. Introduce la clave por el canal seguro de tu visor.
5. Comprueba el resultado: el archivo se abre con la clave correcta y conserva las páginas, datos e importes del documento. Si lleva adjuntos, revisa también esas páginas. Comunica la contraseña por un canal separado del archivo.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/informes-tableros/exportar-informe-pdf · tarea

Aplica filtros a un listado y comprueba sus filas en el PDF generado.

1. Abre Ventas → Facturas y selecciona los filtros que necesitas para el listado: por ejemplo, cliente, estado o fechas. Aplica la búsqueda y comprueba qué filas aparecen.
2. Confirma los filtros y el orden, desmarca todas las filas y vuelve a la primera página antes de imprimir. Con filas marcadas se imprimen los documentos seleccionados en lugar de la tabla del listado.
3. Abre Exportar o imprimir en la barra del listado y elige Imprimir. Espera a que se abra el PDF de la tabla.
4. Comprueba el resultado: el título y las filas corresponden al listado filtrado. Comprueba las columnas incluidas en el archivo: el selector Columnas de la pantalla no configura las columnas del PDF. Compara los documentos y los totales visibles con la pantalla; revisa todas las páginas antes de descargar o imprimir el PDF.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### programa/documentos-correo-archivos/plantillas-herencia · concepto

Comprende qué ajustes vienen de la empresa o del estilo general y cuáles aporta el formato de impresión.

Elementos: Qué hace cada elemento, Formato de impresión, Estilo de empresa, Estilo general heredado, Referencia, Si algo falla, Siguiente paso

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf · recorrido

Elige el aspecto de tus documentos, imprímelos, protege sus PDF y revisa sus archivos asociados.

Elementos: Orientarse, Capítulos

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf/primeros-pasos · tarea

Selecciona un diseño y comprueba cuándo la empresa usa un estilo propio o heredado.

1. Abre Ajustes → Plantillas PDF y entra en Plantillas. Si gestionas varias empresas, elige la que necesitas en Empresa.
2. Revisa la tarjeta del diseño activo. En uso identifica un estilo propio. Heredado indica que la empresa utiliza el estilo por defecto.
3. Si el estilo es heredado, pulsa Personalizar para esta empresa para crear su configuración propia. Para elegir otro diseño, pulsa Usar esta plantilla en su tarjeta. Ambas acciones parten de los valores iniciales del diseño. Al personalizar una empresa que hereda, se conserva el diseño elegido, pero tendrás que volver a introducir las personalizaciones del estilo heredado que quieras mantener.
4. El editor se abre para que puedas personalizar el estilo. Ajusta lo que necesites, guarda y sigue la guía del editor para conocer sus pestañas.
5. Comprueba el resultado: vuelve a la galería y verifica la empresa y el diseño activo. Abre una factura guardada de esa empresa, pulsa Imprimir y revisa el diseño en el PDF. Si conserva otra apariencia, revisa la prioridad del formato.

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf/formatos-y-estilos · recorrido

Elige qué configuración necesitas antes de cambiar un PDF.

Elementos: Guías prácticas

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf/exportacion-adjuntos-e-informes · recorrido

Genera un PDF y revisa sus páginas y datos antes de compartirlo.

Elementos: Guías prácticas

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf/asistente-ia-y-documentos-chat · recorrido

Encuentra la impresión de documentos y los archivos asociados a cada operación.

Elementos: Guías de documentos

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

### plantillas-pdf/glosario-y-preguntas-frecuentes · problemas

Revisa diseño, adjuntos, protección y permisos cuando el PDF no sale como esperas.

Elementos: Qué ocurre, Datos y presentación, Texto enriquecido, Datos bancarios, Si sigue fallando

Campos, variantes, errores y continuación: fuente canónica suite/core-pages.json o suite/plugin-help-plantillas-pdf.json, conservando sus anclas. Registro: sin verifiedAt/functionalTestAt hasta completar la comprobación correspondiente; no son fechas ficticias para pasar tests.

## 5. Capturas

30 planificadas y1 bloqueada por D06, 31 entradas conservadas; cero producidas. Nombres finales con hash solo al existir bytes revisados.

| Nombre previsto | Guías | Estado y prueba requerida |
| --- | --- | --- |
| menu-plantillas-hash12.webp | plantillas-pdf, disenar-plantilla-pdf, primeros-pasos | planned-not-captured: Menú de Ajustes entero, con Plantillas PDF y contexto visible |
| galeria-empresa-hash12.webp | plantillas-pdf, primeros-pasos | planned-not-captured: Empresa identificada y tarjeta activa del mismo ámbito |
| empresa-heredada-hash12.webp | primeros-pasos, plantillas-herencia | planned-not-captured: Heredado y Personalizar para esta empresa |
| empresa-propia-hash12.webp | primeros-pasos, plantillas-herencia | planned-not-captured: En uso y Configurar, empresa correcta |
| estilo-logo-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| estilo-colores-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| estilo-papel-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| estilo-datos-visibles-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| estilo-lineas-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| estilo-textos-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Pestaña real completa y ajuste legible, un solo recuadro rojo |
| pdf-diseno-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Logo, texto y columnas; número/datos/importes coinciden con ficha |
| formatos-lista-hash12.webp | formatos-impresion | planned-not-captured: Listado y acción Nuevo |
| formato-datos-hash12.webp | formatos-impresion | planned-not-captured: Nombre, título, tipo, empresa, serie y autoaplicación del mismo caso |
| formato-visibilidad-hash12.webp | formatos-impresion | planned-not-captured: Ajustes efectivos del formato propio |
| formato-textos-hash12.webp | formatos-impresion | planned-not-captured: Agradecimiento e imagen de pie del formato si se usan |
| formato-lineas-hash12.webp | formatos-impresion | planned-not-captured: Columnas del formato; no reutilizar la captura del estilo |
| formato-resultado-hash12.webp | formatos-impresion, plantillas-herencia | planned-not-captured: Título del formato y datos de F2026A4 en el mismo archivo |
| facturas-lista-hash12.webp | pdf | planned-not-captured: Mismo número y total que la ficha |
| factura-ficha-hash12.webp | pdf | planned-not-captured: Cuatro unidades por línea, neto 294, IVA 61.74, RE 15.29 y total 371.03; confirmar otra vez en 2025.71 |
| factura-pdf-hash12.webp | pdf | planned-not-captured: Mismos datos e importes; sin confundir vista previa y factura real |
| adjunto-archivos-hash12.webp | pdf-adjuntos | planned-not-captured: Archivo de condiciones realmente vinculado |
| adjunto-imprimir-hash12.webp | pdf-adjuntos | blocked-product-D06: Marca guardada y estilo permite Imprimir adjuntos |
| adjunto-pdf-hash12.webp | pdf-adjuntos | planned-not-captured: PDF nativo completo revisado; no atribuir inclusión de anexos al flujo bloqueado D06. |
| proteger-control-hash12.webp | pdf-proteger | planned-not-captured: Campo vacío; ninguna contraseña visible |
| proteger-peticion-hash12.webp | pdf-proteger | planned-not-captured: Petición real sin clave visible; apertura verificada por separado |
| informe-filtro-hash12.webp | exportar-informe-pdf | planned-not-captured: Condición aplicada y filas de resultado |
| informe-resultado-hash12.webp | exportar-informe-pdf | planned-not-captured: Filas y totales corresponden exactamente al filtro |
| movil-menu-hash12.webp | plantillas-pdf, primeros-pasos | planned-not-captured: Entrada Plantillas PDF, sin scroll horizontal |
| movil-editor-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Controles accesibles, guardar probado, sin desbordamiento de la página |
| texto-enriquecido-editor-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Editor real, modos Visual/Markdown y Aceptar; sin confundir el documento con una factura emitida. |
| texto-enriquecido-pdf-hash12.webp | disenar-plantilla-pdf | planned-not-captured: Negrita, lista, saltos y total del mismo presupuesto, tras guardar y reabrir. |

CAPTURAS-PLAN.json conserva dispositivo, pantalla y selector. El alt se redactará desde la toma real, sin nombres internos ni datos privados. Las páginas Recorrido/Problemas comparten las capturas pertinentes; no se declara una excepción visual para evitar producirlas.

## 6. Flujos y diagramas

Concepto plantillas-herencia: bloque compartido flow; decisión formato manual/automático y base empresa/general, combinación final de ajustes. Un formato no sustituye diseño, papel, colores, tipografía ni contraseña. Pendiente navegación visual1440/390 y toma real del diagrama.

## 7. Vídeos y guiones

Ocho guiones en guiones/ e index.json. Natalia, eleven_v4_turbo y timestamps de ElevenLabs directo. Ensayo íntegro sin voz obligatorio antes de TTS. Intro, música y cierre aprobados; no se crean recursos alternativos. Portada, recorrido y resultado del mismo caso. Duración pendiente del ensayo, no inferida a partir de caracteres.

Los scenarios son storyboards sin ejecución; no se presentan acciones vacías como recorridos hechos. Las sondas reales de sources/inspect-ui.mjs son diagnósticas, sin capturas. No sustituyen el recorder compartido. Contraseña privada fuera de cámara; apertura nativa y procedimiento audiovisual aún por comprobar.

## 8. Caso y siembra

Empresa1 Suministros Levante, SL; empresa2 Levante Servicios, SL para herencia. F2026A4, Clínica Alameda, SL; cuatro unidades de papel a24,50 y cuatro de tóner a49,00: neto294,00; IVA61,74; recargo15,29; total371,03. Estilo propio id2, formato id12 Factura Levante. Fixtures SVG fuente en seed/, binarios fuera de Git. seed/seed-own.php añade segunda empresa y nombre público con modelos del core; partir del dump autorizado del entorno y verificar números, no asumirlos en otra instalación.

Comprobado: PDF primario, manual y automático; logo/ancho de columna al reabrir; salida sin IVA neto294,00 con recibo371,03; protección rechaza sin/incorrecta clave y permite la correcta mediante parser. Listado completo de dos páginas y filtro de una fila comprobados; texto enriquecido guardado/reabierto/exportado/restaurado desde base estable. Galería de empresa propia/heredada comprobada. Apertura en visor y todas las variantes completas siguen pendientes. D06 confirmado en subida, edición y selección de Biblioteca. Congelación y reset previo a grabación pendientes; no restaurar ni tocar plantilla ajena.

## 9. Recomendaciones contextuales

No promoción de módulo; docs/help-recommendations.json vacío de forma explícita. Los enlaces de ayuda core son los canónicos del ámbito.

## 10. Publicación y validación

No autorizada publicación por este worker. staging/ vacío; medios futuros help-media/beply-web/core-plantillas-pdf/. apply-to-web.mjs modifica solo claves propias, rechaza conflictos y requiere READY/PASS para uso final. PR documental75 DRAFT, cableado472 OPEN. No merge ni tag.

Build1217 páginas y gates editorial/prepublish/guardrails/ámbito pasan en candidata combinada. Tests174/179: pendientes contadores del catálogo/Conceptos, fixture de cinco pasos del diseñador, fechas aún no verificadas y relevancia de contraseña olvidada. No se cambian controles para silenciarlos. Gates plugin/coordinación bloquean evidencia final incompleta. Revisión independiente de texto aceptada en r8 por SHA; ninguna revisión audiovisual final.

## 11. Gate documentación completa

- [x] Producto/tag identificados y perfil/core efectivos contrastados.
- [x] Trece fuentes candidatas y aplicación quirúrgica/idempotente.
- [x] Revisión estática independiente del texto dentro del alcance documentable.
- [ ] Inventario y todas las variantes funcionales cerradas.
- [ ] Capturas/menús por paso y navegación1440/390 revisadas.
- [ ] Ensayo sin voz; voz, ASR y pronunciación comprobados.
- [ ] Ocho vídeos finales con intro, portada, recorrido, resultado y cierre.
- [ ] CFR30/1, LUFS, VTT, póster, marcadores/avisos, perfil y sincronía en verde.
- [ ] Editabilidad/regeneración del CMS comprobada sin pérdida.
- [ ] media.json, reviews por SHA y quality.json completos.
- [ ] Revisión independiente final con PASS literal y READY.
