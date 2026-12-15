<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfDocumentCacheService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfPreviewService;
use PHPUnit\Framework\TestCase;

/**
 * Regresión BEP-5083 (P1): evita condiciones de carrera al renderizar/guardar
 * previsualizaciones, cachés de PDF y logos en paralelo.
 */
final class Bep5083ParallelRenderConcurrencyTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/bep5083_pdf_' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0775, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->tmpDir);
        }
    }

    public function testAtomicWriteFileReplacesTargetWithoutLeavingTempArtifacts(): void
    {
        $target = $this->tmpDir . '/preview_real_1.pdf';
        self::assertTrue(BeplyPdfPreviewService::atomicWriteFile($target, '%PDF-1.4 first'));
        self::assertSame('%PDF-1.4 first', file_get_contents($target));

        self::assertTrue(BeplyPdfPreviewService::atomicWriteFile($target, '%PDF-1.4 second'));
        self::assertSame('%PDF-1.4 second', file_get_contents($target));

        $leftovers = glob($this->tmpDir . '/*.tmp.*') ?: [];
        self::assertSame([], $leftovers, 'No temporary files must remain after atomic rename');
    }

    public function testUniqueTempPathGeneratesDistinctPathsForSameTag(): void
    {
        $a = BeplyPdfPreviewService::uniqueTempPath($this->tmpDir, 'tmp_real_style1', 'pdf');
        $b = BeplyPdfPreviewService::uniqueTempPath($this->tmpDir, 'tmp_real_style1', 'pdf');

        self::assertNotSame($a, $b);
        self::assertStringStartsWith($this->tmpDir . '/tmp_real_style1_', $a);
        self::assertStringEndsWith('.pdf', $a);
    }

    public function testPreviewServiceUsesAtomicWritesAndUniqueTempPaths(): void
    {
        $src = (string)file_get_contents(dirname(__DIR__) . '/Lib/BeplyPdfPreviewService.php');

        self::assertStringNotContainsString(
            "file_put_contents(\$abs, \$pdf)",
            $src,
            'realPdfUrl/realPdfUrlForConfig must not write directly to $abs without atomic rename'
        );
        self::assertStringNotContainsString(
            "file_put_contents(\$hashAbs, \$hash)",
            $src,
            'realPdfUrl/realPdfUrlForConfig must not write directly to $hashAbs without atomic rename'
        );
        self::assertStringNotContainsString(
            "'/tmp_real_' . \$tag . '.pdf'",
            $src,
            'generateRealImage must use a unique per-render temp filename'
        );
        self::assertStringNotContainsString(
            "'/tmp_' . \$tag . '.svg'",
            $src,
            'generate must use a unique per-render temp filename'
        );
        self::assertStringNotContainsString(
            "'/tmp_pdf_' . \$tag . '.svg'",
            $src,
            'generatePdf must use a unique per-render temp filename'
        );
    }

    public function testDocumentCacheAndBrandingLogoAvoidToctouMkdirAndNonAtomicWrites(): void
    {
        $cacheSrc = (string)file_get_contents(dirname(__DIR__) . '/Lib/BeplyPdfDocumentCacheService.php');
        self::assertStringContainsString(
            'false === @mkdir($dir, 0775, true) && false === is_dir($dir)',
            $cacheSrc,
            'BeplyPdfDocumentCacheService::store() must tolerate concurrent mkdir'
        );
        self::assertStringNotContainsString(
            '@file_put_contents((string) ($key[\'metadata_path\']',
            $cacheSrc,
            'BeplyPdfDocumentCacheService::store() must write metadata atomically'
        );

        $logoSrc = (string)file_get_contents(dirname(__DIR__) . '/Lib/BeplyPdfBrandingLogoService.php');
        self::assertStringNotContainsString(
            '@file_put_contents($abs, $data)',
            $logoSrc,
            'BeplyPdfBrandingLogoService must write cached remote logos atomically'
        );
    }

    public function testDocumentCacheStoreWritesPdfAndMetadataCleanly(): void
    {
        $service = new BeplyPdfDocumentCacheService();
        $pdfPath = $this->tmpDir . '/doc/hash123.pdf';
        $metaPath = $this->tmpDir . '/doc/hash123.json';
        $key = [
            'hash' => 'hash123',
            'model' => 'FacturaCliente',
            'identity' => '42',
            'path' => $pdfPath,
            'metadata_path' => $metaPath,
        ];

        self::assertTrue($service->store($key, '%PDF-1.4 payload'));
        self::assertSame('%PDF-1.4 payload', $service->get($key));
        self::assertFileExists($metaPath);
        $meta = json_decode((string)file_get_contents($metaPath), true);
        self::assertSame('hash123', $meta['hash'] ?? null);
        self::assertSame([], glob($this->tmpDir . '/doc/*.tmp.*') ?: []);
    }
}
