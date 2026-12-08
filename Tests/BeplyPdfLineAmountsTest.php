<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * Contrato del precio unitario con impuestos de una línea (columna `pvpunitarioiva`): sólo
 * presentación, derivado de `pvpunitario`, `iva` y `recargo`; nunca de la cabecera.
 */

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfLineAmounts;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfTaxSubtotals;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html\BeplyHtmlRenderService;
use PHPUnit\Framework\TestCase;

final class BeplyPdfLineAmountsTest extends TestCase
{
    public function testUnitPriceWithVatMatchesTheOsmosisInvoiceLine(): void
    {
        // FAC2026LYM36 (03-09-2026): 1 × 7,43 al 21 % → total 8,99. La línea pinta 8,9903 → «8,99 €».
        $line = (object) ['pvpunitario' => 7.43, 'iva' => 21.0, 'recargo' => 0.0, 'pvptotal' => 7.43];
        $this->assertEqualsWithDelta(8.9903, BeplyPdfLineAmounts::unitPriceWithTaxes($line), 0.00001);
        $this->assertSame('8.99', number_format(BeplyPdfLineAmounts::unitPriceWithTaxes($line), 2, '.', ''));
    }

    public function testAGrossPriceFixedByTheSellerRoundTripsThroughItsStoredNet(): void
    {
        // FAC2026ALI15: el vendedor fija 36,99 con IVA y FacturaScripts guarda el neto 30,570247933884.
        $line = (object) ['pvpunitario' => 30.570247933884, 'iva' => 21, 'recargo' => 0];
        $this->assertSame('36.99', number_format(BeplyPdfLineAmounts::unitPriceWithTaxes($line), 2, '.', ''));
    }

    public function testSurchargeIsAddedLikeTheLineTotalWithTaxesDoes(): void
    {
        $line = (object) ['pvpunitario' => 100.0, 'iva' => 21.0, 'recargo' => 5.2];
        $this->assertEqualsWithDelta(126.2, BeplyPdfLineAmounts::unitPriceWithTaxes($line), 0.00001);
    }

    public function testLineDiscountDoesNotChangeTheUnitPrice(): void
    {
        $withDiscount = (object) ['pvpunitario' => 10.0, 'iva' => 21.0, 'dtopor' => 50.0, 'pvptotal' => 5.0];
        $withoutDiscount = (object) ['pvpunitario' => 10.0, 'iva' => 21.0, 'dtopor' => 0.0, 'pvptotal' => 10.0];
        $this->assertEqualsWithDelta(BeplyPdfLineAmounts::unitPriceWithTaxes($withoutDiscount), BeplyPdfLineAmounts::unitPriceWithTaxes($withDiscount), 0.00001);
    }

    public function testMissingOrNonNumericFieldsCountAsZero(): void
    {
        $this->assertSame(0.0, BeplyPdfLineAmounts::unitPriceWithTaxes((object) []));
        $this->assertSame(0.0, BeplyPdfLineAmounts::unitPriceWithTaxes(null));
        $this->assertSame(0.0, BeplyPdfLineAmounts::unitPriceWithTaxes((object) ['pvpunitario' => 'abc', 'iva' => 21]));
        $this->assertEqualsWithDelta(7.43, BeplyPdfLineAmounts::unitPriceWithTaxes((object) ['pvpunitario' => '7.43', 'iva' => null]), 0.00001);
    }

    public function testSuppliedAmountsDoNotAcquireLegacyTaxes(): void
    {
        $line = (object) ['pvpunitario' => 2.5, 'pvptotal' => 5, 'iva' => 21, 'recargo' => 5.2, 'irpf' => 15, 'suplido' => true];
        $this->assertSame(2.5, BeplyPdfLineAmounts::unitPriceWithTaxes($line));
        $this->assertSame(5.0, BeplyPdfLineAmounts::totalWithTaxes($line));
    }

    public function testPriceAdjustedModeMatchesCore20268LineTotalForSmallUnitPrices(): void
    {
        // BEP-1512: 100 uds a 0,03 EUR con 21 % IVA -> classic: 3,63 EUR, price-adjusted: 4,00 EUR.
        $line = (object) [
            'cantidad' => 100.0,
            'pvpunitario' => 0.03,
            'dtopor' => 0.0,
            'dtopor2' => 0.0,
            'pvptotal' => 3.00,
            'iva' => 21.0,
            'recargo' => 0.0,
            'suplido' => false,
        ];

        $this->assertEqualsWithDelta(3.63, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);

        $previousMethod = Tools::settings('default', 'taxcalculationmethod', 'classic');
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', 'price-adjusted');
            $this->assertEqualsWithDelta(0.04, BeplyPdfLineAmounts::unitPriceWithTaxes($line), 0.00001);
            $this->assertEqualsWithDelta(4.00, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
        }
    }

