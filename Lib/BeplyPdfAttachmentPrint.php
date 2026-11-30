<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Core\Model\AttachedFileRelation;
use FacturaScripts\Dinamic\Model\AttachedFile;

final class BeplyPdfAttachmentPrint
{
    public const DOCUMENT_TYPES = [
        'PresupuestoCliente', 'PedidoCliente', 'AlbaranCliente', 'FacturaCliente',
        'PresupuestoProveedor', 'PedidoProveedor', 'AlbaranProveedor', 'FacturaProveedor',
    ];

    public static function supportsDocument(string $type): bool
    {
        return in_array($type, self::DOCUMENT_TYPES, true);
    }

    public static function printableFile(AttachedFileRelation $relation): ?AttachedFile
    {
        try {
            $file = $relation->getFile();
            return $file->isPdf() || $file->isImage() ? $file : null;
        } catch (\TypeError) {
            // The core getter is typed as AttachedFile, even for a missing file.
            return null;
        }
    }

    public static function applyForm(AttachedFileRelation $relation, object $request): void
    {
        if (!self::supportsDocument((string) $relation->model)) {
            return;
        }

        $value = method_exists($request, 'input') ? $request->input('beply_pdf_print', null) : null;
        if ($value === null && isset($request->request) && method_exists($request->request, 'get')) {
            $value = $request->request->get('beply_pdf_print', null);
        }
        $relation->beply_pdf_print = self::printableFile($relation) !== null
            && in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }
}
