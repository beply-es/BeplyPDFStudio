<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 */

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfDocumentCacheService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeService;
use PHPUnit\Framework\TestCase;

/**
 * BEP-3219: mergePdfs() debe fallar cerrado cuando falla Ghostscript, la escritura
 * temporal o la validación del PDF resultante, sin devolver $pdfs[0] ni escribir
 * en BeplyPdfDocumentCacheService.
 */
final class BeplyPdfMergeFailClosedTest extends TestCase
{
    public function testMergeFailsClosedOnNonZeroGhostscriptExitAndDoesNotCacheBasePdf(): void
    {
        $tempDir = $this->makeTempDir();
        $cache = new BeplyPdfDocumentCacheService();
        $cfg = new BeplyPdfConfig();
        $doc = $this->fakeDocumentWithAttachment($tempDir);
        $cacheKey = $cache->key($cfg, $doc);
        $this->assertNotNull($cacheKey);
        $this->clearCacheFile($cacheKey['path']);

        try {
            $service = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs): int {
                    // Incluso si gs dejó basura o un PDF parcial, exit != 0 debe fallar cerrado.
                    file_put_contents($outFile, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n");
                    return 1;
                },
                $tempDir
            );

            $basePdf = "%PDF-1.4\n%base\n%%EOF\n";
            $attachmentPdf = "%PDF-1.4\n%attachment\n%%EOF\n";

            $thrown = false;
            $delivered = '';
            try {
                $delivered = $service->merge([$basePdf, $attachmentPdf]);
                $cache->store($cacheKey, $delivered);
            } catch (BeplyPdfMergeException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'non-zero gs exit code must throw BeplyPdfMergeException');
            $this->assertSame('', $delivered, 'must not return base PDF when merge fails');
            $this->assertNull($cache->get($cacheKey), 'must not cache incomplete base PDF under attachment cache key');
            $this->assertSame([], glob($tempDir . '/beplymerge_*') ?: [], 'temporary merge files must be cleaned up');
        } finally {
            $this->clearCacheFile($cacheKey['path']);
            $this->removeDir($tempDir);
        }
    }

    public function testMergeFailsClosedWhenGhostscriptProducesEmptyOutput(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs): int {
                    file_put_contents($outFile, '');
                    return 0;
                },
                $tempDir
            );

            $thrown = false;
            try {
                $service->merge(["%PDF-1.4\n%base\n%%EOF\n", "%PDF-1.4\n%att\n%%EOF\n"]);
            } catch (BeplyPdfMergeException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'empty output from gs must throw BeplyPdfMergeException');
            $this->assertSame([], glob($tempDir . '/beplymerge_*') ?: [], 'temporary merge files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testMergeFailsClosedWhenGhostscriptProducesInvalidPdfBytes(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs): int {
                    file_put_contents($outFile, 'NOT-A-PDF-TRUNCATED');
                    return 0;
                },
                $tempDir
            );

            $thrown = false;
            try {
                $service->merge(["%PDF-1.4\n%base\n%%EOF\n", "%PDF-1.4\n%att\n%%EOF\n"]);
            } catch (BeplyPdfMergeException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'invalid PDF bytes from gs must throw BeplyPdfMergeException');
            $this->assertSame([], glob($tempDir . '/beplymerge_*') ?: [], 'temporary merge files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testMergeSucceedsWhenGhostscriptReturnsZeroAndValidPdf(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $expected = "%PDF-1.4\n%merged-base-and-attachment\n%%EOF\n";
            $capturedInputCount = 0;

            $service = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs) use ($expected, &$capturedInputCount): int {
                    $capturedInputCount = count($inputs);
                    foreach ($inputs as $file) {
                        if (!is_file($file) || filesize($file) === 0) {
                            return 2;
                        }
                    }
                    file_put_contents($outFile, $expected);
                    return 0;
                },
                $tempDir
            );

            $merged = $service->merge(["%PDF-1.4\n%base\n%%EOF\n", "%PDF-1.4\n%att\n%%EOF\n"]);
            $this->assertSame(2, $capturedInputCount);
            $this->assertSame($expected, $merged);
            $this->assertSame([], glob($tempDir . '/beplymerge_*') ?: [], 'temporary merge files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testPdfExportContractRethrowsMergeExceptionBeforeCaching(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Export/PDFExport.php');
        $this->assertTrue(
            strpos($source, 'catch (BeplyPdfMergeException $e)') !== false,
            'PDFExport must catch and rethrow BeplyPdfMergeException explicitly before generic Throwable fallback'
        );
        $this->assertTrue(
            strpos($source, 'BeplyPdfMergeService') !== false,
            'PDFExport::mergePdfs must delegate to BeplyPdfMergeService'
        );
        $this->assertFalse(
            strpos($source, 'return $merged !== \'\' ? $merged : $pdfs[0];') !== false,
            'PDFExport::mergePdfs must never fall back to $pdfs[0]'
        );
    }

    private function fakeDocumentWithAttachment(string $tempDir): object
    {
        $attPath = $tempDir . '/anexo.pdf';
        file_put_contents($attPath, "%PDF-1.4\n%attachment\n%%EOF\n");

        return new class($attPath) {
            public int $idfactura = 3219;
            public string $codigo = 'FAC2026A03219';
            public int $idempresa = 1;
            public string $codalmacen = 'ALG';
            public string $codcliente = 'CLI1';
            public string $fecha = '2026-12-08';
            public float $total = 121.0;
            private string $attPath;

            public function __construct(string $attPath)
            {
                $this->attPath = $attPath;
            }

            public function modelClassName(): string
            {
                return 'FacturaCliente';
            }

            public function primaryColumnValue(): int
            {
                return $this->idfactura;
            }

            public function getLines(): array
            {
                return [(object) ['referencia' => 'A1', 'descripcion' => 'Servicio', 'cantidad' => 1, 'pvpunitario' => 100.0]];
            }

            public function getReceipts(): array
            {
                return [];
            }

            public function getAttachedFiles(): array
            {
                $path = $this->attPath;
                return [
                    new class($path) {
                        public bool $beply_pdf_print = true;
                        private string $path;

                        public function __construct(string $path)
                        {
                            $this->path = $path;
                        }

                        public function getFile(): object
                        {
                            $p = $this->path;
                            return new class($p) {
                                public string $path;
                                public function __construct(string $p) { $this->path = $p; }
                                public function getFullPath(): string { return $this->path; }
                            };
                        }
                    },
                ];
            }
        };
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/bps-merge-test-' . bin2hex(random_bytes(5));
        mkdir($dir, 0775, true);
        return $dir;
    }

    private function clearCacheFile(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function removeDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
