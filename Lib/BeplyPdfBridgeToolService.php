<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Model\Base\BusinessDocument;
use FacturaScripts\Core\Model\Base\SalesDocumentLine;
use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\AttachedFileRelation;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\User;

final class BeplyPdfBridgeToolService
{
    public static function execute(string $operation, string $permission, User $user, array $args): array
    {
        return match ($operation) {
            'product' => self::product($permission, $args),
            'observations' => self::observations($permission, $user, $args),
            'lines' => self::listLines($user, $args),
            'line' => self::updateLine($user, $args),
            'attachments' => self::listAttachments($user, $args),
            'attachment' => self::setAttachment($user, $args),
        };
    }

    public static function fingerprint(string $operation, User $user, array $args): string
    {
        if ($operation === 'product') {
            $product = self::loadProduct($args);
            return $product === null ? 'missing' : self::hash($product->toArray());
        }

        [$document] = self::loadDocument($user, $args, 'update', $operation === 'line');
        if ($document === null) {
            return 'missing';
        }

        $child = match ($operation) {
            'attachment' => self::loadAttachment($document, (int) ($args['relation_id'] ?? 0)),
            'line' => self::loadLine($document, (int) ($args['line_id'] ?? 0)),
            default => null,
        };
        return self::hash([
            $document->toArray(), $child?->toArray(),
            $child instanceof AttachedFileRelation ? BeplyPdfAttachmentPrint::printableFile($child)?->toArray() : null,
        ]);
    }

    public static function reviewTarget(string $operation, User $user, array $args): array
    {
        if ($operation === 'product') {
            $product = self::loadProduct($args);
            return $product === null ? [] : ['reference' => (string) $product->referencia];
        }

        [$document] = self::loadDocument($user, $args, 'update', $operation === 'line');
        if ($document === null) {
            return [];
        }
        $values = ['beplypdf-arg-document-code' => (string) $document->codigo];
        if ($operation === 'attachment') {
            $relation = self::loadAttachment($document, (int) ($args['relation_id'] ?? 0));
            $file = $relation === null ? null : BeplyPdfAttachmentPrint::printableFile($relation);
            if ($file !== null) {
                $values['file'] = (string) $file->filename;
            }
        }
        return $values;
    }

    private static function loadProduct(array $args): ?Producto
    {
        $id = $args['product_id'] ?? 0;
        $product = new Producto();
        return is_int($id) && $id > 0 && $product->loadFromCode($id) ? $product : null;
    }

    private static function product(string $permission, array $args): array
    {
        $product = self::loadProduct($args);
        if ($product === null) {
            return self::failure('product-not-found');
        }

        if ($permission === 'update') {
            if (!is_string($args['text'] ?? null) || trim($args['text']) === '') {
                return self::failure('invalid-config');
            }
            if (null !== ($error = self::saveText($product, 'descripcion', $args))) {
                return $error;
            }
        }
        return self::success([
            'product_id' => (int) $product->id(),
            'reference' => $product->referencia,
            'description' => (string) $product->descripcion,
        ], $permission === 'update');
    }

    private static function observations(string $permission, User $user, array $args): array
    {
        [$document, $error] = self::loadDocument($user, $args, $permission);
        if ($document === null) {
            return $error;
        }
        if ($permission === 'update') {
            if (!(bool) $document->editable) {
                return self::failure('document-locked');
            }
            if (null !== ($error = self::saveText($document, 'observaciones', $args))) {
                return $error;
            }
        }
        return self::success(self::documentData($document) + [
            'observations' => (string) $document->observaciones,
        ], $permission === 'update');
    }

    private static function loadLine(BusinessDocument $document, int $lineId): ?SalesDocumentLine
    {
        $class = self::lineClass($document);
        $line = new $class();
        return $lineId > 0 && $line->loadFromCode($lineId)
            && (int) $line->documentColumnValue() === (int) $document->id() ? $line : null;
    }

    private static function lineClass(BusinessDocument $document): string
    {
        return '\\FacturaScripts\\Dinamic\\Model\\Linea' . $document->modelClassName();
    }

    private static function listLines(User $user, array $args): array
    {
        [$document, $error] = self::loadDocument($user, $args, 'access', true);
        if ($document === null) {
            return $error;
        }

        $class = self::lineClass($document);
        $line = new $class();
        $where = [new DataBaseWhere($line->documentColumn(), $document->id())];
        $lines = $class::all($where, ['orden' => 'DESC', 'idlinea' => 'ASC'], self::offset($args), self::limit($args));
        return self::success(self::documentData($document) + [
            'total' => $class::count($where),
            'offset' => self::offset($args),
            'lines' => array_map(self::lineData(...), $lines),
        ]);
    }

    private static function updateLine(User $user, array $args): array
    {
        [$document, $error] = self::loadDocument($user, $args, 'update', true);
        if ($document === null) {
            return $error;
        }
        if (!(bool) $document->editable) {
            return self::failure('document-locked');
        }
        $line = self::loadLine($document, (int) ($args['line_id'] ?? 0));
        if ($line === null) {
            return self::failure('line-not-found');
        }
        if (null !== ($error = self::saveText($line, 'descripcion', $args))) {
            return $error;
        }
        return self::success(self::documentData($document) + ['line' => self::lineData($line)], true);
    }

    private static function lineData(SalesDocumentLine $line): array
    {
        return [
            'line_id' => (int) $line->id(),
            'reference' => $line->referencia,
            'description' => (string) $line->descripcion,
        ];
    }

