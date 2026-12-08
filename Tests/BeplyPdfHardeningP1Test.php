<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 */

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyPdfTemplateToolService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ChatDocument/InMemoryDocumentStore.php';

/**
 * BEP-2671 P1 hardening unit tests:
 * - PDF-01: Core 2026.8 OwnerDataTrait parity + format company/type scope
 * - PDF-02: PDFExport explicit vs per-document auto-resolved format separation
 * - PDF-03: ChatDocument atomic version archive + document update with rollback
 */
final class BeplyPdfHardeningP1Test extends TestCase
{
    public function testPdf01OwnerCanSeeMatchesCore20268OwnerDataTrait(): void
    {
        $unassigned = new class {
            public ?string $nick = null;
            public ?string $codagente = null;

            public function hasColumn(string $name): bool
            {
                return in_array($name, ['nick', 'codagente'], true);
            }
        };

        // Core 2026.8 OwnerDataTrait denies unassigned documents (nick=null, codagente=null) under only-owner-data
        $this->assertFalse(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, 'operador', null, $unassigned),
            'only-owner-data must deny unassigned document when nick is null and codagente does not match'
        );

        // When only-owner-data is false, unassigned document is visible
        $this->assertTrue(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(false, 'operador', null, $unassigned),
            'without only-owner-data, document is visible'
        );

