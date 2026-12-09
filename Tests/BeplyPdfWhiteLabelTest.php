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

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfBrandingLogoService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfDocumentCacheService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfLogoPathResolver;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfPreviewService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\OoxmlPackage;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\PdfEngine\Render\HeaderRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for white-label isolation across previews, PDF engines, metadata,
 * cache invalidation, gallery templates and translations.
 */
final class BeplyPdfWhiteLabelTest extends TestCase
{
    public function testPreviewBuildSvgNeverFallsBackToBeplyLogoInWhiteLabelMode(): void
    {
        $dinamicDir = FS_FOLDER . '/Dinamic/Assets/Images';
        if (false === is_dir($dinamicDir)) {
            mkdir($dinamicDir, 0775, true);
        }
        $mainFile = $dinamicDir . '/beplypdf_logo_main.png';
        $whiteFile = $dinamicDir . '/beplypdf_logo_white.png';
        $createdMain = false;
        $createdWhite = false;
        if (!is_file($mainFile)) {
            file_put_contents($mainFile, 'FAKE-BEPLY-MAIN-LOGO');
            $createdMain = true;
        }
        if (!is_file($whiteFile)) {
            file_put_contents($whiteFile, 'FAKE-BEPLY-WHITE-LOGO');
            $createdWhite = true;
        }

        $beplyMainB64 = base64_encode((string) file_get_contents($mainFile));
        $beplyWhiteB64 = base64_encode((string) file_get_contents($whiteFile));

        $resolver = new BeplyPdfLogoPathResolver(static fn(int $id): ?string => null);
        $preview = new BeplyPdfPreviewService($resolver);
        $buildSvg = new \ReflectionMethod($preview, 'buildSvg');
        $buildSvg->setAccessible(true);

        try {
            // 1. White-label without logo URL: ZERO Beply logo in light & dark designs
            $this->withBranding(['app_name' => 'Ofasty'], function () use ($preview, $buildSvg, $beplyMainB64, $beplyWhiteB64): void {
                foreach (['legacy_standard', 'corporate', 'legacy_banner', 'prisma'] as $design) {
                    $cfg = new BeplyPdfConfig();
                    $cfg->diseno = $design;
                    $svg = (string) $buildSvg->invoke($preview, $cfg, 'Club Brunch S.L.');
                    $this->assertFalse(strpos($svg, $beplyMainB64) !== false, "{$design}: leaked Beply main logo in white-label");
                    $this->assertFalse(strpos($svg, $beplyWhiteB64) !== false, "{$design}: leaked Beply white logo in white-label");
                    $this->assertFalse(strpos($svg, '<image ') !== false, "{$design}: should omit <image> when no logo exists in white-label");
                }
                $this->assertSame('', $preview->basePdfUrlForDesignKey('legacy_standard'));
            });

            // 2. White-label WITH cached partner SVGs: embeds partner dark SVG on light & partner light SVG on dark
            $lightUrl = 'https://cdn.beply.es/partner/ofasty/wl-light-' . bin2hex(random_bytes(4)) . '.svg';
            $darkUrl = 'https://cdn.beply.es/partner/ofasty/wl-dark-' . bin2hex(random_bytes(4)) . '.svg';
            $lightSvg = '<svg xmlns="http://www.w3.org/2000/svg"><text>OFASTY-DARK-ON-WHITE</text></svg>';
            $darkSvg = '<svg xmlns="http://www.w3.org/2000/svg"><text>OFASTY-WHITE-ON-DARK</text></svg>';
            $lightCache = $this->seedCachedLogo($lightUrl, $lightSvg);
            $darkCache = $this->seedCachedLogo($darkUrl, $darkSvg);
            try {
                $this->withBranding([
                    'app_name' => 'Ofasty',
                    'logo_login_url' => $lightUrl,
                    'logo_url' => $darkUrl,
                ], function () use ($preview, $buildSvg, $lightSvg, $darkSvg, $beplyMainB64, $beplyWhiteB64): void {
                    $cfgLight = new BeplyPdfConfig();
                    $cfgLight->diseno = 'legacy_standard';
                    $svgLight = (string) $buildSvg->invoke($preview, $cfgLight, 'Club Brunch S.L.');
                    $this->assertTrue(strpos($svgLight, base64_encode($lightSvg)) !== false, 'light design must embed logo_login_url');
                    $this->assertFalse(strpos($svgLight, $beplyMainB64) !== false, 'must not embed Beply main logo');

                    $cfgDark = new BeplyPdfConfig();
                    $cfgDark->diseno = 'corporate';
                    $svgDark = (string) $buildSvg->invoke($preview, $cfgDark, 'Club Brunch S.L.');
                    $this->assertTrue(strpos($svgDark, base64_encode($darkSvg)) !== false, 'dark design must embed logo_url');
                    $this->assertFalse(strpos($svgDark, $beplyWhiteB64) !== false, 'must not embed Beply white logo');
                });
            } finally {
                @unlink($lightCache);
                @unlink($darkCache);
            }

            // 3. Default Beply mode: still embeds Beply fallback logo unchanged
            $this->withBranding(['app_name' => 'Beply'], function () use ($preview, $buildSvg, $beplyMainB64, $beplyWhiteB64): void {
                $cfgLight = new BeplyPdfConfig();
                $cfgLight->diseno = 'legacy_standard';
                $svgLight = (string) $buildSvg->invoke($preview, $cfgLight, 'Mi Empresa');
                $this->assertTrue(strpos($svgLight, $beplyMainB64) !== false, 'default Beply must keep main fallback logo');

                $cfgDark = new BeplyPdfConfig();
                $cfgDark->diseno = 'corporate';
                $svgDark = (string) $buildSvg->invoke($preview, $cfgDark, 'Mi Empresa');
                $this->assertTrue(strpos($svgDark, $beplyWhiteB64) !== false, 'default Beply must keep white fallback logo');
            });
        } finally {
            if ($createdMain) {
                @unlink($mainFile);
            }
            if ($createdWhite) {
                @unlink($whiteFile);
            }
        }
    }

