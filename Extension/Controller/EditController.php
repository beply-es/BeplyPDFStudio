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
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfAttachmentPrint;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsService;

class EditController
{
    public function createViews(): Closure
    {
        return function (): void {
            if (!$this instanceof SalesController || !method_exists($this, 'getModelClassName')) {
                return;
            }
            $modelClass = (string) $this->getModelClassName();
            if (!isset(BeplyPdfExtraFieldsService::DOCUMENT_MAP[$modelClass])) {
                return;
            }
            $docId = (int) $this->request->query('code', 0);
            if (!BeplyPdfExtraFieldsService::hasMasterFields()
                && !BeplyPdfExtraFieldsService::documentHasFields($modelClass, $docId)) {
                return;
            }
            $meta = BeplyPdfExtraFieldsService::DOCUMENT_MAP[$modelClass];
            $shortModel = substr((string) strrchr($meta['model'], '\\'), 1);
            $viewName = 'Edit' . $shortModel;
            $this->addEditListView($viewName, $shortModel, 'beplypdf-extra-fields', 'fa-solid fa-table-cells');
            $this->views[$viewName]->setInLine(true);
            $this->views[$viewName]->disableColumn($meta['fk']);
        };
    }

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

            if ($this instanceof SalesController && method_exists($this, 'getModelClassName')) {
                $modelClass = (string) $this->getModelClassName();
                if (isset(BeplyPdfExtraFieldsService::DOCUMENT_MAP[$modelClass])) {
                    $meta = BeplyPdfExtraFieldsService::DOCUMENT_MAP[$modelClass];
                    $shortModel = substr((string) strrchr($meta['model'], '\\'), 1);
                    if ($viewName === 'Edit' . $shortModel) {
                        $docId = (int) $this->getViewModelValue($this->getMainViewName(), $meta['fk']);
                        if ($docId > 0) {
                            $view->loadData('', [Where::eq($meta['fk'], $docId)], ['pos_fila' => 'ASC', 'pos_col' => 'ASC', 'id' => 'ASC']);
                        }
                    }
                }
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
