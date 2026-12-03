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

final class BeplyPdfXmlTranslationTest extends TestCase
{
    public function testEverySpanishKeyHasReadableTextInEveryPluginLanguage(): void
    {
        $files = glob(dirname(__DIR__) . '/Translation/*.json') ?: [];
        $this->assertSame(25, count($files), 'Se esperan los 25 idiomas del plugin');
        $reference = json_decode(file_get_contents(dirname(__DIR__) . '/Translation/es_ES.json'), true);
        $this->assertTrue(is_array($reference) && count($reference) > 0, 'es_ES debe ser JSON válido y no vacío');
        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);
            $this->assertTrue(is_array($data), basename($file) . ': JSON inválido');
            foreach (array_keys($reference) as $key) {
                $value = $data[$key] ?? '';
                $this->assertTrue(is_string($value) && trim($value) !== '', basename($file) . ': falta texto para ' . $key);
                if (in_array($key, ['beplypdf-export-denied', 'beplypdf-return-document', 'beplypdf-mixed-tax-rates', 'beplypdf-tax-subtotals-unavailable'], true)) {
                    $this->assertTrue($value !== $key, basename($file) . ': texto sin traducir para ' . $key);
                }
            }
        }
    }

    public function testSettingsEntryIsCalledPdfTemplatesInEveryLanguage(): void
    {
        $expected = [
            'es_ES' => 'Plantillas PDF',
            'ca_ES' => 'Plantilles PDF',
            'va_ES' => 'Plantilles PDF',
            'gl_ES' => 'Modelos PDF',
            'eu_ES' => 'PDF txantiloiak',
            'en_EN' => 'PDF templates',
        ];
        foreach ($expected as $lang => $title) {
            $data = json_decode(file_get_contents(dirname(__DIR__) . '/Translation/' . $lang . '.json'), true);
            $this->assertSame($title, $data['beplypdf-studio'] ?? null, $lang . ': título de menú y página');
        }
        foreach (glob(dirname(__DIR__) . '/Translation/*.json') ?: [] as $file) {
            $text = file_get_contents($file);
            $this->assertFalse(
                stripos($text, 'Diseñador de plantillas') !== false || stripos($text, 'Template designer') !== false,
                basename($file) . ': queda el nombre antiguo «Diseñador de plantillas»'
            );
        }
        $controller = file_get_contents(dirname(__DIR__) . '/Controller/AdminBeplyPdf.php');
        $this->assertTrue(str_contains($controller, "\$data['title'] = 'beplypdf-studio';"), 'la página sigue usando la clave beplypdf-studio');
    }

    public function testSelectValuesUseTranslatableSlugs(): void
    {
        $translations = $this->translations();
        $selects = [
            'BpsLineas.xml' => ['fieldname', 'align', 'coltype'],
            'BpsLogo.xml' => ['logo_position'],
            'BpsTextos.xml' => ['footer_align', 'page_footer_align'],
            'BpsPagina.xml' => ['orientation'],
        ];

        foreach ($selects as $file => $fieldNames) {
            $xml = $this->loadXml($file);
            foreach ($fieldNames as $fieldName) {
                $widgets = $xml->xpath('//widget[@type="select"][@fieldname="' . $fieldName . '"]');
                $this->assertSame(1, count($widgets), "{$file}: select {$fieldName} debe existir una vez");

                $widget = $widgets[0];
                $this->assertSame('true', (string) $widget['translate'], "{$file}: {$fieldName} debe traducir sus values");

                foreach ($widget->values as $value) {
                    $slug = (string) $value['title'];
                    $this->assertTrue((bool) preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug), "{$file}: {$fieldName} usa slug inválido {$slug}");
                    $this->assertTrue(isset($translations['es'][$slug]), "{$file}: falta traducción ES para {$slug}");
                    $this->assertTrue(isset($translations['en'][$slug]), "{$file}: falta traducción EN para {$slug}");
                }
            }
        }
    }

    public function testLineEditorLabelsHaveTranslations(): void
    {
        $translations = $this->translations();
        foreach (['beplypdf-line-order', 'field', 'alignment', 'type', 'width', 'apply-customer-language'] as $slug) {
            $this->assertTrue(isset($translations['es'][$slug]), "falta traducción ES para {$slug}");
            $this->assertTrue(isset($translations['en'][$slug]), "falta traducción EN para {$slug}");
        }
    }

    public function testPluginTranslationsExistForAllCoreLanguages(): void
    {
        $required = [
            'apply-customer-language',
            'beplypdf-print-in-document',
            'beplypdf-grand-total',
            'beplypdf-quantity-short',
            'beplypdf-price-with-vat',
            'line-field-unit-price-vat',
            'beplypdf-total-units',
            'show-total-units',
            'beplypdf-draft-suffix',
            'beplypdf-draft-title-FacturaCliente',
            'beplypdf-draft-title-FacturaProveedor',
            'beplypdf-draft-title-PresupuestoCliente',
            'beplypdf-draft-title-PresupuestoProveedor',
            'beplypdf-draft-title-PedidoCliente',
            'beplypdf-draft-title-PedidoProveedor',
            'beplypdf-draft-title-AlbaranCliente',
            'beplypdf-draft-title-AlbaranProveedor',
        ];

        foreach ($this->coreLanguages() as $lang) {
            $file = dirname(__DIR__) . '/Translation/' . $lang . '.json';
            $this->assertTrue(is_file($file), "falta fichero Translation/{$lang}.json");
            $data = json_decode(file_get_contents($file), true);
            $this->assertTrue(is_array($data), "Translation/{$lang}.json debe ser JSON válido");
            foreach ($required as $slug) {
                $this->assertTrue(isset($data[$slug]), "falta traducción {$lang} para {$slug}");
                $this->assertTrue(trim((string) $data[$slug]) !== '', "traducción vacía {$lang} para {$slug}");
            }
        }
    }

    private function loadXml(string $file): \SimpleXMLElement
    {
        $path = dirname(__DIR__) . '/XMLView/' . $file;
        $xml = simplexml_load_file($path);
        $this->assertTrue($xml instanceof \SimpleXMLElement, "{$file} debe ser XML válido");
        return $xml;
    }

    private function translations(): array
    {
        $base = dirname(__DIR__) . '/Translation/';
        return [
            'es' => json_decode(file_get_contents($base . 'es_ES.json'), true),
            'en' => json_decode(file_get_contents($base . 'en_EN.json'), true),
        ];
    }

    /**
     * Idiomas exigidos: los de España e inglés siempre, y cualquier otro que el plugin ya traiga
     * (paridad). Un idioma nuevo del core (p. ej. nl_NL en 2026.72) no se exige: el contrato de
     * Beply no añade idiomas sin cliente.
     */
    private function coreLanguages(): array
    {
        $languages = ['ca_ES', 'en_EN', 'es_ES', 'eu_ES', 'gl_ES', 'va_ES'];
        foreach (glob(dirname(__DIR__) . '/Translation/*.json') ?: [] as $file) {
            $languages[] = basename($file, '.json');
        }
        $languages = array_values(array_unique($languages));
        sort($languages, SORT_STRING);
        return $languages;
    }
}
