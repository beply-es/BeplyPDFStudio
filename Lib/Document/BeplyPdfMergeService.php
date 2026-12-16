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
 * Ghostscript, la estructura básica del PDF resultante (%PDF- ... %%EOF) y que conserve todas
 * las páginas de las partes: ante una parte ilegible, Ghostscript la descarta y termina con
 * código 0. Si algo falla o se agota el tiempo, limpia todos los temporales y lanza
 * BeplyPdfMergeException sin devolver nunca un PDF parcial.
 */
class BeplyPdfMergeService
{
    private const MERGE_TIMEOUT = 120;

    private const COUNT_TIMEOUT = 30;

    /** @var callable(string, string[]): int */
    private $runner;

    /** @var callable(string[]): int[] */
    private $pageCounter;

    private string $workDir;

    private int $mergeTimeout;

    /**
     * @param callable(string, string[]): int|null $runner Recibe ($outFile, $inputFiles) y devuelve el exit code de gs.
     * @param callable(string[]): int[]|null $pageCounter Recibe los ficheros y devuelve sus páginas en el mismo orden.
     * @param int $mergeTimeout Segundos máximos para la fusión con Ghostscript.
     */
    public function __construct(
        ?callable $runner = null,
        ?string $workDir = null,
        ?callable $pageCounter = null,
        int $mergeTimeout = self::MERGE_TIMEOUT
    ) {
        $this->runner = $runner ?? [$this, 'runGhostscript'];
        $this->workDir = $workDir ?? (FS_FOLDER . '/MyFiles/Cache');
        $this->pageCounter = $pageCounter ?? [$this, 'countPages'];
        $this->mergeTimeout = max(1, $mergeTimeout);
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

            $this->assertAllPagesMerged($inputs, $outFile);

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
    private function assertAllPagesMerged(array $inputs, string $outFile): void
    {
        $pages = array_values(($this->pageCounter)(array_merge($inputs, [$outFile])));
        if (count($pages) !== count($inputs) + 1) {
            throw new BeplyPdfMergeException('beplypdf-merge-page-count-failed');
        }

        $merged = (int) array_pop($pages);
        foreach ($pages as $i => $count) {
            if ((int) $count < 1) {
                throw new BeplyPdfMergeException('beplypdf-merge-unreadable-part:' . $i);
            }
        }

        $expected = (int) array_sum($pages);
        if ($merged !== $expected) {
            throw new BeplyPdfMergeException('beplypdf-merge-missing-pages:' . $merged . '/' . $expected);
        }
    }

    /**
     * Cuenta las páginas de todos los ficheros en un único proceso de Ghostscript, sin renderizar.
     * El programa va en un fichero para no depender del tamaño máximo de la línea de comandos.
     *
     * @param string[] $files
     * @return int[] Vacío si no se ha podido contar.
     */
    private function countPages(array $files): array
    {
        $program = '';
        foreach ($files as $file) {
            $program .= '(' . addcslashes($file, '()\\\\') . ') (r) file runpdfbegin '
                . "(beplypages:) print pdfpagecount = runpdfend\n";
        }
        $program .= "quit\n";

        $programFile = rtrim($this->workDir, '/\\') . '/beplymerge_' . bin2hex(random_bytes(6)) . '_count.ps';
        try {
            if (@file_put_contents($programFile, $program) !== strlen($program)) {
                return [];
            }

            $output = [];
            $exitCode = 1;
            @exec(
                'timeout ' . self::COUNT_TIMEOUT . ' gs -q -dNODISPLAY -dSAFER -dBATCH -dNOPAUSE --permit-file-read='
                . escapeshellarg(dirname($programFile) . '/') . ' ' . escapeshellarg($programFile) . ' 2>/dev/null',
                $output,
                $exitCode
            );
            if ($exitCode !== 0) {
                return [];
            }
        } finally {
            if (is_file($programFile)) {
                @unlink($programFile);
            }
        }

        // Ghostscript intercala avisos en la salida: solo cuentan las líneas marcadas.
        $pages = [];
        foreach ($output as $line) {
            if (preg_match('/beplypages:(\d+)\s*$/', $line, $match)) {
                $pages[] = (int) $match[1];
            }
        }

        return $pages;
    }

    /**
     * @param string[] $inputs
     */
    private function runGhostscript(string $outFile, array $inputs): int
    {
        $output = [];
        $exitCode = 1;
        @exec(
            'timeout ' . $this->mergeTimeout . ' gs -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite -sOutputFile=' . escapeshellarg($outFile)
            . ' ' . implode(' ', array_map('escapeshellarg', $inputs)) . ' 2>/dev/null',
            $output,
            $exitCode
        );

        return $exitCode;
    }
}
