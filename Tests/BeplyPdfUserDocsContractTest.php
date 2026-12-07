<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
use PHPUnit\Framework\TestCase;

final class BeplyPdfUserDocsContractTest extends TestCase
{
    public function testUserDocsPackageExistsAndCoversCoreContracts(): void
    {
        $root = dirname(__DIR__);
        $expectedFiles = [
            'docs/user/README.md',
            'docs/user/primeros-pasos.md',
            'docs/user/formatos-y-estilos.md',
            'docs/user/exportacion-adjuntos-e-informes.md',
            'docs/user/asistente-ia-y-documentos-chat.md',
            'docs/user/glosario-y-preguntas-frecuentes.md',
        ];

        $allUserDocs = '';
        foreach ($expectedFiles as $relPath) {
            $abs = $root . '/' . $relPath;
            $this->assertTrue(is_file($abs), 'Missing user doc file: ' . $relPath);
            $content = (string) file_get_contents($abs);
            $this->assertGreaterThan(200, strlen(trim($content)), 'User doc too short: ' . $relPath);
            $allUserDocs .= "\n" . $content;
        }

        // Verify key UI labels and corrected facts
        foreach ([
            'Plantillas PDF',
            'Usar esta plantilla',
            'Formatos',
            'Imprimir en el documento',
            'Documento sin IVA',
            'fail-closed',
            'Core 2026.8 + BeplyTheme 8',
        ] as $needle) {
            $this->assertTrue(
                strpos($allUserDocs, $needle) !== false,
                'User docs must mention: ' . $needle
            );
        }
    }

    public function testUsageAndReadmeDoNotContainRetiredFalsePromises(): void
    {
        $root = dirname(__DIR__);
        $usage = (string) file_get_contents($root . '/docs/USAGE.md');
        $readme = (string) file_get_contents($root . '/README.md');

        $this->assertFalse(
            stripos($usage, 'nunca se rompe') !== false,
            'docs/USAGE.md must not claim "nunca se rompe"'
        );
        $this->assertFalse(
            stripos($readme, 'adjuntos impresos no están implementados') !== false,
            'README.md must not claim printable attachments are unimplemented'
        );
        $this->assertTrue(
            strpos($usage, 'docs/user/README.md') !== false,
            'docs/USAGE.md must link to docs/user/README.md'
        );
        $this->assertTrue(
            strpos($readme, 'docs/user/README.md') !== false,
            'README.md must link to docs/user/README.md'
        );
    }

    public function testAllAiToolsAreDocumentedInUserDocs(): void
    {
        $root = dirname(__DIR__);
        $aiDoc = (string) file_get_contents($root . '/docs/user/asistente-ia-y-documentos-chat.md');
        $tools = BeplyToolProvider::tools();
        $this->assertGreaterThan(30, count($tools), 'Expected full BeplyToolProvider catalog');

        foreach ($tools as $tool) {
            $name = (string) ($tool['name'] ?? '');
            $this->assertTrue($name !== '', 'Tool name must be non-empty');
            $this->assertTrue(
                strpos($aiDoc, $name) !== false,
                'AI user doc is missing tool: ' . $name
            );
        }
    }
}
