"""BEP-5364: weasyprint_worker mide como el ImageMagick instalado, también con píxeles semitransparentes.

Un píxel en el umbral del 6 % mueve los totales de la factura, y ImageMagick 6 y 7 no lo ponen en el
mismo sitio. Comparar documentos casi nunca lo detecta: aquí se compara color a color.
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
from PIL import Image  # noqa: E402

WIDTH, HEIGHT, ROW = 64, 11, 8


def sample():
    """Color y opacidad a los dos lados del umbral de las dos versiones."""
    while True:
        color, alpha = [random.randrange(256) for _ in range(3)], random.choice([255, random.randrange(1, 256)])
        if 0.5 * worker.FUZZ < sum((alpha * (255 - value) / 255) ** 2 for value in color) < 3 * worker.FUZZ:
            return *color, alpha


random.seed(5364)
magick = worker.Magick()
version = magick.answer()
assert version in (6, 7), 'ImageMagick no está o no puede leer PDF'
failed = 0
with tempfile.TemporaryDirectory() as folder:
    source, flat = folder + '/a.png', folder + '/b.png'
    for _ in range(200):
        pixel = sample()
        image = Image.new('RGBA', (WIDTH, HEIGHT + 1), (255, 255, 255, 0))
        for x in range(WIDTH):  # algo de texto encima, como en una página
            image.putpixel((x, 1), (x * 37 % 256, x * 91 % 256, x * 53 % 256, 255 if x % 2 else x * 4 % 256))
        image.putpixel((20, ROW), pixel)
        image.save(source)
        subprocess.run(['convert', source, '-background', 'white', '-alpha', 'remove', flat], stderr=subprocess.DEVNULL, check=True)
        box = subprocess.run(['convert', flat, '-crop', f'{WIDTH}x{HEIGHT}+0+0', '+repage', '-fuzz', '6%', '-format', '%@', 'info:'],
                             capture_output=True, text=True).stdout
        _, height, _, top = map(int, re.match(r'(\d+)x(\d+)\+(\d+)\+(\d+)', box).groups())
        bottom = worker.content_bottom(image.tobytes(), WIDTH, HEIGHT, version)
        if bottom != top + height:
            failed += 1
            print(f'FAIL {pixel}: ImageMagick {version} acaba en {top + height} y el proceso en {bottom}')
print(f'THRESHOLD ImageMagick {version} total=200 failed={failed}')
sys.exit(1 if failed else 0)
