<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfDocumentCacheService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfAttachmentRenderException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfAttachmentService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeService;
use PHPUnit\Framework\TestCase;

/**
 * BEP-3301: Un anexo marcado como imprimible que falla al renderizarse debe propagar
 * BeplyPdfAttachmentRenderException (subclase de BeplyPdfMergeException), impedir el
 * cacheo del PDF base incompleto y permitir recuperar el anexo en la siguiente impresión.
 */
final class BeplyPdfAttachmentFailClosedTest extends TestCase
{
    public function testTransientImageAttachmentRenderFailureIsNotCachedAndNextPrintRecovers(): void
    {
        $tempDir = $this->makeTempDir();
        $imgPath = $tempDir . '/albaran.png';
        // 1x1 PNG bytes
        file_put_contents($imgPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        $cache = new BeplyPdfDocumentCacheService();
        $cfg = new BeplyPdfConfig();
        $doc = $this->fakeDocumentWithImageAttachment($imgPath);
        $cacheKey = $cache->key($cfg, $doc);
        $this->assertNotNull($cacheKey);
        if (is_file($cacheKey['path'])) {
            @unlink($cacheKey['path']);
        }

        try {
            $attempts = 0;
            $attachmentService = new BeplyPdfAttachmentService(
                static function (string $htmlFile, string $pdfFile) use (&$attempts): int {
                    $attempts++;
                    if ($attempts === 1) {
                        // Fallo transitorio de WeasyPrint en el primer intento.
                        return 1;
                    }
                    file_put_contents($pdfFile, "%PDF-1.4\n%image-attachment-page\n%%EOF\n");
                    return 0;
                },
                $tempDir
            );

            $mergeService = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs): int {
                    $combined = "%PDF-1.4\n";
                    foreach ($inputs as $idx => $file) {
                        $combined .= '%part' . $idx . ':' . trim((string) file_get_contents($file)) . "\n";
                    }
                    $combined .= "%%EOF\n";
                    file_put_contents($outFile, $combined);
                    return 0;
                },
                $tempDir,
                static fn (array $files): array => [1, 1, 2]
            );

            $basePdf = "%PDF-1.4\n%base-invoice\n%%EOF\n";
            $relation = $doc->getAttachedFiles()[0];

            // Primer intento: falla la conversión de la imagen -> excepción fail-closed y NO se cachea.
            $firstThrown = null;
            try {
                $attPdf = $attachmentService->renderRelation($relation);
                $finalPdf = $mergeService->merge([$basePdf, $attPdf]);
                $cache->store($cacheKey, $finalPdf);
            } catch (BeplyPdfMergeException $e) {
                $firstThrown = $e;
            }

            $this->assertInstanceOf(BeplyPdfAttachmentRenderException::class, $firstThrown);
            $this->assertNull($cache->get($cacheKey), 'Incomplete base PDF must never be cached when attachment render fails');
            $this->assertSame([], glob($tempDir . '/beplyattach_*') ?: [], 'Temporary attachment files must be cleaned up');

            // Segundo intento: WeasyPrint se recupera -> fusiona y cachea el PDF completo con el anexo.
            $attPdf2 = $attachmentService->renderRelation($relation);
            $finalPdf2 = $mergeService->merge([$basePdf, $attPdf2]);
            $cache->store($cacheKey, $finalPdf2);

            $cached = $cache->get($cacheKey);
            $this->assertNotNull($cached);
            $this->assertStringContainsString('%base-invoice', $cached);
            $this->assertStringContainsString('%image-attachment-page', $cached);
            $this->assertSame(2, $attempts);
        } finally {
            if (is_file($cacheKey['path'])) {
                @unlink($cacheKey['path']);
            }
            $this->removeDir($tempDir);
        }
    }

    public function testCorruptedPdfOrMissingAttachmentFailsClosed(): void
    {
        $tempDir = $this->makeTempDir();
        $badPdfPath = $tempDir . '/corrupt.pdf';
        file_put_contents($badPdfPath, 'NOT-A-VALID-PDF');

        try {
            $service = new BeplyPdfAttachmentService(null, $tempDir);

            $badRelation = $this->makeRelation($badPdfPath, true, false, 'application/pdf');
            $thrownCorrupt = false;
            try {
                $service->renderRelation($badRelation);
            } catch (BeplyPdfAttachmentRenderException $e) {
                $thrownCorrupt = true;
            }
            $this->assertTrue($thrownCorrupt, 'Corrupted PDF attachment must fail closed');

            $missingRelation = $this->makeRelation($tempDir . '/does-not-exist.png', false, true, 'image/png');
            $thrownMissing = false;
            try {
                $service->renderRelation($missingRelation);
            } catch (BeplyPdfAttachmentRenderException $e) {
                $thrownMissing = true;
            }
            $this->assertTrue($thrownMissing, 'Missing attachment file must fail closed');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testPdfExportDelegatesPrintableAttachmentsToFailClosedService(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Export/PDFExport.php');
        $this->assertStringContainsString('BeplyPdfAttachmentService', $source);
        $this->assertStringNotContainsString('beplypdf-attachment-render-error', $source, 'PDFExport must not swallow attachment render errors as warnings');
    }

    private function makeRelation(string $path, bool $isPdf, bool $isImage, string $mime): object
    {
        return new class($path, $isPdf, $isImage, $mime) {
            public bool $beply_pdf_print = true;
            public function __construct(
                private string $path,
                private bool $pdf,
                private bool $image,
                private string $mime
            ) {
            }
            public function getFile(): object
            {
                return new class($this->path, $this->pdf, $this->image, $this->mime) {
                    public string $mimetype;
                    public function __construct(
                        private string $path,
                        private bool $pdf,
                        private bool $image,
                        string $mime
                    ) {
                        $this->mimetype = $mime;
                    }
                    public function getFullPath(): string { return $this->path; }
                    public function isPdf(): bool { return $this->pdf; }
                    public function isImage(): bool { return $this->image; }
                };
            }
        };
    }

    private function fakeDocumentWithImageAttachment(string $imgPath): object
    {
        $relation = $this->makeRelation($imgPath, false, true, 'image/png');
        return new class($relation) {
            public int $idfactura = 3301;
            public string $codigo = 'FAC2026A03301';
            public int $idempresa = 1;
            public string $codalmacen = 'ALG';
            public string $codcliente = 'CLI1';
            public string $fecha = '2026-12-08';
            public float $total = 121.0;
            public function __construct(private object $relation) {}
            public function modelClassName(): string { return 'FacturaCliente'; }
            public function primaryColumnValue(): int { return $this->idfactura; }
            public function getLines(): array { return [(object) ['referencia' => 'A1', 'descripcion' => 'Item', 'cantidad' => 1, 'pvpunitario' => 100.0]]; }
            public function getReceipts(): array { return []; }
            public function getAttachedFiles(): array { return [$this->relation]; }
        };
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/bps-att-test-' . bin2hex(random_bytes(5));
        mkdir($dir, 0775, true);
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
