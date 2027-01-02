# Editabilidad y regeneración — pendiente de prueba real

La comprobación de conflictos del bundle pasa, pero no acredita edición desde el panel.

En la revisión web base 166198f854c4903878c6b5bff6f3d2fc608f43c6, src/pages/help/programa/[area]/[guide].astro obtiene las páginas de coreHelpData.pages mediante getStaticPaths y renderiza article.content. src/lib/help/core-docs.js importa core-help.json. scripts/import-core-help.py regenera ese JSON desde el catálogo del productor. Esta ruta no lee el contenido CMS dentro del render; la sincronización de correcciones desde el panel necesita su propia evidencia. No se concluye que no exista algún adaptador externo sin comprobarlo.

Falta una sesión/entorno autorizado de edición CMS para probar, solo sobre una candidata del ámbito:

1. Identificar propietario BeplyPDFStudio, versión 6.9 y revisión base de una guía; leer de vuelta su contenido y estado de publicación.
2. Guardar una corrección editorial como borrador, sin activar ni retirar la revisión pública.
3. Exportar esa revisión al propietario y regenerar la candidata: la corrección debe conservarse.
4. Modificar la misma página en repo y CMS desde una base común; la regeneración debe detectar el conflicto y detener la sobrescritura.
5. Resolver explícitamente, leer de vuelta ambas fuentes y conservar historial/autor/base. Verificar que publicar una candidata sigue siendo una acción separada del guardado.

Sin esta prueba no se declarará cumplido el contrato de editabilidad. No se modifica backend ni el render compartido para simularla.
