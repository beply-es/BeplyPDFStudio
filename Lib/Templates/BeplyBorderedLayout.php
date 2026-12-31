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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Templates;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfConfig;

/**
 * Recuadros: diseño moderno monocromo con cajas redondeadas, cabecera de aviso,
 * tabla de campos adicionales de documento y recuadro de firma opcional.
 */
class BeplyBorderedLayout extends BeplyLegacyStandardLayout
{
    public function key(): string
    {
        return 'bordered';
    }

    public function name(): string
    {
        return 'Recuadros';
    }

    public function reportLayout(): BeplyPdfReportLayout
    {
        return $this->compactReportLayout('bordered', 'boxes', 0.80, 0.75, 3.2);
    }

    public function defaultConfig(): BeplyPdfConfig
    {
        $c = $this->baseConfig();
        $this->legacyBase($c);
        $c->colorPrimary = '#111111';
        $c->colorSecondary = '#444444';
        $c->colorTertiary = '#D6D6D6';
        $c->colorText = '#111111';
        $c->fontFamily = 'dejavusans';
        $c->logoPosition = 'center';
        $c->logoSize = 220;
        $c->fontSize = 11;
        $c->titleFontSize = 17;
        $c->marginTop = 10;
        $c->marginRight = 13;
        $c->marginBottom = 16;
        $c->marginLeft = 13;
        $c->footerAlign = 'center';
        $c->footerFontSize = 10;
        $c->pageFooterAlign = 'center';
        $c->pageFooterFontSize = 8;
        $c->extraFieldsWidth = 40;
        $c->showSignatureBox = false;
        $c->signatureBoxText = '';
        $c->signatureBoxHeight = 22;
        $c->lineColumns = ['cantidad', 'descripcion', 'referencia', 'pvpunitario', 'pvptotal'];
        $c->lineColumnsAlign = ['left', 'left', 'left', 'right', 'right'];
        $c->lineColumnsType = ['number', 'text', 'text', 'money', 'money'];
        $c->lineColumnsWidth = [12, 46, 14, 14, 14];
        $c->lineColumnsLabel = ['', '', '', '', ''];
        return $c;
    }
}
