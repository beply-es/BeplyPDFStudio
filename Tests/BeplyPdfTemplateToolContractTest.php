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
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfAttachmentPrint;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfTemplateToolService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Templates\AbstractBeplyPdfLayout;
use PHPUnit\Framework\TestCase;

/**
 * Contrato beply.tools/v1 de las tools de plantillas y formatos (sin base de datos):
 * definiciones, modos, páginas reales, espejos de enums e i18n de las seis lenguas.
 */
final class BeplyPdfTemplateToolContractTest extends TestCase
{
    private const DOCUMENT_TOOLS = [
        'beplypdfstudio.document_catalog', 'beplypdfstudio.document_list', 'beplypdfstudio.document_get',
        'beplypdfstudio.document_save', 'beplypdfstudio.document_append', 'beplypdfstudio.document_style_list',
        'beplypdfstudio.document_style_save', 'beplypdfstudio.spreadsheet_save', 'beplypdfstudio.presentation_save',
    ];

    private const READ = [
        'beplypdfstudio.list_designs', 'beplypdfstudio.list_templates', 'beplypdfstudio.get_template',
        'beplypdfstudio.list_print_formats', 'beplypdfstudio.get_print_format', 'beplypdfstudio.get_applicable_format',
        'beplypdfstudio.get_product_pdf_description', 'beplypdfstudio.get_document_pdf_observations',
        'beplypdfstudio.list_sales_pdf_line_descriptions', 'beplypdfstudio.list_document_print_attachments',
    ];
    private const FILES = ['beplypdfstudio.preview_template', 'beplypdfstudio.generate_document_pdf'];
    private const DESTRUCTIVE = ['beplypdfstudio.delete_template', 'beplypdfstudio.delete_print_format'];

    private const LANGUAGES = ['es_ES', 'ca_ES', 'va_ES', 'gl_ES', 'eu_ES', 'en_EN'];

    /** @return array<string, array> */
    private function templateTools(): array
    {
        $out = [];
        foreach (BeplyToolProvider::tools() as $tool) {
            if (!in_array($tool['name'], self::DOCUMENT_TOOLS, true)) {
                $out[$tool['name']] = $tool;
            }
        }
        return $out;
    }

    private function dispatch(): array
    {
        return $this->dispatchTable('TEMPLATE_DISPATCH') + $this->dispatchTable('BRIDGE_DISPATCH');
    }

    private function dispatchTable(string $constant): array
    {
        return (new \ReflectionClassConstant(BeplyToolProvider::class, $constant))->getValue();
    }

    public function testDocumentToolsStayUntouched(): void
    {
        $names = array_column(BeplyToolProvider::tools(), 'name');
        foreach (self::DOCUMENT_TOOLS as $name) {
            $this->assertContains($name, $names, 'tool de documentos: ' . $name);
        }
        $this->assertSame(count($names), count(array_unique($names)), 'nombres únicos');
        $this->assertSame('beply.tools/v1', BeplyToolProvider::beplyToolContract());
    }

    public function testEveryDispatchedToolIsPublishedAndViceVersa(): void
    {
        $tools = array_keys($this->templateTools());
        $dispatch = array_keys($this->dispatch());
        sort($tools);
        sort($dispatch);
        $this->assertSame($dispatch, $tools, 'TEMPLATE_DISPATCH y tools() coinciden');
        $this->assertCount(25, $tools);
        foreach ($this->dispatchTable('TEMPLATE_DISPATCH') as $tool => [$method]) {
            $this->assertTrue(method_exists(BeplyPdfTemplateToolService::class, $method), $tool . ' → ' . $method);
        }
    }

