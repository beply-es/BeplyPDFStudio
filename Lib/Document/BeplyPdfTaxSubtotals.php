<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Model\Base\BusinessDocument;
use FacturaScripts\Core\Model\Base\BusinessDocumentLine;
use FacturaScripts\Core\DataSrc\Impuestos;
use FacturaScripts\Core\Model\Impuesto;
use FacturaScripts\Core\Tools;

/** Read the same tax groups used by Core totals and accounting, including mods. */
class BeplyPdfTaxSubtotals
{
    public static function forDocument(
        $model,
        ?string &$resolvedTaxMethod = null,
        ?bool &$resolvedFixedPerUnit = null
    ): ?array {
        // Samples and generic payloads are not native business documents.
        if (!$model instanceof BusinessDocument) {
            return null;
        }

        $lines = $model->getLines();

        // Use persisted issuance breakdown if the document exposes one that matches its header.
        $issuance = self::issuanceBreakdown($model);
        if ($issuance !== null && self::matchesPersistedHeader($model, $issuance)) {
            $resolvedTaxMethod = self::resolveTaxCalculationMethod($model, $lines, null, $resolvedFixedPerUnit);
            return $issuance;
        }

        try {
            $subtotals = Calculator::getSubtotals($model, $lines);
        } catch (\Throwable $error) {
            // A failed fiscal calculation must not fall back to base * rate.
            throw new BeplyPdfInconsistentDocumentException(
                Tools::trans('beplypdf-tax-subtotals-unavailable'),
                0,
                $error
            );
        }

        return self::resolveConsistentSubtotals(
            $model,
            $lines,
            $subtotals,
            null,
            $resolvedTaxMethod,
            $resolvedFixedPerUnit
        );
    }

    /**
     * Resolve the effective tax calculation mode (`classic` vs `price-adjusted`) that reconciles
     * with the document's persisted header totals, so line columns and tax breakdown stay aligned
     * on historical reprints.
     *
     * @param mixed $model
     * @param array<int, object>|null $lines
     * @param string|null $preResolvedMethod
     * @param bool|null $resolvedFixedPerUnit Output parameter receiving resolved fixed-tax semantics
     */
    public static function resolveTaxCalculationMethod(
        $model,
        ?array $lines = null,
        ?string $preResolvedMethod = null,
        ?bool &$resolvedFixedPerUnit = null
    ): string {
        if ($preResolvedMethod !== null && $preResolvedMethod !== '') {
            if ($resolvedFixedPerUnit === null && is_object($model)) {
                $resolvedFixedPerUnit = self::resolveFixedTaxIsPerUnit($model, $lines);
            }
            return $preResolvedMethod;
        }

        $currentMode = self::currentTaxCalculationMethod();
        $currentFixedPerUnit = self::fixedTaxIsPerUnit();
        if (!is_object($model)) {
            $resolvedFixedPerUnit = $currentFixedPerUnit;
            return $currentMode;
        }

        if ($model instanceof BusinessDocument && self::issuanceBreakdown($model) === null) {
            $resolved = null;
            $resolvedFixed = null;
            self::forDocument($model, $resolved, $resolvedFixed);
            $resolvedFixedPerUnit = $resolvedFixed ?? $currentFixedPerUnit;
            return ($resolved !== null && $resolved !== '') ? $resolved : $currentMode;
        }

        $docLines = $lines;
        if ($docLines === null) {
            $docLines = method_exists($model, 'getLines') ? (array) $model->getLines() : [];
        }
        if ($docLines === [] || (!isset($model->totaliva) && !isset($model->total))) {
            $resolvedFixedPerUnit = $currentFixedPerUnit;
            return $currentMode;
        }

        $alternateMode = $currentMode === BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED
            ? BeplyPdfLineAmounts::TAX_METHOD_CLASSIC
            : BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED;

        $fixedOptions = self::hasFixedLines($docLines)
            ? [$currentFixedPerUnit, !$currentFixedPerUnit]
            : [$currentFixedPerUnit];

        foreach ($fixedOptions as $fixedOpt) {
            if (self::matchesPersistedHeader($model, self::computeSubtotalsForMode($model, $docLines, $currentMode, $fixedOpt))) {
                $resolvedFixedPerUnit = $fixedOpt;
                return $currentMode;
            }
            if (self::matchesPersistedHeader($model, self::computeSubtotalsForMode($model, $docLines, $alternateMode, $fixedOpt))) {
                $resolvedFixedPerUnit = $fixedOpt;
                return $alternateMode;
            }
        }

        $resolvedFixedPerUnit = $currentFixedPerUnit;
        return $currentMode;
    }