    public function testHtmlRenderServiceAndHeaderRendererNeverFallBackToBeplyLogoInWhiteLabel(): void
    {
        $dinamicDir = FS_FOLDER . '/Dinamic/Assets/Images';
        if (false === is_dir($dinamicDir)) {
            mkdir($dinamicDir, 0775, true);
        }
        $mainFile = $dinamicDir . '/beplypdf_logo_main.png';
        $whiteFile = $dinamicDir . '/beplypdf_logo_white.png';
        $createdMain = false;
        $createdWhite = false;
        if (!is_file($mainFile)) {
            file_put_contents($mainFile, 'FAKE-BEPLY-MAIN-LOGO');
            $createdMain = true;
        }
        if (!is_file($whiteFile)) {
            file_put_contents($whiteFile, 'FAKE-BEPLY-WHITE-LOGO');
            $createdWhite = true;
        }

        $htmlService = new BeplyHtmlRenderService();
        $htmlLogoPath = new \ReflectionMethod($htmlService, 'logoPath');
        $htmlLogoPath->setAccessible(true);
        $htmlLogoWhite = new \ReflectionMethod($htmlService, 'logoWhiteDataUri');
        $htmlLogoWhite->setAccessible(true);

        $header = new HeaderRenderer();
        $headerLogoPath = new \ReflectionMethod($header, 'logoPath');
        $headerLogoPath->setAccessible(true);

        $cfg = new BeplyPdfConfig();

        try {
            $this->withBranding(['app_name' => 'Ofasty'], function () use ($htmlService, $htmlLogoPath, $htmlLogoWhite, $header, $headerLogoPath, $cfg): void {
                $this->assertNull($htmlLogoPath->invoke($htmlService, $cfg), 'HTML renderer must return null logo in white-label without logo');
                $this->assertSame('', $htmlLogoWhite->invoke($htmlService, $cfg), 'HTML renderer must return empty white logo in white-label without logo');
                $this->assertNull($headerLogoPath->invoke($header, $cfg, false), 'HeaderRenderer must return null light logo in white-label without logo');
                $this->assertNull($headerLogoPath->invoke($header, $cfg, true), 'HeaderRenderer must return null dark logo in white-label without logo');
            });

            $this->withBranding(['app_name' => 'Beply'], function () use ($htmlService, $htmlLogoPath, $header, $headerLogoPath, $cfg, $mainFile, $whiteFile): void {
                $this->assertSame($mainFile, $htmlLogoPath->invoke($htmlService, $cfg), 'default Beply HTML renderer keeps main fallback');
                $this->assertSame($mainFile, $headerLogoPath->invoke($header, $cfg, false), 'default Beply HeaderRenderer keeps main fallback');
                $this->assertSame($whiteFile, $headerLogoPath->invoke($header, $cfg, true), 'default Beply HeaderRenderer keeps white fallback');
            });
        } finally {
            if ($createdMain) {
                @unlink($mainFile);
            }
            if ($createdWhite) {
                @unlink($whiteFile);
            }
        }
    }

