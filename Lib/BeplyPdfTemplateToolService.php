<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Core\Where;
use FacturaScripts\Core\Lib\ExportManager;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Dinamic\Model\BeplyPdfFormatoDocumento;
use FacturaScripts\Dinamic\Model\BeplyPdfStyle;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\Serie;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Templates\AbstractBeplyPdfLayout;

/**
 * Lógica de las tools IA de plantillas y formatos de impresión (BeplyToolProvider).
 *
 * Usa los mismos modelos y servicios que AdminBeplyPdf, EditBeplyPdfStyle y EditBeplyPdfFormat
 * (COD15): mismas validaciones (BeplyPdfConfigValidator vía BeplyPdfStyle::test()), mismo bloqueo
 * de formatos internos, misma resolución de empresa y misma generación de PDF.
 *
 * Cada método devuelve ['ok' => true, 'data' => [...]] o ['ok' => false, 'error' => clave i18n,
 * 'params' => [...], 'details' => [...]]. Los permisos de página ya los ha comprobado el provider.
 */
class BeplyPdfTemplateToolService
{
    /** Tipos de documento de FormatoDocumento (mismo select que EditBeplyPdfFormat.xml). */
    public const DOCUMENT_TYPES = [
        'PresupuestoCliente', 'PedidoCliente', 'AlbaranCliente', 'FacturaCliente',
        'PresupuestoProveedor', 'PedidoProveedor', 'AlbaranProveedor', 'FacturaProveedor',
    ];

    /** Pestaña «Datos visibles» (BpsDatos / BpfVisibilidad). */
    public const VISIBLE_FIELDS = [
        'show_customer_code', 'show_customer_phones', 'show_customer_email', 'apply_customer_language',
        'show_number2', 'show_supplier_number', 'show_payment_date', 'show_agent', 'show_draft_warning',
        'show_parent_docs', 'show_certification_settlement', 'show_total_units', 'show_signature_box', 'hide_company_data', 'hide_shipping_address', 'hide_invoice_number',
        'hide_series', 'hide_notes', 'hide_payment_methods', 'hide_receipts', 'hide_due_dates',
        'print_attachments', 'show_without_vat',
    ];

    /** Campos escalares del configurador que la tool puede cambiar (argumento = columna). */
    public const TEMPLATE_FIELDS = [
        'paper_size', 'orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right',
        'logo_size', 'logo_position', 'color_primary', 'color_secondary', 'color_tertiary', 'color_text',
        'font_family', 'font_size', 'title_font_size', 'company_extra_text', 'header_text',
        'extra_fields_width', 'signature_box_text', 'signature_box_height',
        'footer_text', 'footer_align', 'footer_font_size',
        'footer_image_align', 'footer_image_width', 'thanks_title', 'thanks_text', 'page_footer_text',
        'page_footer_align', 'page_footer_font_size',
    ];

    /** Campos de texto del diseño de un formato (pestaña Textos de EditBeplyPdfFormat). */
    public const FORMAT_DESIGN_FIELDS = [
        'company_extra_text', 'header_text', 'extra_fields_width', 'signature_box_text', 'signature_box_height',
        'thanks_title', 'thanks_text', 'footer_image_align', 'footer_image_width',
    ];

    public const MAX_LIMIT = 50;

    // ------------------------------------------------------------------ diseños y plantillas

    public static function listDesigns(array $args): array
    {
        $usedBy = [];
        foreach (self::companyTemplates() as $style) {
            $usedBy[(string) $style->diseno][] = self::companyLabel($style->idempresa);
        }

        $designs = [];
        foreach (AbstractBeplyPdfLayout::selectableRegistry() as $key => $layout) {
            $designs[] = ['design' => $key, 'name' => $layout->name(), 'used_by' => $usedBy[$key] ?? []];
        }

        return self::ok(['designs' => $designs, 'multi_company' => self::multiCompany()]);
    }

    public static function listTemplates(array $args): array
    {
        $where = [];
        $scope = (string) ($args['scope'] ?? 'company');
        if ($scope === 'company') {
            $where[] = Where::isNull('idformato');
        } elseif ($scope === 'format') {
            $where[] = Where::isNotNull('idformato');
        }
        if (isset($args['company_id'])) {
            $where[] = Where::eq('idempresa', (int) $args['company_id']);
        }
        if (isset($args['design']) && $args['design'] !== '') {
            $where[] = Where::eq('diseno', (string) $args['design']);
        }
        $text = trim((string) ($args['text'] ?? ''));
        if ($text !== '') {
            $where[] = Where::like('nombre|diseno', $text);
        }

        $limit = self::limit($args);
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $items = [];
        foreach (BeplyPdfStyle::all($where, ['nombre' => 'ASC', 'id' => 'ASC'], $offset, $limit) as $style) {
            $items[] = self::templateSummary($style);
        }

        return self::ok([
            'templates' => $items,
            'total' => BeplyPdfStyle::count($where),
            'offset' => $offset,
            'limit' => $limit,
        ]);
    }

