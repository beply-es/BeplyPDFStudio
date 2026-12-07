<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * Guardas de compatibilidad con FacturaScripts 2026.72 / 2026.8 (COD18),
 * PHP 8.4/8.5 y endurecimiento de seguridad.
 */

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfParentDocumentLines;
use PHPUnit\Framework\TestCase;

final class BeplyPdfFs20268CompatGuardTest extends TestCase
{
    public function testProductionSourcesHaveNoDeprecatedFs2026Apis(): void
    {
        $patterns = [
            '/\bFacturaScripts\\\\Core\\\\Base\\\\DataBase\\\\DataBaseWhere\b|\bnew\s+DataBaseWhere\s*\(/' => 'DataBaseWhere deprecated: use FacturaScripts\\Core\\Where',
            '/->loadFromCode\s*\(/' => 'loadFromCode() deprecated: use load() or loadWhere()',
            '/->primaryColumnValue\s*\(/' => 'primaryColumnValue() deprecated: use id()',
            '/->setAccessible\s*\(/' => 'Reflection*::setAccessible() deprecated in PHP 8.5',
            '/\bFacturaScripts\\\\Core\\\\Base\\\\Utils\b/' => 'Core\\Base\\Utils removed in FS 2026.65',
            '/\bFacturaScripts\\\\Core\\\\Base\\\\ExtensionsTrait\b/' => 'Core\\Base\\ExtensionsTrait removed in FS 2026.65',
            '/\bFacturaScripts\\\\Core\\\\Model\\\\Base\\\\(ModelClass|JoinModel)\b/' => 'Core\\Model\\Base\\* legacy: use Core\\Template\\*',
            '/\$this->addButton\s*\(/' => 'BaseController::addButton() deprecated: use $this->tab()->addButton()',
        ];

        foreach ($this->productionPhpFiles() as $relative => $source) {
            foreach ($patterns as $regex => $reason) {
                $this->assertFalse(
                    (bool) preg_match($regex, $source),
                    "{$relative}: {$reason}"
                );
            }
        }
    }

    public function testGhostscriptNeverUsesNoSafer(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/Lib/Html/BeplyHtmlRenderService.php');
        $this->assertFalse(strpos($source, '-dNOSAFER') !== false, 'Ghostscript must not run with -dNOSAFER');
        $this->assertTrue(strpos($source, '-dSAFER') !== false, 'Ghostscript must run with -dSAFER');
    }

    public function testFacturascriptsMatrixCoversCurrentStableAndBetaCanary(): void
    {
        $path = dirname(__DIR__) . '/.beply/facturascripts-matrix.json';
        $this->assertTrue(is_file($path), 'missing .beply/facturascripts-matrix.json');

        $matrix = json_decode((string) file_get_contents($path), true);
        $this->assertTrue(is_array($matrix), 'matrix JSON must decode to an array');

        $supported = [];
        foreach ($matrix['supported'] ?? [] as $entry) {
            if (is_array($entry) && isset($entry['ref'])) {
                $supported[ltrim((string) $entry['ref'], 'v')] = $entry;
            }
        }
        $this->assertTrue(!empty($supported['2025.71']['required']), 'matrix must require 2025.71');
        $this->assertTrue(!empty($supported['2026.72']['required']), 'matrix must require 2026.72');

        $canary = [];
        foreach ($matrix['canary'] ?? [] as $entry) {
            if (is_array($entry) && isset($entry['ref'])) {
                $canary[ltrim((string) $entry['ref'], 'v')] = $entry;
            }
        }
        $this->assertTrue(isset($canary['2026.8']), 'matrix must include 2026.8 beta canary');
        $this->assertFalse((bool) ($canary['2026.8']['required'] ?? true), '2026.8 canary must not be required for PROD');
    }

    public function testInternalFormatModelIsExcludedFromApiWithCoreGuard(): void
    {
        $init = (string) file_get_contents(dirname(__DIR__) . '/Init.php');
        $this->assertTrue(
            strpos($init, "excludeModel('BeplyPdfInternalFormat')") !== false,
            'Init.php must exclude internal format guard rules from /api/3 on FS 2026.65+'
        );
    }

    public function testParentDocumentLinesFallsBackToIdMethod(): void
    {
        $model = new class {
            public function parentDocuments(): array
            {
                return [
                    new class {
                        public string $codigo = '';

                        public function id(): int
                        {
                            return 77;
                        }

                        public function modelClassName(): string
                        {
                            return 'AlbaranCliente';
                        }
                    },
                ];
            }
        };

        $this->assertSame(
            ['AlbaranCliente-min: 77'],
            BeplyPdfParentDocumentLines::resolve($model, true, static fn(string $key): string => $key)
        );
    }

    public function testLibClassesAreNotFinalForDinamicProxies(): void
    {
        $offenders = [];
        foreach ($this->productionPhpFiles() as $relative => $source) {
            if (strpos($relative, 'Lib/') !== 0) {
                continue;
            }
            if (preg_match('/^\s*final\s+(?:readonly\s+)?class\s+/m', $source)) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Classes under Lib/ must not be final because FacturaScripts Dinamic\\Lib\\* proxies extend them (DIN01): '
            . implode(', ', $offenders)
        );
    }

    /** @return array<string, string> */
    private function productionPhpFiles(): array
    {
        $root = dirname(__DIR__);
        $files = [];
        $init = $root . '/Init.php';
        if (is_file($init)) {
            $files['Init.php'] = (string) file_get_contents($init);
        }

        foreach (['Controller', 'Model', 'Lib', 'Extension'] as $dir) {
            $base = $root . '/' . $dir;
            if (!is_dir($base)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $rel = ltrim(str_replace($root, '', $file->getPathname()), '/');
                    $files[$rel] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $files;
    }
}
