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
use PHPUnit\Framework\TestCase;

final class BeplyPdfBrandingLogoServiceTest extends TestCase
{
    public function testUsesLoginLogoForLightPaperAndInverseLogoForDarkBands(): void
    {
        $path = $this->tenantConfig([
            'app_name' => 'Ofasty',
            'logo_login_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal.svg',
            'logo_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal-claro.svg',
        ]);

        $this->withTenantConfig($path, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertTrue($service->isWhiteLabel());
            $this->assertSame('Ofasty', $service->appName());
            $this->assertSame('https://cdn.beply.es/partner/ofasty/logo-horizontal.svg', $service->brandingLogoUrl(false));
            $this->assertSame('https://cdn.beply.es/partner/ofasty/logo-horizontal-claro.svg', $service->brandingLogoUrl(true));
        });
    }

    public function testSingleConfiguredLogoFallsBackInBothModes(): void
    {
        $onlyDark = $this->tenantConfig([
            'logo_url' => 'https://cdn.beply.es/partner/elequipoia/logo.jpg',
        ]);
        $this->withTenantConfig($onlyDark, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertTrue($service->isWhiteLabel());
            $this->assertSame('https://cdn.beply.es/partner/elequipoia/logo.jpg', $service->brandingLogoUrl(false));
            $this->assertSame('https://cdn.beply.es/partner/elequipoia/logo.jpg', $service->brandingLogoUrl(true));
        });

        $onlyLight = $this->tenantConfig([
            'logo_login_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal.svg',
        ]);
        $this->withTenantConfig($onlyLight, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertTrue($service->isWhiteLabel());
            $this->assertSame('https://cdn.beply.es/partner/ofasty/logo-horizontal.svg', $service->brandingLogoUrl(false));
            $this->assertSame('https://cdn.beply.es/partner/ofasty/logo-horizontal.svg', $service->brandingLogoUrl(true));
        });
    }

    public function testIgnoresGenericBeplyLogosAsTenantBranding(): void
    {
        $path = $this->tenantConfig([
            'app_name' => 'Beply',
            'logo_url' => 'https://cdn.beply.es/svg/logo-white.svg',
            'logo_login_url' => 'https://cdn.beply.es/svg/logo.svg',
        ]);

        $this->withTenantConfig($path, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertFalse($service->isWhiteLabel());
            $this->assertSame('', $service->brandingLogoUrl(false));
            $this->assertSame('', $service->brandingLogoUrl(true));
        });
    }

    public function testIsWhiteLabelTrueForCustomAppNameEvenWithoutLogos(): void
    {
        $path = $this->tenantConfig([
            'app_name' => 'Ofasty',
        ]);

        $this->withTenantConfig($path, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertTrue($service->isWhiteLabel());
            $this->assertSame('', $service->brandingLogoUrl(false));
            $this->assertSame('', $service->brandingLogoUrl(true));
        });
    }

    public function testIsWhiteLabelFalseWhenTenantConfigIsMissingOrEmpty(): void
    {
        $missing = sys_get_temp_dir() . '/bps-branding-missing-' . bin2hex(random_bytes(4)) . '.json';
        $this->withTenantConfig($missing, function (): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertFalse($service->isWhiteLabel());
            $this->assertSame('', $service->appName());
            $this->assertSame('', $service->brandingLogoUrl(false));
        }, false);
    }

    public function testDirectConfigReloadsWhenFileChangesInPlace(): void
    {
        $path = $this->tenantConfig([
            'app_name' => 'Beply',
        ]);

        $this->withTenantConfig($path, function () use ($path): void {
            $service = new BeplyPdfBrandingLogoService();
            $this->assertFalse($service->isWhiteLabel());
            $beforeSig = $service->brandingSignature();

            file_put_contents($path, json_encode([
                'branding' => [
                    'app_name' => 'Ofasty',
                    'logo_login_url' => 'https://cdn.beply.es/partner/ofasty/logo-horizontal.svg',
                ],
            ], JSON_PRETTY_PRINT));
            @touch($path, time() + 2);

            $this->assertTrue($service->isWhiteLabel());
            $this->assertSame('Ofasty', $service->appName());
            $this->assertTrue($beforeSig !== $service->brandingSignature(), 'brandingSignature must change when config changes');
        });
    }

    public function testRasterLogoPathConvertsCachedSvgToPng(): void
    {
        $url = 'https://cdn.beply.es/partner/ofasty/test-raster-' . bin2hex(random_bytes(4)) . '.svg';
        $base = FS_FOLDER . '/MyFiles/beplypdf';
        if (false === is_dir($base)) {
            mkdir($base, 0775, true);
        }
        $svgPath = $base . '/branding_logo_' . substr(sha1($url), 0, 16) . '.svg';
        $pngPath = $base . '/branding_logo_' . substr(sha1($url), 0, 16) . '.raster.png';
        file_put_contents(
            $svgPath,
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 60"><rect width="200" height="60" fill="#111111"/></svg>'
        );

        $path = $this->tenantConfig([
            'app_name' => 'Ofasty',
            'logo_login_url' => $url,
        ]);

        try {
            $this->withTenantConfig($path, function () use ($svgPath, $pngPath): void {
                $service = new BeplyPdfBrandingLogoService();
                $this->assertSame($svgPath, $service->logoPath(false));

                $raster = $service->rasterLogoPath(false);
                $hasTool = trim((string) @shell_exec('command -v rsvg-convert || command -v convert')) !== '';
                if ($hasTool) {
                    $this->assertSame($pngPath, $raster);
                    $this->assertTrue(is_file($pngPath) && @getimagesize($pngPath) !== false, 'rasterized PNG must be valid');
                }
            });
        } finally {
            @unlink($svgPath);
            @unlink($pngPath);
        }
    }

    /** @param array<string, string> $branding */
    private function tenantConfig(array $branding): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bps-branding-');
        file_put_contents($path, json_encode(['branding' => $branding], JSON_PRETTY_PRINT));
        return $path;
    }

    private function withTenantConfig(string $path, callable $fn, bool $unlink = true): void
    {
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
            if ($unlink) {
                @unlink($path);
            }
        }
    }
}
