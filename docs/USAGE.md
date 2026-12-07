# Guía de uso — Plantillas PDF

> Para el paquete completo de documentación de usuario (Core 2026.8 + BeplyTheme 8), consulta [`docs/user/README.md`](user/README.md).

## 1. Activar
Al activar el plugin se crea un **estilo global** por defecto.

## 2. Elegir plantilla base
1. **Administrador → Plantillas PDF → Plantillas**.
2. Selecciona la empresa (si aplica) y elige una plantilla de la galería con **Usar esta plantilla**.
3. Pulsa **Configurar** para ajustar logo, colores, página, tipografía, datos visibles,
   líneas, textos y opciones avanzadas.

## 3. Personalizar un formato de impresión
1. **Administrador → Plantillas PDF → Formatos**.
2. Abre un formato existente (o crea uno nuevo) para configurar su ficha (`EditBeplyPdfFormat`),
   con las pestañas **Formato**, **Datos visibles**, **Textos** y **Líneas**.
3. Si el formato todavía no tiene estilo, nace heredando la plantilla base aplicable
   (empresa/global) y superponiendo sus datos propios: papel, orientación, color principal,
   texto final, columnas y conmutadores compatibles.
4. Los estilos vinculados a un formato redirigen desde `EditBeplyPdfStyle` hacia la ficha del
   formato (`EditBeplyPdfFormat`). Los formatos internos se muestran en modo solo lectura.

## 4. Asignar por documento/empresa/serie
El **Formato de impresión** define tipo de documento, empresa, serie y uso automático.
Si no hay formato coincidente, se aplica el estilo de empresa y, en último término, el global.

## 5. Generar el PDF y comportamiento ante errores
Abre la factura/albarán/pedido/presupuesto (requiere permiso **Exportar**) y usa la exportación PDF:
- Se aplica el formato explícito o el resuelto por empresa/serie/tipo.
- **Errores bloqueantes (`fail-closed`):** ante una incoherencia fiscal/certificación o un fallo de
  cifrado PDF con contraseña, la exportación se detiene y no se degrada al PDF estándar.
- **Degradación de maquetación:** solo ante fallos puntuales del motor HTML (sin certificación ni
  cifrado), el sistema registra un aviso y cae al motor de dibujo o al diseño estándar del core.
- **Adjuntos impresos:** en la pestaña **Archivos** de los ocho documentos comerciales puedes marcar
  **Imprimir en el documento** en adjuntos PDF/imagen para anexarlos con el motor HTML.

## Cuenta bancaria en pagos domiciliados

Si la forma de pago está domiciliada, el PDF muestra el IBAN del recibo,
enmascarado. Si el recibo no lo tiene, usa una cuenta bancaria del cliente que
contenga un IBAN (priorizando la principal y, en su defecto, una secundaria elegible).
Si no hay ninguna, solo muestra la descripción de la forma de pago. Nunca añade la cuenta
de la empresa a un pago domiciliado.

La opción **Imprimir** de la forma de pago controla si se muestra la cuenta
bancaria. Al desactivarla, se conserva la descripción sin añadir IBAN ni texto
de extensiones. Los pagos sin domiciliación conservan la cuenta de la empresa
que esté asignada a su forma de pago, sin duplicarla si ya figura en la descripción.

## Notas
- No actives a la vez otro plugin de diseño PDF para el mismo documento.
