"""WeasyPrint en un solo proceso para todos los PDF de una petición de BeplyPDFStudio.

Uso: weasyprint_worker.py CARPETA_DE_CERROJOS SEGUNDOS_DE_ESPERA
Como mucho hay MAX_WORKERS a la vez en el servicio; si no queda sitio responde {"busy": true} y termina.
Lo arranca Lib/Html/WeasyPrintWorker.php. Lee una petición JSON por línea en stdin y responde
una línea JSON en stdout. El PDF es el mismo que da `python -m weasyprint entrada.html salida.pdf`.
Termina al cerrarse stdin, tras IDLE_SECONDS sin trabajo o si la memoria pasa de MAX_RSS_MB.
"""
import fcntl
import gc
import json
import os
import re
import select
import shutil
import subprocess
import sys
import tempfile
import time

# Un servicio tiene 512 MiB y PHP atiende 8 peticiones a la vez: con 8 procesos se quedaba sin memoria.
MAX_WORKERS = 3
IDLE_SECONDS = 10
MAX_RSS_MB = 160
MEASURE_TIMEOUT = 60
# Los argumentos con los que ImageMagick llama a Ghostscript (-density 72): la imagen es la misma.
RASTER = [
    'gs', '-dQUIET', '-dSAFER', '-dNOPAUSE', '-dNOPROMPT',
    '-dMaxBitmap=500000000', '-dAlignToPixels=0', '-dGridFitTT=2', '-sDEVICE=png16malpha',
    '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-r72x72', '-dPrinted=false',
]
FUZZ = 3 * (255 * 0.06) ** 2  # -fuzz 6% de ImageMagick, sobre la suma de los tres canales

# Cada ImageMagick pone el umbral y redondea a su manera, y un píxel mueve los totales de la factura. Se mide
# con estos píxeles, uno por fila: el último que ve dice qué regla usa (veces FUZZ, si trunca al pasar a 8 bits).
WITNESSES = [(0, 0, 0, 255), (242, 30, 61, 32), (237, 237, 237, 255), (196, 196, 196, 66)]
RULES = {2: (2, False), 4: (2, True), 6: (1, False), 8: (1, True)}


def take_slot(folder, seconds):
    """Fichero con el cerrojo de un sitio libre; el sistema lo suelta cuando este proceso termina."""
    deadline = time.monotonic() + seconds
    while True:
        for number in range(MAX_WORKERS):
            slot = open(f'{folder}/beplypdf-worker-{number}.lock', 'w')
            try:
                fcntl.flock(slot, fcntl.LOCK_EX | fcntl.LOCK_NB)
                return slot
            except BlockingIOError:
                slot.close()
        if time.monotonic() >= deadline:
            return None
        time.sleep(0.05)


if __name__ == '__main__':
    # PHP hereda descriptores (conexión con el navegador, base de datos): este proceso no los retiene.
    os.closerange(3, 1024)
    replies = os.fdopen(os.dup(1), 'w', encoding='utf-8')
    os.dup2(2, 1)
    # Antes de cargar WeasyPrint: quien espera no ocupa memoria.
    slot = take_slot(sys.argv[1], float(sys.argv[2]))
    if not slot:
        replies.write('{"busy": true}\n')
        replies.flush()
        sys.exit()

from PIL import Image  # noqa: E402
from weasyprint import HTML  # noqa: E402

try:
    from weasyprint.urls import URLFetcher
    HTML_OPTIONS = {'url_fetcher': URLFetcher()}
except ImportError:
    HTML_OPTIONS = {}

pending_gc = False


def collect():
    global pending_gc
    if pending_gc:
        gc.collect()
        pending_gc = False


def render(job):
    global pending_gc
    collect()
    pending_gc = True
    document = HTML(job['html'], **HTML_OPTIONS).render()
    document.write_pdf(job['pdf'])
    return {'pages': len(document.pages)}


