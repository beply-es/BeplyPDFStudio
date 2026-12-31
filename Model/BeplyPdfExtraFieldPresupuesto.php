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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Core\Tools;

class BeplyPdfExtraFieldPresupuesto extends ModelClass
{
    use ModelTrait;

    /** @var int|null */
    public $id;

    /** @var int|null */
    public $idpresupuesto;

    /** @var string */
    public $titulo;

    /** @var string */
    public $valor;

    /** @var int */
    public $pos_col;

    /** @var int */
    public $pos_fila;

    public function clear(): void
    {
        parent::clear();
        $this->id = null;
        $this->titulo = '';
        $this->valor = '';
        $this->pos_col = 1;
        $this->pos_fila = 1;
    }

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function tableName(): string
    {
        return 'datos_adicionales_presupuesto';
    }

    public function test(): bool
    {
        $this->titulo = trim((string) Tools::noHtml((string) ($this->titulo ?? '')));
        $this->valor = trim((string) Tools::noHtml((string) ($this->valor ?? '')));
        $this->pos_col = max(1, (int) ($this->pos_col ?? 1));
        $this->pos_fila = max(1, (int) ($this->pos_fila ?? 1));

        if ($this->titulo === '') {
            Tools::log()->warning('beplypdf-extra-field-title-required');
            return false;
        }

        return parent::test();
    }
}
