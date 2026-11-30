# Plan: BeplyPDFStudio 5.6, tools IA de plantillas y formatos (beply.tools/v1)

Alcance confirmado por Tono (30-11-2026, TASK-269): Bep y el conector MCP gestionan las plantillas
PDF de punta a punta con lo mismo que permite la UI. Versión 5.6 como tag no oficial (sin
documentación ni marketing; deuda registrada en `DEUDA.md`). Sin rollout.

## 0. Resumen

- Se amplía `Lib/BeplyToolProvider.php` (que ya publica las 9 tools del modo Documentos del chat,
  sin cambios) con 17 tools de plantillas, formatos de impresión y generación de PDF.
- La lógica vive en `Lib/BeplyPdfTemplateToolService.php` y usa los mismos modelos y servicios que
  las pantallas (`BeplyPdfStyle`, `BeplyPdfFormatoDocumento`, `BeplyPdfFormatStyleService`,
  `BeplyPdfRenderService`, `PDFExport::renderSample`, `ExportManager`).
- No cambia menú, pantallas, tablas, `Init.php` ni el motor de PDF.
- Lecturas `read_only`; escrituras `review_required` con `reviewFingerprint` (409 si la plantilla o
  el formato cambian entre propuesta y confirmación); borrados `destructive`. Previsualizar y
  generar un PDF son `autonomous` no destructivas (solo crean el archivo PDF para el usuario).

## 1. Identidad y entorno

| Campo | Valor |
| --- | --- |
| Plugin | `BeplyPDFStudio` (repo `beply-es/BeplyPDFStudio`), workspace `BeplyPDFStudio` |
| Partida | `origin/main` 8377241, versión 5.5 (tag `v5.5`; catálogo prod 5.5) |
| Rama | `claude/beplypdfstudio-chatai-tools-20261130` |
| Core probado | FacturaScripts 2025.71 (PostgreSQL 17), runtime efímero propio (el checkout del workspace tiene trabajo sin commitear de otra sesión) |

## 2. Entidades y equivalencia con la UI

| UI | Tool |
| --- | --- |
| Galería de diseños (AdminBeplyPdf) | `list_designs` |
| Plantilla de la empresa (estilo sin formato) | `list_templates`, `get_template` |
| «Usar este diseño» (crea la plantilla de la empresa o cambia su diseño y la restablece) | `apply_design` |
| Configurador (Logo, Colores, Página y tipografía, Datos visibles, Textos) | `update_template` |
| Pestaña Líneas (plantilla o formato) | `set_template_columns` |
| Borrar en el configurador | `delete_template` |
| Copiar la plantilla a otra empresa (multiempresa) | `duplicate_template` |
| Formatos de impresión (listado, ficha, alta, baja) | `list_print_formats`, `get_print_format`, `create_print_format`, `update_print_format`, `delete_print_format` |
| Diseño del formato (Datos visibles, Textos, Líneas) | `update_print_format_design`, `set_template_columns` |
| Qué formato y plantilla se aplican a un tipo/serie/empresa | `get_applicable_format` |
| Vista previa del configurador | `preview_template` |
| Imprimir un documento (botón Imprimir del documento) | `generate_document_pdf` |

Decisiones conservadoras (no hay UI o el riesgo no compensa):

- **Activar/desactivar**: la UI no expone el campo `activo` de la plantilla; activar un diseño es
  «Usar este diseño» (`apply_design`) y activar/desactivar un formato es su «Aplicar
  automáticamente» (`update_print_format.auto_apply`). No se publica un interruptor de `activo`.
- **Predeterminada por tipo de documento / serie**: es un formato de impresión con tipo, serie,
  empresa y «Aplicar automáticamente» (igual que la UI).
- **Por cliente**: ni el core ni PDFStudio tienen asignación de formato por cliente; no se inventa.
  Por documento: `generate_document_pdf.format_id` (como el selector de formato al imprimir).
- **Plantilla global**: `delete_template` no borra la plantilla base global (sin empresa): sin ella
  todos los documentos volverían al diseño del core. Se cambia con `apply_design`/`update_template`.
- **Contraseña del PDF** (pestaña Avanzado): no se lee ni se escribe por tool (no debe pasar por el
  proveedor del modelo); `get_template` solo dice si hay una.
- **Subir logos**: la tool no sube archivos; usa un archivo de imagen ya existente en la biblioteca
  (`logo_file_id`), igual que el selector de la UI.
- **Formatos internos bloqueados** (de otros plugins): las tools respetan el bloqueo del modelo y
  responden con un error, como la UI.
- **Liquidación de certificaciones**: solo existe con BeplyObras; no se publica en esta versión.

## 3. Permisos (páginas reales, se exigen todas)

