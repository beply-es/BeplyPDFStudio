# Primeros pasos: galería de plantillas y herencia

Activa **Plantillas PDF**, elige el diseño base de tu empresa y entiende cómo se heredan los estilos entre el ámbito global, cada empresa y cada formato de impresión.

## Requisitos previos

- Tener instalado y activado el módulo **Plantillas PDF** en **Administrador → Panel de control → Plugins**.
- Contar con permiso de acceso y modificación sobre la página **Plantillas PDF** (`AdminBeplyPdf`) y el editor de estilo (`EditBeplyPdfStyle`) en tu rol.

## 1. Abrir Plantillas PDF

1. En el menú principal, entra en **Administrador → Plantillas PDF**.
2. Verás dos pestañas principales:
   - **Plantillas**: galería visual con los diseños seleccionables para la empresa seleccionada o el ámbito global.
   - **Formatos**: listado de formatos de impresión asignados por tipo de documento, empresa y serie.

Al activar el módulo por primera vez se crea automáticamente un estilo **global** por defecto para que todas las empresas tengan una base válida.

## 2. Selector de empresa y herencia de estilos

Si gestionas varias empresas, la parte superior de **Plantillas** muestra el selector de empresa:

- **En uso**: indica el diseño activo actualmente para la empresa elegida.
- **Heredada**: aparece cuando la empresa no tiene un estilo propio y hereda el estilo global.
- **Estilo propio por empresa**: al pulsar **Usar esta plantilla** sobre un diseño con una empresa concreta seleccionada, se crea o actualiza el estilo propio de esa empresa sin alterar el resto de empresas.

El orden de resolución al exportar un documento es siempre:

1. **Formato de impresión** (explícito al exportar o coincidente por tipo de documento, empresa y serie).
2. **Estilo propio de la empresa** del documento.
3. **Estilo global** del ERP.

## 3. Acciones de la galería

Cada tarjeta de la galería ofrece dos acciones principales:

- **Usar esta plantilla**: activa ese diseño en el ámbito seleccionado (global o empresa).
- **Configurar**: abre el configurador completo del estilo activo para ajustar logotipo, colores, página, tipografía, datos visibles, columnas de líneas, textos y opciones avanzadas.

> **Nota sobre diseños históricos:** la galería muestra los diseños seleccionables registrados actualmente. El diseño histórico *Estudio* se conserva únicamente para seguir renderizando configuraciones antiguas ya guardadas, por lo que no aparece como opción nueva en la galería.

## Comprobación de éxito

- La tarjeta elegida queda marcada como **En uso** en el ámbito correspondiente.
- Al abrir una factura de prueba y pulsar **Exportar → PDF**, el documento se genera con el diseño seleccionado.

## Siguientes pasos

- Personaliza formatos por tipo de documento y serie en [Formatos y estilos](formatos-y-estilos.md).
- Revisa cómo funcionan los adjuntos imprimibles y los errores de exportación en [Exportación, adjuntos e informes](exportacion-adjuntos-e-informes.md).