    public function testPriceAdjustedModeAppliesLineDiscountsAndConfiguredDecimals(): void
    {
        $line = (object) [
            'cantidad' => 100.0,
            'pvpunitario' => 0.03,
            'dtopor' => 10.0,
            'dtopor2' => 5.0,
            'pvptotal' => 2.565,
            'iva' => 21.0,
            'recargo' => 0.0,
            'suplido' => false,
        ];

        $previousMethod = Tools::settings('default', 'taxcalculationmethod', 'classic');
        $previousDecimals = Tools::settings('default', 'decimals', 2);
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', 'price-adjusted');
            Tools::settingsSet('default', 'decimals', 2);
            // pvp_iva = round(0.03 * 1.21, 2) = 0.04 -> 100 * 0.04 * 0.90 * 0.95 = 3.42
            $this->assertEqualsWithDelta(3.42, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);

            Tools::settingsSet('default', 'decimals', 3);
            // pvp_iva = round(0.03 * 1.21, 3) = 0.036 -> 100 * 0.036 * 0.90 * 0.95 = 3.078
            $this->assertEqualsWithDelta(0.036, BeplyPdfLineAmounts::unitPriceWithTaxes($line), 0.00001);
            $this->assertEqualsWithDelta(3.078, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
            Tools::settingsSet('default', 'decimals', $previousDecimals);
        }
    }

