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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

/**
 * Edita una definición maestra de campo adicional para documentos PDF.
 */
class EditBeplyPdfExtraFieldMaster extends EditController
{
    public function getModelClassName(): string
    {
        return 'BeplyPdfExtraFieldMaster';
    }

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'beplypdf-extra-fields';
        $data['icon'] = 'fa-solid fa-table-cells';
        $data['showonmenu'] = false;
        return $data;
    }
}
