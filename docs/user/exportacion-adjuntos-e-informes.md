# Exportación, adjuntos impresos e informes

Aprende cómo se selecciona el formato al exportar un documento comercial, qué errores detienen la exportación por seguridad, cómo anexar archivos al PDF y cómo imprimir listados e informes contables.

## 1. Exportar documentos comerciales

**Plantillas PDF** cubre los ocho documentos comerciales estándar del ERP:

- **Ventas**: Presupuesto de cliente, Pedido de cliente, Albarán de cliente y Factura de cliente.
- **Compras**: Presupuesto de proveedor, Pedido de proveedor, Albarán de proveedor y Factura de proveedor.

### Requisitos y permisos

- Necesitas acceso a la ficha del documento y el permiso **Exportar** activo en tu rol para esa página. Sin permiso de exportación, el ERP rechaza la descarga.

### Resolución del formato al exportar

Al pulsar **Exportar → PDF** en una ficha:

1. Si eliges un **formato explícito** en el selector de exportación, se aplica ese formato.
2. Si no eliges uno explícito, el sistema busca el formato con uso automático que coincida por **empresa**, **serie** y **tipo de documento**.
3. Si ningún formato coincide, se aplica el **estilo de la empresa** y, en último término, el **estilo global**.

## 2. Errores de exportación vs degradación de diseño

El exportador distingue estrictamente entre un fallo bloqueante de integridad/seguridad y un fallo puntual de maquetación:

| Situación | Comportamiento real | Qué debes hacer |
| --- | --- | --- |
| **Falta de permiso Exportar** | Se deniega la exportación y no se genera PDF. | Solicita a un administrador el permiso **Exportar** en tu rol. |
| **Incoherencia fiscal o de certificación** | **Detiene la exportación** (`fail-closed`). Nunca degrada al PDF estándar para evitar emitir un documento fiscal incorrecto. | Revisa los totales, impuestos o el desglose de certificaciones del documento y asegúrate de usar una plantilla HTML para certificaciones. |
| **Fallo de cifrado PDF (contraseña)** | **Detiene la exportación** (`fail-closed`). Nunca entrega ni cachea un PDF sin cifrar cuando hay contraseña configurada. | Revisa la configuración de contraseña en **Avanzado** o contacta con soporte técnico si falla el motor de cifrado. |
| **Fallo puntual del motor HTML (sin certificación ni cifrado)** | Registra un aviso en el registro del ERP y cae al motor de dibujo o al diseño estándar del core. El texto enriquecido de líneas se aplana a texto plano. | Revisa el aviso del registro y comprueba el PDF antes de enviarlo al cliente. |

> **Importante:** no des por generado un PDF si el ERP muestra un error de exportación. Verifica siempre el archivo descargado.

## 3. Adjuntos impresos (`Imprimir en el documento`)

En la pestaña **Archivos** de cualquiera de los ocho documentos comerciales puedes marcar adjuntos para que se anexen al final del PDF exportado:

1. Abre la ficha del documento comercial (requiere permiso de edición sobre el documento/archivos).
2. En la pestaña **Archivos**, sube un archivo nuevo o edita un adjunto existente.
3. Marca la casilla **Imprimir en el documento** y guarda.
4. Exporta el documento a PDF y comprueba que las páginas del adjunto aparecen anexadas al final.

### Condiciones y límites de los adjuntos impresos

- **Tipos soportados**: archivos **PDF** e **imágenes** compatibles que el motor pueda convertir a páginas.
- **Motor requerido**: los adjuntos impresos se combinan mediante el **motor HTML**. Si el documento se genera por el motor de dibujo alternativo, los anexos no se fusionan.
- **Imágenes de producto por línea**: no están habilitadas en la interfaz de usuario; esta opción es independiente de los adjuntos del documento.

## 4. Listados genéricos e informes contables

El estilo activo de la empresa también se aplica cuando exportas a PDF:

- **Listados genéricos** (clientes, productos, facturas, pedidos, etc.).
- **Informes contables** con parámetros de filtro y tablas (balances, diarios, mayores y resúmenes).

Al exportar un listado o informe desde su botón de exportación, el PDF incorpora el logotipo, los colores y la cabecera de la empresa correspondiente junto con el título, los parámetros aplicados y las columnas visibles del listado. Los formatos por tipo de documento comercial no modifican los listados genéricos.
