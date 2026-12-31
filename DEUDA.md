# Deuda de BeplyPDFStudio

> Lo que falta para que este plugin esté terminado y se publicó igualmente. Contrato:
> `references/23-atajos-y-deuda.md` de la skill `beply-fs-plugin-developer`.
> Cada fila tiene un responsable con nombre. Las filas no se borran: se marcan como pagadas.

**Pendientes: 8** · Vencidas: 0 · Última revisión: 2026-12-31

| ID | Qué falta | Regla o fase | Consecuencia mientras falte | Decidió saltárselo | Fecha y versión | Motivo | Plazo | Estado |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| D08 | Documentación de ayuda y capturas del diseño `Recuadros` (`bordered`), campos adicionales de documento, recuadro de firma y etiquetas personalizadas de columna (`BEP-6275`) | 16-documentacion, Fase 4 | La ayuda pública no documenta todavía el diseño `Recuadros`, la pestaña `Campos adicionales`, el recuadro de firma ni las etiquetas personalizadas | Tono | 2026-12-31, 7.7 | Fusión urgente de `PlantillasPDFBeply` para desbloquear la migración de `EGEVIDES` (`BEP-6219`, `BEP-6274`); tarjeta creada en `BEP-6275` | Siguiente versión | pendiente |
| D07 | Documentación de ayuda y capturas de miniaturas de producto en líneas de documentos y listados PDF (`BEP-6148`) | 16-documentacion, Fase 4 | La ayuda pública no documenta todavía la columna `imagen`, los tamaños `product_image_width`/`height` ni las miniaturas al exportar listados | Tono | 2026-12-29, 7.6 | Publicación inmediata junto a `BeplyTheme v8.34` para `NOESTOY` y rollout nocturno; tarjeta creada en `BEP-6148` | Siguiente versión | pendiente |
| D01 | Ayuda pública y vídeo de «Gestionar plantillas PDF desde Bep» (tools de plantillas, formatos y PDF de documentos) | 16-documentacion | El cliente no encuentra en la ayuda qué puede pedir a Bep sobre sus plantillas; la UI no cambia y su ayuda sigue siendo válida | Tono (lo pidió así el 30-11-2026) | 2026-11-30, 5.6 | Versión no oficial: integración ChatAI de todos los plugins en paralelo | Al promocionar a oficial | pendiente |
| D02 | Contenido de marketing de las tools IA de PDF Studio en beply.es | 18-landing-producto | La web no cuenta que las plantillas se gestionan desde el chat | Tono (lo pidió así el 30-11-2026) | 2026-11-30, 5.6 | Versión no oficial | Al promocionar a oficial | pendiente |
| D03 | Prueba de las tools con IA real en un servicio de pruebas con backend IA (17b L6) | 17b-chatai-ciclo-tools §6 | Las tools están probadas directamente (kit de ChatAI y BD real) pero no con un modelo eligiendo argumentos; el toolset genérico del ADK no pinta aún una tarjeta de descarga del PDF | Tono (lo pidió así el 30-11-2026: sin pruebas en dev/prod) | 2026-11-30, 5.6 | Sin servicio de pruebas con backend IA autorizado hoy | 5.7 | pendiente |
| D04 | Batería de las tools en la última estable de FacturaScripts (segundo core) | 00-contrato §3.2, Fase 3 | Probadas solo en el core de Beply 2025.71 | Tono (lo pidió así el 30-11-2026) | 2026-11-30, 5.6 | Integración ChatAI urgente de todos los plugins | 5.7 | pendiente |
| D05 | Documentación de ayuda y vídeos de versión de v5.8 (FacturaScripts 2026.72 + BeplyTheme 8) | 16-documentacion, Fase 4 | La ayuda pública y los vídeos no reflejan todavía los ajustes de interfaz de BeplyTheme 8 de v5.8 | Tono | 2026-12-03, 5.8 | Autorización expresa de Tono (2026-12-03) para aplazar documentación y vídeos de versión | Siguiente versión | pendiente |
| D06 | Documentación de ayuda y capturas de la opción «Ocultar datos del emisor» (`hide_company_data`) en Diseño PDF (`BEP-5247`) | 16-documentacion, Fase 4 | La ayuda pública todavía no documenta el nuevo checkbox de v7.1 | Tono | 2026-12-17, 7.1 | Rollout urgente a cliente (`granidea.beply.es`, `BEP-5246`); tarjeta de documentación creada en `BEP-5247` | Siguiente versión | pendiente |

## Seguimiento de los puentes en 5.7

Tono pidió el 30-11-2026 entregar los puentes por PR. D01 y D02 incluyen las tools de
descripciones, observaciones, adjuntos y la configuración de certificaciones. D03 sigue a la espera de
un servicio de pruebas con backend IA autorizado. La matriz de la última estable sigue en D04.
