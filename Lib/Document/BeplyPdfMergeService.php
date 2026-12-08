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
 * Une varios documentos PDF en uno usando Ghostscript en modo fail-closed.
 *
 * Valida la escritura íntegra de los ficheros temporales, el código de retorno 0 de
 * Ghostscript y la estructura básica del PDF resultante (%PDF- ... %%EOF). Si algo falla,
 * limpia todos los temporales y lanza BeplyPdfMergeException sin devolver nunca un PDF parcial.
 */
class BeplyPdfMergeService
{
    /** @var callable(string, string[]): int */
    private $runner;

    private string $workDir;

    /**
     * @param callable(string, string[]): int|null $runner Recibe ($outFile, $inputFiles) y devuelve el exit code de gs.
     */
    public function __construct(?callable $runner = null, ?string $workDir = null)
    {
        $this->runner = $runner ?? [self::class, 'runGhostscript'];
        $this->workDir = $workDir ?? (FS_FOLDER . '/MyFiles/Cache');
    }

    /**
     * @param string[] $pdfs
     */
    public function merge(array $pdfs): string
    {
        if (empty($pdfs)) {
            throw new BeplyPdfMergeException('beplypdf-merge-empty-inputs');
        }

        if (!is_dir($this->workDir) && !@mkdir($this->workDir, 0775, true) && !is_dir($this->workDir)) {
            throw new BeplyPdfMergeException('beplypdf-merge-workdir-unavailable');
        }

        $base = rtrim($this->workDir, '/\\') . '/beplymerge_' . bin2hex(random_bytes(6));
        $inputs = [];
        $outFile = $base . '_out.pdf';

        try {
            foreach (array_values($pdfs) as $i => $bytes) {
                if (!is_string($bytes) || $bytes === '') {
                    throw new BeplyPdfMergeException('beplypdf-merge-empty-part');
                }
                $inputFile = $base . '_' . $i . '.pdf';
                $written = @file_put_contents($inputFile, $bytes);
                if ($written === false || $written !== strlen($bytes)) {
                    $inputs[] = $inputFile;
                    throw new BeplyPdfMergeException('beplypdf-merge-temp-write-failed');
                }
                $inputs[] = $inputFile;
            }

            $exitCode = (int) ($this->runner)($outFile, $inputs);
            if ($exitCode !== 0) {
                throw new BeplyPdfMergeException('beplypdf-merge-gs-failed:' . $exitCode);
            }

            if (!is_file($outFile)) {
                throw new BeplyPdfMergeException('beplypdf-merge-output-missing');
            }

            $merged = @file_get_contents($outFile);
            if (!is_string($merged) || !self::isValidPdfBytes($merged)) {
                throw new BeplyPdfMergeException('beplypdf-merge-invalid-output');
            }

            return $merged;
        } finally {
            foreach (array_merge($inputs, [$outFile]) as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    public static function isValidPdfBytes(string $bytes): bool
    {
        if ($bytes === '' || strncmp($bytes, '%PDF-', 5) !== 0) {
            return false;
        }

        return strpos($bytes, '%%EOF') !== false;
    }

    /**
     * @param string[] $inputs
     */
    private static function runGhostscript(string $outFile, array $inputs): int
    {
        $output = [];
        $exitCode = 1;
        @exec(
            'gs -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite -sOutputFile=' . escapeshellarg($outFile)
            . ' ' . implode(' ', array_map('escapeshellarg', $inputs)) . ' 2>/dev/null',
            $output,
            $exitCode
        );

        return $exitCode;
    }
}