def on_white(pixel, truncates):
    """El píxel sobre blanco, a 8 bits."""
    if truncates:
        return [255 - (pixel[3] * (255 - pixel[k]) + 254) // 255 for k in range(3)]
    return [(2 * (255 * 255 - pixel[3] * (255 - pixel[k])) + 255) // 510 for k in range(3)]


def content_bottom(data, width, height, rule):
    """Fila siguiente a la última con contenido, como `convert -fuzz 6% -format %@`. None si no hay."""
    times, truncates = rule
    stride = width * 4
    corner = (height - 1) * stride
    background = on_white(data[corner:corner + 4], truncates)
    previous = None
    for y in range(height - 1, -1, -1):
        row = data[y * stride:(y + 1) * stride]
        if row == previous:
            continue
        previous = row
        for pixel in {row[i:i + 4] for i in range(0, stride, 4)}:
            if sum((a - b) ** 2 for a, b in zip(on_white(pixel, truncates), background)) > times * FUZZ:
                return y + 1
    return None


class Magick:
    """Con qué regla mediría el hueco el ImageMagick instalado; None si no está o no puede leer PDF."""

    def __init__(self):
        self.rule = None
        self.usable = True
        self.dir = tempfile.mkdtemp(prefix='beplypdf-')
        HTML(string='<style>@page{size:20pt;margin:0}</style>.').write_pdf(self.dir + '/page.pdf')
        image = Image.new('RGBA', (5, 2 * len(WITNESSES) + 2), (255, 255, 255, 0))
        for index, color in enumerate(WITNESSES):
            image.putpixel((2, 2 * index + 1), color)
        image.save(self.dir + '/a.png')
        flat = '-background white -alpha remove'
        # Primero, si puede leer un PDF: la política de Debian y Ubuntu lo prohíbe.
        self.process = subprocess.Popen(
            ['sh', '-c', f'convert "page.pdf[0]" {flat} p.png && convert a.png {flat} b.png'
             ' && convert b.png -fuzz 6% -format %@ info:'],
            cwd=self.dir, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)

    def answer(self):
        if self.process:
            try:
                output = self.process.communicate(timeout=MEASURE_TIMEOUT)[0]
            except subprocess.TimeoutExpired:
                self.process.kill()
                output = self.process.communicate()[0]
            self.process = None
            box = re.fullmatch(rb'\d+x(\d+)\+\d+\+(\d+)', output.strip())
            self.rule = box and RULES.get(int(box[1]) + int(box[2]))
            self.usable = self.rule is not None
            shutil.rmtree(self.dir, ignore_errors=True)
        return self.rule


class Raster:
    """Un Ghostscript abierto que pasa a PNG la página pedida de cada PDF; arrancarlo cuesta más que usarlo."""

    def __init__(self):
        self.dir = tempfile.mkdtemp(prefix='beplypdf-')
        self.count = 0
        try:
            self.gs = subprocess.Popen(
                [*RASTER, '-sOutputFile=' + self.dir + '/p%d.png', '--permit-file-read=' + self.dir + '/'],
                stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        except OSError:
            os.rmdir(self.dir)
            raise

    def ask(self, pdf, page):
        shutil.copyfile(pdf, self.dir + '/in.pdf')
        self.count += 1
        self.gs.stdin.write(
            b'(%s/in.pdf) (r) file runpdfbegin %d %d dopdfpages runpdfend (\\n@@%d\\n) print flush\n'
            % (self.dir.encode(), page, page, self.count))
        self.gs.stdin.flush()

    def answer(self):
        """(ancho, alto, píxeles RGBA) de la página pedida."""
        output, end, deadline = b'', b'\n@@%d\n' % self.count, time.monotonic() + MEASURE_TIMEOUT
        while end not in output:
            if not select.select([self.gs.stdout], [], [], max(0, deadline - time.monotonic()))[0]:
                raise TimeoutError
            data = os.read(self.gs.stdout.fileno(), 65536)
            if not data:
                raise EOFError
            output += data
        # El número lo pone Ghostscript, y vuelve a empezar si cambia el tamaño de la página.
        [name] = [name for name in os.listdir(self.dir) if name.endswith('.png')]
        try:
            with Image.open(os.path.join(self.dir, name)) as image:
                if image.mode != 'RGBA':
                    raise ValueError(image.mode)
                return *image.size, image.tobytes()
        finally:
            os.unlink(os.path.join(self.dir, name))

    def close(self):
        self.gs.kill()
        self.gs.communicate()
        shutil.rmtree(self.dir, ignore_errors=True)


raster = None
magick = None


def close_raster():
    global raster
    if raster:
        raster.close()
        raster = None


def measure(job):
    global raster, magick
    magick = magick or Magick()
    if not magick.usable:
        return {'height': 0, 'bottom': None}
    raster = raster or Raster()
    try:
        raster.ask(job['pdf'], int(job['page']))
        collect()  # mientras Ghostscript trabaja
        width, height, data = raster.answer()
    except Exception:
        close_raster()
        raise
    height = max(1, height - int(job['exclude']))
    rule = magick.answer()
    # Sin ImageMagick no se ajusta el pie: que lo decida el camino de siempre.
    return {'height': height, 'bottom': rule and content_bottom(data, width, height, rule)}


def too_big():
    with open('/proc/self/statm', encoding='ascii') as statm:
        return int(statm.read().split()[1]) * os.sysconf('SC_PAGE_SIZE') > MAX_RSS_MB * 1024 * 1024


def reply(message):
    replies.write(json.dumps(message) + '\n')
    replies.flush()


def main():
    reply({'ready': True})
    while select.select([sys.stdin], [], [], IDLE_SECONDS)[0]:
        line = sys.stdin.buffer.readline()
        if not line:
            return
        job = json.loads(line)
        try:
            answer = {'ok': True, **(render(job) if job['op'] == 'render' else measure(job))}
        except Exception as error:
            answer = {'ok': False, 'error': type(error).__name__}
        if too_big():
            collect()
            answer['last'] = too_big()
        reply(answer)
        if answer.get('last'):
            return


if __name__ == '__main__':
    try:
        main()
    finally:
        collect()  # borra las fuentes temporales del último documento
        close_raster()
