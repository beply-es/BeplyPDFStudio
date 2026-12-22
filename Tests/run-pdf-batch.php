<?php
/**
 * BEP-5364: un lote de PDF abre un solo WeasyPrint y cada PDF es idéntico, byte a byte, al que sale
 * por el camino de siempre (la orden weasyprint, Ghostscript e ImageMagick por documento).
 *
 * Borra MyFiles/Cache: no se lanza a la vez que otra suite sobre la misma instalación.
 * Uso: php Plugins/BeplyPDFStudio/Tests/run-pdf-batch.php
 * BEPDF_BATCH_SIZE cambia el tamaño del lote (74 por defecto).
 */

define('FS_FOLDER', dirname(__DIR__, 3));
require FS_FOLDER . '/vendor/autoload.php';
require FS_FOLDER . '/config.php';
\FacturaScripts\Core\Kernel::init();

use FacturaScripts\Core\Base\MiniLog;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\WeasyPrintWorker;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\PdfEngine\BeplyPdfSampleDoc;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Templates\AbstractBeplyPdfLayout;

final class BeplyPdfBatchDoc extends BeplyPdfSampleDoc
{
    /** @var object[] */
    private array $customLines = [];

    public function __construct(int $lines, int $number = 1)
    {
        parent::__construct(null);
        $this->codigo = 'LOTE-' . $number;
        $this->observaciones = $number % 2 ? '' : 'Entrega en horario de mañana.';
        for ($i = 1; $i <= $lines; $i++) {
            $this->customLines[] = (object) [
                'referencia' => sprintf('LOTE-%03d', $i), 'descripcion' => 'Artículo de prueba ' . ($number + $i),
                'cantidad' => 1.0, 'pvpunitario' => 10.0, 'dtopor' => 0.0, 'pvptotal' => 10.0,
                'iva' => 21.0, 'recargo' => 0.0, 'irpf' => 0.0,
            ];
        }
        $this->neto = $this->netosindto = 10.0 * $lines;
        $this->totaliva = round($this->neto * 0.21, 2);
        $this->totalrecargo = $this->totalirpf = 0.0;
        $this->total = $this->neto + $this->totaliva;
    }

    public function getLines(): array
    {
        return $this->customLines;
    }

    public function getReceipts(): array
    {
        return [(object) ['numero' => '1', 'importe' => $this->total, 'vencimiento' => '31-12-2026', 'pagado' => false, 'codpago' => $this->codpago]];
    }
}

$total = $failed = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$total, &$failed): void {
    $total++;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS' : 'FAIL') . " {$name}" . ($detail === '' ? '' : " ({$detail})") . "\n";
};

// Cuenta cada Python que carga WeasyPrint y cada orden de Ghostscript o ImageMagick. Cada orden borra además
// MyFiles/Cache, como hace Plugins::deploy() al activar o sincronizar un plugin: nada puede depender de ella.
$dir = sys_get_temp_dir() . '/bepdf_batch_' . bin2hex(random_bytes(5));
mkdir($dir . '/bin', 0775, true);
$log = $dir . '/procesos.log';
file_put_contents($dir . '/sitecustomize.py', "import sys\nif any('weasyprint' in a for a in sys.orig_argv):\n    open("
    . json_encode($log, JSON_UNESCAPED_SLASHES) . ", 'a').write('weasyprint\\n')\n");
foreach (['gs', 'convert', 'identify'] as $tool) {
    $real = trim((string) shell_exec('command -v ' . $tool));
    $check("existe {$tool}", $real !== '');
    file_put_contents("{$dir}/bin/{$tool}", "#!/bin/sh\necho {$tool} >> " . escapeshellarg($log) . "\necho \"\$@\" >> " . escapeshellarg($dir . '/rutas')
        . "\nrm -rf " . escapeshellarg(FS_FOLDER . '/MyFiles/Cache') . "\nexec {$real} \"\$@\"\n");
    chmod("{$dir}/bin/{$tool}", 0755);
}
putenv('PYTHONPATH=' . $dir);
// Sin HarfBuzz, fontTools graba la hora en la fuente incrustada.
putenv('SOURCE_DATE_EPOCH=1700000000');
putenv('PATH=' . $dir . '/bin:' . getenv('PATH'));
$reset = static fn() => file_put_contents($log, '');
$reset();
@mkdir(FS_FOLDER . '/MyFiles/Cache', 0775, true);

