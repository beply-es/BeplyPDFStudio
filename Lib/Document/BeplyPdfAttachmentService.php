<?php

declare(strict_types=1);

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Document;

/**
 * Renders printable document attachments (PDF or image) to validated PDF bytes
 * in fail-closed mode. Any failure raises BeplyPdfAttachmentRenderException so
 * callers never deliver or cache an incomplete base PDF.
 */
class BeplyPdfAttachmentService
{
    /** @var callable(string, string): int */
    private $htmlToPdfRunner;

    private string $tempDir;

    /**
     * @param null|callable(string, string): int $htmlToPdfRunner fn(string $htmlFile, string $pdfFile): int
     */
    public function __construct(?callable $htmlToPdfRunner = null, ?string $tempDir = null)
    {
        $this->htmlToPdfRunner = $htmlToPdfRunner ?? [self::class, 'defaultHtmlToPdfRunner'];
        $this->tempDir = $tempDir ?? ((defined('FS_FOLDER') ? FS_FOLDER . '/MyFiles/Cache' : sys_get_temp_dir()));
    }

    /**
     * Render a printable attachment relation (AttachedFileRelation or compatible object) into PDF bytes.
     *
     * @throws BeplyPdfAttachmentRenderException
     */
    public function renderRelation(object $relation): string
    {
        try {
            $file = $relation->getFile();
            if (!is_object($file) || !method_exists($file, 'getFullPath')) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-missing-file');
            }

            $path = (string) $file->getFullPath();
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-unreadable');
            }

            if (method_exists($file, 'isPdf') && $file->isPdf()) {
                $bytes = @file_get_contents($path);
                if (!is_string($bytes) || $bytes === '' || strpos($bytes, '%PDF') !== 0) {
                    throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-invalid-pdf');
                }
                return $bytes;
            }

            if (method_exists($file, 'isImage') && $file->isImage()) {
                $mime = isset($file->mimetype) ? (string) $file->mimetype : 'image/png';
                return $this->imageToPdfBytes($path, $mime);
            }

            throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-unsupported-type');
        } catch (BeplyPdfAttachmentRenderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new BeplyPdfAttachmentRenderException(
                'beplypdf-attachment-render-error: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * @throws BeplyPdfAttachmentRenderException
     */
    public function imageToPdfBytes(string $path, string $mime): string
    {
        $data = @file_get_contents($path);
        if (!is_string($data) || $data === '') {
            throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-empty-image');
        }

        $safeMime = in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
            ? $mime
            : 'image/png';
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            . '@page{size:A4;margin:12mm;}html,body{margin:0;padding:0;height:100%;}'
            . 'body{display:flex;align-items:center;justify-content:center;}'
            . 'img{max-width:100%;max-height:273mm;object-fit:contain;}'
            . '</style></head><body><img src="data:' . htmlspecialchars($safeMime, ENT_QUOTES, 'UTF-8')
            . ';base64,' . base64_encode($data) . '" alt=""></body></html>';

        return $this->htmlToPdfBytes($html);
    }

    /**
     * @throws BeplyPdfAttachmentRenderException
     */
    public function htmlToPdfBytes(string $html): string
    {
        if (!is_dir($this->tempDir) && !@mkdir($this->tempDir, 0775, true) && !is_dir($this->tempDir)) {
            throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-tempdir-unavailable');
        }

        $base = rtrim($this->tempDir, '/') . '/beplyattach_' . bin2hex(random_bytes(6));
        $htmlFile = $base . '.html';
        $pdfFile = $base . '.pdf';

        try {
            if (@file_put_contents($htmlFile, $html) === false) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-write-failed');
            }

            $exitCode = ($this->htmlToPdfRunner)($htmlFile, $pdfFile);
            if ($exitCode !== 0) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-render-failed (exit ' . $exitCode . ')');
            }

            if (!is_file($pdfFile)) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-render-empty');
            }

            $pdf = @file_get_contents($pdfFile);
            if (!is_string($pdf) || $pdf === '' || strpos($pdf, '%PDF') !== 0) {
                throw new BeplyPdfAttachmentRenderException('beplypdf-attachment-render-invalid-pdf');
            }

            return $pdf;
        } finally {
            @unlink($htmlFile);
            @unlink($pdfFile);
        }
    }

    private static function defaultHtmlToPdfRunner(string $htmlFile, string $pdfFile): int
    {
        $python = (defined('FS_FOLDER') ? FS_FOLDER : '') . '/Plugins/BeplyPDFStudio/.venv/bin/python';
        $bin = ($python !== '' && is_file($python)) ? escapeshellarg($python) . ' -m weasyprint' : 'weasyprint';
        $exitCode = 1;
        $output = [];
        @exec($bin . ' ' . escapeshellarg($htmlFile) . ' ' . escapeshellarg($pdfFile) . ' 2>/dev/null', $output, $exitCode);
        return (int) $exitCode;
    }
}
