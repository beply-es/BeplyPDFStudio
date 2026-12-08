<?php

declare(strict_types=1);

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio;

use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentService;
use FacturaScripts\Plugins\BeplyPDFStudio\Lib\ChatDocument\DocumentStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ChatDocument/InMemoryDocumentStore.php';

final class ChatDocumentAppendConcurrencyTest extends TestCase
{
    public function testConcurrentAppendInterleavingPreservesBothAppendedBlocks(): void
    {
        $inner = new \InMemoryDocumentStore();
        $interleavingInjected = false;

        $store = new class($inner, $interleavingInjected) implements DocumentStore {
            private int $findCalls = 0;

            public function __construct(
                private \InMemoryDocumentStore $inner,
                private bool &$interleavingInjected
            ) {
            }

            public function find(int $id): ?array
            {
                $this->findCalls++;
                $row = $this->inner->find($id);
                // On the second find() (inside save() during append A's first attempt),
                // simulate concurrent append B committing revision 2 before A writes.
                if (!$this->interleavingInjected && $this->findCalls === 2 && $row !== null) {
                    $this->interleavingInjected = true;
                    $concurrent = $row;
                    $concurrent['spec']['blocks'][] = ['type' => 'paragraph', 'text' => 'Bloque B concurrente'];
                    $concurrent['revision'] = (int) $row['revision'] + 1;
                    $this->inner->updateWithVersion($concurrent, null, (int) $row['revision']);
                    return $this->inner->find($id);
                }
                return $row;
            }

            public function listByNick(string $nick, ?string $kind = null, int $limit = 50): array
            {
                return $this->inner->listByNick($nick, $kind, $limit);
            }

            public function insert(array $document): ?int
            {
                return $this->inner->insert($document);
            }

            public function update(array $document): bool
            {
                return $this->inner->update($document);
            }

            public function updateWithVersion(array $document, ?array $archiveVersion = null, ?int $expectedRevision = null): bool
            {
                return $this->inner->updateWithVersion($document, $archiveVersion, $expectedRevision);
            }

            public function delete(int $id): bool
            {
                return $this->inner->delete($id);
            }

            public function insertVersion(int $documentId, int $version, string $title, array $spec): bool
            {
                return $this->inner->insertVersion($documentId, $version, $title, $spec);
            }

            public function findVersion(int $documentId, int $version): ?array
            {
                return $this->inner->findVersion($documentId, $version);
            }

            public function findStyle(?string $nick, ?int $idempresa, string $docType): ?array
            {
                return $this->inner->findStyle($nick, $idempresa, $docType);
            }

            public function saveStyle(array $style): ?int
            {
                return $this->inner->saveStyle($style);
            }

            public function listStyles(string $nick, ?int $idempresa): array
            {
                return $this->inner->listStyles($nick, $idempresa);
            }
        };

        $service = new DocumentService($store);
        [$doc, $errors] = $service->save('ana', 1, [
            'title' => 'Documento colaborativo',
            'blocks' => [['type' => 'paragraph', 'text' => 'Bloque inicial']],
        ]);
        $this->assertSame([], $errors);
        $this->assertNotNull($doc);
        $docId = (int) $doc['id'];

        [$saved, $appendErrors] = $service->append('ana', $docId, [
            ['type' => 'paragraph', 'text' => 'Bloque A concurrente'],
        ]);

        $this->assertTrue($interleavingInjected, 'Concurrent append B must have been injected.');
        $this->assertSame([], $appendErrors);
        $this->assertNotNull($saved);
        $this->assertSame(3, $saved['revision']);

        $texts = array_column($saved['spec']['blocks'], 'text');
        $this->assertSame([
            'Bloque inicial',
            'Bloque B concurrente',
            'Bloque A concurrente',
        ], $texts);
    }

