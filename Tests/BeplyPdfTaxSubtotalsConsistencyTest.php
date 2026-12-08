<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Core\Model\Impuesto;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfInconsistentDocumentException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfLineAmounts;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfTaxSubtotals;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use PHPUnit\Framework\TestCase;

final class BeplyPdfTaxSubtotalsConsistencyTest extends TestCase
{
    private static function line(
        float $cantidad,
        float $pvpunitario,
        float $iva,
        float $recargo = 0.0,
        float $irpf = 0.0,
        float $dtopor = 0.0,
        float $dtopor2 = 0.0
    ): object {
        $pvptotal = $cantidad * $pvpunitario * (100.0 - $dtopor) / 100.0 * (100.0 - $dtopor2) / 100.0;
        return (object) [
            'cantidad' => $cantidad,
            'pvpunitario' => $pvpunitario,
            'pvptotal' => $pvptotal,
            'dtopor' => $dtopor,
            'dtopor2' => $dtopor2,
            'codimpuesto' => 'IVA' . (int) $iva,
            'iva' => $iva,
            'recargo' => $recargo,
            'irpf' => $irpf,
            'suplido' => false,
        ];
    }

    private static function doc(
        float $neto,
        float $totaliva,
        float $total,
        float $dtopor1 = 0.0,
        float $dtopor2 = 0.0,
        float $totalrecargo = 0.0,
        float $totalirpf = 0.0,
        float $totalsuplidos = 0.0
    ): object {
        return (object) [
            'neto' => $neto,
            'totaliva' => $totaliva,
            'totalrecargo' => $totalrecargo,
            'totalirpf' => $totalirpf,
            'totalsuplidos' => $totalsuplidos,
            'total' => $total,
            'dtopor1' => $dtopor1,
            'dtopor2' => $dtopor2,
        ];
    }

    public function testReprintClassicDocumentUnderPriceAdjustedReconstructsClassicBreakdown(): void
    {
        // 3 x 0.03 EUR @ 21%: classic = 0.09 + 0.02 = 0.11; price-adjusted = 0.09 + 0.03 = 0.12
        $model = self::doc(0.09, 0.02, 0.11);
        $lines = [self::line(3, 0.03, 21.0)];
        $divergentSubtotals = [
            'iva' => [
                '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => 0.09, 'netosindto' => 0.09, 'totaliva' => 0.03, 'totalrecargo' => 0.0],
            ],
            'neto' => 0.09,
            'totaliva' => 0.03,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.12,
        ];

        $this->assertFalse(BeplyPdfTaxSubtotals::matchesPersistedHeader($model, $divergentSubtotals));

        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals($model, $lines, $divergentSubtotals);
        $this->assertSame(0.09, $resolved['neto']);
        $this->assertSame(0.02, $resolved['totaliva']);
        $this->assertSame(0.11, $resolved['total']);
        $this->assertSame(0.02, $resolved['iva']['21|0']['totaliva']);
        $this->assertTrue(BeplyPdfTaxSubtotals::matchesPersistedHeader($model, $resolved));
    }

    public function testReprintPriceAdjustedDocumentUnderClassicReconstructsPriceAdjustedBreakdown(): void
    {
        // Emitted in price-adjusted: 0.09 + 0.03 = 0.12; reprinted when Core is classic: 0.09 + 0.02 = 0.11
        $model = self::doc(0.09, 0.03, 0.12);
        $lines = [self::line(3, 0.03, 21.0)];
        $divergentSubtotals = [
            'iva' => [
                '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => 0.09, 'netosindto' => 0.09, 'totaliva' => 0.02, 'totalrecargo' => 0.0],
            ],
            'neto' => 0.09,
            'totaliva' => 0.02,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.11,
        ];

        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals($model, $lines, $divergentSubtotals);
        $this->assertSame(0.09, $resolved['neto']);
        $this->assertSame(0.03, $resolved['totaliva']);
        $this->assertSame(0.12, $resolved['total']);
        $this->assertSame(0.03, $resolved['iva']['21|0']['totaliva']);
    }

    public function testReprintWithHeaderDiscountsReconcilesCoherentBreakdown(): void
    {
        // 3 x 0.03 EUR @ 21% with 10% header discount:
        // classic: neto=0.08, iva=0.02, total=0.10
        // price-adjusted: unitWithVat=0.04, gross=round(3*0.04*0.9,2)=0.11, neto=0.08, iva=0.03, total=0.11
        $model = self::doc(0.08, 0.02, 0.10, 10.0, 0.0);
        $lines = [self::line(3, 0.03, 21.0)];
        $divergent = [
            'iva' => [
                '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => 0.08, 'netosindto' => 0.09, 'totaliva' => 0.03, 'totalrecargo' => 0.0],
            ],
            'neto' => 0.08,
            'totaliva' => 0.03,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.11,
        ];

        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals($model, $lines, $divergent);
        $this->assertSame(0.08, $resolved['neto']);
        $this->assertSame(0.02, $resolved['totaliva']);
        $this->assertSame(0.10, $resolved['total']);
    }

