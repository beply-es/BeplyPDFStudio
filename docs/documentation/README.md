# Ayuda del core: Plantillas PDF v6.9

BEP-3879, antecedente BEP-3869. Paquete candidato en preparación: **NO READY**. No publicar estos borradores.

Fuente de las guías: `suite/core-pages.json` y `suite/plugin-help-plantillas-pdf.json`. Son las claves del ámbito, no una copia de otros módulos. `sources/` conserva el generador y la aplicación con control de conflictos contra su revisión base.

Los binarios finales vivirán en RustFS. `media.json` está vacío porque aún no hay captura o vídeo nuevos. Los storyboards y guiones no equivalen a escenarios ejecutados ni a voz generada. El perfil contiene las observaciones del runtime de sondeo; no acredita una toma final todavía inexistente.

Ya existe un entorno propio en 18502. La plantilla contenía 2026.72 y se sustituyó únicamente la copia propia por la release oficial 2025.71; no se atribuye compatibilidad al recorrido anterior. La regla 25 fija 8 GB mínimos antes de capturar. Véanse PLAN-DOCUMENTACION.md y las evidencias del core. Las funciones de IA quedan fuera por la regla 14. La deuda preexistente D01–D05 de DEUDA.md no se marca pagada con este PR.

La regeneración debe conservar correcciones del panel: comparar revisión base y contenido, resolver conflictos y comprobar lectura de vuelta en el CMS antes de la entrega. El paquete contiene un rechazo de sobrescritura para cambios en las claves de la web; esto no acredita todavía sincronización ni editabilidad real en el panel.

`release_gate.py` y `quality_gate.py` conservan las comprobaciones obligatorias: fallan mientras falte revisión real. No se generan aprobaciones, hashes de medios inexistentes ni un recibo final.