    public function testOoxmlCorePropsRespectsWhiteLabelAppName(): void
    {
        $now = new \DateTimeImmutable('2026-12-08T12:00:00Z');

        $this->withBranding(['app_name' => 'Ofasty'], function () use ($now): void {
            $xml = OoxmlPackage::coreProps('Resumen', $now, '');
            $this->assertTrue(strpos($xml, '<dc:creator>Ofasty</dc:creator>') !== false);
            $this->assertFalse(strpos($xml, 'Beply') !== false);
        });

        $this->withBranding(['app_name' => 'Beply'], function () use ($now): void {
            $xml = OoxmlPackage::coreProps('Resumen', $now, '');
            $this->assertTrue(strpos($xml, '<dc:creator>Beply</dc:creator>') !== false);
        });
    }

    public function testDocumentCacheHashChangesWhenBrandingChanges(): void
    {
        $cache = new BeplyPdfDocumentCacheService();
        $cfg = new BeplyPdfConfig();
        $doc = new WhiteLabelCacheFakeDoc();

        $hashBeply = '';
        $hashOfastyNoLogo = '';
        $hashOfastyWithLogo = '';

        $this->withBranding(['app_name' => 'Beply'], function () use ($cache, $cfg, $doc, &$hashBeply): void {
            $hashBeply = $cache->debugHash($cfg, $doc);
        });

        $this->withBranding(['app_name' => 'Ofasty'], function () use ($cache, $cfg, $doc, &$hashOfastyNoLogo): void {
            $hashOfastyNoLogo = $cache->debugHash($cfg, $doc);
        });

        $this->withBranding([
            'app_name' => 'Ofasty',
            'logo_login_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal.svg',
            'logo_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal-claro.svg',
        ], function () use ($cache, $cfg, $doc, &$hashOfastyWithLogo): void {
            $hashOfastyWithLogo = $cache->debugHash($cfg, $doc);
        });

        $this->assertTrue($hashBeply !== '' && $hashOfastyNoLogo !== '' && $hashOfastyWithLogo !== '');
        $this->assertTrue($hashBeply !== $hashOfastyNoLogo, 'cache hash must differ between Beply and white-label');
        $this->assertTrue($hashOfastyNoLogo !== $hashOfastyWithLogo, 'cache hash must differ when branding logo URLs change');
    }

