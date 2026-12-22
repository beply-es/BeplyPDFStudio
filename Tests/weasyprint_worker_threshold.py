"""BEP-5364: weasyprint_worker mide el pie como el ImageMagick instalado, también con colores en el umbral.

Un píxel en el umbral del 6 % mueve los totales de la factura, y cada versión lo pone en un sitio. Comparar
documentos casi nunca lo detecta: aquí se compara color a color, por el mismo camino que una factura (PDF,
convert a PNG y convert con -fuzz). El primer color es el del adorno de Azure, que está justo en el límite.
Uso: python Tests/weasyprint_worker_threshold.py
"""
import os
import random
import re
import subprocess
import sys
import tempfile

sys.dont_write_bytecode = True
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'Lib', 'Html'))
import weasyprint_worker as worker  # noqa: E402

TOTAL, SIZE, EXCLUDED = 120, 40, 4
random.seed(5364)
colors = [(46, 109, 164, 35)]
while len(colors) < TOTAL:
    color, alpha = [random.randrange(256) for _ in range(3)], random.choice([255, random.randrange(1, 256)])
    # A los dos lados del umbral de la versión 6 y del de la 7, que es el doble.
    if 0.7 * worker.FUZZ < sum((alpha * (255 - value)) ** 2 for value in color) < 2.6 * worker.FUZZ:
        colors.append((*color, alpha))

fuzz = worker.Magick().answer()
assert fuzz, 'ImageMagick no está o no puede leer PDF'
style = ('<style>@page{size:40pt;margin:0}body{margin:0}p{margin:0;position:relative;height:40pt;break-after:page}'
         'b,i{position:absolute;left:8pt;width:8pt;height:8pt}b{top:4pt;background:#123}i{top:24pt}</style>')
failed = seen = 0
raster = worker.Raster()
with tempfile.TemporaryDirectory() as folder:
    pdf, png = folder + '/x.pdf', folder + '/x.png'
    worker.HTML(string=style + ''.join(
        f'<p><b></b><i style="background:rgba({r},{g},{b},{a / 255:.5f})"></i></p>' for r, g, b, a in colors
    )).write_pdf(pdf)
    for page, color in enumerate(colors, 1):
        subprocess.run(['convert', '-density', '72', f'{pdf}[{page - 1}]', '-background', 'white', '-alpha', 'remove', png],
                       stderr=subprocess.DEVNULL, check=True)
        box = subprocess.run(['convert', png, '-crop', f'{SIZE}x{SIZE - EXCLUDED}+0+0', '+repage', '-fuzz', '6%', '-format', '%@', 'info:'],
                             capture_output=True, text=True).stdout
        _, height, _, top = map(int, re.match(r'(\d+)x(\d+)\+(\d+)\+(\d+)', box).groups())
        raster.ask(pdf, page)
        width, _, data = raster.answer()
        bottom = worker.content_bottom(data, width, SIZE - EXCLUDED, fuzz)
        seen += bottom == 32
        if bottom != top + height:
            failed += 1
            print(f'FAIL {color}: ImageMagick acaba en {top + height} y el proceso en {bottom}')
raster.close()
print(f'THRESHOLD umbral=x{fuzz / worker.FUZZ:.0f} total={TOTAL} vistos={seen} failed={failed}')
sys.exit(1 if failed or not 0 < seen < TOTAL else 0)
