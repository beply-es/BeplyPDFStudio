# Siembra del caso propio

Base: dump autorizado seeded-clean.dump, core real2025.71 en el runtime propio18502. seed-own.php añade con modelos la segunda empresa Levante Servicios, SL y cambia el nombre del estilo general. No toca plugins ni contenedores ajenos. El modelo id2 es el estilo de empresa1; la segunda empresa es id2 y se utiliza para herencia.

Caso comprobado: Suministros Levante, SL; Clínica Alameda, SL; factura guardada F2026A4, cuatro unidades de papel a24,50 y cuatro de tóner a49,00; neto294,00, IVA61,74, recargo15,29, total371,03. Las IDs son del dump propio; hay que verificar antes de operar en otra base. Formato id12 Factura Levante; aplicación automática desactivada después de probar. El ancho de Descripción queda60 tras guardado/reapertura. Logo cargado desde fixture SVG renderizado fuera de Git.

Las condiciones se subieron y un logo se eligió de Biblioteca para comprobar D06: ambas relaciones conservan desmarcada la impresión pese al intento de marcar. No se corrige por SQL ni se presenta inclusión de anexos como hecha. Contraseña temporal guardada solo fuera de Git y retirada del estilo al acabar la sonda.

Falta congelar y verificar el estado definitivo antes de ensayo. Restaurar BD/capturar/render pesado bajo lock, Docker siempre sudo -n y mínimo8GB antes de grabar. No ejecutar el seed sobre producción ni tocar la plantilla. Fixtures fuente SVG sí se versionan; binarios, credenciales y clave privada no.

Tras la sonda diagnóstica se completó el formato id12 con Descripción, Cantidad, Precio unitario, Importe e IVA. Reabierto y exportado con neto294,00, IVA61,74, recargo15,29 y total371,03. La versión con soloIVA no es el estado final. Véase SEED-VALIDACION.md para la base estable412,61 del presupuesto de texto enriquecido.
