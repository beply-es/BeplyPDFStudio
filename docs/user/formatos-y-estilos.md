# Formatos de impresión y estilos visuales

Configura estilos generales por empresa y crea formatos de impresión específicos por tipo de documento, empresa y serie.

## Diferencia entre Plantillas y Formatos

- **Plantillas** (`EditBeplyPdfStyle`): definen la identidad visual base (logotipo, colores, papel, tipografía, datos visibles, líneas, textos y contraseña PDF) para el ámbito global o para una empresa concreta.
- **Formatos** (`EditBeplyPdfFormat`): permiten adaptar un tipo de documento concreto (por ejemplo, facturas de una serie específica o albaranes sin precios) sobre la plantilla base aplicable.

> **Redirección automática:** si intentas abrir desde el editor general de estilos un estilo que está vinculado a un formato de impresión, el sistema te redirige automáticamente a la ficha del **Formato** (`EditBeplyPdfFormat`) para evitar editar configuraciones desacopladas. Del mismo modo, el acceso clásico desde **Ajustes** redirige al panel de **Plantillas PDF**.

## 1. Crear o editar un formato de impresión

1. Entra en **Administrador → Plantillas PDF → Formatos**.
2. Selecciona un formato existente o crea uno nuevo.
3. Configura sus cuatro pestañas:
   - **Formato**: nombre del formato, título impreso del documento, logotipo propio, texto adicional, casilla de **uso automático** y ámbito (**tipo de documento**, **empresa** y **serie**).
   - **Datos visibles**: qué bloques aparecen o se ocultan en el PDF (datos de cliente y proveedor, idioma del cliente, fecha/código, agente, marca de borrador, documentos padre, desglose de certificaciones y unidades, ocultación de envío/documento/pago, anexos y vista **Documento sin IVA**).
   - **Textos**: título y texto de agradecimiento, imagen de pie, alineación y ancho.
   - **Líneas**: orden, campo, alineación, tipo y ancho de cada columna de la tabla de líneas.
4. Guarda los cambios y usa el botón de vuelta para regresar al listado de **Formatos**.

Cuando un formato aún no tiene estilo propio, nace heredando la configuración aplicable de su empresa (o la global) y superpone sus ajustes específicos.

### Formatos internos de solo lectura

Algunos formatos integrados del sistema están protegidos como **formatos internos**. Al abrirlos verás un aviso de solo lectura: puedes consultarlos y usarlos al exportar, pero no modificarlos ni eliminarlos. Si necesitas una variante, crea un formato nuevo con el mismo ámbito.

## 2. Configurar un estilo general

Desde **Administrador → Plantillas PDF → Plantillas → Configurar** accedes a las siete pestañas del estilo general:

| Pestaña | Qué configura |
| --- | --- |
| **Logo** | Archivo de logotipo, posición y tamaño. |
| **Colores** | Color primario, secundario, terciario y color de texto. |
| **Página y tipografía** | Tamaño de papel (A4, A5, etc.), orientación, márgenes, fuentes y tamaños de título y cuerpo. |
| **Datos visibles** | Bloques visibles en el documento, idioma del cliente y certificaciones (cuando el documento lo soporta). |
| **Líneas** | Orden, visibilidad, alineación, tipo y ancho de las columnas de líneas. |
| **Textos** | Texto final, texto de pie, alineaciones, tamaños, imagen de pie y bloque de agradecimiento. |
| **Avanzado** | Contraseña de protección del PDF y fechas de creación/modificación (solo lectura). |

## 3. Opciones sensibles que conviene conocer

- **Documento sin IVA**: afecta **únicamente a la representación impresa** del documento (por ejemplo, presupuestos o albaranes valorados sin desglose de impuestos). No modifica los importes ni los impuestos fiscales guardados en la factura o documento del ERP.
- **Certificaciones y garantías**: el desglose de certificaciones solo se imprime cuando el documento corresponde a una certificación compatible y se usa una plantilla del motor HTML.
- **Vista previa**: las miniaturas de la galería son previsualizaciones cacheadas del diseño base; para verificar el resultado real de un formato concreto con tus columnas y textos, usa la vista previa PDF del propio formato o exporta un documento real. En interfaz nueva de **BeplyTheme 8** el panel lateral acompaña a las pestañas, mientras que en interfaz clásica se usa la disposición alternativa.

## 4. Textos enriquecidos en productos y documentos

El módulo añade edición enriquecida (negritas, listas y saltos de línea) en:

- La **descripción de producto** dentro de la ficha nativa del producto.
- Las **descripciones de líneas de venta** y las **observaciones** de documentos de compra y venta.

El motor HTML imprime ese formato enriquecido fielmente. Si por cualquier motivo un documento cae al motor de dibujo alternativo, el sistema registra un aviso y el texto enriquecido se imprime como texto plano.

## 5. Cuenta bancaria en pagos domiciliados

Cuando la forma de pago está marcada como **domiciliada**:

1. El PDF toma primero el IBAN del recibo asociado y lo muestra enmascarado.
2. Si el recibo no tiene IBAN, busca una cuenta bancaria del cliente con IBAN (priorizando la cuenta principal y, en su defecto, una secundaria elegible en orden estable).
3. Si no existe ninguna cuenta elegible, solo se imprime la descripción de la forma de pago. Nunca se sustituye por la cuenta bancaria de la empresa emisora.
4. Si la opción **Imprimir** de la forma de pago está desactivada, se suprime tanto el IBAN como cualquier texto bancario suministrado por extensiones, manteniendo solo la descripción.

En formas de pago **no domiciliadas**, se mantiene la cuenta de la empresa configurada en la forma de pago sin duplicarla si ya aparece en la descripción.
