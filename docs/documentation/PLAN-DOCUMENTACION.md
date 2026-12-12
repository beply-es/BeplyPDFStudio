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
