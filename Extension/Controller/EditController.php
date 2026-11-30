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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Extension\Controller;

use Closure;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesController;
use FacturaScripts\Core\Lib\AjaxForms\SalesController;
use FacturaScripts\Core\Response;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfAttachmentPrint;

class EditController
{
    public function execPreviousAction(): Closure
    {
        return function ($action): bool {
            if ($action !== 'export'
                || (!$this instanceof SalesController && !$this instanceof PurchasesController)) {
                return true;
            }
            if (isset($this->permissions) && $this->permissions->allowExport === true) {
                return true;
            }

            $this->response()->setHttpCode(Response::HTTP_FORBIDDEN);
            $this->setTemplate('BeplyPdfExportDenied');
            return false;
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view): void {
            if (($this instanceof SalesController || $this instanceof PurchasesController)
                && $viewName === $this->getMainViewName()
                && (!isset($this->permissions) || $this->permissions->allowExport !== true)) {
                $view->settings['btnPrint'] = false;
            }
        };
    }

    public function addFileAction(): Closure
    {
        return function ($fileRelation, $request): void {
            BeplyPdfAttachmentPrint::applyForm($fileRelation, $request);
        };
    }

    public function editFileAction(): Closure
    {
        return $this->addFileAction();
    }
}
