# BeplyPDFStudio

Plugin propio de Beply para **configurar y generar PDF personalizados** de documentos
comerciales (facturas, albaranes, pedidos, presupuestos) en FacturaScripts/Beply.

> Reimplementación **clean-room** con paridad funcional. No reutiliza código, plantillas ni
> recursos de ningún plugin de terceros. Expediente en [`docs/legal-cleanroom/`](docs/legal-cleanroom/).

## Qué hace
- Estilos PDF con 3 diseños propios: **Beply Classic, Modern y Minimal**.
- Configuración de papel, orientación, márgenes, logo, colores, tipografía, columnas de
  líneas, datos visibles (mostrar/ocultar) y textos (final/agradecimiento/pie).
- Preview WYSIWYG con el mismo motor PDF que imprime documentos reales.
- Galería de plantillas con miniaturas generadas desde el PDF real.
- Asignación por formato de impresión, empresa y estilo global.
- Validación de configuración y suite de tests unitarios/E2E.

## Instalación
1. Copiar la carpeta `BeplyPDFStudio` en `Plugins/` (o instalar el ZIP del release).
2. Activar en **Panel de control → Plugins**. Se crea un estilo global por defecto.

Requisitos: FacturaScripts **2025.71+ / 2026.8**, PHP **8.2–8.4**.

## Uso
1. Ir a **Administrador → Plantillas PDF**.
2. Elegir una plantilla de la galería con **Usar esta plantilla** (global o por empresa).
3. Entrar en **Configurar** (o en la pestaña **Formatos**) y ajustar página, logo, colores, datos visibles, líneas y textos.
4. Revisar la vista previa PDF del formato o exportar un documento real.
5. Exportar el PDF de un documento (requiere permiso **Exportar**): se aplica el estilo por formato, empresa o global.

Más en [`docs/user/README.md`](docs/user/README.md), [`docs/USAGE.md`](docs/USAGE.md) y [`docs/TECHNICAL.md`](docs/TECHNICAL.md).

## Testing
```bash
scripts/run-tests.sh
```

El runner ejecuta lint PHP, unitarios autónomos y E2E contra la instalación FacturaScripts real
del contenedor `beplypdfstudio-fs`.

## Limitaciones / estado
- La imagen de producto por línea no está habilitada en la UI. Los adjuntos impresos
  (**Imprimir en el documento**) están disponibles para archivos PDF e imágenes en los ocho
  documentos comerciales al exportar con el motor HTML (ver [`docs/user/exportacion-adjuntos-e-informes.md`](docs/user/exportacion-adjuntos-e-informes.md)).
- **No conviene** tener activos a la vez dos plugins de diseño PDF para el mismo documento.
- Antes de comercialización, mantener la revisión legal externa indicada en
  `docs/legal-cleanroom/10_*`.

## Licencia
LGPL-3.0-or-later.

## Nota de desarrollo independiente
Desarrollado en sala limpia, sin acceder al código del plugin de referencia. El riesgo legal
**no se declara como cero**; se mitiga con separación, trazabilidad y desarrollo propio.