    public static function getTemplate(array $args): array
    {
        $style = self::loadTemplate($args);
        if ($style === null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }

        return self::ok(['template' => self::templateDetail($style)]);
    }

    /** «Usar este diseño» de AdminBeplyPdf: crea la plantilla de la empresa o cambia su diseño. */
    public static function applyDesign(array $args): array
    {
        $layout = AbstractBeplyPdfLayout::selectableRegistry()[(string) ($args['design'] ?? '')] ?? null;
        if ($layout === null) {
            return self::fail('beplypdf-tool-error-design-unknown');
        }
        $scope = self::templateScope($args);
        if (false === $scope['ok']) {
            return $scope;
        }

        $config = $layout->defaultConfig();
        $existing = self::styleForCompany($scope['idempresa']);
        $style = $existing ?? new BeplyPdfStyle();
        $style->setConfig($config);
        $style->nombre = $layout->name();
        $style->idempresa = $scope['idempresa'];
        $style->idformato = null;
        $style->activo = true;
        if (false === $style->save()) {
            return self::fail('beplypdf-tool-error-save-failed');
        }
        $style->rebuildColumnsFromConfig($config);

        return self::ok(['created' => $existing === null, 'template' => self::templateDetail(self::reload($style))]);
    }

    /** Copia la configuración de una plantilla a otra empresa que aún no tiene la suya. */
    public static function duplicateTemplate(array $args): array
    {
        $source = self::loadTemplate($args);
        if ($source === null || $source->idformato !== null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }
        if (false === self::multiCompany()) {
            return self::fail('beplypdf-tool-error-single-company');
        }
        $target = (int) ($args['target_company_id'] ?? 0);
        if (false === self::companyExists($target)) {
            return self::fail('beplypdf-tool-error-company-not-found');
        }
        if (self::styleForCompany($target) !== null) {
            return self::fail('beplypdf-tool-error-company-has-template');
        }

        $config = $source->buildConfig();
        $copy = new BeplyPdfStyle();
        $copy->setConfig($config);
        $copy->nombre = trim((string) ($args['name'] ?? '')) ?: (string) $source->nombre;
        $copy->idempresa = $target;
        $copy->idformato = null;
        $copy->activo = true;
        if (false === $copy->save()) {
            return self::fail('beplypdf-tool-error-save-failed');
        }
        $copy->rebuildColumnsFromConfig($config);

        return self::ok(['template' => self::templateDetail(self::reload($copy))]);
    }

    public static function updateTemplate(array $args): array
    {
        if (null !== ($error = self::certificationOptionError($args))) {
            return $error;
        }
        $style = self::loadTemplate($args);
        if ($style === null || $style->idformato !== null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }
        if (isset($args['name'])) {
            $style->nombre = trim((string) $args['name']);
        }
        foreach (self::TEMPLATE_FIELDS as $field) {
            if (array_key_exists($field, $args)) {
                $style->{$field} = $args[$field];
            }
        }
        $error = self::applyVisible($style, $args['visible_data'] ?? null)
            ?? self::applyImage($style, $args, 'logo_file_id', 'remove_logo', 'idlogo', 'logo_asset')
            ?? self::applyImage($style, $args, 'footer_image_file_id', 'remove_footer_image', 'id_footer_image', 'footer_image_asset');
        if ($error !== null) {
            return $error;
        }

        return self::saveStyle($style);
    }

    /** Pestaña Líneas de la plantilla o del formato. */
    public static function setColumns(array $args): array
    {
        if (isset($args['format_id'])) {
            $format = self::loadFormat((int) $args['format_id']);
            if ($format === null) {
                return self::fail('beplypdf-tool-error-format-not-found');
            }
            if (BeplyPdfInternalFormatGuard::isLockedFormat($format)) {
                return self::fail('beplypdf-tool-error-format-locked');
            }
            $style = (new BeplyPdfFormatStyleService())->getOrCreateForFormat($format);
        } else {
            $style = self::loadTemplate($args);
        }
        if ($style === null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }
        if (BeplyPdfInternalFormatGuard::isLockedStyle($style)) {
            return self::fail('beplypdf-tool-error-format-locked');
        }

        $config = $style->buildConfig();
        $config->lineColumns = [];
        $config->lineColumnsAlign = [];
        $config->lineColumnsType = [];
        $config->lineColumnsWidth = [];
        $config->lineColumnsLabel = [];
        foreach ((array) ($args['columns'] ?? []) as $column) {
            $field = (string) ($column['field'] ?? '');
            $config->lineColumns[] = $field;
            $config->lineColumnsAlign[] = (string) ($column['align'] ?? (in_array($field, ['descripcion', 'referencia'], true) ? 'left' : 'right'));
            $config->lineColumnsType[] = (string) ($column['type'] ?? 'text');
            $config->lineColumnsWidth[] = isset($column['width']) ? (int) $column['width'] : BeplyPdfConfig::defaultLineColumnWidth($field);
            $config->lineColumnsLabel[] = trim((string) ($column['label'] ?? ''));
        }
        $errors = (new BeplyPdfConfigValidator())->validateColumns($config);
        if ($errors !== []) {
            return self::fail('beplypdf-tool-error-invalid-config', [], ['errors' => $errors]);
        }
        if (false === $style->rebuildColumnsFromConfig($config)) {
            return self::fail('beplypdf-tool-error-save-failed');
        }
        // Mismo efecto que guardar la pestaña: el estilo cambia de fecha y se invalida la caché.
        $style->setConfig($style->buildConfig());
        $style->save();

        return self::ok(['template' => self::templateDetail(self::reload($style))]);
    }