// 1) El lote: primero, para que el proceso compartido se abra aquí.
$size = max(2, (int) (getenv('BEPDF_BATCH_SIZE') ?: 74));
$registry = AbstractBeplyPdfLayout::registry();
$default = array_key_first(array_filter($registry, static fn($key) => BeplyHtmlRenderService::handles($key), ARRAY_FILTER_USE_KEY));
$start = microtime(true);
$valid = 0;
for ($i = 1; $i <= $size; $i++) {
    // Un servicio nuevo por documento, como hace ExportManager con cada factura.
    $pdf = (new BeplyHtmlRenderService())->render($registry[$default]->defaultConfig(), new BeplyPdfBatchDoc(1 + $i % 3, $i));
    $valid += str_starts_with($pdf, '%PDF') ? 1 : 0;
}
$lines = array_count_values(array_filter(explode("\n", (string) file_get_contents($log))));
$shared = new ReflectionProperty(WeasyPrintWorker::class, 'shared');
$shared->setAccessible(true);
$opened = ($lines['weasyprint'] ?? 0) + $shared->getValue()->started();
printf("LOTE n=%d %.1f s procesos=%s\n", $size, microtime(true) - $start, json_encode($lines));
$check("los {$size} documentos salen", $valid === $size, "validos={$valid}");
$check('un solo WeasyPrint para el lote', $opened === 1, 'weasyprint=' . $opened);
$check('y no carga módulos del entorno', !isset($lines['weasyprint']));
$check('ImageMagick solo se consulta una vez, no por documento', ($lines['convert'] ?? 0) + ($lines['identify'] ?? 0) === 1);

// El camino de siempre solo sirve de referencia si de verdad mide: ImageMagick tiene que poder leer un PDF.
file_put_contents($dir . '/pie.pdf', $pdf);
exec('convert -density 72 ' . escapeshellarg($dir . '/pie.pdf[0]') . ' ' . escapeshellarg($dir . '/pie.png') . ' 2>&1', $output);
$check('ImageMagick lee PDF', is_file($dir . '/pie.png'), implode(' ', array_slice($output, 0, 2)));

// 2) Mismo PDF que por el camino de siempre, en todos los diseños y tamaños que cambian la paginación.
$variants = [
    '1 línea' => [1, []],
    '19 líneas' => [19, []],
    '45 líneas' => [45, []],
    'A5' => [4, ['paperSize' => 'A5']],
    'apaisado' => [6, ['orientation' => 'landscape']],
];
foreach ($registry as $key => $layout) {
    if (!BeplyHtmlRenderService::handles($key)) {
        continue;
    }
    foreach ($variants as $label => [$lineCount, $options]) {
        $cfg = $layout->defaultConfig();
        foreach ($options as $name => $value) {
            $cfg->{$name} = $value;
        }
        putenv('BEPLY_PDF_WORKER=0');
        $reset();
        $before = (new BeplyHtmlRenderService())->render(clone $cfg, new BeplyPdfBatchDoc($lineCount));
        $lines = array_count_values(array_filter(explode("\n", (string) file_get_contents($log))));
        putenv('BEPLY_PDF_WORKER');
        $after = (new BeplyHtmlRenderService())->render(clone $cfg, new BeplyPdfBatchDoc($lineCount));
        if ($before !== $after) {
            printf("DISTINTO %s · %s antes=%s ahora=%s\n", $key, $label, base64_encode(gzdeflate($before)), base64_encode(gzdeflate($after)));
        }
        $check("{$key} · {$label}: PDF idéntico", str_starts_with($before, '%PDF') && $before === $after,
            'antes=' . md5($before) . ' ahora=' . md5($after) . ' procesos antes=' . json_encode($lines));
    }
}

