<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfInconsistentDocumentException;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfLineAmounts;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfTaxSubtotals;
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
}
