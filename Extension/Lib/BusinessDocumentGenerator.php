<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 */

namespace FacturaScripts\Plugins\BeplyPDFStudio\Extension\Lib;

use Closure;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsService;

/**
 * Hereda los campos adicionales de documento en conversiones comerciales
 * (Presupuesto -> Pedido -> Albarán -> Factura).
 */
class BusinessDocumentGenerator
{
    public function generateBefore(): Closure
    {
        return function ($prototype, $lines, $quantity, $properties, $newDoc): void {
            if (!is_object($prototype) || !is_object($newDoc)) {
                return;
            }
            $proto = method_exists($prototype, 'modelClassName') ? (string) $prototype->modelClassName() : '';
            $dest = method_exists($newDoc, 'modelClassName') ? (string) $newDoc->modelClassName() : '';
            if (isset(BeplyPdfExtraFieldsService::DOCUMENT_MAP[$proto], BeplyPdfExtraFieldsService::DOCUMENT_MAP[$dest])) {
                BeplyPdfExtraFieldsService::setSkipSeedForClass($dest, true);
            }
        };
    }

    public function cloneLine(): Closure
    {
        return function ($prototype, $line, $cantidad, $newDoc, $newLine): bool {
            if (!is_object($prototype) || !is_object($newDoc)) {
                return true;
            }
            return BeplyPdfExtraFieldsService::copyBetweenDocuments($prototype, $newDoc);
        };
    }

    public function generateTrue(): Closure
    {
        return function (): void {
            BeplyPdfExtraFieldsService::resetSkipSeeds();
        };
    }

    public function generateFalse(): Closure
    {
        return function (): void {
            BeplyPdfExtraFieldsService::resetSkipSeeds();
        };
    }
}
