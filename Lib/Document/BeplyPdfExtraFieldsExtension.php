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

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

/**
 * Inyecta los campos adicionales del documento en el slot TOTALS_BEFORE para diseños que no los
 * renderizan de forma nativa junto al recuadro de firma (el diseño 'bordered' los pinta nativamente).
 *
 * Non-final para compatibilidad con proxies Dinamic de FacturaScripts 2026.8.
 */
class BeplyPdfExtraFieldsExtension implements BeplyPdfDocumentExtensionInterface
{
    /** @return BeplyPdfDocumentBlock[] */
    public function blocks(BeplyPdfDocumentContext $context): array
    {
        if ($context->generic !== null || $context->model === null) {
            return [];
        }

        // El diseño 'bordered' renderiza los campos adicionales y el recuadro de firma nativamente.
        if ($context->config->diseno === 'bordered') {
            return [];
        }

        $fields = BeplyPdfExtraFieldsService::fieldsForDocument($context->model);
        $grid = BeplyPdfExtraFieldsService::buildGrid($fields);
        if (!$grid['has_data']) {
            return [];
        }

        $html = BeplyPdfExtraFieldsService::renderGridHtml(
            $grid,
            $context->config->extraFieldsWidth,
            $context->config->colorPrimary
        );
        if ($html === '') {
            return [];
        }

        return [
            BeplyPdfDocumentBlock::html(
                BeplyPdfDocumentSlot::TOTALS_BEFORE,
                $html,
                '',
                80,
                'beplypdf-extra-fields'
            ),
        ];
    }
}