    public function testPriceAdjustedModeHandlesEdgeCasesAndMatchesCoreCalculatorFormula(): void
    {
        $previousMethod = Tools::settings('default', 'taxcalculationmethod', 'classic');
        $previousDecimals = Tools::settings('default', 'decimals', 2);
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', 'price-adjusted');
            Tools::settingsSet('default', 'decimals', 2);

            // Negative quantity (rectificativa / abono)
            $creditLine = (object) [
                'cantidad' => -100.0,
                'pvpunitario' => 0.03,
                'dtopor' => 0.0,
                'dtopor2' => 0.0,
                'pvptotal' => -3.00,
                'iva' => 21.0,
                'recargo' => 0.0,
                'suplido' => false,
            ];
            $this->assertEqualsWithDelta(-4.00, BeplyPdfLineAmounts::totalWithTaxes($creditLine), 0.00001);

            // Surcharge: Core adds rounded surcharge on top of neto + adjusted VAT
            $surchargeLine = (object) [
                'cantidad' => 100.0,
                'pvpunitario' => 0.03,
                'dtopor' => 0.0,
                'dtopor2' => 0.0,
                'pvptotal' => 3.00,
                'iva' => 21.0,
                'recargo' => 5.2,
                'suplido' => false,
            ];
            // neto 3.00 + iva (4.00 - 3.00 = 1.00) + recargo round(3.00 * 5.2 / 100) = 0.16 => 4.16
            $this->assertEqualsWithDelta(4.16, BeplyPdfLineAmounts::totalWithTaxes($surchargeLine), 0.00001);

            // Zero VAT stays net
            $zeroVatLine = (object) [
                'cantidad' => 100.0,
                'pvpunitario' => 0.03,
                'pvptotal' => 3.00,
                'iva' => 0.0,
                'recargo' => 0.0,
                'suplido' => false,
            ];
            $this->assertEqualsWithDelta(3.00, BeplyPdfLineAmounts::totalWithTaxes($zeroVatLine), 0.00001);

            // Supplied amount never acquires VAT in price-adjusted mode
            $suppliedLine = (object) [
                'cantidad' => 100.0,
                'pvpunitario' => 0.03,
                'pvptotal' => 3.00,
                'iva' => 21.0,
                'recargo' => 5.2,
                'suplido' => true,
            ];
            $this->assertEqualsWithDelta(0.03, BeplyPdfLineAmounts::unitPriceWithTaxes($suppliedLine), 0.00001);
            $this->assertEqualsWithDelta(3.00, BeplyPdfLineAmounts::totalWithTaxes($suppliedLine), 0.00001);

            // Zero pvptotal returns 0.0 like Core::accumulate()
            $zeroTotalLine = (object) [
                'cantidad' => 100.0,
                'pvpunitario' => 0.03,
                'dtopor' => 100.0,
                'pvptotal' => 0.0,
                'iva' => 21.0,
                'recargo' => 0.0,
                'suplido' => false,
            ];
            $this->assertSame(0.0, BeplyPdfLineAmounts::totalWithTaxes($zeroTotalLine));

            // Matrix parity check against Core 2026.8 Calculator::accumulate() + getSubtotals()
            $cases = [
                [100.0, 0.03, 0.0, 0.0, 21.0, 0.0],
                [100.0, 0.03, 10.0, 5.0, 21.0, 0.0],
                [3.0, 30.570247933884, 0.0, 0.0, 21.0, 0.0],
                [7.0, 1.234, 15.0, 0.0, 10.0, 1.4],
                [-50.0, 0.03, 20.0, 0.0, 21.0, 5.2],
            ];
            foreach ($cases as [$qty, $unit, $dto1, $dto2, $iva, $re]) {
                $pvptotal = $qty * $unit * (100.0 - $dto1) / 100.0 * (100.0 - $dto2) / 100.0;
                $line = (object) [
                    'cantidad' => $qty,
                    'pvpunitario' => $unit,
                    'dtopor' => $dto1,
                    'dtopor2' => $dto2,
                    'pvptotal' => $pvptotal,
                    'iva' => $iva,
                    'recargo' => $re,
                    'suplido' => false,
                ];
                // Exact Core\Lib\Calculator::accumulate() + getSubtotals() for a single line (no doc discount)
                $pvpIva = Tools::round($unit * (100.0 + $iva) / 100.0);
                $pvpTotalConIva = $qty * $pvpIva * (100.0 - $dto1) / 100.0 * (100.0 - $dto2) / 100.0;
                $coreNeto = Tools::round($pvptotal);
                $coreIva = Tools::round(Tools::round($pvpTotalConIva) - Tools::round($pvptotal));
                $coreRe = $re > 0.0 ? Tools::round($pvptotal * $re / 100.0) : 0.0;
                $coreTotal = Tools::round($coreNeto + $coreIva + $coreRe);

                $this->assertEqualsWithDelta($coreTotal, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);
            }
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
            Tools::settingsSet('default', 'decimals', $previousDecimals);
        }
    }

    public function testBep3115ClassicInvoiceReprintedUnderPriceAdjustedAlignsLineTotalIvaWithHeader(): void
    {
        $line = (object) [
            'cantidad' => 3.0,
            'pvpunitario' => 0.03,
            'dtopor' => 0.0,
            'dtopor2' => 0.0,
            'pvptotal' => 0.09,
            'codimpuesto' => 'IVA21',
            'iva' => 21.0,
            'recargo' => 0.0,
            'irpf' => 0.0,
            'suplido' => false,
            'descripcion' => 'Tornillo M3',
            'referencia' => 'TOR-M3',
        ];
        $model = (object) [
            'neto' => 0.09,
            'totaliva' => 0.02,
            'totalrecargo' => 0.0,
            'totalirpf' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.11,
            'dtopor1' => 0.0,
            'dtopor2' => 0.0,
            'coddivisa' => 'EUR',
        ];

        $previousMethod = Tools::settings('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_CLASSIC);
        try {
            Tools::settingsSet('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED);

            $this->assertEqualsWithDelta(0.12, BeplyPdfLineAmounts::totalWithTaxes($line), 0.00001);

            $resolvedMethod = BeplyPdfTaxSubtotals::resolveTaxCalculationMethod($model, [$line]);
            $this->assertSame(BeplyPdfLineAmounts::TAX_METHOD_CLASSIC, $resolvedMethod);
            $this->assertEqualsWithDelta(0.1089, BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod), 0.00001);
            $this->assertEqualsWithDelta(0.11, Tools::round(BeplyPdfLineAmounts::totalWithTaxes($line, $resolvedMethod)), 0.00001);

            if (method_exists(Tools::class, 'money')) {
                $service = new BeplyHtmlRenderService();
                $cfg = new BeplyPdfConfig();
                $cols = [
                    ['key' => 'totaliva', 'label' => 'Total', 'align' => 'right', 'width' => 100.0],
                ];
                $ref = new \ReflectionMethod(BeplyHtmlRenderService::class, 'linesData');
                $ref->setAccessible(true);
                $rendered = $ref->invoke($service, $cfg, $model, 'EUR', null, $cols, [$line], null);

                $this->assertSame(Tools::money(0.1089, 'EUR'), $rendered[0][0]['value']);
            }
        } finally {
            Tools::settingsSet('default', 'taxcalculationmethod', $previousMethod);
        }
    }
}
