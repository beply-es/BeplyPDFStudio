<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Tests;

require_once __DIR__ . '/../Lib/PdfStudioDatabaseIndexes.php';

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\PdfStudioDatabaseIndexes;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SimpleXMLElement;

final class PdfStudioDatabaseIndexesTest extends TestCase
{
    private const PLUGIN_DIR = __DIR__ . '/..';

    public function testHelperIsNotFinalForDinamicCompatibility(): void
    {
        self::assertFalse((new ReflectionClass(PdfStudioDatabaseIndexes::class))->isFinal());
    }

    public function testXmlIndexesMatchDefinitionsOneToOneAndRespectPostgresLimits(): void
    {
        $definitions = PdfStudioDatabaseIndexes::definitions();
        self::assertCount(6, $definitions);

        $xmlFiles = glob(self::PLUGIN_DIR . '/Table/*.xml') ?: [];
        self::assertCount(6, $xmlFiles);

        $xmlMap = [];
        $seenPhysical = [];

        foreach ($xmlFiles as $file) {
            $table = basename($file, '.xml');
            $xml = simplexml_load_file($file);
            self::assertInstanceOf(SimpleXMLElement::class, $xml, 'Invalid XML: ' . $file);

            $columns = [];
            foreach ($xml->column as $col) {
                $columns[trim((string) $col->name)] = strtolower(trim((string) $col->type));
            }

            foreach ($xml->index as $idx) {
                $name = trim((string) $idx->name);
                $cols = array_values(array_filter(array_map('trim', explode(',', (string) $idx->columns))));
                $xmlMap[$table][$name] = $cols;

                $physical = PdfStudioDatabaseIndexes::physicalIndexName($name);
                self::assertLessThanOrEqual(PdfStudioDatabaseIndexes::MAX_IDENTIFIER_BYTES, strlen($physical));
                self::assertArrayNotHasKey($physical, $seenPhysical, "Duplicate physical index {$physical}");
                $seenPhysical[$physical] = true;

                foreach ($cols as $colName) {
                    self::assertArrayHasKey($colName, $columns, "Missing column {$colName} in {$table}.xml");
                    self::assertStringNotContainsString('text', $columns[$colName]);
                    self::assertStringNotContainsString('blob', $columns[$colName]);
                }
            }
        }

        ksort($definitions);
        ksort($xmlMap);
        self::assertSame($definitions, $xmlMap);
    }

    public function testCreateIndexSqlPortableAndEnsureIdempotent(): void
    {
        self::assertSame(
            'CREATE INDEX IF NOT EXISTS fs_idx_pdf_sty_formato ON beply_pdf_styles (idformato)',
            PdfStudioDatabaseIndexes::createIndexSql('postgresql', 'beply_pdf_styles', 'idx_pdf_sty_formato', ['idformato'])
        );
        self::assertSame(
            'CREATE INDEX fs_idx_pdf_sty_formato ON beply_pdf_styles (`idformato`)',
            PdfStudioDatabaseIndexes::createIndexSql('mysql', 'beply_pdf_styles', 'idx_pdf_sty_formato', ['idformato'])
        );

        foreach (['postgresql', 'mysql'] as $driver) {
            $executed = [];
            $existing = [];
            $db = new class($executed, $existing) {
                /** @var list<string> */
                public array $executed;
                /** @var array<string, list<array{name: string}>> */
                public array $existing;

                public function __construct(array &$executed, array &$existing)
                {
                    $this->executed = &$executed;
                    $this->existing = &$existing;
                }

                public function connected(): bool
                {
                    return true;
                }

                public function tableExists(string $table): bool
                {
                    return true;
                }

                public function getIndexes(string $table): array
                {
                    return $this->existing[$table] ?? [];
                }

                public function exec(string $sql): bool
                {
                    $this->executed[] = $sql;
                    if (preg_match('/CREATE INDEX (?:IF NOT EXISTS )?(\S+) ON (\S+)/', $sql, $m)) {
                        $this->existing[$m[2]][] = ['name' => $m[1]];
                    }
                    return true;
                }
            };

            $first = PdfStudioDatabaseIndexes::ensure($db, $driver);
            self::assertSame(10, $first);
            self::assertCount(10, $executed);

            $second = PdfStudioDatabaseIndexes::ensure($db, $driver);
            self::assertSame(0, $second);
        }
    }
}
