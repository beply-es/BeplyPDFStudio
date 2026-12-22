#!/usr/bin/env python3
"""Recorta capturas UI (caja + recuadro rojo) y renderiza PDFs a WebP con hash.
Uso: python3 make-captures.py <dir-shots-raw> <dir-staging>
Escribe <dir-staging>/manifest-faseA.json con mapping nombre->fichero y entradas de manifiesto."""
import hashlib, json, subprocess, sys
from pathlib import Path
from PIL import Image, ImageDraw

RAW = Path(sys.argv[1]); OUT = Path(sys.argv[2]); OUT.mkdir(parents=True, exist_ok=True)
K = 2
UI = ["menu-plantillas","galeria-empresa","empresa-propia","empresa-heredada","estilo-logo","estilo-colores",
      "estilo-papel","estilo-datos-visibles","estilo-lineas","estilo-textos","formatos-lista","formato-datos",
      "formato-aplicar","formato-visibilidad","formato-textos","formato-lineas","facturas-lista","factura-ficha",
      "factura-imprimir","adjunto-archivos","proteger-control","informe-filtro","informe-menu","formato-avanzado",
      "movil-menu","movil-editor","texto-enriquecido-editor"]
PDFS = {"pdf-diseno":"pdf-primary.pdf","factura-pdf":"pdf-primary.pdf","adjunto-pdf":"pdf-primary.pdf",
        "formato-resultado":"pdf-formato.pdf","informe-resultado":"pdf-listado.pdf","texto-enriquecido-pdf":"pdf-rich-prepare.pdf"}
RENAME = {}  # nombre final == nombre de captura salvo PDFs (abajo)

def save_webp(im, name):
    tmp = OUT / f"{name}.webp"
    im.save(tmp, "WEBP", quality=90, method=6)
    h = hashlib.sha256(tmp.read_bytes()).hexdigest()
    final = OUT / f"{name}-{h[:12]}.webp"
    tmp.rename(final)
    return {"file": final.name, "sha256": h, "bytes": final.stat().st_size,
            "contentType": "image/webp", "width": im.width, "height": im.height}

results = {}
for name in UI:
    side = RAW / f"{name}.json"; png = RAW / f"{name}.png"
    if not side.exists() or not png.exists():
        results[name] = {"status": "missing"}; continue
    meta = json.loads(side.read_text())
    if meta.get("brokenImages"):
        results[name] = {"status": "broken", "broken": meta["brokenImages"]}; continue
    b = meta["boxes"]; pad = meta.get("pad") or 14
    im = Image.open(png).convert("RGB")
    W, H = im.width / K, im.height / K
    d = ImageDraw.Draw(im)
    red = b.get("red0")
    if red and red["width"] > 4:
        d.rectangle([(red["x"]-5)*K,(red["y"]-4)*K,(red["x"]+red["width"]+5)*K,(red["y"]+red["height"]+4)*K], outline=(210,0,0), width=3*K)
    c = b.get("crop")
    if c:
        x0,y0 = max(0,c["x"]-pad), max(0,c["y"]-pad)
        x1,y1 = min(W,c["x"]+c["width"]+pad), min(H,c["y"]+c["height"]+pad)
        im = im.crop((int(x0*K),int(y0*K),int(x1*K),int(y1*K)))
    results[name] = {"status":"ok", **save_webp(im, name)}

for name, pdf in PDFS.items():
    src = RAW / pdf
    if not src.exists():
        results[name] = {"status":"missing-pdf"}; continue
    stem = f"_render-{name}"
    subprocess.run(["pdftotext", str(src), str(RAW / f"{stem}.txt")], check=False)
    subprocess.run(["pdftoppm","-png","-r","150","-singlefile",str(src),str(RAW/stem)], check=True)
    im = Image.open(RAW / f"{stem}.png").convert("RGB")
    results[name] = {"status":"ok", **save_webp(im, name)}

# proteger-peticion: captura del visor (si existe)
vp = RAW / "proteger-peticion.png"
if vp.exists():
    im = Image.open(vp).convert("RGB")
    # Solo el diálogo (sin la barra con el nombre de fichero de prueba).
    Wd, Hd = im.size
    im = im.crop((int(Wd*0.325), int(Hd*0.355), int(Wd*0.675), int(Hd*0.64)))
    results["proteger-peticion"] = {"status":"ok-viewer", **save_webp(im, "proteger-peticion")}
else:
    results["proteger-peticion"] = {"status":"missing"}

manifest = {}
for name, r in results.items():
    if r["status"].startswith("ok"):
        manifest[f"core-plantillas-pdf/{r['file']}"] = {"sha256":r["sha256"],"bytes":r["bytes"],
            "contentType":"image/webp","width":r["width"],"height":r["height"]}
(OUT / "manifest-faseA.json").write_text(json.dumps({"results":results,"manifest":manifest}, indent=1, ensure_ascii=False))
for name, r in results.items():
    print(name, r["status"], r.get("file",""), r.get("width",""), "x", r.get("height",""))
