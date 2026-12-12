# Estado de la candidata — BEP-3879

**Borrador en curso, NO READY. No mergear como entrega completa.**

13 guías candidatas, referencias de campos ampliadas y 8 guiones borrador (10.054 caracteres, sin ensayo ni TTS). Plan de 29 capturas en sources/CAPTURAS-PLAN.json: no son capturas producidas. Cero medios finales nuevos y cero créditos ElevenLabs consumidos. Los tres vídeos anteriores siguen como candidatos sin aprobación final.

La regla 25 se aplica: Docker con sudo -n, umbral de captura 8 GB y narradora Natalia/estilo aprobados. Se creó el entorno propio en 18502. Las copias de Biblioteca y Escáner se actualizaron a las versiones del catálogo; el gate de ocho plugins pasó. La versión real del core en la plantilla era 2026.72 y la primera declaración de 2025.71 era incorrecta: se retira esa inferencia. Las inspecciones anteriores son exploratorias, no pruebas en 2025.71. Se cambia únicamente la copia propia a la release oficial 2025.71 y se repetirán los recorridos afectados. Véanse PLAN-DOCUMENTACION.md y evidence/recording-profile-initial-withdrawn.json.

El aplicador conserva claves ajenas, rechaza conflictos antes de escribir y pasa idempotencia. Incorpora por clave las entradas futuras de vídeos, manifiesto, capturas y registro; overlays.json sigue vacío hasta producir y revisar los medios. Esto no sustituye la prueba real del CMS descrita en CMS-ROUNDTRIP.md.

El Concepto conserva introducción, enlaces y tablas y usa flow, el bloque compartido del diagrama. El inventario mecánico independiente fue revisado por el productor: se rechazaron los falsos positivos del noveno diseño no seleccionable y del campo Empresa oculto con una sola empresa. No es revisión independiente de entrega ni audiovisual.

La consulta de saldo de ElevenLabs falla por falta de permiso user_read, no acredita falta de TTS/créditos y no se usa como bloqueo. No se repite. La revisión Codex anterior devolvió límite de uso y conserva la respuesta original: no se inventa PASS.

Los gates finales permanecen pendientes. El build web de la candidata anterior pasó; tests 174/179, con fallos de catálogo, conservación de bloques Concepto/Problemas, estructura del diseñador, fechas no comprobadas y búsqueda por errata. La estructura del Concepto ya se ha corregido, pero falta la batería completa de la candidata final. No se ajustan fechas ni tests para ocultar pendientes. PENDIENTE-DISENO.md recoge la consulta genérica de contraseña.

Pendiente: comprobar core real 2025.71 y todos los flujos, cerrar texto, capturar con ≥8 GB, ensayo sin voz, TTS, ASR, toma, sincronía, montaje, gates, revisión independiente por SHA, registros y prueba CMS/web. Cableado separado en beply-web #472, sin merge por este worker. Sin publicación ni tag.
