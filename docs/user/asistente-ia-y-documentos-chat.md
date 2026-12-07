# Asistente IA y documentos del chat

Desde el chat de **Bep** puedes crear documentos ofimáticos versionados, consultar o ajustar plantillas y formatos de impresión, generar PDFs de documentos del ERP y consultar o editar textos imprimibles, siempre bajo los permisos de tu usuario.

> **Disponibilidad:** que una herramienta exista en el módulo no implica que esté activa en todos los chats desplegados; depende de tu rol y de las capacidades habilitadas en tu entorno.

## 1. Documentos y ofimática en el chat

En el modo de documentos del chat puedes trabajar con tres tipos de archivo:

- **Documentos** (descarga en **PDF** y **DOCX**).
- **Hojas de cálculo** (descarga en **XLSX** y **CSV**; cada archivo CSV corresponde a una sola hoja).
- **Presentaciones** (descarga en **PPTX** y **PDF**).

### Reglas clave de los documentos del chat

- **Propiedad y privacidad**: cada documento pertenece a su usuario creador. Si intentas abrir un documento de otro usuario o inexistente, el visor indica que no está disponible (distinto de un error técnico al generar el archivo).
- **Versiones**: cada guardado crea una nueva revisión hasta un tope de **50 versiones** por documento. Puedes ampliar el contenido dentro de la misma versión con la operación de añadido.
- **Estilos del chat independientes**: los estilos guardados para documentos del chat tienen alcance personal o de empresa y son **independientes** de las plantillas de facturas del ERP. Aplicar un estilo a un documento del chat actualiza su revisión.

## 2. Diferencia entre consultar, generar archivo y modificar

Antes de pedir una acción al asistente, ten en cuenta el tipo de efecto:

| Tipo de operación | Qué hace | Revisión y permisos |
| --- | --- | --- |
| **Consulta (solo lectura)** | Muestra diseños, plantillas, formatos, textos o adjuntos sin cambiar nada. | Sin revisión previa; exige permiso de acceso a la página correspondiente. |
| **Generación de archivo** | Crea una vista previa o genera el PDF de un documento del ERP y lo deja disponible para descargar sin editar la ficha comercial. | Exige permiso de acceso y, para documentos del ERP, permiso **Exportar** sobre esa ficha. |
| **Mutación con revisión** | Modifica plantillas, formatos, descripciones, observaciones o marca de adjunto imprimible. | Requiere revisión y confirmación del usuario y permiso de modificación/borrado en el ERP. |
| **Guardado en modo Documentos** | Guarda o amplía documentos, hojas, presentaciones y estilos propios del chat. | Se ejecuta dentro de tu espacio de chat respetando empresa y propietario. |

Comprueba siempre la **empresa**, el **propietario**, el **tipo de documento/serie** y el **alcance del cambio** antes de aprobar una modificación.

## 3. Catálogo completo de herramientas IA (34)

### Documentos y ofimática del chat (9)

- **Consultar catálogo, listado, detalle y estilos**: `beplypdfstudio.document_catalog`, `beplypdfstudio.document_list`, `beplypdfstudio.document_get`, `beplypdfstudio.document_style_list`.
- **Crear, ampliar y guardar documentos, hojas, presentaciones y estilos**: `beplypdfstudio.document_save`, `beplypdfstudio.document_append`, `beplypdfstudio.document_style_save`, `beplypdfstudio.spreadsheet_save`, `beplypdfstudio.presentation_save`.

### Plantillas, formatos y exportación (17)

- **Consultar diseños, plantillas y formatos (6)**: `beplypdfstudio.list_designs`, `beplypdfstudio.list_templates`, `beplypdfstudio.get_template`, `beplypdfstudio.list_print_formats`, `beplypdfstudio.get_print_format`, `beplypdfstudio.get_applicable_format`.
- **Generar vista previa o PDF descargable (2)**: `beplypdfstudio.preview_template`, `beplypdfstudio.generate_document_pdf`.
- **Modificar plantillas y formatos con revisión (9)**: `beplypdfstudio.apply_design`, `beplypdfstudio.duplicate_template`, `beplypdfstudio.update_template`, `beplypdfstudio.set_template_columns`, `beplypdfstudio.delete_template`, `beplypdfstudio.create_print_format`, `beplypdfstudio.update_print_format`, `beplypdfstudio.update_print_format_design`, `beplypdfstudio.delete_print_format`.

### Puentes al ERP para textos imprimibles y adjuntos (8)

- **Descripción enriquecida de producto**: `beplypdfstudio.get_product_pdf_description`, `beplypdfstudio.update_product_pdf_description`.
- **Observaciones del documento**: `beplypdfstudio.get_document_pdf_observations`, `beplypdfstudio.update_document_pdf_observations`.
- **Descripciones de líneas de venta**: `beplypdfstudio.list_sales_pdf_line_descriptions`, `beplypdfstudio.update_sales_pdf_line_description`.
- **Adjuntos marcados para imprimir**: `beplypdfstudio.list_document_print_attachments`, `beplypdfstudio.set_document_attachment_print`.
