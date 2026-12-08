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
 * La fusión de PDFs (documento base + anexos imprimibles o múltiples partes) con Ghostscript
 * ha fallado o ha producido una salida inválida.
 *
 * Se distingue de otros fallos de render a propósito: nunca se captura para degradar al PDF
 * base incompleto ni para cachearlo bajo la clave que incluye los anexos (fail-closed).
 */
class BeplyPdfMergeException extends \RuntimeException
{
}
