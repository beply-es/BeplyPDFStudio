# Comprobación compartida pendiente: búsqueda por contraseña olvidada

La batería real de la candidata anterior falla en el caso de aceptación «contraseña olvidda» (scripts/test-help-search-acceptance.mjs:49). Devuelve, por orden:

1. /help/programa/documentos-correo-archivos/pdf-proteger/
2. /help/panel-beply/recuperar-contrasena/
3. /help/panel-beply/seguridad/
4. /help/programa/primeros-pasos/recuperar-contrasena/
5. /help/programa/configuracion-usuarios/api-acceso/

La tarea nueva sobre protección de un PDF desplaza al cuarto puesto la recuperación de acceso al programa. Evidencia: evidence/web-tests-resume.log, líneas 273–280. Repetir tras la integración final de los workers.

No se cambia el buscador compartido, el componente de ayuda ni el test para ocultarlo. El orquestador debe coordinar con su propietario si corresponde ajustar relevancia/intención para una consulta genérica de acceso. La guía sigue describiendo correctamente la contraseña del PDF.
