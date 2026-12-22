<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use PHPUnit\Framework\TestCase;

/**
 * El catálogo de Beply rechaza cualquier ejecutable dentro de un plugin, salvo los revisados uno a uno: plugin,
 * ruta, tamaño y SHA-256 (APPROVED_EXECUTABLES, en plugin-zip.validator.ts de beply_node_backend_v2). Si esta
 * prueba falla porque el fichero ha cambiado, primero va la revisión de seguridad y el alta de la huella nueva en
 * el backend de DEV y PROD; después se actualiza aquí y se publica. Sin eso, la release se rechaza.
 */
final class ApprovedExecutablesTest extends TestCase
{
    private const APPROVED = [
        'Lib/Html/weasyprint_worker.py' => '281051e167ff3bb22bebdeec04c7674734ed95a33dd1bc6311d069ae2dbbfaae',
    ];

    public function testOnlyReviewedExecutablesShipInThePlugin(): void
    {
        $root = dirname(__DIR__);
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            // Lo que release.yml deja fuera del ZIP.
            static fn(\SplFileInfo $file): bool => !in_array($file->getFilename(), ['.git', '.github', '.venv', 'Tests', 'scripts', 'docs', 'test-results'], true)
        ));
        foreach ($files as $file) {
            if (preg_match('/\.(py|pyc|pyo|pyd|pth|sh|bash|pl|rb|phar|phtml|exe|so|jar|bat|cmd)$/i', $file->getFilename())) {
                $found[substr($file->getPathname(), strlen($root) + 1)] = hash_file('sha256', $file->getPathname());
            }
        }
        self::assertSame(self::APPROVED, $found);
    }
}