    public static function deleteTemplate(array $args): array
    {
        $style = self::loadTemplate($args);
        if ($style === null || $style->idformato !== null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }
        if ($style->idempresa === null) {
            return self::fail('beplypdf-tool-error-global-template');
        }
        $summary = self::templateSummary($style);
        if (false === $style->delete()) {
            return self::fail('beplypdf-tool-error-delete-failed');
        }

        return self::ok(['deleted' => $summary]);
    }

    // ------------------------------------------------------------------ formatos de impresión

    public static function listFormats(array $args): array
    {
        $where = [];
        if (isset($args['document_type'])) {
            $where[] = $args['document_type'] === ''
                ? Where::isNull('tipodoc')
                : Where::eq('tipodoc', (string) $args['document_type']);
        }
        if (isset($args['series']) && $args['series'] !== '') {
            $where[] = Where::eq('codserie', (string) $args['series']);
        }
        if (isset($args['company_id'])) {
            $where[] = Where::eq('idempresa', (int) $args['company_id']);
        }
        if (isset($args['auto_apply'])) {
            $where[] = Where::eq('autoaplicar', (bool) $args['auto_apply']);
        }
        $text = trim((string) ($args['text'] ?? ''));
        if ($text !== '') {
            $where[] = Where::like('nombre|titulo|texto', $text);
        }

        $limit = self::limit($args);
        $offset = max(0, (int) ($args['offset'] ?? 0));
        $items = [];
        foreach (BeplyPdfFormatoDocumento::all($where, ['nombre' => 'ASC', 'id' => 'ASC'], $offset, $limit) as $format) {
            $items[] = self::formatSummary($format);
        }

        return self::ok([
            'formats' => $items,
            'total' => BeplyPdfFormatoDocumento::count($where),
            'offset' => $offset,
            'limit' => $limit,
        ]);
    }

    public static function getFormat(array $args): array
    {
        $format = self::loadFormat((int) ($args['format_id'] ?? 0));
        if ($format === null) {
            return self::fail('beplypdf-tool-error-format-not-found');
        }

        $data = self::formatSummary($format) + ['text' => (string) $format->texto, 'logo_file_id' => self::intOrNull($format->idlogo)];
        $design = (new BeplyPdfFormatStyleService())->styleForFormat($format);
        $data['design'] = $design === null ? null : [
            'template_id' => (int) $design->id,
            'visible_data' => self::visibleData($design),
            'thanks_title' => (string) $design->thanks_title,
            'thanks_text' => (string) $design->thanks_text,
            'footer_image_file_id' => self::intOrNull($design->id_footer_image),
            'footer_image_align' => (string) $design->footer_image_align,
            'footer_image_width' => (int) $design->footer_image_width,
            'columns' => self::columns($design),
        ];

        return self::ok(['format' => $data]);
    }

    public static function createFormat(array $args): array
    {
        $format = new BeplyPdfFormatoDocumento();
        $error = self::fillFormat($format, $args, true);
        if ($error !== null) {
            return $error;
        }
        if (false === $format->save()) {
            return self::fail('beplypdf-tool-error-save-failed');
        }

        return self::ok(['format' => self::formatSummary(self::reloadFormat($format))]);
    }

    public static function updateFormat(array $args): array
    {
        $format = self::loadFormat((int) ($args['format_id'] ?? 0));
        if ($format === null) {
            return self::fail('beplypdf-tool-error-format-not-found');
        }
        if (BeplyPdfInternalFormatGuard::isLockedFormat($format)) {
            return self::fail('beplypdf-tool-error-format-locked');
        }
        $error = self::fillFormat($format, $args, false);
        if ($error !== null) {
            return $error;
        }
        if (false === $format->save()) {
            return self::fail('beplypdf-tool-error-save-failed');
        }
        BeplyPdfRenderService::clearCache();

        return self::ok(['format' => self::formatSummary(self::reloadFormat($format))]);
    }

    public static function deleteFormat(array $args): array
    {
        $format = self::loadFormat((int) ($args['format_id'] ?? 0));
        if ($format === null) {
            return self::fail('beplypdf-tool-error-format-not-found');
        }
        if (BeplyPdfInternalFormatGuard::isLockedFormat($format)) {
            return self::fail('beplypdf-tool-error-format-locked');
        }
        $summary = self::formatSummary($format);
        if (false === $format->delete()) {
            return self::fail('beplypdf-tool-error-delete-failed');
        }
        BeplyPdfRenderService::clearCache();

        return self::ok(['deleted' => $summary]);
    }

