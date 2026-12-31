<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use InvalidArgumentException;
use Throwable;

/**
 * Installs composite and lookup indexes declared in BeplyPDFStudio's Table/*.xml
 * idempotently during Init::update() for PostgreSQL and MySQL/MariaDB.
 *
 * Non-final so FacturaScripts Dinamic/Lib/PdfStudioDatabaseIndexes can extend it.
 */
class PdfStudioDatabaseIndexes
{
    public const FS_PREFIX = 'fs_';
    public const MAX_IDENTIFIER_BYTES = 63;

    private const IDENTIFIER_PATTERN = '/^[a-z][a-z0-9_]*$/D';

    /**
     * Canonical 1:1 index definitions matching all 6 Table/*.xml files.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const DEFINITIONS = [
        'beply_pdf_chat_document_versions' => [
            'idx_pdf_cdver_doc_ver' => ['document_id', 'version'],
        ],
        'beply_pdf_chat_documents' => [
            'idx_pdf_cdoc_emp_nick_st' => ['idempresa', 'nick', 'status'],
            'idx_pdf_cdoc_conv' => ['conversation_id'],
            'idx_pdf_cdoc_kind_type' => ['kind', 'doc_type'],
        ],
        'beply_pdf_chat_styles' => [
            'idx_pdf_csty_emp_nick_dt' => ['idempresa', 'nick', 'doc_type'],
        ],
        'beply_pdf_columns' => [
            'idx_pdf_col_style_ord' => ['idstyle', 'orden'],
        ],
        'beply_pdf_internal_formats' => [
            'idx_pdf_ifmt_formato' => ['idformato'],
            'idx_pdf_ifmt_plug_key' => ['owner_plugin', 'internal_key'],
        ],
        'beply_pdf_styles' => [
            'idx_pdf_sty_emp_act_fmt' => ['idempresa', 'activo', 'idformato'],
            'idx_pdf_sty_formato' => ['idformato'],
        ],
        'datos_adicionales_albaran' => [
            'idx_pdf_efd_doc_pos' => ['idalbaran', 'pos_fila', 'pos_col'],
        ],
        'datos_adicionales_factura' => [
            'idx_pdf_efi_doc_pos' => ['idfactura', 'pos_fila', 'pos_col'],
        ],
        'datos_adicionales_pedido' => [
            'idx_pdf_efo_doc_pos' => ['idpedido', 'pos_fila', 'pos_col'],
        ],
        'datos_adicionales_presupuesto' => [
            'idx_pdf_efp_doc_pos' => ['idpresupuesto', 'pos_fila', 'pos_col'],
        ],
        'master_datos_adicionales' => [
            'idx_pdf_efm_pos' => ['pos_fila_defecto', 'pos_col_defecto'],
        ],
    ];

    /**
     * @return array<string, array<string, list<string>>>
     */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public static function physicalIndexName(string $xmlName): string
    {
        return str_starts_with($xmlName, self::FS_PREFIX) ? $xmlName : self::FS_PREFIX . $xmlName;
    }

    /**
     * @param list<string> $columns
     */
    public static function createIndexSql(string $dbType, string $table, string $xmlName, array $columns): string
    {
        self::assertSafeIdentifier($table, 'table');
        $physicalName = self::physicalIndexName($xmlName);
        self::assertSafeIdentifier($physicalName, 'index');
        if ($columns === []) {
            throw new InvalidArgumentException('Index columns cannot be empty.');
        }

        $safeColumns = [];
        foreach ($columns as $column) {
            self::assertSafeIdentifier($column, 'column');
            $safeColumns[] = $column;
        }

        $driver = strtolower(trim($dbType));
        if ($driver === 'postgresql' || $driver === 'pgsql') {
            return 'CREATE INDEX IF NOT EXISTS ' . $physicalName
                . ' ON ' . $table . ' (' . implode(', ', $safeColumns) . ')';
        }

        return 'CREATE INDEX ' . $physicalName
            . ' ON ' . $table . ' (`' . implode('`, `', $safeColumns) . '`)';
    }

    public static function ensure(?object $db = null, ?string $dbType = null): int
    {
        $database = $db ?? new DataBase();
        if (method_exists($database, 'connected') && !$database->connected()) {
            if (method_exists($database, 'connect')) {
                $database->connect();
            }
            if (!$database->connected()) {
                return 0;
            }
        }

        $driver = $dbType ?? (method_exists($database, 'type') ? (string) $database->type() : 'postgresql');
        $created = 0;

        foreach (self::DEFINITIONS as $table => $indexes) {
            if (method_exists($database, 'tableExists') && !$database->tableExists($table)) {
                continue;
            }

            $existing = self::existingIndexNames($database, $table);

            foreach ($indexes as $xmlName => $columns) {
                $physicalName = self::physicalIndexName($xmlName);
                if (isset($existing[strtolower($physicalName)]) || isset($existing[strtolower($xmlName)])) {
                    continue;
                }

                try {
                    $sql = self::createIndexSql($driver, $table, $xmlName, $columns);
                    if (method_exists($database, 'exec') && $database->exec($sql)) {
                        $created++;
                        $existing[strtolower($physicalName)] = true;
                    }
                } catch (Throwable $e) {
                    if (class_exists(Tools::class)) {
                        Tools::log()->warning('pdfstudio-index-create-failed', [
                            '%index%' => $physicalName,
                            '%table%' => $table,
                            '%error%' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        return $created;
    }

    /**
     * @return array<string, bool>
     */
    private static function existingIndexNames(object $database, string $table): array
    {
        $names = [];
        if (!method_exists($database, 'getIndexes')) {
            return $names;
        }

        $rows = $database->getIndexes($table);
        if (!is_array($rows)) {
            return $names;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = strtolower(trim((string) ($row['name'] ?? $row['Key_name'] ?? '')));
            if ($name !== '') {
                $names[$name] = true;
            }
        }

        return $names;
    }

    private static function assertSafeIdentifier(string $identifier, string $label): void
    {
        if (!preg_match(self::IDENTIFIER_PATTERN, $identifier)) {
            throw new InvalidArgumentException("Invalid SQL {$label} identifier: {$identifier}");
        }
        if (strlen($identifier) > self::MAX_IDENTIFIER_BYTES) {
            throw new InvalidArgumentException("SQL {$label} identifier exceeds 63 bytes: {$identifier}");
        }
    }
}
