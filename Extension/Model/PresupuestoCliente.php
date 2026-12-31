<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 */

namespace FacturaScripts\Plugins\BeplyPDFStudio\Extension\Model;

use Closure;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsService;

class PresupuestoCliente
{
    public function onInsert(): Closure
    {
        return function (): void {
            BeplyPdfExtraFieldsService::seedDocumentFromMaster($this);
        };
    }
}
