# Glosario, permisos y preguntas frecuentes

Consulta el significado de los términos clave de **Plantillas PDF**, los permisos necesarios por pantalla y las respuestas a los problemas más habituales.

## Matriz de permisos

| Pantalla o acción | Página en Roles | Permiso necesario |
| --- | --- | --- |
| Ver galería **Plantillas** y listado **Formatos** | `AdminBeplyPdf` | Acceso (`allowAccess`) |
| Activar un diseño (**Usar esta plantilla**) | `AdminBeplyPdf` | Modificar (`allowUpdate`) |
| Editar un estilo general (**Configurar**) | `EditBeplyPdfStyle` | Acceso + Modificar (`allowUpdate`) |
| Crear, editar o eliminar un formato de impresión | `EditBeplyPdfFormat` | Acceso + Modificar / Eliminar |
| Exportar a PDF una factura, albarán, pedido o presupuesto | Ficha del documento (`EditFacturaCliente`, etc.) | Acceso + **Exportar** (`allowExport`) |
| Marcar **Imprimir en el documento** en un adjunto | Ficha del documento | Acceso + Modificar (`allowUpdate`) |
| Abrir o descargar un documento creado en el chat | `PdfStudioChatDocument` (o acceso al chat) | Acceso + ser propietario del documento |

## Glosario

- **Plantilla / Estilo general**: configuración visual base (diseño, logo, colores, tipografía, márgenes, columnas y textos) aplicable de forma global o a una empresa concreta.
- **Formato de impresión**: regla de presentación asociada a un tipo de documento, empresa y serie opcional que puede superponer título, visibilidad de campos, textos y columnas sobre la plantilla base.
- **Formato interno**: formato protegido del sistema que se muestra en modo solo lectura y no puede editarse ni borrarse.
- **Herencia**: mecanismo por el cual una empresa sin estilo propio utiliza el estilo global, y un formato hereda la configuración de su empresa/global.
- **Documento sin IVA**: opción de visualización impresa en un formato o estilo para ocultar el desglose fiscal en el PDF sin alterar los datos contables del documento.
- **Imprimir en el documento**: casilla en la pestaña **Archivos** de un documento comercial que anexa un PDF o imagen adjunta al final del PDF exportado mediante el motor HTML.
- **Motor HTML**: motor principal de maquetación (Twig + WeasyPrint) que soporta texto enriquecido, certificaciones y anexión de adjuntos impresos.

## Preguntas frecuentes

### ¿Por qué al pulsar en un estilo se abre la ficha de Formato en vez del editor general?
Porque ese estilo está vinculado a un formato de impresión concreto. El sistema redirige automáticamente a la ficha de **Formato** para mantener sincronizados el ámbito (tipo, empresa y serie) y los ajustes visuales.

### ¿Por qué la exportación a PDF devuelve un error en lugar de usar el diseño estándar?
Por seguridad fiscal y de privacidad. Si el documento tiene una incoherencia en totales/certificaciones o si falla el cifrado con contraseña PDF, el exportador detiene la salida (`fail-closed`) para no emitir un documento incorrecto o sin proteger.

### ¿Por qué no aparecen los adjuntos marcados con «Imprimir en el documento»?
Comprueba tres cosas: que la casilla esté guardada en el archivo, que el archivo sea un PDF o imagen compatible y que el documento se esté generando con el **motor HTML** (si cayó al motor de dibujo alternativo verás un aviso en el registro).

### ¿Activar «Documento sin IVA» quita el IVA de la factura?
No. Solo cambia la presentación impresa del PDF. Los importes, bases e impuestos almacenados en el documento del ERP no se modifican.

### ¿Puedo activar otro plugin de diseño PDF a la vez?
No es recomendable tener activos simultáneamente dos plugins de diseño PDF sobre los mismos documentos, ya que pueden competir al registrar el exportador PDF.