    /**
     * Resolve whether fixed-value taxes on this document were calculated per unit (Core >= 2026:
     * cantidad * valor) or per base (Core <= 2025: base * valor) by reconciling with the persisted header.
     *
     * @param mixed $model
     * @param array<int, object>|null $lines
     */
    public static function resolveFixedTaxIsPerUnit(
        $model,
        ?array $lines = null,
        ?bool $preResolved = null,
        ?bool $currentFixedPerUnit = null
    ): bool {
        if ($preResolved !== null) {
            return $preResolved;
        }

        $defaultPerUnit = $currentFixedPerUnit ?? self::fixedTaxIsPerUnit();
        if (!is_object($model)) {
            return $defaultPerUnit;
        }

        $docLines = $lines;
        if ($docLines === null) {
            $docLines = method_exists($model, 'getLines') ? (array) $model->getLines() : [];
        }
        if ($docLines === [] || !self::hasFixedLines($docLines) || (!isset($model->totaliva) && !isset($model->total))) {
            return $defaultPerUnit;
        }

        $currentMode = self::currentTaxCalculationMethod();
        $alternateMode = $currentMode === BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED
            ? BeplyPdfLineAmounts::TAX_METHOD_CLASSIC
            : BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED;

        foreach ([$defaultPerUnit, !$defaultPerUnit] as $fixedOpt) {
            if (self::matchesPersistedHeader($model, self::computeSubtotalsForMode($model, $docLines, $currentMode, $fixedOpt))) {
                return $fixedOpt;
            }
            if (self::matchesPersistedHeader($model, self::computeSubtotalsForMode($model, $docLines, $alternateMode, $fixedOpt))) {
                return $fixedOpt;
            }
        }

        return $defaultPerUnit;
    }

    /**
     * Validate that recalculated tax subtotals match the document's persisted header totals.
     *
     * When Core's active `taxcalculationmethod` (`classic` vs `price-adjusted`) or fixed-tax
     * semantics (Core <= 2025 per-base vs Core >= 2026 per-unit) changed after the document was
     * issued, re-evaluate using the alternate combinations so historical reprints keep a breakdown
     * whose groups sum to the persisted header. If no candidate reconciles with the persisted
     * header, fail closed instead of printing contradictory sums.
     *
     * @param object $model
     * @param array<int, object> $lines
     * @param array<string, mixed> $subtotals
     * @param null|callable(object, array, string): ?array $alternateCalculator
     * @param string|null $resolvedTaxMethod Output parameter receiving the matched calculation mode
     * @param bool|null $resolvedFixedPerUnit Output parameter receiving the matched fixed-tax semantics
     * @param bool|null $currentFixedPerUnit Optional override for running Core fixed-tax semantics (tests)
     * @return array<string, mixed>
     */
    public static function resolveConsistentSubtotals(
        object $model,
        array $lines,
        array $subtotals,
        ?callable $alternateCalculator = null,
        ?string &$resolvedTaxMethod = null,
        ?bool &$resolvedFixedPerUnit = null,
        ?bool $currentFixedPerUnit = null
    ): array {
        $currentMode = self::currentTaxCalculationMethod();
        $runningFixedPerUnit = $currentFixedPerUnit ?? self::fixedTaxIsPerUnit();

        if (self::matchesPersistedHeader($model, $subtotals)) {
            $resolvedTaxMethod = $currentMode;
            $resolvedFixedPerUnit = $runningFixedPerUnit;
            return $subtotals;
        }

        $alternateMode = $currentMode === BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED
            ? BeplyPdfLineAmounts::TAX_METHOD_CLASSIC
            : BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED;

        $candidates = [];
        if ($alternateCalculator !== null) {
            $candidates[] = [
                'mode' => $alternateMode,
                'fixedPerUnit' => $runningFixedPerUnit,
                'resolver' => static fn(): ?array => $alternateCalculator($model, $lines, $alternateMode),
            ];
        } elseif ($model instanceof BusinessDocument && method_exists(Tools::class, 'settingsSet')) {
            $candidates[] = [
                'mode' => $alternateMode,
                'fixedPerUnit' => $runningFixedPerUnit,
                'resolver' => static function () use ($model, $lines, $currentMode, $alternateMode): ?array {
                    Tools::settingsSet('default', 'taxcalculationmethod', $alternateMode);
                    try {
                        return Calculator::getSubtotals($model, $lines);
                    } finally {
                        Tools::settingsSet('default', 'taxcalculationmethod', $currentMode);
                    }
                },
            ];
        }

        $candidates[] = [
            'mode' => $alternateMode,
            'fixedPerUnit' => $runningFixedPerUnit,
            'resolver' => static fn(): array => self::computeSubtotalsForMode($model, $lines, $alternateMode, $runningFixedPerUnit),
        ];
        $candidates[] = [
            'mode' => $currentMode,
            'fixedPerUnit' => $runningFixedPerUnit,
            'resolver' => static fn(): array => self::computeSubtotalsForMode($model, $lines, $currentMode, $runningFixedPerUnit),
        ];

        if (self::hasFixedLines($lines)) {
            $alternateFixedPerUnit = !$runningFixedPerUnit;
            $candidates[] = [
                'mode' => $currentMode,
                'fixedPerUnit' => $alternateFixedPerUnit,
                'resolver' => static fn(): array => self::computeSubtotalsForMode($model, $lines, $currentMode, $alternateFixedPerUnit),
            ];
            $candidates[] = [
                'mode' => $alternateMode,
                'fixedPerUnit' => $alternateFixedPerUnit,
                'resolver' => static fn(): array => self::computeSubtotalsForMode($model, $lines, $alternateMode, $alternateFixedPerUnit),
            ];
        }

        foreach ($candidates as $entry) {
            try {
                $candidate = ($entry['resolver'])();
            } catch (\Throwable $error) {
                throw new BeplyPdfInconsistentDocumentException(
                    self::unavailableMessage(),
                    0,
                    $error
                );
            }
            if (is_array($candidate) && self::matchesPersistedHeader($model, $candidate)) {
                $resolvedTaxMethod = $entry['mode'];
                $resolvedFixedPerUnit = $entry['fixedPerUnit'];
                return $candidate;
            }
        }

        throw new BeplyPdfInconsistentDocumentException(
            self::unavailableMessage()
        );
    }

