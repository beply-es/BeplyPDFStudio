<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

use FacturaScripts\Core\Tools;

/**
 * Importes derivados de una línea de documento que FacturaScripts no persiste.
 *
 * Sólo cambian la PRESENTACIÓN de la línea: la base imponible (`pvptotal`), las cuotas y el total
 * del documento siguen saliendo de la cabecera. Los DTO conservan el cálculo porcentual puro;
 * las líneas nativas consultan el tipo de impuesto y el método de cálculo activos en el Core,
 * sin modificarlos.
 */
class BeplyPdfLineAmounts
{
    public const TAX_METHOD_CLASSIC = 'classic';
    public const TAX_METHOD_PRICE_ADJUSTED = 'price-adjusted';

    /**
     * Precio unitario con impuestos; el tipo fijo usa el factor de Core, sin dividir entre100.
     * Es el precio "de venta al público" que un comprador B2C espera ver en su línea
     * (7,43 € al 21 % → 8,9903 → «8,99 €»). El descuento de línea no se aplica: igual que
     * `pvpunitario`, es el precio ANTES del descuento; el neto con descuento es `pvptotal`.
     */
    public static function unitPriceWithTaxes($line, ?string $taxMethod = null, ?bool $fixedPerUnit = null): float
    {
        $unit = self::number($line, 'pvpunitario');
        if (self::fixedPerUnit($line, $fixedPerUnit)) {
            return $unit + self::number($line, 'iva') + self::number($line, 'recargo');
        }
        if (self::isPriceAdjusted($line, $taxMethod)) {
            $unitWithVat = self::roundAmount($unit * (100.0 + self::number($line, 'iva')) / 100.0);
            $recargo = self::number($line, 'recargo');
            if ($recargo > 0.0) {
                return self::roundAmount($unitWithVat + self::roundAmount($unit * $recargo / 100.0));
            }
            return $unitWithVat;
        }
        return $unit * self::taxFactor($line);
    }

    public static function totalWithTaxes($line, ?string $taxMethod = null, ?bool $fixedPerUnit = null): float
    {
        if (!is_object($line)) {
            return 0.0;
        }
        if (self::fixedPerUnit($line, $fixedPerUnit)) {
            return self::number($line, 'pvptotal')
                + self::number($line, 'cantidad') * (self::number($line, 'iva') + self::number($line, 'recargo'));
        }
        if (
            self::isPriceAdjusted($line, $taxMethod)
            && self::hasNumericField($line, 'cantidad')
            && self::hasNumericField($line, 'pvpunitario')
        ) {
            $pvpTotal = self::number($line, 'pvptotal');
            if ($pvpTotal == 0.0) {
                return 0.0;
            }
            $unitWithVat = self::roundAmount(
                self::number($line, 'pvpunitario') * (100.0 + self::number($line, 'iva')) / 100.0
            );
            $pvpTotalConIva = self::number($line, 'cantidad')
                * $unitWithVat
                * (100.0 - self::number($line, 'dtopor')) / 100.0
                * (100.0 - self::number($line, 'dtopor2')) / 100.0;
            $totalWithVat = self::roundAmount($pvpTotalConIva);
            $recargo = self::number($line, 'recargo');
            if ($recargo > 0.0) {
                return self::roundAmount($totalWithVat + self::roundAmount($pvpTotal * $recargo / 100.0));
            }
            return $totalWithVat;
        }
        return self::number($line, 'pvptotal') * self::taxFactor($line);
    }

    /** Impuesto de valor fijo en un core que lo aplica como importe por unidad (2026.72+). */
    private static function fixedPerUnit($line, ?bool $fixedPerUnit = null): bool
    {
        return empty($line->suplido) && BeplyPdfTaxSubtotals::isFixedLine($line)
            && ($fixedPerUnit ?? BeplyPdfTaxSubtotals::fixedTaxIsPerUnit());
    }

    /** Modo «Ajustado a precio con impuestos» de Core 2026.8+ (Calculator::accumulate). */
    private static function isPriceAdjusted($line, ?string $taxMethod = null): bool
    {
        if (!is_object($line) || !empty($line->suplido)) {
            return false;
        }
        if (self::number($line, 'iva') <= 0.0 || BeplyPdfTaxSubtotals::isFixedLine($line)) {
            return false;
        }
        $effectiveMethod = ($taxMethod !== null && $taxMethod !== '')
            ? $taxMethod
            : self::taxCalculationMethod();
        return $effectiveMethod === self::TAX_METHOD_PRICE_ADJUSTED;
    }

    private static function taxCalculationMethod(): string
    {
        if (class_exists(Tools::class) && method_exists(Tools::class, 'settings')) {
            $method = Tools::settings('default', 'taxcalculationmethod', self::TAX_METHOD_CLASSIC);
            if (is_string($method) && $method !== '') {
                return $method;
            }
        }
        return self::TAX_METHOD_CLASSIC;
    }

    private static function roundAmount(float $value): float
    {
        if (class_exists(Tools::class) && method_exists(Tools::class, 'round')) {
            return (float) Tools::round($value);
        }
        return round($value, 2);
    }

    private static function taxFactor($line): float
    {
        // Core excludes supplied amounts even when legacy tax fields remain populated.
        if (!empty($line->suplido)) {
            return 1.0;
        }
        $divisor = BeplyPdfTaxSubtotals::isFixedLine($line) ? 1.0 : 100.0;
        return 1.0 + self::number($line, 'iva') / $divisor + self::number($line, 'recargo') / $divisor;
    }

    private static function hasNumericField($line, string $key): bool
    {
        return is_object($line) && isset($line->{$key}) && is_numeric($line->{$key});
    }

    private static function number($line, string $key): float
    {
        if (!self::hasNumericField($line, $key)) {
            return 0.0;
        }

        return (float) $line->{$key};
    }
}
