# Estado de la candidata — BEP-3879

**FASE A READY (reglas 26–34). PR documental #75 DRAFT actualizado, sin publicación:**
el orquestador publica tras mergear el cableado #472 de beply-web.

13 guías (7 Tarea core, 1 Concepto de herencia, 1 Tarea de primeros pasos, 3 Recorrido
y 1 Problemas); 32 capturas WebP finales inspeccionadas en staging plano para RustFS
(`media.json` fase-a-reviewed, solo .webp; sin `formato-aplicar` ni `adjunto-pdf`, esta
última bloqueada por D06). `missingVideo: true` en las 8 guías prácticas vía el
aplicador; 8 guiones de voz listos sin locutar en `guiones/` + `scenarios/` para la
FASE B (desde el 19-12, deuda BEP-3820; narradora Natalia, eleven_v4_turbo).
0 créditos ElevenLabs consumidos en esta fase.

Revisión independiente de textos+capturas: Claude Opus 5.5 (`claude -p`, regla 33),
rondas r1/r2 FAIL corregidas y r3 PASS (`reviews/review-claude-fasea-r3.txt`,
resumen en `reviews/review-PASS.md`). La revisión estática de textos r8 sigue como
antecedente dentro del alcance documentable. IA excluida por regla 14 (sin conexión
real en el entorno; no se promete Bep en ningún texto público).

Pruebas nativas previas: F2026A4, neto 294,00, IVA 61,74, recargo 15,29, total 371,03;
logo y columna persisten; sin IVA: total 294,00 y recibo 371,03; protección verificada
por parser (`pdfinfo`/`pdftotext`); texto enriquecido estable 412,61. D06 confirmado en
los tres caminos (subir, editar, elegir desde Biblioteca pierden la marca); la guía de
adjuntos se acota a consulta/revisión de páginas. DEFECTOS.md exhaustivo D01–D08.

Batería regla 34 ejecutada en devtono-e2e (`beply-docs-slot`) sobre worktree nuevo de
`origin/main` (`4eb7115`) con `PUBLIC_CMS_API_URL=https://api.beply.es` y la línea de
loader del PR #472 solo en el desechable: apply ×2 idempotente (contadores «ya
ajustado» BEP-3879 en la segunda pasada), scope exit 0, guardrails 0 errores, build
1447 páginas, tests 179/179, prepublish 0 incidencias, editorial OK. Log completo en
`evidence/dryrun-fasea/apply-dryrun.txt`. (El `pnpm install` fijó las dependencias; su
postinstall `astro sync` previo al apply falló por exigir la suite con el loader de
#472 ya inyectado en el desechable — artefacto de ordenación, sin efecto: tras el apply
la batería completa salió exit 0.)

Pendiente, sin bloquear la Fase A: merge/rebase del #472 por el orquestador; prueba CMS
de ida y vuelta desde el panel (sin sesión autorizada, `CMS-ROUNDTRIP.md`); inclusión/
exclusión de anexos por D06; vídeos de la FASE B. Sin tag de release ni publicación web
desde este PR.
