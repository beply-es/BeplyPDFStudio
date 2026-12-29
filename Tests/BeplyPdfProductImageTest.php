<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 */

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfProductImageService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\PdfEngine\BeplyPdfSampleDoc;
use PHPUnit\Framework\TestCase;

final class BeplyPdfProductImageTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    protected function tearDown(): void
    {
        BeplyPdfProductImageService::clearCache();
    }

    public function testConfigSupportsImagenLineColumnAndDimensions(): void
    {
        $this->assertTrue(in_array('imagen', BeplyPdfConfig::COLUMNAS, true));
        $this->assertSame(10, BeplyPdfConfig::defaultLineColumnWidth('imagen'));
        $this->assertSame(16, BeplyPdfProductImageService::clampDim(4));
        $this->assertSame(150, BeplyPdfProductImageService::clampDim(400));
        $this->assertSame(50, BeplyPdfProductImageService::clampDim(0));
    }

    public function testRenderImgHtmlRejectsUnsafeSchemesAndEscapesAttributes(): void
    {
        $this->assertSame('', BeplyPdfProductImageService::renderImgHtml(''));
        $this->assertSame('', BeplyPdfProductImageService::renderImgHtml('javascript:alert(1)'));
        $this->assertSame('', BeplyPdfProductImageService::renderImgHtml('https://evil.example/a.png'));

        $uri = 'data:image/png;base64,iVBORw0KGgo=" onload="evil()';
        $html = BeplyPdfProductImageService::renderImgHtml($uri, 64, 48);
        $this->assertStringContainsString('class="beply-pdf-prod-thumb"', $html);
        $this->assertStringContainsString('width="64" height="48"', $html);
        $this->assertStringNotContainsString('" onload="', $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function testFileToDataUriResizesPngAndRejectsNonImages(): void
    {
        $nonImage = new class {
            public function exists(): bool { return true; }
            public function isImage(): bool { return false; }
            public function getFullPath(): string { return __FILE__; }
        };
        $this->assertSame('', BeplyPdfProductImageService::fileToDataUri($nonImage));

        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            return;
        }

        $tmp = sys_get_temp_dir() . '/beplypdf_thumb_' . uniqid('', true) . '.png';
        $im = imagecreatetruecolor(300, 150);
        imagepng($im, $tmp);

        $file = new class($tmp) {
            public function __construct(private string $path) {}
            public function exists(): bool { return true; }
            public function isImage(): bool { return true; }
            public function getFullPath(): string { return $this->path; }
        };

        try {
            $uri = BeplyPdfProductImageService::fileToDataUri($file, 100);
            $this->assertStringContainsString('data:image/png;base64,', $uri);
            $raw = base64_decode(substr($uri, strlen('data:image/png;base64,')), true);
            $this->assertTrue(is_string($raw) && $raw !== '');
            $info = @getimagesizefromstring($raw);
            $this->assertTrue(is_array($info) && $info[0] === 100 && $info[1] === 50);
        } finally {
            @unlink($tmp);
        }
    }

    public function testPreloadLinesAndListCursorSupportProductsAndFamilies(): void
    {
        $uriProd = 'data:image/png;base64,AAAA';
        $uriFam = 'data:image/png;base64,BBBB';
        BeplyPdfProductImageService::seed('product:7', $uriProd);
        BeplyPdfProductImageService::seed('family:HERR', $uriFam);

        $lines = [
            (object) ['idproducto' => 7, 'referencia' => 'REF-7'],
            (object) ['idproducto' => 999, 'referencia' => 'NO-IMG'],
        ];
        $resLines = BeplyPdfProductImageService::preloadLines($lines, 50, 50, false);
        $this->assertSame($uriProd, $resLines[0] ?? '');
        $this->assertSame('', $resLines[1] ?? '');

        $resSample = BeplyPdfProductImageService::preloadLines($lines, 50, 50, true);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $resSample[0] ?? '');

        $families = [
            (object) ['codfamilia' => 'HERR', 'idattachedfile' => 11],
            (object) ['codfamilia' => 'VACIA', 'idattachedfile' => null],
        ];
        $resFam = BeplyPdfProductImageService::preloadListCursor($families, 'family', 36, 36);
        $this->assertSame($uriFam, $resFam[0] ?? '');
        $this->assertSame('', $resFam[1] ?? '');
    }

    public function testHtmlRenderServiceRendersImagenColumnAcrossAllDesigns(): void
    {
        if (!class_exists(\Twig\Environment::class) || !method_exists(\FacturaScripts\Core\Tools::class, 'lang')) {
            // En run-unit.php (sin Composer/Twig) comprobamos el contrato de genericTable()
            // y del servicio; la renderización completa con Twig se ejecuta con el core cargado.
            $svc = new BeplyHtmlRenderService();
            $ref = new \ReflectionMethod($svc, 'genericTable');
            $ref->setAccessible(true);
            $thumbHtml = BeplyPdfProductImageService::renderImgHtml('data:image/png;base64,AAAA', 36, 36, 'beply-pdf-list-thumb');
            [$cols, $rows] = $ref->invoke($svc, [
                'columns' => [
                    ['label' => 'Imagen', 'align' => 'center', 'width' => 10],
                    ['label' => 'Referencia', 'align' => 'left'],
                ],
                'rows' => [
                    [
                        ['align' => 'center', 'html' => true, 'value' => $thumbHtml],
                        ['align' => 'left', 'value' => 'TAL-18'],
                    ],
                ],
            ]);
            $this->assertCount(2, $cols);
            $this->assertTrue((bool) ($rows[0][0]['html'] ?? false));
            $this->assertStringContainsString('<img class="beply-pdf-list-thumb"', (string) ($rows[0][0]['value'] ?? ''));
            $this->assertFalse((bool) ($rows[0][1]['html'] ?? false));
            return;
        }

        $svc = new BeplyHtmlRenderService();
        $sample = new BeplyPdfSampleDoc(null, 'FacturaCliente');
        foreach (BeplyHtmlRenderService::HTML_DESIGNS as $design) {
            $cfg = new BeplyPdfConfig();
            $cfg->diseno = $design;
            $cfg->productImageWidth = 44;
            $cfg->productImageHeight = 36;
            $cfg->lineColumns = ['imagen', 'descripcion', 'cantidad', 'pvpunitario', 'pvptotal'];
            $cfg->lineColumnsAlign = ['center', 'left', 'right', 'right', 'right'];
            $cfg->lineColumnsType = ['text', 'text', 'number', 'money', 'money'];
            $cfg->lineColumnsWidth = [10, 46, 10, 17, 17];

            $html = $svc->buildHtml($cfg, $sample);
            $this->assertStringContainsString('class="beply-pdf-prod-thumb"', $html, $design . ': falta miniatura en líneas');
            $this->assertStringContainsString('width: 44px; height: 36px;', $html, $design . ': falta CSS de dimensiones');
            $this->assertStringContainsString('width="44" height="36"', $html, $design . ': faltan atributos de tamaño');
        }
    }

    public function testGenericTablePreservesHtmlThumbnails(): void
    {
        if (!class_exists(\Twig\Environment::class) || !method_exists(\FacturaScripts\Core\Tools::class, 'lang')) {
            $tpl = (string) file_get_contents(self::ROOT . '/Templates/html/generic-table.html.twig');
            $this->assertStringContainsString('.beply-pdf-list-thumb', $tpl);
            $this->assertStringContainsString('cell.html|default(false)', $tpl);
            return;
        }

        $svc = new BeplyHtmlRenderService();
        $cfg = new BeplyPdfConfig();
        $thumbHtml = BeplyPdfProductImageService::renderImgHtml('data:image/png;base64,AAAA', 36, 36, 'beply-pdf-list-thumb');
        $ref = new \ReflectionMethod($svc, 'buildGenericTableHtml');
        $ref->setAccessible(true);
        $html = (string) $ref->invoke($svc, $cfg, [
            'title' => 'Productos',
            'kind' => 'list',
            'columns' => [
                ['label' => 'Imagen', 'align' => 'center', 'width' => 10],
                ['label' => 'Referencia', 'align' => 'left'],
            ],
            'rows' => [
                [
                    ['align' => 'center', 'html' => true, 'value' => $thumbHtml],
                    ['align' => 'left', 'value' => 'TAL-18'],
                ],
            ],
        ]);
        $this->assertStringContainsString('<img class="beply-pdf-list-thumb"', $html);
        $this->assertStringContainsString('TAL-18', $html);
    }

    public function testXmlViewsExposeImageColumnAndDimensions(): void
    {
        $lineas = (string) file_get_contents(self::ROOT . '/XMLView/BpsLineas.xml');
        $this->assertStringContainsString('<values title="line-field-image">imagen</values>', $lineas);

        $avanzado = (string) file_get_contents(self::ROOT . '/XMLView/BpsAvanzado.xml');
        $this->assertStringContainsString('fieldname="product_image_width"', $avanzado);
        $this->assertStringContainsString('fieldname="product_image_height"', $avanzado);
    }
}
