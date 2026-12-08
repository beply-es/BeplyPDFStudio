<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

/**
 * Fail-closed exception thrown when a printable document attachment cannot be
 * read, validated, or rendered to PDF. Extends BeplyPdfMergeException so
 * PDFExport never degrades silently to the base PDF or caches an incomplete PDF.
 */
class BeplyPdfAttachmentRenderException extends BeplyPdfMergeException
{
}
