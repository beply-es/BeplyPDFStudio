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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\BeplyPdfExtraFieldAlbaran;
use FacturaScripts\Dinamic\Model\BeplyPdfExtraFieldFactura;
use FacturaScripts\Dinamic\Model\BeplyPdfExtraFieldMaster;
use FacturaScripts\Dinamic\Model\BeplyPdfExtraFieldPedido;
use FacturaScripts\Dinamic\Model\BeplyPdfExtraFieldPresupuesto;

/**
 * Servicio central de campos adicionales de documento (master_datos_adicionales y datos_adicionales_*).
 *
 * - Solo muestra pestañas y crea filas si el cliente ha configurado al menos un campo maestro.
 * - Hereda valores al convertir documentos (Presupuesto -> Pedido -> Albarán -> Factura).
 * - Construye la rejilla 2D (pos_fila x pos_col) para renderizar en plantillas PDF.
 *
 * Non-final para compatibilidad con proxies Dinamic de FacturaScripts 2026.8.
 */
class BeplyPdfExtraFieldsService
{
    public const DOCUMENT_MAP = [
        'PresupuestoCliente' => [
            'table' => 'datos_adicionales_presupuesto',
            'fk' => 'idpresupuesto',
            'model' => BeplyPdfExtraFieldPresupuesto::class,
        ],
        'PedidoCliente' => [
            'table' => 'datos_adicionales_pedido',
            'fk' => 'idpedido',
            'model' => BeplyPdfExtraFieldPedido::class,
        ],
        'AlbaranCliente' => [
            'table' => 'datos_adicionales_albaran',
            'fk' => 'idalbaran',
            'model' => BeplyPdfExtraFieldAlbaran::class,
        ],
        'FacturaCliente' => [
            'table' => 'datos_adicionales_factura',
            'fk' => 'idfactura',
            'model' => BeplyPdfExtraFieldFactura::class,
        ],
    ];

    /** @var bool|null */
    private static ?bool $hasMasterCache = null;

    /** @var array<string, bool> Document model classes skipping master seeding during conversion. */
    private static array $skipSeedForClass = [];

    public static function clearCache(): void
    {
        self::$hasMasterCache = null;
    }

    public static function setSkipSeedForClass(string $modelClass, bool $skip): void
    {
        if ($skip) {
            self::$skipSeedForClass[$modelClass] = true;
            return;
        }
        unset(self::$skipSeedForClass[$modelClass]);
    }

    public static function resetSkipSeeds(): void
    {
        self::$skipSeedForClass = [];
    }

    public static function shouldSkipSeed(string $modelClass): bool
    {
        return !empty(self::$skipSeedForClass[$modelClass]);
    }

