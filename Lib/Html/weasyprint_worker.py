"""WeasyPrint en un solo proceso para todos los PDF de una petición de BeplyPDFStudio.

Uso: python -I weasyprint_worker.py CARPETA_DE_CERROJOS SEGUNDOS_DE_ESPERA single|batch
En todo el servicio hay sitio para tres a la vez, y uno se reserva para descargas sueltas. Si no queda sitio
responde {"busy": true} y termina.
Lo arranca Lib/Html/WeasyPrintWorker.php. Lee una petición JSON por línea en stdin y responde
una línea JSON en stdout. El PDF es el mismo que da `python -m weasyprint entrada.html salida.pdf`.
Termina al cerrarse stdin, tras IDLE_SECONDS sin trabajo o si la memoria pasa de MAX_RSS_MB.
"""
import fcntl
import gc
import json
import os
import select
import shutil
import subprocess
import sys
import tempfile
import time

# Un servicio tiene 512 MiB y PHP atiende 8 peticiones a la vez: con 8 procesos se quedaba sin memoria.
# Un lote (un ZIP) solo usa los sitios 0 y 1; una descarga suelta empieza por el que tiene reservado.
SLOTS = {'single': (2, 1, 0), 'batch': (0, 1)}
IDLE_SECONDS = 10
MAX_RSS_MB = 160
MEASURE_TIMEOUT = 20
# Los argumentos con los que ImageMagick llama a Ghostscript (-density 72): la imagen es la misma.
RASTER = [
    'gs', '-dQUIET', '-dSAFER', '-dNOPAUSE', '-dNOPROMPT',
    '-dMaxBitmap=500000000', '-dAlignToPixels=0', '-dGridFitTT=2', '-sDEVICE=png16malpha',
    '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-r72x72', '-dPrinted=false',
]
# -fuzz 6% de ImageMagick 6, sobre la suma de los tres canales multiplicados por 255; el 7 admite el doble.
FUZZ = 3 * (255 * 255 * 0.06) ** 2
# Un cuadro negro y, más abajo, otro de un gris que el 6 distingue del blanco y el 7 no.
PROBE_HTML = """<style>@page{size:20pt;margin:0}p{position:absolute;margin:0;left:4pt;width:4pt;height:4pt}</style>
<p style="top:2pt;background:#000"></p><p style="top:12pt;background:#ededed"></p>"""
PROBE_ANSWERS = {b'4x14+4+2': FUZZ, b'4x4+4+2': 2 * FUZZ}


def take_slot(folder, seconds, kind):
    """(número, fichero con su cerrojo) de un sitio libre; el sistema lo suelta cuando este proceso termina."""
    deadline = time.monotonic() + seconds
    while True:
        for number in SLOTS[kind]:
            slot = open(f'{folder}/beplypdf-worker-{number}.lock', 'w')
            try:
                fcntl.flock(slot, fcntl.LOCK_EX | fcntl.LOCK_NB)
                return number, slot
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
    slot = take_slot(sys.argv[1], float(sys.argv[2]), sys.argv[3])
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


def content_bottom(data, width, height, fuzz):
    """Fila siguiente a la última con contenido, como `convert -fuzz 6% -format %@`. None si no hay."""
    def distance_to_white(pixel):
        return [pixel[3] * (255 - pixel[k]) for k in range(3)]

    stride = width * 4
    corner = (height - 1) * stride
    background = distance_to_white(data[corner:corner + 4])
    previous = None
    for y in range(height - 1, -1, -1):
        row = data[y * stride:(y + 1) * stride]
        if row == previous:
            continue
        previous = row
        for pixel in {row[i:i + 4] for i in range(0, stride, 4)}:
            if sum((a - b) ** 2 for a, b in zip(distance_to_white(pixel), background)) > fuzz:
                return y + 1
    return None


class Magick:
    """El umbral del ImageMagick instalado; None si no está o si su política no le deja leer PDF."""

    def __init__(self):
        self.fuzz = None
        self.usable = True
        self.dir = tempfile.mkdtemp(prefix='beplypdf-')
        HTML(string=PROBE_HTML).write_pdf(self.dir + '/probe.pdf')
        try:
            self.process = subprocess.Popen(
                ['convert', '-density', '72', self.dir + '/probe.pdf[0]', '-background', 'white', '-alpha', 'remove',
                 '-fuzz', '6%', '-format', '%@', 'info:'],
                stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        except OSError:
            self.process = None
            self.finish(b'')

    def finish(self, output):
        self.fuzz = PROBE_ANSWERS.get(output.strip())
        self.usable = self.fuzz is not None
        shutil.rmtree(self.dir, ignore_errors=True)

    def answer(self):
        if self.process:
            try:
                output = self.process.communicate(timeout=MEASURE_TIMEOUT)[0]
            except subprocess.TimeoutExpired:
                self.process.kill()
                output = self.process.communicate()[0]
            self.process = None
            self.finish(output)
        return self.fuzz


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
    fuzz = magick.answer()
    # Sin ImageMagick no se ajusta el pie: que lo decida el camino de siempre.
    return {'height': height, 'bottom': fuzz and content_bottom(data, width, height, fuzz)}


def too_big():
    with open('/proc/self/statm', encoding='ascii') as statm:
        return int(statm.read().split()[1]) * os.sysconf('SC_PAGE_SIZE') > MAX_RSS_MB * 1024 * 1024


def reply(message):
    replies.write(json.dumps(message) + '\n')
    replies.flush()


def leave_reserved_slot():
    """Lo que parecía una descarga suelta es un lote: deja libre el sitio reservado. False si no hay otro."""
    global slot
    if slot[0] not in SLOTS['batch']:
        other = take_slot(sys.argv[1], 0, 'batch')
        if not other:
            return False
        slot[1].close()
        slot = other
    return True


def main():
    reply({'ready': True})
    while select.select([sys.stdin], [], [], IDLE_SECONDS)[0]:
        line = sys.stdin.buffer.readline()
        if not line:
            return
        job = json.loads(line)
        if job.get('batch') and not leave_reserved_slot():
            reply({'busy': True})
            return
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
