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

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfRichTextLite;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfTemplateToolService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
use PHPUnit\Framework\TestCase;

final class Bep5246HideCompanyFooterControlCharsTest extends TestCase
{
    public function testConfigDefaultAndRoundtripForHideCompanyData(): void
    {
        $cfg = new BeplyPdfConfig();
        $this->assertFalse($cfg->hideCompanyData);
        $this->assertFalse($cfg->toArray()['hide_company_data']);

        $loaded = BeplyPdfConfig::fromArray(['hide_company_data' => true]);
        $this->assertTrue($loaded->hideCompanyData);
        $this->assertTrue($loaded->toArray()['hide_company_data']);
    }

    public function testHideCompanyDataExposedInVisibleFieldsAndXmlViewAndTable(): void
    {
        $this->assertContains('hide_company_data', BeplyPdfTemplateToolService::VISIBLE_FIELDS);
        $this->assertContains('hide_company_data', BeplyToolProvider::VISIBLE_FIELDS);

        $root = dirname(__DIR__);
        $tableXml = file_get_contents($root . '/Table/beply_pdf_styles.xml');
        $viewXml = file_get_contents($root . '/XMLView/BpsDatos.xml');
        $this->assertTrue(is_string($tableXml) && strpos($tableXml, '<name>hide_company_data</name>') !== false);
        $this->assertTrue(is_string($viewXml) && strpos($viewXml, 'fieldname="hide_company_data"') !== false);
    }

    public function testRichTextStripsAsciiControlCharsWhilePreservingNewlines(): void
    {
        $dirty = "CORPÓREO \x03rotulo\x00 PETG\x1F\r\nSegunda línea\t100 €\x7F";
        $this->assertSame("CORPÓREO rotulo PETG\nSegunda línea\t100 €", BeplyPdfRichTextLite::toFallbackText($dirty));
        $this->assertSame("CORPÓREO rotulo PETG Segunda línea 100 €", BeplyPdfRichTextLite::toDisplayText($dirty));

        $html = BeplyPdfRichTextLite::toHtml("**Negrita**\x03 texto");
        $this->assertFalse(strpos($html, "\x03") !== false);
        $this->assertTrue(strpos($html, 'Negrita') !== false && strpos($html, 'texto') !== false);
    }

    public function testAllDocumentHtmlTemplatesSupportHideCompanyDataAndFooterAlign(): void
    {
        $root = dirname(__DIR__);
        $templates = [
            'standard.html.twig',
            'summary.html.twig',
            'boxes.html.twig',
            'framed.html.twig',
            'banner.html.twig',
            'corporate.html.twig',
            'azure.html.twig',
            'prisma.html.twig',
            'studio-quote.html.twig',
        ];
        foreach ($templates as $tpl) {
            $src = file_get_contents($root . '/Templates/html/' . $tpl);
            $this->assertTrue(is_string($src), 'Missing template ' . $tpl);
            $this->assertTrue(
                strpos($src, 'hide_company_data') !== false,
                $tpl . ' must check hide_company_data'
            );
            $this->assertTrue(
                strpos($src, 'footer_align') !== false,
                $tpl . ' must apply footer_align to .end-text'
            );
        }

        $baseCopy = file_get_contents($root . '/Templates/html/_base-copy-template.html.twig');
        $this->assertTrue(is_string($baseCopy) && strpos($baseCopy, 'hide_company_data') !== false);
    }

    public function testMandatoryTranslationsContainHideCompanyData(): void
    {
        $root = dirname(__DIR__);
        foreach (['es_ES', 'ca_ES', 'va_ES', 'gl_ES', 'eu_ES', 'en_EN'] as $lang) {
            $json = json_decode((string) file_get_contents($root . '/Translation/' . $lang . '.json'), true);
            $this->assertTrue(is_array($json) && !empty($json['hide-company-data']), 'Missing hide-company-data in ' . $lang);
        }
    }

    public function testFormatStyleOverridesPropagateHideCompanyDataAndFooterAlign(): void
    {
        $src = file_get_contents(dirname(__DIR__) . '/Lib/BeplyPdfRenderService.php');
        $this->assertTrue(is_string($src));
        $this->assertTrue(
            strpos($src, '$config->hideCompanyData = $overlay->hideCompanyData;') !== false,
            'applyFormatStyleOverrides must propagate hideCompanyData from format style'
        );
        $this->assertTrue(
            strpos($src, '$config->footerAlign = $overlay->footerAlign;') !== false,
            'applyFormatStyleOverrides must propagate footerAlign from format style'
        );
    }

    public function testHtmlRenderServiceStripsControlCharsInPlainLineCells(): void
    {
        $src = file_get_contents(dirname(__DIR__) . '/Lib/Html/BeplyHtmlRenderService.php');
        $this->assertTrue(is_string($src));
        $this->assertTrue(
            strpos($src, 'self::stripControlChars((string) (Tools::fixHtml($d) ?? $d))') !== false,
            'cell() must strip control chars on plain line descriptions'
        );
        $this->assertTrue(
            strpos($src, 'self::stripControlChars((string) ($line->referencia ?? \'\'))') !== false,
            'cell() must strip control chars on line references'
        );
    }
}