    /**
     * Comprueba si existe al menos un campo maestro configurado en master_datos_adicionales.
     */
    public static function hasMasterFields(?DataBase $db = null): bool
    {
        if ($db === null && self::$hasMasterCache !== null) {
            return self::$hasMasterCache;
        }

        try {
            $database = $db ?? new DataBase();
            if (!$database->connected() || !$database->tableExists('master_datos_adicionales')) {
                if ($db === null) {
                    self::$hasMasterCache = false;
                }
                return false;
            }
            $rows = $database->select('SELECT id FROM master_datos_adicionales LIMIT 1');
            $has = !empty($rows);
            if ($db === null) {
                self::$hasMasterCache = $has;
            }
            return $has;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Comprueba si un documento concreto ya tiene filas guardadas (incluso si el maestro se vació).
     */
    public static function documentHasFields(string $modelClass, int $docId, ?DataBase $db = null): bool
    {
        if ($docId <= 0 || !isset(self::DOCUMENT_MAP[$modelClass])) {
            return false;
        }

        $meta = self::DOCUMENT_MAP[$modelClass];
        try {
            $database = $db ?? new DataBase();
            if (!$database->connected() || !$database->tableExists($meta['table'])) {
                return false;
            }
            $sql = 'SELECT id FROM ' . $meta['table'] . ' WHERE ' . $meta['fk'] . ' = ' . (int) $docId . ' LIMIT 1';
            return !empty($database->select($sql));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Devuelve los campos adicionales (ordenados por pos_fila ASC, pos_col ASC) de un documento.
     *
     * @return array<int, array{titulo: string, valor: string, pos_fila: int, pos_col: int}>
     */
    public static function fieldsForDocument(?object $model, ?DataBase $db = null): array
    {
        if ($model === null) {
            return [];
        }

        if (property_exists($model, 'beplyPdfExtraFields') && is_array($model->beplyPdfExtraFields)) {
            return self::normalizeFieldRows($model->beplyPdfExtraFields);
        }

        if (!method_exists($model, 'modelClassName')) {
            return [];
        }
        $className = (string) $model->modelClassName();
        if (!isset(self::DOCUMENT_MAP[$className])) {
            return [];
        }

        $meta = self::DOCUMENT_MAP[$className];
        $fk = $meta['fk'];
        $docId = isset($model->{$fk}) ? (int) $model->{$fk} : 0;
        if ($docId <= 0) {
            return [];
        }

        try {
            $database = $db ?? new DataBase();
            if (!$database->connected() || !$database->tableExists($meta['table'])) {
                return [];
            }
            $rows = $database->select(
                'SELECT titulo, valor, pos_fila, pos_col FROM ' . $meta['table']
                . ' WHERE ' . $fk . ' = ' . $docId
                . ' ORDER BY pos_fila ASC, pos_col ASC, id ASC'
            );
            return self::normalizeFieldRows($rows);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Construye una rejilla 2D lista para pintar en Twig (solo columnas y filas con al menos un valor).
     *
     * @param array<int, array{titulo: string, valor: string, pos_fila: int, pos_col: int}> $fields
     * @return array{has_data: bool, num_cols: int, rows: array<int, array<int, array{label: string, value: string}|null>>}
     */
    public static function buildGrid(array $fields): array
    {
        $grid = [];
        $columnsWithData = [];
        $minRow = null;
        $maxRow = null;

        foreach ($fields as $field) {
            $value = trim((string) ($field['valor'] ?? ''));
            if ($value === '') {
                continue;
            }
            $label = trim((string) ($field['titulo'] ?? ''));
            $row = max(0, (int) ($field['pos_fila'] ?? 1));
            $col = max(0, (int) ($field['pos_col'] ?? 1));

            $grid[$row][$col] = [
                'label' => mb_strtoupper($label, 'UTF-8'),
                'value' => $value,
            ];
            $columnsWithData[$col] = true;
            if ($minRow === null || $row < $minRow) {
                $minRow = $row;
            }
            if ($maxRow === null || $row > $maxRow) {
                $maxRow = $row;
            }
        }

        if ($columnsWithData === [] || $minRow === null || $maxRow === null) {
            return ['has_data' => false, 'num_cols' => 0, 'rows' => []];
        }

        ksort($columnsWithData);
        $colKeys = array_keys($columnsWithData);
        $rows = [];
        for ($r = $minRow; $r <= $maxRow; $r++) {
            if (!isset($grid[$r])) {
                continue;
            }
            $cells = [];
            foreach ($colKeys as $c) {
                $cells[] = $grid[$r][$c] ?? null;
            }
            $rows[] = $cells;
        }

        return [
            'has_data' => $rows !== [],
            'num_cols' => count($colKeys),
            'rows' => $rows,
        ];
    }

    /**
     * Siembra los campos adicionales en un documento recién insertado desde master_datos_adicionales.
     */
    public static function seedDocumentFromMaster(object $doc): void
    {
        if (!method_exists($doc, 'modelClassName')) {
            return;
        }
        $className = (string) $doc->modelClassName();
        if (!isset(self::DOCUMENT_MAP[$className])) {
            return;
        }
        if (self::shouldSkipSeed($className)) {
            self::setSkipSeedForClass($className, false);
            return;
        }

        $meta = self::DOCUMENT_MAP[$className];
        $fk = $meta['fk'];
        $docId = isset($doc->{$fk}) ? (int) $doc->{$fk} : 0;
        if ($docId <= 0 || !self::hasMasterFields()) {
            return;
        }

        if (self::documentHasFields($className, $docId)) {
            return;
        }

        $modelClass = $meta['model'];
        try {
            $masters = BeplyPdfExtraFieldMaster::all([], ['pos_fila_defecto' => 'ASC', 'pos_col_defecto' => 'ASC', 'id' => 'ASC'], 0, 0);
            foreach ($masters as $master) {
                $row = new $modelClass();
                $row->{$fk} = $docId;
                $row->titulo = (string) $master->titulo;
                $row->valor = (string) ($master->valor_defecto ?? '');
                $row->pos_col = max(1, (int) ($master->pos_col_defecto ?? 1));
                $row->pos_fila = max(1, (int) ($master->pos_fila_defecto ?? 1));
                $row->save();
            }
        } catch (\Throwable $e) {
            Tools::log()->warning('beplypdf-extra-fields-seed-error: ' . $e->getMessage());
        }
    }

    /**
     * Copia los campos adicionales de un documento origen a uno destino (Presupuesto->Pedido->Albarán->Factura).
     */
    public static function copyBetweenDocuments(object $sourceDoc, object $destDoc): bool
    {
        if (!method_exists($sourceDoc, 'modelClassName') || !method_exists($destDoc, 'modelClassName')) {
            return true;
        }

        $sourceClass = (string) $sourceDoc->modelClassName();
        $destClass = (string) $destDoc->modelClassName();
        if (!isset(self::DOCUMENT_MAP[$sourceClass], self::DOCUMENT_MAP[$destClass])) {
            return true;
        }

        $destMeta = self::DOCUMENT_MAP[$destClass];
        $destFk = $destMeta['fk'];
        $destId = isset($destDoc->{$destFk}) ? (int) $destDoc->{$destFk} : 0;
        if ($destId <= 0) {
            return true;
        }

        if (self::documentHasFields($destClass, $destId)) {
            return true;
        }

        $sourceFields = self::fieldsForDocument($sourceDoc);
        if ($sourceFields === []) {
            return true;
        }

        $destModelClass = $destMeta['model'];
        try {
            foreach ($sourceFields as $field) {
                $row = new $destModelClass();
                $row->{$destFk} = $destId;
                $row->titulo = $field['titulo'];
                $row->valor = $field['valor'];
                $row->pos_col = max(1, (int) $field['pos_col']);
                $row->pos_fila = max(1, (int) $field['pos_fila']);
                if (false === $row->save()) {
                    return false;
                }
            }
        } catch (\Throwable $e) {
            Tools::log()->warning('beplypdf-extra-fields-copy-error: ' . $e->getMessage());
            return false;
        }

        return true;
    }

    /**
     * Normaliza filas crudas (de BD o de fixtures) en la forma canónica.
     *
     * @param array<int, mixed> $rows
     * @return array<int, array{titulo: string, valor: string, pos_fila: int, pos_col: int}>
     */
    private static function normalizeFieldRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (!is_array($row)) {
                continue;
            }
            $titulo = trim(html_entity_decode(strip_tags((string) ($row['titulo'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $valor = trim(html_entity_decode(strip_tags((string) ($row['valor'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($titulo === '' && $valor === '') {
                continue;
            }
            $out[] = [
                'titulo' => $titulo,
                'valor' => $valor,
                'pos_fila' => max(1, (int) ($row['pos_fila'] ?? 1)),
                'pos_col' => max(1, (int) ($row['pos_col'] ?? 1)),
            ];
        }
        return $out;
    }

    /**
     * Firma de caché ligera de los campos adicionales del documento para invalidar la caché PDF.
     */
    public static function cacheSignature(?object $model): string
    {
        $fields = self::fieldsForDocument($model);
        if ($fields === []) {
            return '';
        }
        return substr(md5(json_encode($fields, JSON_UNESCAPED_UNICODE) ?: ''), 0, 12);
    }

    /**
     * Filas de muestra para previsualización del diseño cuando el cliente tiene maestro o diseño bordered.
     *
     * @return array<int, array{titulo: string, valor: string, pos_fila: int, pos_col: int}>
     */
    public static function sampleFieldsForPreview(?DataBase $db = null): array
    {
        if (self::hasMasterFields($db)) {
            try {
                $database = $db ?? new DataBase();
                $rows = $database->select(
                    'SELECT titulo, valor_defecto, pos_fila_defecto, pos_col_defecto FROM master_datos_adicionales'
                    . ' ORDER BY pos_fila_defecto ASC, pos_col_defecto ASC, id ASC LIMIT 12'
                );
                $sample = [];
                foreach ($rows as $row) {
                    $title = trim((string) ($row['titulo'] ?? ''));
                    if ($title === '') {
                        continue;
                    }
                    $val = trim((string) ($row['valor_defecto'] ?? ''));
                    $sample[] = [
                        'titulo' => $title,
                        'valor' => $val !== '' ? $val : '—',
                        'pos_fila' => max(1, (int) ($row['pos_fila_defecto'] ?? 1)),
                        'pos_col' => max(1, (int) ($row['pos_col_defecto'] ?? 1)),
                    ];
                }
                if ($sample !== []) {
                    return $sample;
                }
            } catch (\Throwable $e) {
                // fallback below
            }
        }

        return [];
    }

    /**
     * Renderiza la tabla HTML segura de la rejilla de campos adicionales (para diseños genéricos vía slot).
     */
    public static function renderGridHtml(array $grid, int $widthPercent = 40, string $borderColor = '#111111'): string
    {
        if (empty($grid['has_data']) || empty($grid['rows'])) {
            return '';
        }

        $w = max(20, min(100, $widthPercent));
        $color = preg_match('/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})$/', $borderColor) ? $borderColor : '#111111';
        $html = '<div style="width:' . $w . '%;border:1px solid ' . $color . ';border-radius:4px;overflow:hidden;margin-bottom:6px;">'
            . '<table style="width:100%;border-collapse:collapse;font-size:inherit;">';
        $rowCount = count($grid['rows']);
        foreach ($grid['rows'] as $rIdx => $cells) {
            $isLast = ($rIdx === $rowCount - 1);
            $bb = $isLast ? 'none' : ('1px solid ' . $color);
            $html .= '<tr>';
            foreach ($cells as $cIdx => $cell) {
                $bl = $cIdx > 0 ? ('border-left:1px solid ' . $color . ';') : '';
                $label = $cell !== null ? htmlspecialchars($cell['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
                $value = $cell !== null ? htmlspecialchars($cell['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
                $html .= '<td style="padding:3px 6px;font-weight:700;border-bottom:' . $bb . ';' . $bl . 'width:45%;">' . $label . '</td>';
                $html .= '<td style="padding:3px 6px;border-bottom:' . $bb . ';width:55%;">' . $value . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table></div>';

        return $html;
    }

    /**
     * Comprueba si un documento existe en la tabla maestra de Where (uso en pruebas y carga).
     */
    public static function whereForDocument(string $fkColumn, int $docId): array
    {
        return [Where::eq($fkColumn, $docId)];
    }
}