    private static function attachmentWhere(BusinessDocument $document): array
    {
        $id = (int) $document->id();
        // Both links must refer to this document when both are populated. Older rows may
        // carry only modelid/modelcode, or use the commercial code alongside modelid.
        return [
            Where::eq('model', $document->modelClassName()),
            Where::sub([Where::eq('modelid', $id), Where::orIsNull('modelid'), Where::orEq('modelid', 0)]),
            Where::sub([
                Where::eq('modelcode', (string) $id),
                Where::orSub([
                    Where::eq('modelid', $id),
                    Where::sub([Where::isNull('modelcode'), Where::orEq('modelcode', ''), Where::orEq('modelcode', $document->codigo)]),
                ]),
            ]),
        ];
    }

    private static function loadAttachment(BusinessDocument $document, int $relationId): ?AttachedFileRelation
    {
        $relation = new AttachedFileRelation();
        return $relationId > 0 && $relation->loadWhere([
            Where::eq('id', $relationId),
            ...self::attachmentWhere($document),
        ]) ? $relation : null;
    }

    private static function listAttachments(User $user, array $args): array
    {
        [$document, $error] = self::loadDocument($user, $args, 'access');
        if ($document === null) {
            return $error;
        }

        $where = self::attachmentWhere($document);
        $attachments = AttachedFileRelation::all($where, ['creationdate' => 'DESC', 'id' => 'DESC'], self::offset($args), self::limit($args));
        return self::success(self::documentData($document) + [
            'total' => AttachedFileRelation::count($where),
            'offset' => self::offset($args),
            'attachments' => array_map(self::attachmentData(...), $attachments),
        ]);
    }

    private static function setAttachment(User $user, array $args): array
    {
        [$document, $error] = self::loadDocument($user, $args, 'update');
        if ($document === null) {
            return $error;
        }

        $relation = self::loadAttachment($document, (int) ($args['relation_id'] ?? 0));
        if ($relation === null) {
            return self::failure('attachment-not-found');
        }
        if (BeplyPdfAttachmentPrint::printableFile($relation) === null) {
            return self::failure('attachment-not-printable');
        }
        if (!is_bool($args['print'] ?? null)) {
            return self::failure('invalid-config');
        }

        $relation->beply_pdf_print = $args['print'];
        if (!self::save($relation)) {
            return self::failure('save-failed');
        }
        return self::success(self::documentData($document) + ['attachment' => self::attachmentData($relation)], true);
    }

    private static function attachmentData(AttachedFileRelation $relation): array
    {
        $file = BeplyPdfAttachmentPrint::printableFile($relation);
        return [
            'relation_id' => (int) $relation->id(),
            'file_id' => (int) $relation->idfile,
            'filename' => $file === null ? null : $file->filename,
            'printable' => $file !== null,
            'print' => (bool) $relation->beply_pdf_print,
        ];
    }

    private static function loadDocument(User $user, array $args, string $permission, bool $salesOnly = false): array
    {
        $type = $args['document_type'] ?? '';
        if (!is_string($type) || !BeplyPdfAttachmentPrint::supportsDocument($type) || ($salesOnly && !str_ends_with($type, 'Cliente'))) {
            return [null, self::failure('document-type')];
        }
        $page = 'Edit' . $type;
        if (!$user->can($page, 'access') || !$user->can($page, $permission)) {
            return [null, self::failure('bridge-forbidden')];
        }
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $type;
        $document = new $class();
        $id = $args['document_id'] ?? 0;
        if (!is_int($id) || $id < 1 || !$document->loadFromCode($id)
            || (!$user->admin && (int) $document->idempresa !== (int) BeplyToolProvider::company((string) $user->nick))
            || !BeplyPdfTemplateToolService::ownerCanSee($user, $page, $document)) {
            return [null, self::failure('document-not-found')];
        }
        return [$document, null];
    }

    private static function documentData(BusinessDocument $document): array
    {
        return [
            'document_type' => $document->modelClassName(),
            'document_id' => (int) $document->id(),
            'code' => $document->codigo,
            'editable' => (bool) $document->editable,
        ];
    }

    private static function saveText(ModelClass $model, string $field, array $args): ?array
    {
        $text = $args['text'] ?? null;
        if (!is_string($text) || mb_strlen($text) > BeplyToolProvider::BRIDGE_TEXT_LIMIT || str_contains($text, "\0")) {
            return self::failure('invalid-config');
        }
        $model->{$field} = $text;
        return self::save($model) ? null : self::failure('save-failed');
    }

    private static function save(ModelClass $model): bool
    {
        $db = new DataBase();
        if ($db->inTransaction()) {
            return $model->save();
        }
        if (!$db->beginTransaction()) {
            return false;
        }

        $committed = false;
        try {
            $committed = $model->save() && $db->commit();
            return $committed;
        } finally {
            if (!$committed) {
                $db->rollback();
            }
        }
    }

    private static function hash(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private static function limit(array $args): int
    {
        return max(1, min(20, (int) ($args['limit'] ?? 5)));
    }

    private static function offset(array $args): int
    {
        return max(0, (int) ($args['offset'] ?? 0));
    }

    private static function failure(string $error): array
    {
        $key = 'beplypdf-tool-error-' . $error;
        return ['success' => false, 'error' => $key, 'message' => BeplyToolProvider::t($key), 'mutations_committed' => false];
    }

    private static function success(array $data, bool $mutated = false): array
    {
        return ['success' => true, 'data' => $data, 'mutations_committed' => $mutated];
    }
}