    public function testReprintRectifyingInvoiceWithNegativeAmountsReconcilesCoherentBreakdown(): void
    {
        // Rectifying invoice (-3 x 0.03 EUR @ 21%):
        // classic: neto=-0.09, iva=-0.02, total=-0.11
        // price-adjusted: neto=-0.09, iva=-0.03, total=-0.12
        $model = self::doc(-0.09, -0.03, -0.12);
        $lines = [self::line(-3, 0.03, 21.0)];
        $divergentClassic = [
            'iva' => [
                '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => -0.09, 'netosindto' => -0.09, 'totaliva' => -0.02, 'totalrecargo' => 0.0],
            ],
            'neto' => -0.09,
            'totaliva' => -0.02,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => -0.11,
        ];

        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals($model, $lines, $divergentClassic);
        $this->assertSame(-0.09, $resolved['neto']);
        $this->assertSame(-0.03, $resolved['totaliva']);
        $this->assertSame(-0.12, $resolved['total']);
    }

    public function testUnreconcilableDivergenceFailsClosedWithInconsistentDocumentException(): void
    {
        // Header says totaliva = 0.99 which matches neither classic (0.02) nor price-adjusted (0.03).
        $model = self::doc(0.09, 0.99, 1.08);
        $lines = [self::line(3, 0.03, 21.0)];
        $divergent = [
            'iva' => [
                '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => 0.09, 'netosindto' => 0.09, 'totaliva' => 0.02, 'totalrecargo' => 0.0],
            ],
            'neto' => 0.09,
            'totaliva' => 0.02,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.11,
        ];

        $this->expectException(BeplyPdfInconsistentDocumentException::class);
        BeplyPdfTaxSubtotals::resolveConsistentSubtotals(
            $model,
            $lines,
            $divergent,
            static fn(object $doc, array $docLines, string $mode): array => $mode === BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED
                ? ['iva' => [], 'neto' => 0.09, 'totaliva' => 0.03, 'totalrecargo' => 0.0, 'totalirpf' => 0.0, 'totalsuplidos' => 0.0, 'total' => 0.12]
                : $divergent
        );
    }

    public function testBep3115ClassicInvoiceReprintedUnderPriceAdjustedAlignsLineTotalIvaColumnWithTaxBreakdown(): void
    {
        // BEP-3115: factura emitida en `classic` (3 x 0.03 EUR @ 21% = 0.09 + 0.02 = 0.11 EUR),
        // reimpresa tras cambiar el ajuste global a `price-adjusted` (que daria 0.12 EUR).
        $line = self::line(3, 0.03, 21.0);
        $line->descripcion = 'Tornillo M3';
        $line->referencia = 'TOR-M3';
        $lines = [$line];
        $model = self::doc(0.09, 0.02, 0.11);
        $model->coddivisa = 'EUR';

        $previousMethod = Tools::settings('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_CLASSIC);
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED);

            // Sin propagar el modo reconciliado, el modo global devolveria 0.12 EUR.
            $this->assertEqualsWithDelta(0.12, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);

            $divergentSubtotals = [
                'iva' => [
                    '21|0' => ['codimpuesto' => 'IVA21', 'iva' => 21.0, 'recargo' => 0.0, 'neto' => 0.09, 'netosindto' => 0.09, 'totaliva' => 0.03, 'totalrecargo' => 0.0],
                ],
                'neto' => 0.09,
                'totaliva' => 0.03,
                'totalrecargo' => 0.0,
                'totalirpf' => 0.0,
                'totalsuplidos' => 0.0,
                'total' => 0.12,
            ];

            $resolvedMethod = null;
            $resolvedSubtotals = BeplyPdfTaxSubtotals::resolveConsistentSubtotals(
                $model,
                $lines,
                $divergentSubtotals,
                null,
                $resolvedMethod
            );

            $this->assertSame(BeplyPdfLineAmounts::TAX_METHOD_CLASSIC, $resolvedMethod);
            $this->assertSame(0.11, $resolvedSubtotals['total']);
            $this->assertEqualsWithDelta(
                0.11,
                round(BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod), 2),
                0.00001
            );