    /** Pestañas «Datos visibles» y «Textos» del formato (crea su diseño como la UI). */
    public static function updateFormatDesign(array $args): array
    {
        if (null !== ($error = self::certificationOptionError($args))) {
            return $error;
        }
        $format = self::loadFormat((int) ($args['format_id'] ?? 0));
        if ($format === null) {
            return self::fail('beplypdf-tool-error-format-not-found');
        }
        if (BeplyPdfInternalFormatGuard::isLockedFormat($format)) {
            return self::fail('beplypdf-tool-error-format-locked');
        }
        $style = (new BeplyPdfFormatStyleService())->getOrCreateForFormat($format);
        if ($style === null) {
            return self::fail('beplypdf-tool-error-save-failed');
        }
        foreach (self::FORMAT_DESIGN_FIELDS as $field) {
            if (array_key_exists($field, $args)) {
                $style->{$field} = $args[$field];
            }
        }
        $error = self::applyVisible($style, $args['visible_data'] ?? null)
            ?? self::applyImage($style, $args, 'footer_image_file_id', 'remove_footer_image', 'id_footer_image', 'footer_image_asset');
        if ($error !== null) {
            return $error;
        }

        $result = self::saveStyle($style);
        if ($result['ok']) {
            return self::getFormat(['format_id' => (int) $format->id]);
        }
        return $result;
    }

    /** Qué formato aplica automáticamente (misma regla que PDFExport::getDocumentFormat) y su plantilla. */
    public static function applicableFormat(array $args): array
    {
        $type = (string) ($args['document_type'] ?? '');
        $company = isset($args['company_id']) ? (int) $args['company_id'] : self::defaultCompanyId();
        if (false === self::companyExists($company)) {
            return self::fail('beplypdf-tool-error-company-not-found');
        }
        $series = (string) ($args['series'] ?? '');

        $format = self::matchFormat($type, $company, $series);
        $render = new BeplyPdfRenderService();
        BeplyPdfRenderService::clearCache();
        $config = $render->resolveConfig($format === null ? null : (int) $format->id, $company, $type);
        $base = $render->resolveStyle(null, $company);

        return self::ok([
            'document_type' => $type,
            'company_id' => $company,
            'series' => $series === '' ? null : $series,
            'format' => $format === null ? null : self::formatSummary($format),
            'template' => $base === null ? null : self::templateSummary($base),
            'design' => $config === null ? null : $config->diseno,
        ]);
    }