    public function testDefinitionsFollowTheContract(): void
    {
        foreach ($this->templateTools() as $name => $tool) {
            $this->assertTrue((bool) preg_match('/^beplypdfstudio\.[a-z0-9_]+$/', $name) && strlen($name) <= 64, 'nombre ' . $name);
            $updatesCertification = in_array($name, ['beplypdfstudio.update_template', 'beplypdfstudio.update_print_format_design'], true);
            $this->assertSame($updatesCertification ? '1.1.0' : '1.0.0', $tool['version'], $name);
            if ($updatesCertification) {
                $this->assertSame('boolean', $tool['inputSchema']['properties']['visible_data']['properties']['show_certification_settlement']['type']);
            }
            $this->assertSame('pdf_design', $tool['domain'], $name);
            $this->assertTrue($tool['description'] !== '' && !str_starts_with($tool['description'], 'beplypdf-'), 'descripción traducida ' . $name);
            $this->assertTrue(strlen($tool['description']) <= 1024, 'descripción ≤1024 ' . $name);
            $this->assertSame(false, $tool['inputSchema']['additionalProperties'], 'esquema cerrado ' . $name);
            $this->assertTitles($tool['inputSchema']['properties'], $name);
            foreach ($tool['inputSchema']['required'] ?? [] as $required) {
                $this->assertTrue(isset($tool['inputSchema']['properties'][$required]), $name . ' requiere ' . $required);
            }

            $mode = $tool['policy']['executionMode'];
            $annotations = $tool['annotations'];
            if (in_array($name, self::READ, true)) {
                $this->assertSame('read_only', $mode, $name);
                $this->assertTrue($annotations['readOnly'] && !$annotations['destructive'], $name);
            } elseif (in_array($name, self::FILES, true)) {
                $this->assertSame('autonomous', $mode, $name);
                $this->assertTrue(!$annotations['readOnly'] && !$annotations['destructive'], $name);
            } else {
                $this->assertSame('review_required', $mode, $name);
                $this->assertTrue($tool['policy']['humanReviewRequired'], $name);
                $this->assertSame(in_array($name, self::DESTRUCTIVE, true), $annotations['destructive'], 'destructiva ' . $name);
            }
        }
    }

    public function testPermissionsUseRealPagesWithTheRightLevel(): void
    {
        $root = dirname(__DIR__);
        foreach ($this->templateTools() as $name => $tool) {
            $this->assertTrue($tool['policy']['permissions'] !== [], $name);
            $bridges = $this->dispatchTable('BRIDGE_DISPATCH');
            if (isset($bridges[$name])) {
                $product = $bridges[$name][0] === 'product';
                $this->assertSame($product ? ['AdminBeplyPdf', 'EditProducto'] : ['AdminBeplyPdf'], $tool['policy']['permissions']);
                $this->assertSame(true, $tool['policy']['ownerScope']);
                if (!$product) {
                    $types = $tool['inputSchema']['properties']['document_type']['enum'];
                    $expectedTypes = in_array($bridges[$name][0], ['lines', 'line'], true)
                        ? array_values(array_filter(BeplyToolProvider::DOCUMENT_TYPES, static fn($type) => str_ends_with($type, 'Cliente')))
                        : BeplyToolProvider::DOCUMENT_TYPES;
                    $this->assertSame($expectedTypes, $types);
                }
            }
            foreach ($tool['policy']['permissions'] as $page) {
                if ($page === 'EditProducto') {
                    $this->assertSame('product', $bridges[$name][0]);
                    continue;
                }
                if ($page === BeplyToolProvider::PAGE_CHAT) {
                    $this->assertSame('beplypdfstudio.generate_document_pdf', $name, 'solo imprimir usa la página del chat');
                    continue;
                }
                $this->assertTrue(is_file($root . '/Controller/' . $page . '.php'), $name . ': página real ' . $page);
            }
            $level = $this->dispatch()[$name][1];
            $expected = in_array($name, self::DESTRUCTIVE, true) ? 'delete'
                : (in_array($name, self::READ, true) || in_array($name, self::FILES, true) ? 'access' : 'update');
            $this->assertSame($expected, $level, 'permiso ' . $name);
        }
    }