            // Verificar BeplyHtmlRenderService::linesData() con la columna `totaliva`
            $service = new BeplyHtmlRenderService();
            $cfg = new BeplyPdfConfig();
            $cols = [
                ['key' => 'descripcion', 'label' => 'Descripcion', 'align' => 'left', 'width' => 60.0],
                ['key' => 'totaliva', 'label' => 'Total', 'align' => 'right', 'width' => 40.0],
            ];
            $ref = new \ReflectionMethod(BeplyHtmlRenderService::class, 'linesData');
            $ref->setAccessible(true);
            $renderedLines = $ref->invoke($service, $cfg, $model, 'EUR', null, $cols, $lines, null);

            $totalIvaCell = null;
            foreach ($renderedLines[0] as $cell) {
                if (($cell['key'] ?? '') === 'totaliva') {
                    $totalIvaCell = $cell['value'];
                    break;
                }
            }
            $this->assertSame(Tools::money(0.1089, 'EUR'), $totalIvaCell);
            $this->assertStringContainsString('0.11', str_replace(',', '.', (string) $totalIvaCell));
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
        }
    }

    public function testBep3115PriceAdjustedInvoiceReprintedUnderClassicAlignsLineTotalIvaColumnWithTaxBreakdown(): void
    {
        // Inverso: factura emitida en `price-adjusted` (3 x 0.03 EUR @ 21% = 0.09 + 0.03 = 0.12 EUR),
        // reimpresa cuando el ajuste global vuelve a `classic`.
        $line = self::line(3, 0.03, 21.0);
        $line->descripcion = 'Arandela M3';
        $line->referencia = 'ARA-M3';
        $lines = [$line];
        $model = self::doc(0.09, 0.03, 0.12);
        $model->coddivisa = 'EUR';

        $previousMethod = Tools::settings('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_CLASSIC);
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_CLASSIC);

            $resolvedMethod = BeplyPdfTaxSubtotals::resolveTaxCalculationMethod($model, $lines);
            $this->assertSame(BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED, $resolvedMethod);
            $this->assertEqualsWithDelta(0.12, BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod), 0.00001);

            $service = new BeplyHtmlRenderService();
            $cfg = new BeplyPdfConfig();
            $cols = [
                ['key' => 'totaliva', 'label' => 'Total', 'align' => 'right', 'width' => 100.0],
            ];
            $ref = new \ReflectionMethod(BeplyHtmlRenderService::class, 'linesData');
            $ref->setAccessible(true);
            $renderedLines = $ref->invoke($service, $cfg, $model, 'EUR', null, $cols, $lines, null);

            $this->assertSame(Tools::money(0.12, 'EUR'), $renderedLines[0][0]['value']);
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
        }
    }

    public function testBep3373HistoricalCore2025FixedTaxInvoiceReconcilesUnderCore2026AndPropagatesToLines(): void
    {
        // Factura histórica emitida bajo Core 2025: 2 uds x 10 €, impuesto fijo 0,50 -> base 20 €, cuota 10 €, total 30 €
        $line = self::line(2, 10.0, 0.50);
        $line->codimpuesto = 'FIJO050';
        $line->tax_type = Impuesto::TYPE_FIXED_VALUE;
        $line->descripcion = 'Artículo tasa fija';
        $line->referencia = 'FIJO-1';
        $lines = [$line];
        $model = self::doc(20.0, 10.0, 30.0);
        $model->coddivisa = 'EUR';

        // Core 2026 calcula por unidad (2 * 0.50 = 1.00 €, total 21.00 €), que diverge de la cabecera persistida (30.00 €).
        $core2026Subtotals = [
            'iva' => [
                '0.5|0' => [
                    'codimpuesto' => 'FIJO050',
                    'iva' => 0.50,
                    'recargo' => 0.0,
                    'neto' => 20.0,
                    'netosindto' => 20.0,
                    'totaliva' => 1.0,
                    'totalrecargo' => 0.0,
                ],
            ],
            'neto' => 20.0,
            'totaliva' => 1.0,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 21.0,
        ];

        $resolvedMethod = null;
        $resolvedFixedPerUnit = null;
        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals(
            $model,
            $lines,
            $core2026Subtotals,
            null,
            $resolvedMethod,
            $resolvedFixedPerUnit,
            true // simula Core >= 2026 en ejecución
        );

        $this->assertFalse($resolvedFixedPerUnit, 'Historical Core 2025 invoice must resolve per-base fixed tax semantics');
        $this->assertSame(20.0, $resolved['neto']);
        $this->assertSame(10.0, $resolved['totaliva']);
        $this->assertSame(30.0, $resolved['total']);
        $this->assertSame(10.0, $resolved['iva']['0.5|0']['totaliva']);

        // Columnas de línea propagan la semántica resuelta (por base: 10 * 1.5 = 15 € unit, 20 * 1.5 = 30 € total).
        $this->assertEqualsWithDelta(15.0, BeplyPdfLineAmounts::unitPriceWithTaxes($line, $resolvedMethod, $resolvedFixedPerUnit), 0.00001);
        $this->assertEqualsWithDelta(30.0, BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod, $resolvedFixedPerUnit), 0.00001);

        $service = new BeplyHtmlRenderService();
        $cfg = new BeplyPdfConfig();
        $cols = [
            ['key' => 'pvpunitarioiva', 'label' => 'PVP IVA', 'align' => 'right', 'width' => 50.0],
            ['key' => 'totaliva', 'label' => 'Total', 'align' => 'right', 'width' => 50.0],
        ];
        $ref = new \ReflectionMethod(BeplyHtmlRenderService::class, 'linesData');
        $ref->setAccessible(true);
        $rendered = $ref->invoke($service, $cfg, $model, 'EUR', null, $cols, $lines, null, null);
        $this->assertSame(Tools::money(15.0, 'EUR'), $rendered[0][0]['value']);
        $this->assertSame(Tools::money(30.0, 'EUR'), $rendered[0][1]['value']);
    }

    public function testBep3373NewCore2026FixedTaxInvoiceReconcilesPerUnitSemanticsAndPropagatesToLines(): void
    {
        // Factura nueva Core 2026: 2 uds x 10 €, impuesto fijo 0,50 -> base 20 €, cuota 1 €, total 21 €
        $line = self::line(2, 10.0, 0.50);
        $line->codimpuesto = 'FIJO050';
        $line->tax_type = Impuesto::TYPE_FIXED_VALUE;
        $line->descripcion = 'Artículo tasa fija 2026';
        $line->referencia = 'FIJO-2026';
        $lines = [$line];
        $model = self::doc(20.0, 1.0, 21.0);
        $model->coddivisa = 'EUR';

        // Incluso si el cálculo inicial usara semántica Core 2025 (cuota 10 €, total 30 €), reconcilia a Core 2026 (por unidad).
        $core2025Subtotals = [
            'iva' => [
                '0.5|0' => [
                    'codimpuesto' => 'FIJO050',
                    'iva' => 0.50,
                    'recargo' => 0.0,
                    'neto' => 20.0,
                    'netosindto' => 20.0,
                    'totaliva' => 10.0,
                    'totalrecargo' => 0.0,
                ],
            ],
            'neto' => 20.0,
            'totaliva' => 10.0,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 30.0,
        ];

        $resolvedMethod = null;
        $resolvedFixedPerUnit = null;
        $resolved = BeplyPdfTaxSubtotals::resolveConsistentSubtotals(
            $model,
            $lines,
            $core2025Subtotals,
            null,
            $resolvedMethod,
            $resolvedFixedPerUnit,
            false
        );

        $this->assertTrue($resolvedFixedPerUnit, 'Core 2026 invoice must resolve per-unit fixed tax semantics');
        $this->assertSame(20.0, $resolved['neto']);
        $this->assertSame(1.0, $resolved['totaliva']);
        $this->assertSame(21.0, $resolved['total']);
        $this->assertSame(1.0, $resolved['iva']['0.5|0']['totaliva']);

        // Columnas de línea propagan la semántica por unidad: 10 + 0.50 = 10.50 € unit, 20 + 2*0.50 = 21.00 € total.
        $this->assertEqualsWithDelta(10.5, BeplyPdfLineAmounts::unitPriceWithTaxes($line, $resolvedMethod, $resolvedFixedPerUnit), 0.00001);
        $this->assertEqualsWithDelta(21.0, BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod, $resolvedFixedPerUnit), 0.00001);

        $service = new BeplyHtmlRenderService();
        $cfg = new BeplyPdfConfig();
        $cols = [
            ['key' => 'pvpunitarioiva', 'label' => 'PVP IVA', 'align' => 'right', 'width' => 50.0],
            ['key' => 'totaliva', 'label' => 'Total', 'align' => 'right', 'width' => 50.0],
        ];
        $ref = new \ReflectionMethod(BeplyHtmlRenderService::class, 'linesData');
        $ref->setAccessible(true);
        $rendered = $ref->invoke($service, $cfg, $model, 'EUR', null, $cols, $lines, null, null);
        $this->assertSame(Tools::money(10.5, 'EUR'), $rendered[0][0]['value']);
        $this->assertSame(Tools::money(21.0, 'EUR'), $rendered[0][1]['value']);
    }
}
