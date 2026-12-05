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
 * El cifrado con contraseña del PDF ha fallado o no ha producido un PDF cifrado válido.
 *
 * Se distingue de cualquier otro fallo de render a propósito: nunca se captura para
 * degradar al motor sin cifrado ni para devolver o cachear bytes en claro (fail-closed).
 */
class BeplyPdfEncryptionException extends \RuntimeException
{
}
