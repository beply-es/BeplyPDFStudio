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
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document\BeplyPdfExtraFieldsService;

/**
 * Definición maestra de campos adicionales configurables para documentos PDF.
 */
class BeplyPdfExtraFieldMaster extends ModelClass
{
    use ModelTrait;

    /** @var int|null */
    public $id;

    /** @var string */
    public $titulo;

    /** @var string */
    public $valor_defecto;

    /** @var int */
    public $pos_col_defecto;

    /** @var int */
    public $pos_fila_defecto;

    public function clear(): void
    {
        parent::clear();
        $this->id = null;
        $this->titulo = '';
        $this->valor_defecto = '';
        $this->pos_col_defecto = 1;
        $this->pos_fila_defecto = 1;
    }

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function tableName(): string
    {
        return 'master_datos_adicionales';
    }

    public function test(): bool
    {
        $this->titulo = trim((string) Tools::noHtml((string) ($this->titulo ?? '')));
        $this->valor_defecto = trim((string) Tools::noHtml((string) ($this->valor_defecto ?? '')));
        $this->pos_col_defecto = max(1, (int) ($this->pos_col_defecto ?? 1));
        $this->pos_fila_defecto = max(1, (int) ($this->pos_fila_defecto ?? 1));

        if ($this->titulo === '') {
            Tools::log()->warning('beplypdf-extra-field-title-required');
            return false;
        }

        return parent::test();
    }

    public function save(): bool
    {
        $saved = parent::save();
        if ($saved) {
            BeplyPdfExtraFieldsService::clearCache();
        }
        return $saved;
    }

    public function delete(): bool
    {
        $deleted = parent::delete();
        if ($deleted) {
            BeplyPdfExtraFieldsService::clearCache();
        }
        return $deleted;
    }

    public function url(string $type = 'auto', string $list = 'AdminBeplyPdf?activetab=ListBeplyPdfExtraFieldMaster'): string
    {
        if ($type === 'list') {
            return 'AdminBeplyPdf?activetab=ListBeplyPdfExtraFieldMaster';
        }
        return parent::url($type, $list);
    }
}
