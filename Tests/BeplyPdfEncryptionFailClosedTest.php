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

use FacturaScripts\Core\Model\FormatoDocumento;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfDocumentCacheService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfEncryptionException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use PHPUnit\Framework\TestCase;

final class BeplyPdfEncryptionFailClosedTest extends TestCase
{
    public function testRenderFailsClosedWhenGhostscriptReturnsNonZeroExitCode(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password): int {
                    // Even if something were written, non-zero exit must fail closed.
                    file_put_contents($outPath, "%PDF-1.4\n/Encrypt\n%%EOF");
                    return 1;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = 'secret';

            $cache = new BeplyPdfDocumentCacheService();
            $doc = $this->fakeDocument();
            $cacheKey = $cache->key($cfg, $doc);
            $this->assertNotNull($cacheKey);
            $this->clearCacheDir($cacheKey['path']);

            $thrown = false;
            $delivered = '';
            try {
                $delivered = $service->render($cfg, $doc);
                if ($delivered !== '') {
                    $cache->store($cacheKey, $delivered);
                }
            } catch (BeplyPdfEncryptionException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'non-zero gs exit code must throw BeplyPdfEncryptionException');
            $this->assertSame('', $delivered, '0 plaintext bytes must be delivered on gs failure');
            $this->assertNull($cache->get($cacheKey), '0 writes to BeplyPdfDocumentCacheService on gs failure');
            $this->assertSame([], glob($tempDir . '/*') ?: [], 'temporary encryption files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testRenderFailsClosedWhenGhostscriptProducesEmptyOutput(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password): int {
                    file_put_contents($outPath, '');
                    return 0;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = 'secret';

            $thrown = false;
            try {
                $service->render($cfg, $this->fakeDocument());
            } catch (BeplyPdfEncryptionException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'empty gs output must throw BeplyPdfEncryptionException');
            $this->assertSame([], glob($tempDir . '/*') ?: [], 'temporary encryption files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testRenderFailsClosedWhenGhostscriptOutputLacksEncryptMarker(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password): int {
                    file_put_contents($outPath, (string) file_get_contents($inPath));
                    return 0;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = 'secret';

            $thrown = false;
            try {
                $service->render($cfg, $this->fakeDocument());
            } catch (BeplyPdfEncryptionException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'PDF output without /Encrypt must throw BeplyPdfEncryptionException');
            $this->assertSame([], glob($tempDir . '/*') ?: [], 'temporary encryption files must be cleaned up');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testRenderGenericAlsoFailsClosedOnEncryptionError(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            $service = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password): int {
                    return 127;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = 'secret';

            $thrown = false;
            try {
                $service->renderGeneric($cfg, [
                    'title' => 'Listado',
                    'columns' => [['label' => 'Col', 'align' => 'left', 'width' => 100]],
                    'rows' => [[['align' => 'left', 'value' => 'Val']]],
                ]);
            } catch (BeplyPdfEncryptionException $e) {
                $thrown = true;
            }

            $this->assertTrue($thrown, 'renderGeneric must rethrow BeplyPdfEncryptionException');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testRenderDeliversAndAllowsCachingValidEncryptedPdf(): void
    {
        $tempDir = $this->makeTempDir();
        $encryptedBytes = "%PDF-1.4\n1 0 obj << /Encrypt 2 0 R >> endobj\n%%EOF";
        $capturedPassword = '';
        try {
            $service = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password) use ($encryptedBytes, &$capturedPassword): int {
                    $capturedPassword = $password;
                    file_put_contents($outPath, $encryptedBytes);
                    return 0;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = '  secret  ';

            $cache = new BeplyPdfDocumentCacheService();
            $doc = $this->fakeDocument();
            $cacheKey = $cache->key($cfg, $doc);
            $this->assertNotNull($cacheKey);
            $this->clearCacheDir($cacheKey['path']);

            $result = $service->render($cfg, $doc);
            $this->assertSame('secret', $capturedPassword, 'password must be trimmed before invoking gs');
            $this->assertSame($encryptedBytes, $result, 'valid encrypted PDF must be delivered');
            $this->assertTrue(BeplyHtmlRenderService::isEncryptedPdf($result), 'result must contain /Encrypt');

            $this->assertTrue($cache->store($cacheKey, $result), 'encrypted PDF must cache normally');
            $this->assertSame($encryptedBytes, $cache->get($cacheKey), 'cached encrypted PDF must read back identically');
            $this->assertSame([], glob($tempDir . '/*') ?: [], 'temporary encryption files must be cleaned up');
            $this->clearCacheDir($cacheKey['path']);
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testPdfExportFailsClosedAndNeverCachesOrDegradesOnEncryptionFailure(): void
    {
        $this->assertTrue(is_subclass_of(BeplyPdfEncryptionException::class, \RuntimeException::class));
        $ref = new \ReflectionClass(BeplyPdfEncryptionException::class);
        $this->assertFalse($ref->isFinal(), 'DIN01: classes in Lib/ must not be final');

        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Export/PDFExport.php');
        $rethrow = strpos($source, 'catch (BeplyPdfEncryptionException $e)');
        $swallow = strpos($source, 'catch (\Throwable $e)');
        $this->assertTrue($rethrow !== false, 'PDFExport must explicitly catch BeplyPdfEncryptionException');
        $this->assertTrue($swallow !== false);
        $this->assertTrue($rethrow < $swallow, 'BeplyPdfEncryptionException catch must precede generic Throwable catch');
        $this->assertTrue(
            strpos($source, "Tools::log()->error('beplypdf-encryption-failed');") !== false,
            'PDFExport must log clear i18n error key on encryption failure'
        );

        $guard = strpos($source, 'BeplyHtmlRenderService::isEncryptedPdf($finalPdf)');
        $store = strpos($source, '$documentCache->store($cacheKey, $finalPdf);');
        $this->assertTrue($guard !== false, 'PDFExport must verify /Encrypt on finalPdf when pdfPassword is set');
        $this->assertTrue($store !== false);
        $this->assertTrue($guard < $store, 'encryption guard must run before BeplyPdfDocumentCacheService::store');

        foreach (['es_ES', 'ca_ES', 'va_ES', 'gl_ES', 'eu_ES', 'en_EN'] as $lang) {
            $data = json_decode((string) file_get_contents(dirname(__DIR__) . '/Translation/' . $lang . '.json'), true);
            $val = $data['beplypdf-encryption-failed'] ?? '';
            $this->assertTrue(
                is_string($val) && trim($val) !== '' && $val !== 'beplypdf-encryption-failed',
                $lang . ': missing translated message for beplypdf-encryption-failed'
            );
        }
    }

    private function makeRenderService(callable $runner, string $tempDir): BeplyHtmlRenderService
    {
        return new class ($runner, $tempDir) extends BeplyHtmlRenderService {
            public function buildHtml(BeplyPdfConfig $cfg, $model, ?array $generic = null, ?FormatoDocumento $format = null): string
            {
                return '<html><body>Documento confidencial</body></html>';
            }

            protected function htmlToPdf(string $html): string
            {
                return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";
            }
        };
    }

    private function fakeDocument(): object
    {
        return new class {
            public int $idfactura = 9991;
            public string $codigo = 'FAC-ENC-9991';
            public int $idempresa = 1;
            public string $codcliente = 'CLI-ENC';
            public string $coddivisa = 'EUR';
            public string $codpago = 'TRANS';
            public string $observaciones = '';

            public function modelClassName(): string
            {
                return 'FacturaCliente';
            }

            public function id(): int
            {
                return $this->idfactura;
            }

            public function getLines(): array
            {
                return [];
            }

            public function getReceipts(): array
            {
                return [];
            }
        };
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/beplypdf-enc-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0775, true);
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    private function clearCacheDir(string $filePath): void
    {
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
}