    public static function matchFormat(string $type, int $company, string $series): ?BeplyPdfFormatoDocumento
    {
        $where = [Where::eq('autoaplicar', true), Where::eq('idempresa', $company)];
        $fallbacks = [null, null, null];
        foreach (BeplyPdfFormatoDocumento::all($where, ['id' => 'ASC'], 0, 0) as $format) {
            $sameType = (string) $format->tipodoc === $type;
            $anyType = $format->tipodoc === null || $format->tipodoc === '';
            $sameSerie = (string) $format->codserie === $series;
            $anySerie = $format->codserie === null || $format->codserie === '';
            if ($sameType && $sameSerie) {
                return $format;
            }
            if ($sameType && $anySerie && $fallbacks[0] === null) {
                $fallbacks[0] = $format;
            } elseif ($anyType && $sameSerie && $fallbacks[1] === null) {
                $fallbacks[1] = $format;
            } elseif ($anyType && $anySerie && $fallbacks[2] === null) {
                $fallbacks[2] = $format;
            }
        }
        foreach ($fallbacks as $format) {
            if ($format !== null) {
                return $format;
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ PDF

    /** Vista previa del configurador: documento de muestra con la plantilla o el formato. */
    public static function previewTemplate(array $args, callable $storeFile): array
    {
        $type = (string) ($args['document_type'] ?? 'FacturaCliente');
        $format = null;
        if (isset($args['format_id'])) {
            $format = self::loadFormat((int) $args['format_id']);
            if ($format === null) {
                return self::fail('beplypdf-tool-error-format-not-found');
            }
            $idempresa = self::intOrNull($format->idempresa);
            if ($format->tipodoc !== null && $format->tipodoc !== '') {
                $type = (string) $format->tipodoc;
            }
            BeplyPdfRenderService::clearCache();
            $config = (new BeplyPdfRenderService())->resolveConfig((int) $format->id, $idempresa, $type);
            $name = (string) ($format->nombre ?: $format->titulo);
        } else {
            $style = self::loadTemplate($args);
            if ($style === null) {
                return self::fail('beplypdf-tool-error-template-not-found');
            }
            $idempresa = self::intOrNull($style->idempresa);
            $config = $style->buildConfig();
            $name = (string) $style->nombre;
        }
        if ($config === null) {
            return self::fail('beplypdf-tool-error-template-not-found');
        }

        $bytes = (new \FacturaScripts\Dinamic\Lib\Export\PDFExport())->renderSample($config, $idempresa, $type, $format);
        return self::pdfResult($bytes, 'vista-previa-' . $name, $storeFile, [
            'design' => $config->diseno,
            'document_type' => $type,
            'sample' => true,
        ]);
    }

    /** Botón Imprimir de un documento: misma regla de exportación que el plugin (5.2). */
    public static function generateDocumentPdf(User $user, array $args, callable $storeFile): array
    {
        $type = (string) ($args['document_type'] ?? '');
        if (false === in_array($type, self::DOCUMENT_TYPES, true)) {
            return self::fail('beplypdf-tool-error-document-type');
        }
        $page = 'Edit' . $type;
        if (false === $user->can($page, 'access') || false === $user->can($page, 'export')) {
            return self::fail('beplypdf-tool-error-document-forbidden');
        }

        $document = self::loadScopedDocument($user, $type, $page, $args);
        if ($document === null) {
            return self::fail('beplypdf-tool-error-document-not-found');
        }

        $documentCompanyId = self::intOrNull($document->idempresa ?? null);
        $formatId = 0;
        if (isset($args['format_id'])) {
            $format = self::loadFormat((int) $args['format_id']);
            if ($format === null || false === self::formatAppliesToDocument($format, $type, $documentCompanyId)) {
                return self::fail('beplypdf-tool-error-format-not-found');
            }
            $formatId = (int) $format->id;
        }

        $export = new ExportManager();
        $export->newDoc('PDF', (string) $document->codigo, $formatId, (string) ($args['lang'] ?? ''));
        // Como el botón Imprimir: addBusinessDocPage() puede devolver false aunque pinte la página
        // (el motor HTML no usa la página Cezpdf); lo que se comprueba es que salga un PDF.
        $export->addBusinessDocPage($document);
        $bytes = (string) $export->getDoc();

        return self::pdfResult($bytes, $type . '-' . $document->codigo, $storeFile, [
            'document_type' => $type,
            'document_id' => (int) $document->id(),
            'code' => (string) $document->codigo,
            'format_id' => $formatId === 0 ? null : $formatId,
        ]);
    }

    // ------------------------------------------------------------------ huella y resumen

    /** Estado revisado: la plantilla/formato y su diseño/columnas tal como estaban al proponer. */
    public static function fingerprint(string $kind, array $args): string
    {
        $state = [];
        switch ($kind) {
            case 'template':
                $style = self::loadTemplate($args);
                $state = $style === null ? ['missing'] : [$style->toArray(), self::columns($style)];
                break;

            case 'scope':
                $scope = self::templateScope($args);
                $style = $scope['ok'] ? self::styleForCompany($scope['idempresa']) : null;
                $state = $style === null ? ['none', $scope['idempresa'] ?? null] : [$style->toArray(), self::columns($style)];
                break;

            case 'duplicate':
                $style = self::loadTemplate($args);
                $target = self::styleForCompany((int) ($args['target_company_id'] ?? 0));
                $state = [$style === null ? 'missing' : $style->toArray(), $target === null ? 'none' : (int) $target->id];
                break;

            case 'format':
                $format = self::loadFormat((int) ($args['format_id'] ?? 0));
                if ($format === null) {
                    $state = ['missing'];
                    break;
                }
                $design = (new BeplyPdfFormatStyleService())->styleForFormat($format);
                $state = [$format->toArray(), $design === null ? 'none' : [$design->toArray(), self::columns($design)]];
                break;

            case 'columns':
                return isset($args['format_id'])
                    ? self::fingerprint('format', $args)
                    : self::fingerprint('template', $args);
        }

        return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
    }

    /** Filas legibles para la tarjeta de confirmación: qué plantilla o formato se toca. */
    public static function summary(array $args): array
    {
        $rows = [];
        if (isset($args['template_id'])) {
            $style = self::loadTemplate($args);
            if ($style !== null) {
                $rows[] = ['template', $style->nombre . ' (' . self::companyLabel($style->idempresa) . ')'];
            }
        }
        if (isset($args['format_id'])) {
            $format = self::loadFormat((int) $args['format_id']);
            if ($format !== null) {
                $rows[] = ['format', (string) ($format->nombre ?: $format->titulo)];
            }
        }
        if (isset($args['company_id'])) {
            $rows[] = ['company', self::companyLabel((int) $args['company_id'])];
        }
        if (isset($args['target_company_id'])) {
            $rows[] = ['target-company', self::companyLabel((int) $args['target_company_id'])];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ apoyo

    private static function pdfResult(string $bytes, string $name, callable $storeFile, array $data): array
    {
        if (false === str_starts_with($bytes, '%PDF')) {
            return self::fail('beplypdf-tool-error-pdf-failed');
        }
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-')) ?: 'documento';
        $file = $storeFile($bytes, substr($slug, 0, 80) . '.pdf', 'application/pdf');
        if ($file === null) {
            return self::fail('beplypdf-tool-error-file-failed');
        }

        return self::ok($data + ['pages' => self::pageCount($bytes), 'size' => strlen($bytes)], $file);
    }

    private static function pageCount(string $bytes): int
    {
        return max(1, (int) preg_match_all('#/Type\s*/Page[^s]#', $bytes));
    }

    public static function effectiveCompanyId(User $user): ?int
    {
        if (false === empty($user->idempresa)) {
            return (int) $user->idempresa;
        }

        return BeplyToolProvider::company((string) $user->nick);
    }

    /**
     * Selector compartido (exportación y puentes) que filtra documento y empresa en la
     * consulta para usuarios no administradores y aplica la regla de propietario de Core 2026.8.
     */
    public static function loadScopedDocument(User $user, string $type, string $page, array $args): ?object
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $type;
        $document = new $class();

        $companyId = null;
        if (false === (bool) $user->admin) {
            $companyId = self::effectiveCompanyId($user);
            if ($companyId === null || $companyId < 1) {
                return null;
            }
        }

        $found = false;
        if (isset($args['document_id'])) {
            $id = (int) $args['document_id'];
            if ($id < 1) {
                return null;
            }
            if ($companyId !== null) {
                $found = $document->loadWhere([
                    Where::eq($document->primaryColumn(), $id),
                    Where::eq('idempresa', $companyId),
                ]);
            } else {
                $found = $document->load($id);
            }
        } else {
            $code = trim((string) ($args['code'] ?? ''));
            if ($code === '') {
                return null;
            }
            if ($companyId !== null) {
                $found = $document->loadWhere([
                    Where::eq('codigo', $code),
                    Where::eq('idempresa', $companyId),
                ]);
            } else {
                $preferredCompany = self::effectiveCompanyId($user);
                if ($preferredCompany !== null && $preferredCompany > 0) {
                    $found = $document->loadWhere([
                        Where::eq('codigo', $code),
                        Where::eq('idempresa', $preferredCompany),
                    ]);
                }
                if (false === $found) {
                    $found = $document->loadWhere([Where::eq('codigo', $code)]);
                }
            }
        }

        if (false === $found) {
            return null;
        }
        if ($companyId !== null && (int) ($document->idempresa ?? 0) !== $companyId) {
            return null;
        }

        return self::ownerCanSee($user, $page, $document) ? $document : null;
    }

    public static function formatAppliesToDocument(object $format, string $documentType, ?int $documentCompanyId): bool
    {
        $formatType = $format->tipodoc ?? null;
        if (false === empty($formatType) && (string) $formatType !== $documentType) {
            return false;
        }

        $formatCompany = $format->idempresa ?? null;
        if (false === empty($formatCompany)) {
            if ($documentCompanyId === null || (int) $formatCompany !== $documentCompanyId) {
                return false;
            }
        }

        return true;
    }

    public static function ownerCanSee(User $user, string $page, object $document): bool
    {
        return self::ownerCanSeeForOwnerData(
            (bool) $user->can($page, 'only-owner-data'),
            $user->nick ?? null,
            $user->codagente ?? null,
            $document
        );
    }

    /** Misma regla que Core 2026.8 OwnerDataTrait::checkOwnerData(). */
    public static function ownerCanSeeForOwnerData(
        bool $onlyOwnerData,
        ?string $userNick,
        ?string $userCodagente,
        object $document
    ): bool {
        if (false === $onlyOwnerData) {
            return true;
        }

        $hasAgente = method_exists($document, 'hasColumn')
            ? (bool) $document->hasColumn('codagente')
            : property_exists($document, 'codagente');
        $hasNick = method_exists($document, 'hasColumn')
            ? (bool) $document->hasColumn('nick')
            : property_exists($document, 'nick');

        if (false === $hasAgente && false === $hasNick) {
            return true;
        }

        if ($hasAgente && false === empty($userCodagente) && ($document->codagente ?? null) === $userCodagente) {
            return true;
        }
        if ($hasNick && false === empty($userNick) && ($document->nick ?? null) === $userNick) {
            return true;
        }

        return false;
    }

    private static function fillFormat(BeplyPdfFormatoDocumento $format, array $args, bool $isNew): ?array
    {
        $map = ['name' => 'nombre', 'title' => 'titulo', 'text' => 'texto'];
        foreach ($map as $arg => $field) {
            if (array_key_exists($arg, $args)) {
                $format->{$field} = (string) $args[$arg];
            }
        }
        if ($isNew && trim((string) $format->nombre) === '' && trim((string) $format->titulo) === '') {
            return self::fail('beplypdf-tool-error-format-name');
        }
        if (array_key_exists('document_type', $args)) {
            $format->tipodoc = $args['document_type'] === '' ? null : (string) $args['document_type'];
        }
        if (array_key_exists('series', $args)) {
            $series = (string) $args['series'];
            if ($series !== '' && false === (new Serie())->load($series)) {
                return self::fail('beplypdf-tool-error-series-not-found');
            }
            $format->codserie = $series === '' ? null : $series;
        }
        if (array_key_exists('company_id', $args)) {
            if (false === self::companyExists((int) $args['company_id'])) {
                return self::fail('beplypdf-tool-error-company-not-found');
            }
            $format->idempresa = (int) $args['company_id'];
        } elseif ($isNew) {
            $format->idempresa = self::defaultCompanyId();
        }
        if (array_key_exists('auto_apply', $args)) {
            $format->autoaplicar = (bool) $args['auto_apply'];
        }
        if (!empty($args['remove_logo'])) {
            $format->idlogo = null;
        } elseif (isset($args['logo_file_id'])) {
            if (null === self::imageFile((int) $args['logo_file_id'])) {
                return self::fail('beplypdf-tool-error-image-not-found');
            }
            $format->idlogo = (int) $args['logo_file_id'];
        }
        return null;
    }

    private static function certificationOptionError(array $args): ?array
    {
        if (array_key_exists('show_certification_settlement', (array) ($args['visible_data'] ?? []))
            && !Plugins::isEnabled('BeplyObras')) {
            return self::fail('beplypdf-tool-error-obras-required');
        }
        return null;
    }

    private static function applyVisible(BeplyPdfStyle $style, $visible): ?array
    {
        foreach (is_array($visible) ? $visible : [] as $field => $value) {
            if (false === in_array($field, self::VISIBLE_FIELDS, true)) {
                return self::fail('beplypdf-tool-error-invalid-config', [], ['errors' => ['visible_data.' . $field]]);
            }
            $style->{$field} = (bool) $value;
        }
        return null;
    }

    private static function applyImage(BeplyPdfStyle $style, array $args, string $idArg, string $removeArg, string $idField, string $assetField): ?array
    {
        if (!empty($args[$removeArg])) {
            $style->{$idField} = null;
            $style->{$assetField} = '';
            return null;
        }
        if (isset($args[$idArg])) {
            if (null === self::imageFile((int) $args[$idArg])) {
                return self::fail('beplypdf-tool-error-image-not-found');
            }
            $style->{$idField} = (int) $args[$idArg];
            $style->{$assetField} = '';
        }
        return null;
    }

    private static function imageFile(int $idfile): ?AttachedFile
    {
        $file = new AttachedFile();
        return $idfile > 0 && $file->load($idfile) && $file->isImage() ? $file : null;
    }

    private static function saveStyle(BeplyPdfStyle $style): array
    {
        if (BeplyPdfInternalFormatGuard::isLockedStyle($style)) {
            return self::fail('beplypdf-tool-error-format-locked');
        }
        $errors = (new BeplyPdfConfigValidator())->validate($style->buildConfig());
        if ($errors !== []) {
            return self::fail('beplypdf-tool-error-invalid-config', [], ['errors' => $errors]);
        }
        if (false === $style->save()) {
            return self::fail('beplypdf-tool-error-save-failed');
        }

        return self::ok(['template' => self::templateDetail(self::reload($style))]);
    }

    /** Empresa de la plantilla igual que AdminBeplyPdf::loadEmpresaContext(). */
    private static function templateScope(array $args): array
    {
        if (false === self::multiCompany()) {
            if (isset($args['company_id']) && false === self::companyExists((int) $args['company_id'])) {
                return self::fail('beplypdf-tool-error-company-not-found');
            }
            return ['ok' => true, 'idempresa' => null];
        }
        $company = isset($args['company_id']) ? (int) $args['company_id'] : self::defaultCompanyId();
        if (false === self::companyExists($company)) {
            return self::fail('beplypdf-tool-error-company-not-found');
        }
        return ['ok' => true, 'idempresa' => $company];
    }

    private static function styleForCompany(?int $idempresa): ?BeplyPdfStyle
    {
        $inactiveFallback = null;
        foreach (self::companyTemplates() as $style) {
            if (($style->idempresa === null ? null : (int) $style->idempresa) !== $idempresa) {
                continue;
            }
            if ((bool) $style->activo) {
                return $style;
            }
            if ($inactiveFallback === null) {
                $inactiveFallback = $style;
            }
        }
        return $inactiveFallback;
    }

    /** @return BeplyPdfStyle[] plantillas de empresa/global (sin formato), por id. */
    private static function companyTemplates(): array
    {
        return BeplyPdfStyle::all([Where::isNull('idformato')], ['id' => 'ASC'], 0, 0);
    }

    private static function loadTemplate(array $args): ?BeplyPdfStyle
    {
        $style = new BeplyPdfStyle();
        $id = (int) ($args['template_id'] ?? 0);
        return $id > 0 && $style->load($id) ? $style : null;
    }

    private static function loadFormat(int $id): ?BeplyPdfFormatoDocumento
    {
        $format = new BeplyPdfFormatoDocumento();
        return $id > 0 && $format->load($id) ? $format : null;
    }

    private static function reload(BeplyPdfStyle $style): BeplyPdfStyle
    {
        $fresh = new BeplyPdfStyle();
        return $fresh->load($style->id) ? $fresh : $style;
    }

    private static function reloadFormat(BeplyPdfFormatoDocumento $format): BeplyPdfFormatoDocumento
    {
        $fresh = new BeplyPdfFormatoDocumento();
        return $fresh->load($format->id) ? $fresh : $format;
    }

    private static function templateSummary(BeplyPdfStyle $style): array
    {
        $layout = AbstractBeplyPdfLayout::find((string) $style->diseno);
        $formatName = null;
        if ($style->idformato !== null) {
            $format = self::loadFormat((int) $style->idformato);
            $formatName = $format === null ? null : (string) ($format->nombre ?: $format->titulo);
        }

        return [
            'template_id' => (int) $style->id,
            'name' => (string) $style->nombre,
            'design' => (string) $style->diseno,
            'design_name' => $layout === null ? null : $layout->name(),
            'scope' => $style->idformato !== null ? 'format' : ($style->idempresa === null ? 'global' : 'company'),
            'company_id' => self::intOrNull($style->idempresa),
            'company' => self::companyLabel($style->idempresa),
            'format_id' => self::intOrNull($style->idformato),
            'format' => $formatName,
            'active' => (bool) $style->activo,
            'locked' => BeplyPdfInternalFormatGuard::isLockedStyle($style),
            'modified' => (string) $style->modificado,
        ];
    }

    private static function templateDetail(BeplyPdfStyle $style): array
    {
        $data = self::templateSummary($style);
        foreach (self::TEMPLATE_FIELDS as $field) {
            $data[$field] = $style->{$field};
        }
        $data['logo_file_id'] = self::intOrNull($style->idlogo);
        $data['footer_image_file_id'] = self::intOrNull($style->id_footer_image);
        $data['visible_data'] = self::visibleData($style);
        $data['columns'] = self::columns($style);
        $data['has_pdf_password'] = trim((string) $style->pdf_password) !== '';

        return $data;
    }

    private static function visibleData(BeplyPdfStyle $style): array
    {
        $out = [];
        foreach (self::VISIBLE_FIELDS as $field) {
            $out[$field] = (bool) $style->{$field};
        }
        if (!Plugins::isEnabled('BeplyObras')) {
            unset($out['show_certification_settlement']);
        }
        return $out;
    }

    private static function columns(BeplyPdfStyle $style): array
    {
        $config = $style->buildConfig();
        $out = [];
        foreach ($config->lineColumns as $i => $field) {
            $out[] = [
                'field' => $field,
                'align' => $config->lineColumnsAlign[$i] ?? 'left',
                'type' => $config->lineColumnsType[$i] ?? 'text',
                'width' => (int) ($config->lineColumnsWidth[$i] ?? 0),
            ];
        }
        return $out;
    }

    private static function formatSummary(BeplyPdfFormatoDocumento $format): array
    {
        $design = (new BeplyPdfFormatStyleService())->styleForFormat($format);

        return [
            'format_id' => (int) $format->id,
            'name' => (string) $format->nombre,
            'title' => (string) $format->titulo,
            'document_type' => $format->tipodoc === null || $format->tipodoc === '' ? null : (string) $format->tipodoc,
            'series' => $format->codserie === null || $format->codserie === '' ? null : (string) $format->codserie,
            'company_id' => self::intOrNull($format->idempresa),
            'company' => self::companyLabel($format->idempresa),
            'auto_apply' => (bool) $format->autoaplicar,
            'has_own_design' => $design !== null,
            'locked' => BeplyPdfInternalFormatGuard::isLockedFormat($format),
        ];
    }

    private static function multiCompany(): bool
    {
        return Empresa::count() > 1;
    }

    private static function companyExists(int $id): bool
    {
        return $id > 0 && (new Empresa())->load($id);
    }

    private static function defaultCompanyId(): int
    {
        $default = (int) \FacturaScripts\Core\Tools::settings('default', 'idempresa', 0);
        if ($default > 0) {
            return $default;
        }
        $first = Empresa::all([], ['idempresa' => 'ASC'], 0, 1);
        return $first === [] ? 0 : (int) $first[0]->idempresa;
    }

    private static function companyLabel($idempresa): string
    {
        if ($idempresa === null || $idempresa === '') {
            return BeplyToolProvider::t('beplypdf-tool-all-companies');
        }
        $company = new Empresa();
        return $company->load((int) $idempresa) ? (string) ($company->nombrecorto ?: $company->nombre) : (string) $idempresa;
    }

    private static function intOrNull($value): ?int
    {
        return $value === null || $value === '' || (int) $value === 0 ? null : (int) $value;
    }

    private static function limit(array $args): int
    {
        return max(1, min(self::MAX_LIMIT, (int) ($args['limit'] ?? 20)));
    }

    private static function ok(array $data, ?array $file = null): array
    {
        $result = ['ok' => true, 'data' => $data];
        if ($file !== null) {
            $result['file'] = $file;
        }
        return $result;
    }

    private static function fail(string $error, array $params = [], array $details = []): array
    {
        return ['ok' => false, 'error' => $error, 'params' => $params, 'details' => $details];
    }
}