        // Matching codagente allows access even when nick is null or belongs to another user
        $byAgent = new class {
            public ?string $nick = null;
            public ?string $codagente = 'AG1';

            public function hasColumn(string $name): bool
            {
                return in_array($name, ['nick', 'codagente'], true);
            }
        };
        $this->assertTrue(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, 'operador', 'AG1', $byAgent),
            'matching codagente grants access even when nick is null'
        );
        $this->assertFalse(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, 'operador', 'AG2', $byAgent),
            'non-matching codagente denies access when nick is null'
        );

        // Matching nick grants access even when codagente differs
        $byNick = new class {
            public ?string $nick = 'operador';
            public ?string $codagente = 'AG2';

            public function hasColumn(string $name): bool
            {
                return in_array($name, ['nick', 'codagente'], true);
            }
        };
        $this->assertTrue(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, 'operador', 'AG1', $byNick),
            'matching nick grants access'
        );

        // Empty user nick/codagente never matches null columns
        $this->assertFalse(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, '', '', $unassigned),
            'empty user identity must not match null document ownership columns'
        );

        // Model without nick or codagente columns is allowed (Core 2026.8 OwnerDataTrait)
        $noOwnerCols = new class {
            public function hasColumn(string $name): bool
            {
                return false;
            }
        };
        $this->assertTrue(
            BeplyPdfTemplateToolService::ownerCanSeeForOwnerData(true, 'operador', null, $noOwnerCols),
            'model without ownership columns is allowed'
        );
    }

    public function testPdf01FormatAppliesToDocumentChecksTypeAndCompany(): void
    {
        $fmtSame = (object) ['tipodoc' => 'FacturaCliente', 'idempresa' => 1];
        $fmtOtherCompany = (object) ['tipodoc' => 'FacturaCliente', 'idempresa' => 2];
        $fmtOtherType = (object) ['tipodoc' => 'AlbaranCliente', 'idempresa' => 1];
        $fmtGlobal = (object) ['tipodoc' => null, 'idempresa' => null];
        $fmtAnyTypeCompany2 = (object) ['tipodoc' => '', 'idempresa' => 2];

        $this->assertTrue(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtSame, 'FacturaCliente', 1),
            'matching type and company must be accepted'
        );
        $this->assertFalse(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtOtherCompany, 'FacturaCliente', 1),
            'format from another company must be rejected'
        );
        $this->assertFalse(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtOtherType, 'FacturaCliente', 1),
            'format for another document type must be rejected'
        );
        $this->assertTrue(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtGlobal, 'FacturaCliente', 1),
            'global format (null type and null company) applies to any document'
        );
        $this->assertFalse(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtAnyTypeCompany2, 'FacturaCliente', 1),
            'any-type format scoped to company 2 must be rejected for company 1 document'
        );
        $this->assertFalse(
            BeplyPdfTemplateToolService::formatAppliesToDocument($fmtSame, 'FacturaCliente', null),
            'company-scoped format must be rejected when document company is unknown'
        );
    }

    public function testPdf03AtomicSaveRollsBackVersionOnUpdateFailureAndAllowsRetry(): void
    {
        $store = new \InMemoryDocumentStore();
        $service = new DocumentService($store);

        $specV1 = [
            'schema' => 'beply.document/v1',
            'title' => 'Propuesta v1',
            'blocks' => [['type' => 'paragraph', 'text' => 'Contenido inicial']],
        ];
        [$created, $errors] = $service->save('ana', 1, $specV1, 'document');
        $this->assertSame([], $errors, 'initial document creation must succeed');
        $this->assertNotNull($created);
        $docId = (int) $created['id'];
        $this->assertSame(1, $created['version']);
        $this->assertSame(1, $created['revision']);

        // Inject a single failure in update() during versioned replacement
        $store->failNextUpdate = true;
        $specV2 = [
            'schema' => 'beply.document/v1',
            'title' => 'Propuesta v2',
            'blocks' => [['type' => 'paragraph', 'text' => 'Contenido actualizado']],
        ];
        [$failed, $failErrors] = $service->save('ana', 1, $specV2, 'document', $docId);
        $this->assertNull($failed, 'save must fail when underlying update fails');
        $this->assertSame('save-failed', $failErrors[0]['code'] ?? null);

        // Verify atomic rollback: current row is still v1/rev1 and NO orphan version 1 row exists
        $afterFail = $store->find($docId);
        $this->assertNotNull($afterFail);
        $this->assertSame(1, $afterFail['version'], 'version must remain 1 after rolled-back update');
        $this->assertSame(1, $afterFail['revision'], 'revision must remain 1 after rolled-back update');
        $this->assertSame('Propuesta v1', $afterFail['title']);
        $this->assertNull($store->findVersion($docId, 1), 'no orphan historical version row may remain after rollback');

        // Retry now that store is healthy: must succeed cleanly without duplicate-key collision
        [$retried, $retryErrors] = $service->save('ana', 1, $specV2, 'document', $docId);
        $this->assertSame([], $retryErrors, 'retry after rolled-back failure must succeed');
        $this->assertNotNull($retried);
        $this->assertSame(2, $retried['version']);
        $this->assertSame(2, $retried['revision']);
        $this->assertSame('Propuesta v2', $retried['title']);

        $archivedV1 = $store->findVersion($docId, 1);
        $this->assertNotNull($archivedV1, 'version 1 must be archived after successful retry');
        $this->assertSame('Propuesta v1', $archivedV1['title']);
    }

    public function testPdf03ReconcilesMatchingPreexistingVersionAndRejectsMismatched(): void
    {
        $store = new \InMemoryDocumentStore();
        $service = new DocumentService($store);

        $specV1 = [
            'schema' => 'beply.document/v1',
            'title' => 'Contrato v1',
            'blocks' => [['type' => 'paragraph', 'text' => 'Cláusula A']],
        ];
        [$created] = $service->save('ana', 1, $specV1, 'document');
        $docId = (int) $created['id'];

        // Simulate a pre-existing orphan historical row matching current row (from pre-fix crash)
        $this->assertTrue($store->insertVersion($docId, 1, $created['title'], $created['spec']));

        $specV2 = [
            'schema' => 'beply.document/v1',
            'title' => 'Contrato v2',
            'blocks' => [['type' => 'paragraph', 'text' => 'Cláusula B']],
        ];
        [$updated, $errors] = $service->save('ana', 1, $specV2, 'document', $docId);
        $this->assertSame([], $errors, 'matching pre-existing orphan version row must reconcile cleanly');
        $this->assertNotNull($updated);
        $this->assertSame(2, $updated['version']);

        // Now simulate a mismatched pre-existing historical row for version 2: must fail closed
        $this->assertTrue($store->insertVersion($docId, 2, 'Otro título', $specV1));
        $specV3 = [
            'schema' => 'beply.document/v1',
            'title' => 'Contrato v3',
            'blocks' => [['type' => 'paragraph', 'text' => 'Cláusula C']],
        ];
        [$rejected, $rejectErrors] = $service->save('ana', 1, $specV3, 'document', $docId);
        $this->assertNull($rejected, 'mismatched pre-existing historical version must fail closed');
        $this->assertSame('save-failed', $rejectErrors[0]['code'] ?? null);
        $this->assertSame(2, $store->find($docId)['version']);
    }

    public function testPdf03RejectsStaleExpectedRevisionWithoutArchiving(): void
    {
        $store = new \InMemoryDocumentStore();
        $service = new DocumentService($store);

        $specV1 = [
            'schema' => 'beply.document/v1',
            'title' => 'Doc rev 1',
            'blocks' => [['type' => 'paragraph', 'text' => 'Uno']],
        ];
        [$created] = $service->save('ana', 1, $specV1, 'document');
        $docId = (int) $created['id'];

        $staleDoc = $created;
        $staleDoc['version'] = 2;
        $staleDoc['revision'] = 2;
        $staleDoc['title'] = 'Doc rev 2';

        // Simulate concurrent modification by passing wrong expectedRevision (99 instead of 1)
        $ok = $store->updateWithVersion(
            $staleDoc,
            ['version' => 1, 'title' => $created['title'], 'spec' => $created['spec']],
            99
        );
        $this->assertFalse($ok, 'stale expectedRevision must be rejected');
        $this->assertSame(1, $store->find($docId)['revision']);
        $this->assertNull($store->findVersion($docId, 1), 'no version archive may be written on revision conflict');
    }

    public function testBep3063SaveStyleUsesPartialCasAndPreservesConcurrentV2(): void
    {
        $inner = new \InMemoryDocumentStore();
        $baseService = new DocumentService($inner);
        [$v1, $v1Errors] = $baseService->save('ana', 1, [
            'schema' => 'beply.document/v1',
            'title' => 'Propuesta v1',
            'blocks' => [['type' => 'paragraph', 'text' => 'Texto v1']],
        ], 'document');
        $this->assertSame([], $v1Errors);
        $this->assertNotNull($v1);
        $docId = (int) $v1['id'];

        $interleaved = false;
        $store = new class($inner, $baseService, $docId, $interleaved) implements \FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStore {
            public function __construct(
                private \InMemoryDocumentStore $inner,
                private DocumentService $baseService,
                private int $docId,
                private bool &$interleaved
            ) {
            }

            public function find(int $id): ?array { return $this->inner->find($id); }
            public function listByNick(string $nick, ?string $kind = null, int $limit = 50): array { return $this->inner->listByNick($nick, $kind, $limit); }
            public function insert(array $document): ?int { return $this->inner->insert($document); }
            public function update(array $document): bool { throw new \RuntimeException('saveStyle must not call full-row update()'); }
            public function updateDocType(int $id, string $docType, int $expectedRevision): bool { return $this->inner->updateDocType($id, $docType, $expectedRevision); }
            public function updateWithVersion(array $document, ?array $archiveVersion = null, ?int $expectedRevision = null): bool { return $this->inner->updateWithVersion($document, $archiveVersion, $expectedRevision); }
            public function delete(int $id): bool { return $this->inner->delete($id); }
            public function insertVersion(int $documentId, int $version, string $title, array $spec): bool { return $this->inner->insertVersion($documentId, $version, $title, $spec); }
            public function findVersion(int $documentId, int $version): ?array { return $this->inner->findVersion($documentId, $version); }
            public function findStyle(?string $nick, ?int $idempresa, string $docType): ?array { return $this->inner->findStyle($nick, $idempresa, $docType); }
            public function listStyles(string $nick, ?int $idempresa): array { return $this->inner->listStyles($nick, $idempresa); }
            public function saveStyle(array $style): ?int
            {
                $id = $this->inner->saveStyle($style);
                if (!$this->interleaved) {
                    $this->interleaved = true;
                    $this->baseService->save('ana', 1, [
                        'schema' => 'beply.document/v1',
                        'title' => 'Propuesta v2',
                        'blocks' => [['type' => 'paragraph', 'text' => 'Texto v2']],
                    ], 'document', $this->docId);
                }
                return $id;
            }
        };

        $service = new DocumentService($store);
        [$style, $doc, $errors] = $service->saveStyle('ana', 1, false, 'propuesta', 'Propuesta', ['color_primary' => '#224466'], $docId);
        $this->assertTrue($interleaved);
        $this->assertNull($style);
        $this->assertNull($doc);
        $this->assertSame('revision-conflict', $errors[0]['code'] ?? null);

        $stored = $inner->find($docId);
        $this->assertSame(2, $stored['version']);
        $this->assertSame(2, $stored['revision']);
        $this->assertSame('Propuesta v2', $stored['title']);
        $this->assertSame('Texto v2', $stored['spec']['blocks'][0]['text'] ?? null);
        $this->assertNull($stored['doc_type']);

        // Retry after reading fresh v2 succeeds and preserves v2 content while setting doc_type
        [$retryStyle, $retryDoc, $retryErrors] = $baseService->saveStyle('ana', 1, false, 'propuesta', 'Propuesta', ['color_primary' => '#224466'], $docId);
        $this->assertSame([], $retryErrors);
        $this->assertNotNull($retryStyle);
        $this->assertNotNull($retryDoc);
        $this->assertSame('propuesta', $retryDoc['doc_type']);
        $this->assertSame(2, $retryDoc['version']);
        $this->assertSame(3, $retryDoc['revision']);
        $this->assertSame('Propuesta v2', $retryDoc['title']);
        $this->assertSame('Texto v2', $retryDoc['spec']['blocks'][0]['text'] ?? null);
    }
}
