# Defectos y limitaciones observadas — Plantillas PDF

No se han ejecutado recorridos del plugin en esta reanudación: el runtime propio sigue sin crearse porque devtono-e2e tiene menos de 15 GB libres. No se declaran defectos nuevos del plugin sin esa evidencia. Las contradicciones de importes, interfaz y capturas ya señaladas por BEP-3869 pertenecen a la ayuda existente y motivan esta candidata.

La conexión de IA del entorno está pendiente por regla 14. Los flujos de documento/hoja/presentación y propiedad/versiones no se simulan ni se anuncian como documentados.

La deuda D01–D05 existente en el repo se mantiene pendiente; este PR documental en borrador no la salda.

## Comprobaciones tras REGLA 25
- Observado en Estilo PDF → Logo: la etiqueta visible es «Logo (ruta en MyFiles)», aunque el control usa «Seleccionar archivo» de Biblioteca. Expone un nombre de carpeta en interfaz de usuario. Evidencia: evidence/style-ui.json; también XMLView/BpsLogo.xml y Translation/es_ES.json del tag. No se toca código del plugin. La guía se refiere a Logo y a Seleccionar archivo.
- Incidencia del entorno, resuelta: la imagen de runtime generaba FS_DEBUG=true aunque la variable de entorno decía false. Corregida solo la configuración PHP de la copia propia; valor false verificado y pie de depuración ausente en la inspección posterior.