// Cifrar y unir PDF tampoco pierden nada si MyFiles/Cache desaparece a mitad.
$cfg = $registry[$default]->defaultConfig();
$cfg->pdfPassword = 'clave-de-prueba';
$check('PDF con contraseña', BeplyHtmlRenderService::isEncryptedPdf((new BeplyHtmlRenderService())->render($cfg, new BeplyPdfBatchDoc(1))));
$check('PDF con adjuntos unidos', str_starts_with((new BeplyPdfMergeService())->merge([$pdf, $pdf]), '%PDF'));
$paths = (string) file_get_contents($dir . '/rutas');
$check('los temporales no van en MyFiles/Cache', str_contains($paths, 'MyFiles/Tmp/') && !str_contains($paths, 'MyFiles/Cache/'));

// 3) Si el proceso compartido no arranca, el PDF sale igual por el camino de siempre y queda registrado.
$expected = (new BeplyHtmlRenderService())->render($registry[$default]->defaultConfig(), new BeplyPdfBatchDoc(1));
$shared->getValue()->stop();
$shared->setValue(null, new WeasyPrintWorker(['false']));
$pdf = (new BeplyHtmlRenderService())->render($registry[$default]->defaultConfig(), new BeplyPdfBatchDoc(1));
$check('sin proceso compartido sale el mismo PDF', str_starts_with($pdf, '%PDF') && $pdf === $expected);
$check('y queda en el registro', MiniLog::read('beplypdf', ['warning']) !== []);

// 4) El servicio no abre más de tres procesos a la vez: con ocho peticiones se quedaba sin memoria. Un lote no
// ocupa el sitio reservado para descargas sueltas.
$python = FS_FOLDER . '/Plugins/BeplyPDFStudio/.venv/bin/python';
$python = is_file($python) ? $python : 'python3';
$file = FS_FOLDER . '/Plugins/BeplyPDFStudio/Lib/Html/weasyprint_worker.py';
file_put_contents($dir . '/a.html', '<p>Hola</p>');
$new = static function (int $documents) use ($python, $file, $dir): WeasyPrintWorker {
    $worker = new WeasyPrintWorker([$python, '-I', $file], $dir);
    array_map(static fn() => $worker->nextDocument(), range(1, $documents));
    return $worker;
};
$render = static fn(WeasyPrintWorker $worker): string => $worker->render($dir . '/a.html', $dir . '/a.pdf') === 1 ? 'sale' : $worker->error();
$zips = [$new(9), $new(9), $new(9)];
$single = $new(1);
$check('dos lotes a la vez', [$render($zips[0]), $render($zips[1])] === ['sale', 'sale']);
$check('el tercero no ocupa el sitio reservado', ($result = $render($zips[2])) === 'busy', $result);
$render($zips[0]) . $render($zips[1]);
$check('una descarga suelta entra', ($result = $render($single)) === 'sale', $result);
$render($zips[0]) . $render($zips[1]);
array_map(static fn() => $single->nextDocument(), range(1, 5));
$check('y si acaba siendo un lote, lo deja libre', ($result = $render($single)) === 'busy', $result);
$zips[0]->stop();
$check('entra cuando un lote termina', ($result = $render($single)) === 'sale', $result);
array_map(static fn($worker) => $worker->stop(), [...$zips, $single]);

// 5) Un módulo plantado junto al fichero o en el entorno no se ejecuta.
mkdir($dir . '/plantado');
copy($file, $dir . '/plantado/worker.py');
foreach (['PIL', 'weasyprint', 'fcntl'] as $module) {
    file_put_contents("{$dir}/plantado/{$module}.py", 'open(' . json_encode($dir . '/ejecutado', JSON_UNESCAPED_SLASHES) . ", 'w').close()\n");
}
putenv('PYTHONPATH=' . $dir . '/plantado');
$worker = new WeasyPrintWorker([$python, '-I', $dir . '/plantado/worker.py'], $dir);
$check('el proceso ignora módulos plantados', ($result = $render($worker)) === 'sale' && !is_file($dir . '/ejecutado'), $result);
$worker->stop();

exec('rm -rf ' . escapeshellarg($dir));
@mkdir(FS_FOLDER . '/MyFiles/Cache', 0775, true);
echo "PDF_BATCH total={$total} failed={$failed}\n";
exit($failed === 0 ? 0 : 1);
