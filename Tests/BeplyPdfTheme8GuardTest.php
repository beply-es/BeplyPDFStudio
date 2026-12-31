<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * Guardas del contrato visual de BeplyTheme 8 en las pantallas del plugin (no en las
 * plantillas de PDF, que pintan el documento y no la interfaz) y de compatibilidad con 2026.72.
 */

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use PHPUnit\Framework\TestCase;

final class BeplyPdfTheme8GuardTest extends TestCase
{
    private const SCREENS = ['View/BeplyPdfCards.html.twig', 'View/BeplyPdfPanel.html.twig', 'View/BeplyPdfExportDenied.html.twig'];

    public function testScreensUseNativeNoticesAndThemeButtons(): void
    {
        foreach (self::SCREENS as $file) {
            $src = $this->read($file);
            $this->assertFalse((bool) preg_match('/class="[^"]*\balert\b/', $src), "{$file}: aviso propio .alert");
            $this->assertFalse((bool) preg_match('/\bbtn-(success|warning|info|light)\b/', $src), "{$file}: botón fuera del contrato");
            $this->assertFalse((bool) preg_match('/\b(shadow(-sm|-lg)?|rounded(-\w+)?|bg-(success|secondary|primary))\b/', $src), "{$file}: sombra, radio o relleno");
            $this->assertFalse((bool) preg_match('/#[0-9a-fA-F]{3,6}\b/', $src), "{$file}: color literal");
            $this->assertFalse(strpos($src, '!important') !== false, "{$file}: !important");
            $this->assertFalse(strpos($src, '<style') !== false, "{$file}: <style> en línea");
        }
    }

    public function testGalleryFormsAreNeverNested(): void
    {
        $src = $this->read('View/BeplyPdfCards.html.twig');
        $depth = 0;
        preg_match_all('#<(/?)form\b#', $src, $m);
        foreach ($m[1] as $closing) {
            $depth += $closing === '/' ? -1 : 1;
            $this->assertTrue($depth <= 1, 'formulario anidado en la galería: el navegador envía el exterior');
        }
        $this->assertSame(0, $depth);
    }

    public function testGalleryAndPanelTextsAreTranslationKeys(): void
    {
        $es = json_decode($this->read('Translation/es_ES.json'), true);
        foreach (['View/BeplyPdfCards.html.twig', 'View/BeplyPdfPanel.html.twig'] as $file) {
            preg_match_all("#trans\\('([a-z0-9-]+)'\\)#", $this->read($file), $m);
            foreach ($m[1] as $key) {
                if (strpos($key, 'beplypdf-') === 0) {
                    $this->assertTrue(isset($es[$key]), "{$file}: falta la clave {$key}");
                }
            }
        }
        foreach (['legacy_standard', 'legacy_summary', 'legacy_boxes', 'legacy_framed', 'legacy_banner', 'corporate', 'azure', 'prisma', 'studio_quote', 'bordered'] as $design) {
            $this->assertTrue(isset($es['beplypdf-layout-' . $design]), "falta la descripción del diseño {$design}");
        }
        $this->assertFalse(strpos($this->read('Controller/AdminBeplyPdf.php'), 'Cabecera clásica') !== false, 'descripciones literales en el controlador');
    }

    public function testEditorButtonsDoNotUseTheRowHeaderThatTheCoreDiscards(): void
    {
        foreach (['Controller/EditBeplyPdfStyle.php', 'Controller/EditBeplyPdfFormat.php'] as $file) {
            $this->assertFalse(strpos($this->read($file), "'row' => 'header'") !== false, "{$file}: botón con row=header (el core lo descarta)");
            $this->assertFalse(strpos($this->read($file), "'color' => 'primary'") !== false, "{$file}: segundo primario junto a Guardar");
        }
    }

    public function testUseDesignChecksTheEditPermission(): void
    {
        $src = $this->read('Controller/AdminBeplyPdf.php');
        $action = substr($src, (int) strpos($src, 'private function useDesignAction'));
        $this->assertTrue(strpos($action, 'allowUpdate') !== false, 'use-design debe exigir permiso de edición');
    }

    public function testWidgetsDoNotRedeclareCoreHelpers(): void
    {
        // FacturaScripts 2026.72 declara BaseWidget::escapeHtml() protegido: redeclararlo privado es un fatal.
        foreach (glob(dirname(__DIR__) . '/Lib/Widget/*.php') ?: [] as $file) {
            $src = (string) file_get_contents($file);
            $this->assertFalse((bool) preg_match('/private function (escapeHtml|escapeAttr|inputHtml|onclickHtml)\(/', $src), basename($file) . ': redeclara un método del core');
        }
    }

    public function testTextareasDoNotEscapeTwice(): void
    {
        foreach (['Lib/AjaxForms/BeplyRichSalesLineDescriptionMod.php', 'Lib/AjaxForms/BeplyRichDocumentFooterObservationsMod.php', 'Lib/Widget/WidgetRichtextarea.php'] as $file) {
            $this->assertTrue(strpos($this->read($file), 'html_entity_decode(') !== false, "{$file}: el texto guardado ya viene escapado");
        }
        // mismo cálculo que los auxiliares: «27&quot;» guardado por el core se pinta «27&quot;» una sola vez
        $stored = 'Monitor IPS 27&quot; QHD';
        $out = htmlspecialchars(html_entity_decode($stored, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $this->assertSame('Monitor IPS 27&quot; QHD', $out);
    }

    private function read(string $relative): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
    }
}
