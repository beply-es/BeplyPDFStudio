<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\WeasyPrintWorker;
use PHPUnit\Framework\TestCase;

/**
 * BEP-5364: un solo proceso para todos los PDF, y ningún documento perdido si ese proceso falla.
 * El proceso es un doble en PHP que habla el mismo protocolo; con WeasyPrint real, run-pdf-batch.php.
 */
final class WeasyPrintWorkerTest extends TestCase
{
    private const FAKE = <<<'PHP'
<?php
[, $mode, $log] = $argv;
file_put_contents($log, "start\n", FILE_APPEND);
if ($mode === 'broken') { exit(1); }
if ($mode === 'busy') { echo json_encode(['busy' => true]), "\n"; exit; }
echo json_encode(['ready' => true]), "\n";
for ($n = 1; false !== ($line = fgets(STDIN)); $n++) {
    $job = json_decode($line, true);
    if ($mode === 'dies-on-second' && $n === 2) { exit(1); }
    if ($mode === 'dies-always') { exit(1); }
    if ($mode === 'evicts-batches' && $job['batch']) { echo json_encode(['busy' => true]), "\n"; exit; }
    if ($mode === 'hangs' && $n === 2) { sleep(20); }
    if ($job['op'] === 'measure') {
        echo json_encode(['ok' => true, 'height' => 800 - $job['exclude'], 'bottom' => $job['page'] === 9 ? null : 700]), "\n";
        continue;
    }
    if ($job['html'] === 'bad.html') { echo json_encode(['ok' => false, 'error' => 'ValueError']), "\n"; continue; }
    echo json_encode(['ok' => true, 'pages' => 2] + ($mode === 'recycle' ? ['last' => true] : [])), "\n";
    if ($mode === 'recycle') { exit(0); }
}
file_put_contents($log, "clean-exit\n", FILE_APPEND);
PHP;

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/bepdf_worker_' . bin2hex(random_bytes(5));
        mkdir($this->dir);
        file_put_contents($this->dir . '/fake.php', self::FAKE);
        touch($this->dir . '/log');
    }

    protected function tearDown(): void
    {
        putenv('BEPLY_PDF_WORKER');
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private function worker(string $mode): WeasyPrintWorker
    {
        return new WeasyPrintWorker([PHP_BINARY, '-d', 'opcache.enable_cli=0', $this->dir . '/fake.php', $mode, $this->dir . '/log'], $this->dir, 1);
    }

    private function log(): string
    {
        return (string) file_get_contents($this->dir . '/log');
    }

    public function testAllDocumentsShareOneProcessAndItEndsCleanly(): void
    {
        $worker = $this->worker('ok');
        for ($i = 0; $i < 74; $i++) {
            self::assertSame(2, $worker->render('a.html', 'a.pdf'));
            self::assertSame(['height' => 750, 'bottom' => 700], $worker->measure('a.pdf', 1, 50));
        }
        $worker->stop();
        self::assertSame("start\nclean-exit\n", $this->log());
        self::assertSame(1, $worker->started());
    }

    public function testDocumentThatFailsReturnsNullAndTheProcessGoesOn(): void
    {
        $worker = $this->worker('ok');
        self::assertNull($worker->render('bad.html', 'a.pdf'));
        self::assertSame('render ValueError', $worker->error());
        self::assertSame(2, $worker->render('a.html', 'a.pdf'));
        self::assertSame('', $worker->error());
        self::assertNull($worker->measure('a.pdf', 9, 50), 'Sin contenido medido decide el camino de siempre');
        self::assertSame('', $worker->error());
        self::assertSame(1, $worker->started());
        $worker->stop();
    }

    public function testProcessThatDiesIsReplacedWithoutLosingTheDocument(): void
    {
        $worker = $this->worker('dies-on-second');
        self::assertSame(2, $worker->render('a.html', 'a.pdf'));
        self::assertSame(2, $worker->render('b.html', 'b.pdf'));
        self::assertSame(2, $worker->started());
        $worker->stop();
    }

    public function testProcessThatAlwaysDiesFallsBackInsteadOfLooping(): void
    {
        $worker = $this->worker('dies-always');
        self::assertNull($worker->render('a.html', 'a.pdf'));
        self::assertNull($worker->render('b.html', 'b.pdf'));
        self::assertSame('render process', $worker->error());
        self::assertSame(2, $worker->started());
        $worker->stop();
    }

    public function testProcessThatCannotStartIsTriedOnlyOnce(): void
    {
        $worker = $this->worker('broken');
        self::assertNull($worker->render('a.html', 'a.pdf'));
        self::assertNull($worker->render('b.html', 'b.pdf'));
        self::assertSame("start\n", $this->log());
        self::assertSame('start', $worker->error());
    }

    public function testProcessThatRetiresByMemoryIsReplaced(): void
    {
        $worker = $this->worker('recycle');
        self::assertSame(2, $worker->render('a.html', 'a.pdf'));
        self::assertSame(2, $worker->render('b.html', 'b.pdf'));
        self::assertSame(2, $worker->started());
        $worker->stop();
    }

    /** Un cuelgue cuesta un solo plazo: ni se repite el documento ni se vuelve a usar en esta petición. */
    public function testProcessThatHangsIsNotRetried(): void
    {
        $worker = $this->worker('hangs');
        self::assertSame(2, $worker->render('a.html', 'a.pdf'));
        $start = microtime(true);
        self::assertNull($worker->render('b.html', 'b.pdf'));
        self::assertSame('render timeout', $worker->error());
        self::assertNull($worker->render('c.html', 'c.pdf'));
        self::assertSame('timeout', $worker->error());
        self::assertSame(1, $worker->started());
        self::assertLessThanOrEqual(5.0, microtime(true) - $start);
    }

    /** Sin sitio en el servicio se sigue por el camino de siempre, y se vuelve a probar en el siguiente documento. */
    public function testServiceWithoutFreeSlotsFallsBackOneAtATime(): void
    {
        $worker = $this->worker('busy');
        self::assertNull($worker->render('a.html', 'a.pdf'));
        self::assertSame('busy', $worker->error());
        $ran = false;
        $worker->alone(function () use (&$ran): void {
            $other = fopen($this->dir . '/beplypdf-overflow.lock', 'c');
            $ran = !flock($other, LOCK_EX | LOCK_NB);
            fclose($other);
        });
        self::assertTrue($ran, 'Mientras corre uno, los demás esperan');
        self::assertNull($worker->render('b.html', 'b.pdf'));
        self::assertSame(2, $worker->started());
        self::assertStringContainsString("start\nstart\n", $this->log());
    }

    public function testLongRequestIsTreatedAsABatch(): void
    {
        $worker = $this->worker('evicts-batches');
        for ($i = 1; $i <= 3; $i++) {
            $worker->nextDocument();
            self::assertSame(2, $worker->render('a.html', 'a.pdf'));
        }
        $worker->nextDocument();
        self::assertNull($worker->render('a.html', 'a.pdf'));
        self::assertSame('busy', $worker->error());
    }

    public function testSharedProcessIsIsolatedFromModulesAroundIt(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Html/WeasyPrintWorker.php');
        self::assertStringContainsString("'-I', __DIR__ . '/weasyprint_worker.py'", $source);
    }

    public function testCanBeSwitchedOff(): void
    {
        putenv('BEPLY_PDF_WORKER=0');
        $worker = $this->worker('ok');
        self::assertNull($worker->render('a.html', 'a.pdf'));
        self::assertSame(0, $worker->started());
        self::assertSame('', $worker->error());
    }
}
