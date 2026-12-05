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

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use PHPUnit\Framework\TestCase;

final class BeplyPdfStyleSelectionContractTest extends TestCase
{
    private function readPluginFile(string $relativePath): string
    {
        $path = dirname(__DIR__) . '/' . ltrim($relativePath, '/');
        $content = file_get_contents($path);
        $this->assertTrue(is_string($content) && $content !== '', 'Unable to read ' . $relativePath);
        return (string) $content;
    }

    public function testRenderServiceQueriesStylesOrderedByIdAsc(): void
    {
        $source = $this->readPluginFile('Lib/BeplyPdfRenderService.php');
        $this->assertTrue(
            str_contains($source, "BeplyPdfStyle::all([], ['id' => 'ASC'], 0, 0)"),
            'BeplyPdfRenderService::styleRows() must order styles by id ASC to stay immune to PostgreSQL MVCC tuple order'
        );
    }

    public function testAdminGalleryAndToolsPreferActiveStyleByIdAsc(): void
    {
        $admin = $this->readPluginFile('Controller/AdminBeplyPdf.php');
        $this->assertTrue(
            str_contains($admin, "BeplyPdfStyle::all([], ['id' => 'ASC'], 0, 0)")
                && str_contains($admin, 'if ((bool) $s->activo)')
                && str_contains($admin, '$inactiveFallback'),
            'AdminBeplyPdf::styleForEmpresa() must prefer active styles ordered by id ASC'
        );

        $tools = $this->readPluginFile('Lib/BeplyPdfTemplateToolService.php');
        $this->assertTrue(
            str_contains($tools, 'if ((bool) $style->activo)')
                && str_contains($tools, '$inactiveFallback'),
            'BeplyPdfTemplateToolService::styleForCompany() must prefer active styles ordered by id ASC'
        );
    }

    public function testPdfExportShowSetsNoStoreHeadersAndPreservesMailExportCompatibility(): void
    {
        $source = $this->readPluginFile('Lib/Export/PDFExport.php');
        $this->assertTrue(
            (bool) preg_match('/public function show\(Response &\$response\)\s*\{/', $source),
            'PDFExport::show() must match Core signature without return type so MAILExport stays compatible'
        );
        $this->assertTrue(
            str_contains($source, "Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0'")
                && str_contains($source, "Pragma', 'no-cache'")
                && str_contains($source, "Expires', '0'"),
            'PDFExport::show() must prevent browser/PDF-viewer caching with Cache-Control no-store'
        );
    }

    public function testInitSerializesDefaultSeedingWithAdvisoryLock(): void
    {
        $source = $this->readPluginFile('Init.php');
        $this->assertTrue(
            str_contains($source, '$this->withSeedLock(')
                && str_contains($source, 'pg_advisory_lock(')
                && str_contains($source, 'pg_advisory_unlock('),
            'Init::update() must serialize initial seeding with a DB advisory lock to avoid duplicate global styles'
        );
    }

    public function testFormatModelClearsRenderServiceCacheOnWrite(): void
    {
        $source = $this->readPluginFile('Model/BeplyPdfFormatoDocumento.php');
        $this->assertSame(
            2,
            substr_count($source, 'BeplyPdfRenderService::clearCache();'),
            'BeplyPdfFormatoDocumento must clear BeplyPdfRenderService cache in both save() and delete()'
        );
    }
}