| Tool | Páginas | Permiso comprobado con `User::can()` |
| --- | --- | --- |
| `list_designs`, `list_templates`, `list_print_formats`, `get_applicable_format` | `AdminBeplyPdf` | acceso |
| `get_template` | `AdminBeplyPdf`, `EditBeplyPdfStyle` | acceso |
| `apply_design`, `duplicate_template` | `AdminBeplyPdf`, `EditBeplyPdfStyle` | actualizar |
| `update_template`, `set_template_columns` | `EditBeplyPdfStyle` | actualizar |
| `delete_template` | `EditBeplyPdfStyle` | borrar |
| `get_print_format` | `AdminBeplyPdf`, `EditBeplyPdfFormat` | acceso |
| `create_print_format`, `update_print_format`, `update_print_format_design` | `EditBeplyPdfFormat` | actualizar |
| `delete_print_format` | `EditBeplyPdfFormat` | borrar |
| `preview_template` | `AdminBeplyPdf`, `EditBeplyPdfStyle` | acceso |
| `generate_document_pdf` | `ChatAPI` (puerta) + `Edit<Documento>` con **exportar** y «solo sus datos» comprobados en ejecución, la misma regla que el botón Imprimir (5.2) |

`set_template_columns` con `format_id` exige además `EditBeplyPdfFormat` (actualizar).
El actor es el `User` por nick; los argumentos nunca eligen usuario. La empresa es la de la UI: con
una empresa se edita la plantilla global; con varias, la de la empresa indicada o la predeterminada.

## 4. Archivos PDF generados

`preview_template` y `generate_document_pdf` guardan el PDF como `AttachedFile` dentro de la
petición `/api/3/beply-tools` (el mismo mecanismo que hojas y presentaciones del chat): BeplyChatAI
lo liga al usuario y lo archiva en «Documentos del chat». La respuesta lleva `generated_file` y
`generated_files`. El toolset genérico del ADK no pinta todavía una tarjeta de descarga para tools
de catálogo: el asistente informa del archivo; la tarjeta queda pendiente de ChatAI/ADK.

## 5. Pruebas

- `Tests/BeplyPdfTemplateToolContractTest.php` (unitario, en `run-unit.php`): definiciones, modos,
  páginas, títulos y claves i18n.
- `Tests/run-template-tools.php` (BD real, job runtime del CI): cada tool, permisos, usuario
  restringido, inexistentes, huella, rechazo sin revisión, PDF real.
- Kit de ChatAI `plugin-tool-contract.php` sin y con `--args` (`Tests/seed-tool-args.php`).

## 6. Fuera de alcance

Tableros, Biblioteca, portal y onboarding: sin cambios en esta versión.

## Pasada de puentes desde 5.6 (TASK-269, 30-11-2026)

Base publicada: `v5.6` = `origin/main` (`1a58125`). Se conserva el checkout de trabajo
del workspace, que tiene cambios ajenos. Las pruebas usarán FacturaScripts 2025.71 y
PostgreSQL en una raíz sintética aislada, con el código de esta rama y sin datos previos.

| Extensión | Operación de la pantalla y cobertura de ChatAI |
| --- | --- |
| `AttachedFileRelation`, `Extension/Table/attached_files_rel.xml`, pestaña Archivos | Consultar y cambiar «Imprimir en el documento» en adjuntos existentes de facturas, albaranes, pedidos y presupuestos, de venta y de compra. Añadir lectura paginada y escritura revisada. Compartir la validación PDF/imagen con la pantalla. La carga del archivo y su vinculación general pertenecen al core. |
| `EditProducto`, XML y widgets de texto | Leer y actualizar la descripción enriquecida en el mismo campo `descripcion` del producto, con el formato que usa el editor. El widget general solo cambia la representación en listados. |
| Mod de observaciones de venta y compra | Leer y editar `observaciones` enriquecidas en los ocho modelos de documento. Mantener el bloqueo de edición del documento. |
| Mod de líneas de venta | Enumerar y editar la descripción enriquecida de líneas de la ficha de venta. Verificar que la línea pertenece al documento y que este es editable. |
| `BeplyPdfCertificationExtension` | El selector de liquidación de BeplyObras ya existe en los editores de plantilla y formato, y faltaba en `visible_data`. Añadirlo a las tools actuales con la misma disponibilidad que en la pantalla. El cálculo es propiedad de BeplyObras. La impresión usa el exportador existente. |
| `EditSettings`, `ExportManager::addTool`, wrapper de `FormatoDocumento` | La pestaña y el acceso rápido llevan a los mismos formatos nativos. Cubiertos por las tools de listar, leer, crear, editar, resolver el formato aplicable y borrar. |
| Opción de PDF, veto de exportación, sustitución de PDFExport y API de extensiones | La impresión comercial ya usa `generate_document_pdf` y su permiso nativo de exportación. Los listados e informes genéricos conservan su acción nativa y el exportador cambia su presentación. Los registros de extensiones son del plugin que aporta los datos de cada documento. |
| `Init::update()`, sincronización BeplyTicketBAI, tablas propias | Siembra y migraciones internas, caché de firma de previsualización y tablas de diseños y documentos del chat. La sincronización es automática al actualizar, sin acción en la ficha. La gestión de diseños y artefactos ya tiene tools. |

Las nuevas tools requieren `AdminBeplyPdf` y la ficha correspondiente. En documentos se
resuelve la página desde un tipo permitido, con permiso de edición en ambas páginas
para writes. Un usuario no administrador queda limitado a su empresa y se aplica
«solo sus datos» del core en la ficha. Producto conserva su catálogo compartido.
La huella incluye el registro padre y el dato editable o adjunto correspondiente.
Se prueban cambios de estado con el gateway de ChatAI, persistencia de los modelos,
permisos, otra empresa, documentos bloqueados y regresiones. Sin cambios de esquema.