    public function testGalleryAndPanelNeverFallbackToStaticBeplyWebpInWhiteLabel(): void
    {
        $root = dirname(__DIR__);
        $cards = (string) file_get_contents($root . '/View/BeplyPdfCards.html.twig');
        $panel = (string) file_get_contents($root . '/View/BeplyPdfPanel.html.twig');
        $admin = (string) file_get_contents($root . '/Controller/AdminBeplyPdf.php');
        $editStyle = (string) file_get_contents($root . '/Controller/EditBeplyPdfStyle.php');
        $editFormat = (string) file_get_contents($root . '/Controller/EditBeplyPdfFormat.php');
        $pdfExport = (string) file_get_contents($root . '/Lib/Export/PDFExport.php');

        $this->assertTrue(strpos($cards, 'not (fsc.isWhiteLabel ?? false)') !== false, 'BeplyPdfCards must gate static webp fallback behind not isWhiteLabel');
        $this->assertTrue(strpos($panel, 'not (fsc.isWhiteLabel ?? false)') !== false, 'BeplyPdfPanel must gate static webp fallback behind not isWhiteLabel');
        $this->assertTrue(strpos($admin, 'urlForDesignKey(') !== false, 'AdminBeplyPdf must generate dynamic design previews in white-label');
        $this->assertTrue(strpos($admin, 'svgDataUriForDesignKey(') !== false, 'AdminBeplyPdf must have SVG fallback in white-label');
        $this->assertTrue(strpos($editStyle, 'isWhiteLabel') !== false, 'EditBeplyPdfStyle must expose isWhiteLabel');
        $this->assertTrue(strpos($editFormat, 'isWhiteLabel') !== false, 'EditBeplyPdfFormat must expose isWhiteLabel');
        $this->assertTrue(strpos($pdfExport, '$brandingService->isWhiteLabel()') !== false, 'PDFExport must suppress Beply logo fallback in white-label');
        $this->assertTrue(strpos($pdfExport, 'pdfCreatorName()') !== false, 'PDFExport must use white-label aware Creator metadata');
    }

    public function testFormatStyleTranslationsContainNoHardcodedBeplyBrand(): void
    {
        $keys = [
            'beplypdf-edit-format-style',
            'beplypdf-format-scope-help',
            'beplypdf-format-style-ready',
            'beplypdf-format-style-scope',
            'beplypdf-format-style-scope-help',
        ];
        foreach (glob(dirname(__DIR__) . '/Translation/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $this->assertTrue(is_array($data), basename($file));
            foreach ($keys as $key) {
                $val = (string) ($data[$key] ?? '');
                $this->assertFalse(stripos($val, 'beply') !== false, basename($file) . ":{$key} leaked Beply brand: {$val}");
            }
        }
    }

    private function seedCachedLogo(string $url, string $contents): string
    {
        $base = FS_FOLDER . '/MyFiles/beplypdf';
        if (false === is_dir($base)) {
            mkdir($base, 0775, true);
        }
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'png';
        $abs = $base . '/branding_logo_' . substr(sha1($url), 0, 16) . '.' . $ext;
        file_put_contents($abs, $contents);
        return $abs;
    }

    /** @param array<string, string> $branding */
    private function withBranding(array $branding, callable $fn): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bps-wl-');
        file_put_contents($path, json_encode(['branding' => $branding], JSON_PRETTY_PRINT));
        $prev = getenv('BEPLYPDFSTUDIO_TENANT_CONFIG_PATH');
        putenv('BEPLYPDFSTUDIO_TENANT_CONFIG_PATH=' . $path);
        BeplyPdfBrandingLogoService::resetCache();
        try {
            $fn();
        } finally {
            if ($prev === false) {
                putenv('BEPLYPDFSTUDIO_TENANT_CONFIG_PATH');
            } else {
                putenv('BEPLYPDFSTUDIO_TENANT_CONFIG_PATH=' . $prev);
            }
            BeplyPdfBrandingLogoService::resetCache();
            @unlink($path);
        }
    }
}

final class WhiteLabelCacheFakeDoc
{
    public int $idfactura = 42;
    public string $codigo = 'FAC-WL-42';
    public int $idempresa = 1;

    public function modelClassName(): string
    {
        return 'FacturaCliente';
    }

    public static function tableName(): string
    {
        return 'facturascli';
    }

    public static function primaryColumn(): string
    {
        return 'idfactura';
    }

    public function id(): int
    {
        return $this->idfactura;
    }

    public function getModelFields(): array
    {
        return ['idfactura', 'codigo', 'idempresa'];
    }

    public function getLines(): array
    {
        return [];
    }

    public function getReceipts(): array
    {
        return [];
    }

    public function getAttachedFiles(): array
    {
        return [];
    }
}