    public function testMirrorsMatchTheCodeUsedByTheScreens(): void
    {
        $this->assertSame(array_keys(AbstractBeplyPdfLayout::selectableRegistry()), BeplyToolProvider::DESIGNS, 'diseños de la galería');
        $this->assertSame(BeplyPdfTemplateToolService::DOCUMENT_TYPES, BeplyToolProvider::DOCUMENT_TYPES);
        $this->assertSame(BeplyPdfAttachmentPrint::DOCUMENT_TYPES, BeplyToolProvider::DOCUMENT_TYPES);
        $this->assertSame(BeplyPdfTemplateToolService::VISIBLE_FIELDS, BeplyToolProvider::VISIBLE_FIELDS);
        $this->assertSame(BeplyPdfConfig::PAPELES, BeplyToolProvider::PAPERS);
        $this->assertSame(BeplyPdfConfig::ORIENTACIONES, BeplyToolProvider::ORIENTATIONS);
        $this->assertSame(BeplyPdfConfig::POSICIONES, BeplyToolProvider::POSITIONS);
        $this->assertSame(BeplyPdfConfig::ALINEACIONES, BeplyToolProvider::TEXT_ALIGNS);
        $this->assertSame(BeplyPdfConfig::COLUMNAS, BeplyToolProvider::LINE_COLUMNS);
        $this->assertSame(BeplyPdfConfig::COLUMN_TYPES, BeplyToolProvider::COLUMN_TYPES);
        $this->assertSame(\FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService::KINDS, BeplyToolProvider::DOCUMENT_KINDS);
        $this->assertSame(\FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService::ALL_KINDS, BeplyToolProvider::DOCUMENT_ALL_KINDS);
        $this->assertSame(\FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStyle::FONT_SIZE, BeplyToolProvider::DOCUMENT_FONT_SIZE);
        $this->assertSame(\FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStyle::TITLE_FONT_SIZE, BeplyToolProvider::DOCUMENT_TITLE_FONT_SIZE);

        $xml = (string) file_get_contents(dirname(__DIR__) . '/XMLView/EditBeplyPdfFormat.xml');
        preg_match_all('#<values title="[^"]+">([A-Za-z]+)</values>#', $xml, $types);
        $this->assertSame(BeplyToolProvider::DOCUMENT_TYPES, $types[1], 'tipos del formato en la UI');

        preg_match_all('/fieldname="([a-z_0-9]+)"/', (string) file_get_contents(dirname(__DIR__) . '/XMLView/BpsDatos.xml'), $fields);
        $this->assertSame(
            $fields[1],
            array_values(array_intersect(BeplyToolProvider::VISIBLE_FIELDS, $fields[1])),
            'mismos datos visibles que la pestaña'
        );
        $this->assertCount(count($fields[1]), BeplyToolProvider::VISIBLE_FIELDS);
    }

    public function testMutationsAreRejectedWithoutReview(): void
    {
        $actor = new class {
            public function nick(): string
            {
                return 'nadie';
            }
        };
        foreach ($this->templateTools() as $name => $tool) {
            if ($tool['policy']['executionMode'] === 'read_only') {
                continue;
            }
            $result = BeplyToolProvider::execute($name, [], $actor, ['allow_mutations' => false, 'reviewed' => false]);
            $this->assertSame(false, $result['success'], $name);
            $this->assertSame('beplypdf-tool-error-review-required', $result['error'], $name);
            $this->assertSame(false, $result['mutations_committed'], $name);
        }
        $unknown = BeplyToolProvider::execute('beplypdfstudio.nope', [], $actor, []);
        $this->assertSame(false, $unknown['ok'] ?? $unknown['success'] ?? null, 'tool desconocida');
    }

    public function testToolTextsExistInTheSixLanguages(): void
    {
        $reference = $this->translations('es_ES');
        $keys = array_values(array_filter(array_keys($reference), static fn(string $key): bool
            => str_starts_with($key, 'beplypdf-tool-') || str_starts_with($key, 'beplypdf-arg-')));
        $this->assertTrue(count($keys) >= 70, 'claves de tools');
        foreach (self::LANGUAGES as $lang) {
            $data = $this->translations($lang);
            foreach ($keys as $key) {
                $value = $data[$key] ?? '';
                $this->assertTrue(is_string($value) && trim($value) !== '' && $value !== $key, $lang . ': falta ' . $key);
            }
        }
        $this->assertTrue($this->translations('en_EN')['beplypdf-tool-error-forbidden'] !== $reference['beplypdf-tool-error-forbidden'], 'inglés traducido');
    }

    private function translations(string $lang): array
    {
        return (array) json_decode((string) file_get_contents(dirname(__DIR__) . '/Translation/' . $lang . '.json'), true);
    }

    private function assertTitles(array $properties, string $tool): void
    {
        foreach ($properties as $property => $schema) {
            $title = $schema['title'] ?? '';
            $this->assertTrue(is_string($title) && $title !== '' && !str_starts_with($title, 'beplypdf-'), $tool . '.' . $property . ' sin título');
            if (isset($schema['properties'])) {
                $this->assertSame(false, $schema['additionalProperties'] ?? null, $tool . '.' . $property . ' cerrado');
                $this->assertTitles($schema['properties'], $tool . '.' . $property);
            }
            if (isset($schema['items']['properties'])) {
                $this->assertTitles($schema['items']['properties'], $tool . '.' . $property . '[]');
            }
        }
    }
}
