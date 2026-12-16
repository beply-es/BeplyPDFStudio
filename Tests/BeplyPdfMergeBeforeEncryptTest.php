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
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfEncryptionException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfMergeService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use PHPUnit\Framework\TestCase;

/**
 * BEP-3448: Renderizar el PDF principal sin cifrar y fusionar anexos ANTES de aplicar
 * el cifrado pdfPassword como paso final único (fail-closed).
 */
final class BeplyPdfMergeBeforeEncryptTest extends TestCase
{
    public function testPasswordWithAttachmentRendersUnencryptedMergesThenEncryptsOnce(): void
    {
        $tempDir = $this->makeTempDir();
        $steps = [];
        $mergedInputsWerePlaintext = true;

        try {
            $renderer = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password) use (&$steps): int {
                    $steps[] = 'encrypt:' . $password;
                    $inBytes = (string) file_get_contents($inPath);
                    file_put_contents($outPath, $inBytes . "\n1 0 obj << /Encrypt 2 0 R >> endobj\n%%EOF");
                    return 0;
                },
                $tempDir
            );

            $merger = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs) use (&$steps, &$mergedInputsWerePlaintext): int {
                    $steps[] = 'merge:' . count($inputs);
                    $combined = "%PDF-1.4\n";
                    foreach ($inputs as $file) {
                        $content = (string) file_get_contents($file);
                        if (BeplyHtmlRenderService::isEncryptedPdf($content)) {
                            $mergedInputsWerePlaintext = false;
                            return 1; // Ghostscript without input password fails on encrypted input
                        }
                        $combined .= $content . "\n";
                    }
                    $combined .= "%%EOF";
                    file_put_contents($outFile, $combined);
                    return 0;
                },
                $tempDir,
                static fn (array $files): array => [1, 1, 2]
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = '  topsecret  ';
            $doc = $this->fakeDocument();
            $attachmentPdf = "%PDF-1.4\n%PAGE-ATTACHMENT\n%%EOF";

            // 1. Render main PDF with applyPassword=false -> plaintext
            $basePdf = $renderer->render($cfg, $doc, null, false);
            $this->assertFalse(BeplyHtmlRenderService::isEncryptedPdf($basePdf), 'main PDF must be rendered unencrypted before merge');
            $this->assertSame([], $steps, 'encryption must not run during render when applyPassword=false');

            // 2. Merge plaintext main PDF + attachment PDF
            $mergedPdf = $merger->merge([$basePdf, $attachmentPdf]);
            $this->assertTrue($mergedInputsWerePlaintext, 'merge must receive only unencrypted inputs');
            $this->assertTrue(strpos($mergedPdf, '%PAGE-MAIN') !== false, 'merged PDF must include main document page');
            $this->assertTrue(strpos($mergedPdf, '%PAGE-ATTACHMENT') !== false, 'merged PDF must include attachment page');

            // 3. Encrypt once as final step
            $finalPdf = $renderer->encryptPdf($mergedPdf, $cfg->pdfPassword);
            $this->assertTrue(BeplyHtmlRenderService::isEncryptedPdf($finalPdf), 'final merged PDF must be encrypted');
            $this->assertTrue(strpos($finalPdf, '%PAGE-MAIN') !== false, 'encrypted PDF must preserve main page');
            $this->assertTrue(strpos($finalPdf, '%PAGE-ATTACHMENT') !== false, 'encrypted PDF must preserve attachment page');
            $this->assertSame(['merge:2', 'encrypt:topsecret'], $steps, 'merge must happen strictly before single final encryption');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testPasswordOnlyWithoutAttachmentsEncryptsSinglePdf(): void
    {
        $tempDir = $this->makeTempDir();
        $encryptCalls = 0;

        try {
            $renderer = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password) use (&$encryptCalls): int {
                    $encryptCalls++;
                    file_put_contents($outPath, (string) file_get_contents($inPath) . "\n/Encrypt\n%%EOF");
                    return 0;
                },
                $tempDir
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = 'only-pass';
            $basePdf = $renderer->render($cfg, $this->fakeDocument(), null, false);
            $this->assertFalse(BeplyHtmlRenderService::isEncryptedPdf($basePdf));

            $finalPdf = $renderer->encryptPdf($basePdf, $cfg->pdfPassword);
            $this->assertTrue(BeplyHtmlRenderService::isEncryptedPdf($finalPdf));
            $this->assertSame(1, $encryptCalls);
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testAttachmentOnlyWithoutPasswordMergesWithoutEncryption(): void
    {
        $tempDir = $this->makeTempDir();
        $encryptCalls = 0;

        try {
            $renderer = $this->makeRenderService(
                static function (string $inPath, string $outPath, string $password) use (&$encryptCalls): int {
                    $encryptCalls++;
                    return 0;
                },
                $tempDir
            );
            $merger = new BeplyPdfMergeService(
                static function (string $outFile, array $inputs): int {
                    $combined = "%PDF-1.4\n";
                    foreach ($inputs as $file) {
                        $combined .= (string) file_get_contents($file) . "\n";
                    }
                    file_put_contents($outFile, $combined . "%%EOF");
                    return 0;
                },
                $tempDir,
                static fn (array $files): array => [1, 1, 2]
            );

            $cfg = new BeplyPdfConfig();
            $cfg->pdfPassword = '';
            $basePdf = $renderer->render($cfg, $this->fakeDocument(), null, false);
            $mergedPdf = $merger->merge([$basePdf, "%PDF-1.4\n%PAGE-ATTACHMENT\n%%EOF"]);

            $this->assertFalse(BeplyHtmlRenderService::isEncryptedPdf($mergedPdf));
            $this->assertTrue(strpos($mergedPdf, '%PAGE-MAIN') !== false);
            $this->assertTrue(strpos($mergedPdf, '%PAGE-ATTACHMENT') !== false);
            $this->assertSame(0, $encryptCalls);
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testFailsClosedWhenMergeOrFinalEncryptionFails(): void
    {
        $tempDir = $this->makeTempDir();
        try {
            // Merge failure propagates BeplyPdfMergeException
            $failingMerger = new BeplyPdfMergeService(static fn (): int => 2, $tempDir);
            $mergeThrown = false;
            try {
                $failingMerger->merge(["%PDF-1.4\n%MAIN\n%%EOF", "%PDF-1.4\n%ATT\n%%EOF"]);
            } catch (BeplyPdfMergeException $e) {
                $mergeThrown = true;
            }
            $this->assertTrue($mergeThrown, 'merge failure must throw BeplyPdfMergeException');

            // Final encryption failure propagates BeplyPdfEncryptionException
            $failingRenderer = $this->makeRenderService(static fn (): int => 1, $tempDir);
            $encThrown = false;
            try {
                $failingRenderer->encryptPdf("%PDF-1.4\n%MERGED\n%%EOF", 'secret');
            } catch (BeplyPdfEncryptionException $e) {
                $encThrown = true;
            }
            $this->assertTrue($encThrown, 'final encryption failure must throw BeplyPdfEncryptionException');
        } finally {
            $this->removeDir($tempDir);
        }
    }

    public function testPdfExportRendersUnencryptedMergesThenEncryptsBeforeCache(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Export/PDFExport.php');

        $renderPos = strpos($source, '->render($config, $model, $format, false)');
        $mergePos = strpos($source, '$this->mergePdfs($parts)');
        $encryptPos = strpos($source, '->encryptPdf($finalPdf, $password)');
        $verifyPos = strpos($source, 'BeplyHtmlRenderService::isEncryptedPdf($finalPdf)');
        $storePos = strpos($source, '$documentCache->store($cacheKey, $finalPdf);');

        $this->assertTrue($renderPos !== false, 'PDFExport must render main PDF with applyPassword=false');
        $this->assertTrue($mergePos !== false, 'PDFExport must merge main PDF with attachments');
        $this->assertTrue($encryptPos !== false, 'PDFExport must encrypt final merged PDF');
        $this->assertTrue($verifyPos !== false, 'PDFExport must verify encryption on finalPdf');
        $this->assertTrue($storePos !== false, 'PDFExport must store finalPdf in cache');

        $this->assertTrue($renderPos < $mergePos, 'render(applyPassword=false) must precede mergePdfs');
        $this->assertTrue($mergePos < $encryptPos, 'mergePdfs must precede encryptPdf');
        $this->assertTrue($encryptPos < $verifyPos, 'encryptPdf must precede isEncryptedPdf guard');
        $this->assertTrue($verifyPos < $storePos, 'isEncryptedPdf guard must precede cache store');
    }

    private function makeRenderService(callable $runner, string $tempDir): BeplyHtmlRenderService
    {
        return new class ($runner, $tempDir) extends BeplyHtmlRenderService {
            public function buildHtml(BeplyPdfConfig $cfg, $model, ?array $generic = null, ?FormatoDocumento $format = null): string
            {
                return '<html><body>Main document</body></html>';
            }

            protected function htmlToPdf(string $html): string
            {
                return "%PDF-1.4\n%PAGE-MAIN\n%%EOF";
            }
        };
    }

    private function fakeDocument(): object
    {
        return new class {
            public int $idfactura = 3448;
            public string $codigo = 'FAC-3448';
            public int $idempresa = 1;
            public string $codcliente = 'CLI-3448';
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
        $dir = sys_get_temp_dir() . '/beplypdf-3448-test-' . bin2hex(random_bytes(6));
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
}