    public function testPersistentRevisionConflictReturnsExplicitErrorWithoutOverwritingBlocks(): void
    {
        $inner = new \InMemoryDocumentStore();
        $store = new class($inner) implements DocumentStore {
            public function __construct(private \InMemoryDocumentStore $inner)
            {
            }

            public function find(int $id): ?array
            {
                return $this->inner->find($id);
            }

            public function listByNick(string $nick, ?string $kind = null, int $limit = 50): array
            {
                return $this->inner->listByNick($nick, $kind, $limit);
            }

            public function insert(array $document): ?int
            {
                return $this->inner->insert($document);
            }

            public function update(array $document): bool
            {
                return $this->inner->update($document);
            }

            public function updateWithVersion(array $document, ?array $archiveVersion = null, ?int $expectedRevision = null): bool
            {
                // Always simulate a concurrent writer winning the CAS race right before update.
                $current = $this->inner->find((int) $document['id']);
                if ($current !== null) {
                    $concurrent = $current;
                    $concurrent['spec']['blocks'][] = ['type' => 'paragraph', 'text' => 'Ganador rev ' . ((int) $current['revision'] + 1)];
                    $concurrent['revision'] = (int) $current['revision'] + 1;
                    $this->inner->updateWithVersion($concurrent, null, (int) $current['revision']);
                }
                return $this->inner->updateWithVersion($document, $archiveVersion, $expectedRevision);
            }

            public function delete(int $id): bool
            {
                return $this->inner->delete($id);
            }

            public function insertVersion(int $documentId, int $version, string $title, array $spec): bool
            {
                return $this->inner->insertVersion($documentId, $version, $title, $spec);
            }

            public function findVersion(int $documentId, int $version): ?array
            {
                return $this->inner->findVersion($documentId, $version);
            }

            public function findStyle(?string $nick, ?int $idempresa, string $docType): ?array
            {
                return $this->inner->findStyle($nick, $idempresa, $docType);
            }

            public function saveStyle(array $style): ?int
            {
                return $this->inner->saveStyle($style);
            }

            public function listStyles(string $nick, ?int $idempresa): array
            {
                return $this->inner->listStyles($nick, $idempresa);
            }
        };

        $service = new DocumentService($store);
        [$doc] = $service->save('ana', 1, [
            'title' => 'Documento con contención',
            'blocks' => [['type' => 'paragraph', 'text' => 'Inicial']],
        ]);
        $docId = (int) $doc['id'];

        [$saved, $errors] = $service->append('ana', $docId, [
            ['type' => 'paragraph', 'text' => 'Bloque A perdedor'],
        ]);

        $this->assertNull($saved);
        $this->assertSame('revision-conflict', $errors[0]['code'] ?? null);

        $stored = $inner->find($docId);
        $texts = array_column($stored['spec']['blocks'], 'text');
        $this->assertNotContains('Bloque A perdedor', $texts);
        $this->assertContains('Inicial', $texts);
        $this->assertContains('Ganador rev 2', $texts);
    }

    public function testSaveWithStaleExpectedRevisionRejectsConflict(): void
    {
        $store = new \InMemoryDocumentStore();
        $service = new DocumentService($store);
        [$doc] = $service->save('ana', 1, [
            'title' => 'Original',
            'blocks' => [['type' => 'paragraph', 'text' => 'Uno']],
        ]);
        $docId = (int) $doc['id'];
        [$rev2] = $service->append('ana', $docId, [['type' => 'paragraph', 'text' => 'Dos']]);
        $this->assertSame(2, $rev2['revision']);

        [$rejected, $errors] = $service->save('ana', 1, [
            'title' => 'Obsoleto',
            'blocks' => [['type' => 'paragraph', 'text' => 'Solo uno']],
        ], 'document', $docId, null, false, null, 1);

        $this->assertNull($rejected);
        $this->assertSame('revision-conflict', $errors[0]['code'] ?? null);
        $this->assertSame(2, $store->find($docId)['revision']);
    }
}