    /** @return array<string, mixed>|null */
    private static function issuanceBreakdown(object $model): ?array
    {
        if (method_exists($model, 'getTaxSubtotals')) {
            try {
                $breakdown = $model->getTaxSubtotals();
                if (is_array($breakdown) && isset($breakdown['iva']) && is_array($breakdown['iva'])) {
                    return $breakdown;
                }
            } catch (\Throwable $e) {
                return null;
            }
        }
        return null;
    }

    /** @param array<int, object> $lines */
    private static function hasFixedLines(array $lines): bool
    {
        foreach ($lines as $line) {
            if (is_object($line) && empty($line->suplido) && self::isFixedLine($line)) {
                return true;
            }
        }
        return false;
    }

    private static function unavailableMessage(): string
    {
        if (class_exists(Tools::class) && method_exists(Tools::class, 'trans')) {
            return Tools::trans('beplypdf-tax-subtotals-unavailable');
        }
        return 'beplypdf-tax-subtotals-unavailable';
    }

    /**
     * Check that recalculated subtotals agree with every numeric fiscal total persisted on the header.
     *
     * @param object $model
     * @param array<string, mixed> $subtotals
     */
    public static function matchesPersistedHeader(object $model, array $subtotals): bool
    {
        $decimals = self::decimals();
        $fields = ['neto', 'totaliva', 'totalrecargo', 'totalirpf', 'totalsuplidos', 'total'];
        foreach ($fields as $field) {
            if (!isset($model->{$field}) || !is_numeric($model->{$field})) {
                continue;
            }
            if (!array_key_exists($field, $subtotals) || !is_numeric($subtotals[$field])) {
                continue;
            }
            $expected = round((float) $model->{$field}, $decimals);
            $actual = round((float) $subtotals[$field], $decimals);
            if (abs($expected - $actual) > 0.00001) {
                return false;
            }
        }

        if (isset($subtotals['iva']) && is_array($subtotals['iva'])) {
            $sumNet = 0.0;
            $sumVat = 0.0;
            $sumSurcharge = 0.0;
            foreach ($subtotals['iva'] as $group) {
                if (!is_array($group)) {
                    continue;
                }
                $sumNet += (float) ($group['neto'] ?? 0.0);
                $sumVat += (float) ($group['totaliva'] ?? 0.0);
                $sumSurcharge += (float) ($group['totalrecargo'] ?? 0.0);
            }
            if (isset($model->neto) && is_numeric($model->neto)
                && abs(round((float) $model->neto, $decimals) - round($sumNet, $decimals)) > 0.00001) {
                return false;
            }
            if (isset($model->totaliva) && is_numeric($model->totaliva)
                && abs(round((float) $model->totaliva, $decimals) - round($sumVat, $decimals)) > 0.00001) {
                return false;
            }
            if (isset($model->totalrecargo) && is_numeric($model->totalrecargo)
                && abs(round((float) $model->totalrecargo, $decimals) - round($sumSurcharge, $decimals)) > 0.00001) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pure fallback computation of Core subtotals for `classic` or `price-adjusted` mode.
     *
     * @param object $model
     * @param array<int, object> $lines
     * @return array<string, mixed>
     */
    private static function computeSubtotalsForMode(
        object $model,
        array $lines,
        string $mode,
        ?bool $fixedPerUnit = null
    ): array {
        $decimals = self::decimals();
        $perUnit = $fixedPerUnit ?? self::fixedTaxIsPerUnit();
        $dtopor1 = isset($model->dtopor1) && is_numeric($model->dtopor1) ? (float) $model->dtopor1 : 0.0;
        $dtopor2 = isset($model->dtopor2) && is_numeric($model->dtopor2) ? (float) $model->dtopor2 : 0.0;
        $euDiscount = (100.0 - $dtopor1) / 100.0 * (100.0 - $dtopor2) / 100.0;

        $subtotals = [
            'irpf' => 0.0,
            'iva' => [],
            'neto' => 0.0,
            'netosindto' => 0.0,
            'totalirpf' => 0.0,
            'totaliva' => 0.0,
            'totalrecargo' => 0.0,
            'totalsuplidos' => 0.0,
            'total' => 0.0,
        ];

        foreach ($lines as $line) {
            if (!is_object($line)) {
                continue;
            }
            $lineNetRaw = isset($line->pvptotal) && is_numeric($line->pvptotal) ? (float) $line->pvptotal : 0.0;
            if ($lineNetRaw == 0.0) {
                continue;
            }
            $pvpTotal = $lineNetRaw * $euDiscount;
            if (!empty($line->suplido)) {
                $subtotals['totalsuplidos'] += $pvpTotal;
                continue;
            }

            $irpf = isset($line->irpf) && is_numeric($line->irpf) ? (float) $line->irpf : 0.0;
            $subtotals['irpf'] = max($irpf, $subtotals['irpf']);
            $subtotals['totalirpf'] += $pvpTotal * $irpf / 100.0;

            $iva = isset($line->iva) && is_numeric($line->iva) ? (float) $line->iva : 0.0;
            $recargo = isset($line->recargo) && is_numeric($line->recargo) ? (float) $line->recargo : 0.0;
            $ivaKey = $iva . '|' . $recargo;
            if (!array_key_exists($ivaKey, $subtotals['iva'])) {
                $subtotals['iva'][$ivaKey] = [
                    'codimpuesto' => (string) ($line->codimpuesto ?? ''),
                    'iva' => $iva,
                    'neto' => 0.0,
                    'netosindto' => 0.0,
                    'recargo' => $recargo,
                    'totaliva' => 0.0,
                    'totalrecargo' => 0.0,
                ];
            }

            $subtotals['iva'][$ivaKey]['neto'] += $pvpTotal;
            $subtotals['iva'][$ivaKey]['netosindto'] += $lineNetRaw;

            $isFixed = self::isFixedLine($line);
            if ($iva > 0.0) {
                if ($isFixed) {
                    $qty = isset($line->cantidad) && is_numeric($line->cantidad) ? (float) $line->cantidad : 0.0;
                    $subtotals['iva'][$ivaKey]['totaliva'] += $perUnit
                        ? $qty * $iva
                        : $pvpTotal * $iva;
                } elseif (
                    $mode === BeplyPdfLineAmounts::TAX_METHOD_PRICE_ADJUSTED
                    && isset($line->cantidad, $line->pvpunitario)
                    && is_numeric($line->cantidad)
                    && is_numeric($line->pvpunitario)
                ) {
                    $qty = (float) $line->cantidad;
                    $unitPrice = (float) $line->pvpunitario;
                    $lineDto1 = isset($line->dtopor) && is_numeric($line->dtopor) ? (float) $line->dtopor : 0.0;
                    $lineDto2 = isset($line->dtopor2) && is_numeric($line->dtopor2) ? (float) $line->dtopor2 : 0.0;
                    $unitWithVat = round($unitPrice * (100.0 + $iva) / 100.0, $decimals);
                    $lineGross = $qty * $unitWithVat * (100.0 - $lineDto1) / 100.0 * (100.0 - $lineDto2) / 100.0 * $euDiscount;
                    $subtotals['iva'][$ivaKey]['totaliva'] += round($lineGross, $decimals) - round($pvpTotal, $decimals);
                } else {
                    $subtotals['iva'][$ivaKey]['totaliva'] += $pvpTotal * $iva / 100.0;
                }
            }

            if ($recargo > 0.0) {
                if ($isFixed) {
                    $qty = isset($line->cantidad) && is_numeric($line->cantidad) ? (float) $line->cantidad : 0.0;
                    $subtotals['iva'][$ivaKey]['totalrecargo'] += $perUnit
                        ? $qty * $recargo
                        : $pvpTotal * $recargo;
                } else {
                    $subtotals['iva'][$ivaKey]['totalrecargo'] += $pvpTotal * $recargo / 100.0;
                }
            }
        }

        foreach ($subtotals['iva'] as $key => $value) {
            $subtotals['iva'][$key]['neto'] = round($value['neto'], $decimals);
            $subtotals['iva'][$key]['netosindto'] = round($value['netosindto'], $decimals);
            $subtotals['iva'][$key]['totaliva'] = round($value['totaliva'], $decimals);
            $subtotals['iva'][$key]['totalrecargo'] = round($value['totalrecargo'], $decimals);

            $subtotals['neto'] += $subtotals['iva'][$key]['neto'];
            $subtotals['netosindto'] += $subtotals['iva'][$key]['netosindto'];
            $subtotals['totaliva'] += $subtotals['iva'][$key]['totaliva'];
            $subtotals['totalrecargo'] += $subtotals['iva'][$key]['totalrecargo'];
        }

        $subtotals['neto'] = round($subtotals['neto'], $decimals);
        $subtotals['netosindto'] = round($subtotals['netosindto'], $decimals);
        $subtotals['totalirpf'] = round($subtotals['totalirpf'], $decimals);
        $subtotals['totaliva'] = round($subtotals['totaliva'], $decimals);
        $subtotals['totalrecargo'] = round($subtotals['totalrecargo'], $decimals);
        $subtotals['totalsuplidos'] = round($subtotals['totalsuplidos'], $decimals);
        $subtotals['total'] = round(
            $subtotals['neto'] + $subtotals['totalsuplidos'] + $subtotals['totaliva']
            + $subtotals['totalrecargo'] - $subtotals['totalirpf'],
            $decimals
        );

        return $subtotals;
    }

    private static function currentTaxCalculationMethod(): string
    {
        if (class_exists(Tools::class) && method_exists(Tools::class, 'settings')) {
            $method = Tools::settings('default', 'taxcalculationmethod', BeplyPdfLineAmounts::TAX_METHOD_CLASSIC);
            if (is_string($method) && $method !== '') {
                return $method;
            }
        }
        return BeplyPdfLineAmounts::TAX_METHOD_CLASSIC;
    }

    private static function decimals(): int
    {
        if (class_exists(Tools::class) && method_exists(Tools::class, 'decimals')) {
            return (int) Tools::decimals();
        }
        return defined('FS_NF0') ? (int) FS_NF0 : 2;
    }

    public static function rateKind(array $group, $model = null): string
    {
        try {
            $kinds = [];
            if ($model instanceof BusinessDocument) {
                foreach ($model->getLines() as $line) {
                    if (!$line->suplido && (float) $line->pvptotal != 0.0
                        && (float) $line->iva === (float) $group['iva']
                        && (float) $line->recargo === (float) $group['recargo']) {
                        $kinds[self::isFixedLine($line) ? 'fixed' : 'percentage'] = true;
                    }
                }
            }
            if (count($kinds) > 1) {
                // Core groups by IVA/RE values, including when their tax kinds differ.
                // Keep its amount; do not claim one rate for this combined group.
                return 'mixed';
            }
            if ($kinds !== []) {
                return array_key_first($kinds);
            }
            return Impuestos::get($group['codimpuesto'])->tipo === Impuesto::TYPE_FIXED_VALUE
                ? 'fixed' : 'percentage';
        } catch (\Throwable $error) {
            throw new BeplyPdfInconsistentDocumentException(Tools::trans('beplypdf-tax-subtotals-unavailable'), 0, $error);
        }
    }

    /**
     * Semántica del impuesto de valor fijo en el core: hasta 2025 es un multiplicador de la base
     * (base × valor); desde 2026.72 es un importe por unidad (cantidad × valor).
     */
    public static function fixedTaxIsPerUnit(): bool
    {
        if (!class_exists(\FacturaScripts\Core\Kernel::class) || !method_exists(\FacturaScripts\Core\Kernel::class, 'version')) {
            return false;
        }
        return version_compare((string) \FacturaScripts\Core\Kernel::version(), '2026', '>=');
    }

    public static function isFixedLine($line): bool
    {
        if (!is_object($line)) {
            return false;
        }
        if ($line instanceof BusinessDocumentLine || method_exists($line, 'getTax')) {
            try {
                $tax = $line->getTax();
                return is_object($tax) && ($tax->tipo ?? null) === Impuesto::TYPE_FIXED_VALUE;
            } catch (\Throwable $error) {
                throw new BeplyPdfInconsistentDocumentException(self::unavailableMessage(), 0, $error);
            }
        }
        return isset($line->tax_type) && $line->tax_type === Impuesto::TYPE_FIXED_VALUE;
    }

    public static function rateText(
        array $group,
        string $field,
        string $currency,
        $model = null,
        ?bool $fixedPerUnit = null
    ): string {
        $rate = (float) $group[$field];
        $kind = self::rateKind($group, $model);
        if ($kind === 'mixed') {
            return Tools::trans('beplypdf-mixed-tax-rates');
        }
        return $kind === 'fixed' ? self::fixedRateText($rate) : Tools::number($rate) . '%';
    }

    public static function lineRateText($line, string $field, ?bool $fixedPerUnit = null): string
    {
        if (!empty($line->suplido)) {
            return '';
        }
        $value = isset($line->{$field}) && is_numeric($line->{$field}) ? (float) $line->{$field} : 0.0;
        return $field !== 'irpf' && self::isFixedLine($line)
            ? self::fixedRateText($value) : Tools::number($value) . '%';
    }

    private static function fixedRateText(float $value): string
    {
        // A multiplier is not a currency amount. Core retains tax precision;
        // rounding 1.505 to 1.51 would contradict its quota on the same page.
        $serialization = ini_get('serialize_precision');
        if ($serialization === false || ($serialization !== '-1'
            && (!function_exists('ini_set') || ini_set('serialize_precision', '-1') === false))) {
            throw new BeplyPdfInconsistentDocumentException(Tools::trans('beplypdf-tax-subtotals-unavailable'));
        }
        try {
            // Encode this scalar synchronously and restore the caller's setting,
            // including when a non-finite value is rejected below.
            $literal = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        } finally {
            if ($serialization !== '-1' && ini_set('serialize_precision', $serialization) === false) {
                throw new BeplyPdfInconsistentDocumentException(Tools::trans('beplypdf-tax-subtotals-unavailable'));
            }
        }
        if (!is_string($literal)) {
            throw new BeplyPdfInconsistentDocumentException(Tools::trans('beplypdf-tax-subtotals-unavailable'));
        }
        $parts = explode('e', strtolower($literal));
        $fraction = explode('.', $parts[0], 2)[1] ?? '';
        $precision = strlen(rtrim($fraction, '0')) - (int) ($parts[1] ?? 0);
        return '× ' . Tools::number($value, max(Tools::decimals(), $precision));
    }

    /** Core supplies the unique rounded amount; only unambiguous base/rate metadata is projected. */
    public static function withholdingInfo($model): array
    {
        try {
            $base = 0.0;
            $rates = [];
            foreach ($model->getLines() as $line) {
                if (!$line->suplido && (float) $line->irpf != 0.0) {
                    $base += (float) $line->pvptotal * $model->getEUDiscount();
                    $rates[(string) (float) $line->irpf] = (float) $line->irpf;
                }
            }
            krsort($rates, SORT_NUMERIC);
            return [
                'base' => count($rates) === 1 ? Tools::round($base) : null,
                'rate' => count($rates) === 1 ? reset($rates) : null,
                'text' => implode(' / ', array_map(static fn(float $rate): string => Tools::number($rate) . '%', $rates)),
            ];
        } catch (\Throwable $error) {
            throw new BeplyPdfInconsistentDocumentException(Tools::trans('beplypdf-tax-subtotals-unavailable'), 0, $error);
        }
    }
}
