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

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib\Html;

/**
 * Un único proceso WeasyPrint para todos los documentos de la petición (weasyprint_worker.py).
 *
 * Cargar WeasyPrint cuesta más que maquetar una factura, y cada factura se maqueta varias veces para
 * anclar los totales al fondo. Si el proceso no arranca o falla, cada método devuelve null y quien llama
 * sigue por la orden de siempre: aquí nunca se pierde un documento.
 *
 * En todo el servicio hay como mucho tres, y uno queda para descargas sueltas: a partir de BATCH_FROM documentos la
 * petición es un lote y no puede ocuparlo. Si no queda sitio tras una espera corta, el documento sale por la orden
 * de siempre, pero de uno en uno (alone): lo que no puede crecer es la memoria.
 *
 * BEPLY_PDF_WORKER=0 lo desactiva.
 */
class WeasyPrintWorker
{
    private const START_TIMEOUT = 15;
    // Una descarga suelta espera su sitio reservado; un lote pasa antes a la cola del camino de siempre.
    private const SLOT_WAIT = 20;
    private const BATCH_SLOT_WAIT = 6;
    private const BATCH_FROM = 4;
    private const JOB_TIMEOUT = 30;
    private const STOP_TIMEOUT = 2;

    private static ?self $shared = null;

    /** @var string[] */
    private array $command;
    /** @var resource|null */
    private $process = null;
    /** @var array<int, resource> */
    private array $pipes = [];
    private string $slotDir;
    private int $jobTimeout;
    private bool $unavailable = false;
    private bool $busy = false;
    private bool $timedOut = false;
    private int $started = 0;
    private int $documents = 0;
    private string $error = '';

    /** @param string[] $command */
    public function __construct(array $command, ?string $slotDir = null, int $jobTimeout = self::JOB_TIMEOUT)
    {
        $this->command = $command;
        $this->slotDir = $slotDir ?? sys_get_temp_dir();
        $this->jobTimeout = $jobTimeout;
    }

    public function __destruct()
    {
        $this->stop();
    }

    public static function shared(string $pluginDir): self
    {
        if (self::$shared === null) {
            $python = $pluginDir . '/.venv/bin/python';
            $slotDir = FS_FOLDER . '/MyFiles/Tmp';
            if (!is_dir($slotDir)) {
                @mkdir($slotDir, 0775, true);
            }
            // -I: Python solo carga sus propios módulos, nunca los que haya junto al fichero o en el entorno.
            self::$shared = new self([is_file($python) ? $python : 'python3', '-I', __DIR__ . '/weasyprint_worker.py'], $slotDir);
            // También cuando la petición acaba por un error fatal o por tiempo.
            register_shutdown_function([self::$shared, 'stop']);
        }
        return self::$shared;
    }

    /** Empieza un documento, que se maqueta y se mide varias veces. */
    public function nextDocument(): void
    {
        ++$this->documents;
    }

    /** Escribe el PDF del HTML y devuelve sus páginas, o null si hay que usar la orden de siempre. */
    public function render(string $htmlFile, string $pdfFile): ?int
    {
        $answer = $this->ask(['op' => 'render', 'html' => $htmlFile, 'pdf' => $pdfFile]);
        return isset($answer['pages']) ? (int) $answer['pages'] : null;
    }

    /**
     * Alto útil de la página a 72 ppp, sin los $excludedPx del fondo, y dónde acaba su contenido.
     *
     * @return array{height: int, bottom: int}|null
     */
    public function measure(string $pdfFile, int $page, int $excludedPx): ?array
    {
        $answer = $this->ask(['op' => 'measure', 'pdf' => $pdfFile, 'page' => $page, 'exclude' => $excludedPx]);
        return isset($answer['height'], $answer['bottom'])
            ? ['height' => (int) $answer['height'], 'bottom' => (int) $answer['bottom']]
            : null;
    }

    /** Ejecuta el camino de siempre; si fue por falta de sitio, de uno en uno en todo el servicio. */
    public function alone(callable $run): void
    {
        $lock = $this->busy ? @fopen($this->slotDir . '/beplypdf-overflow.lock', 'ce') : false;
        if ($lock !== false) {
            flock($lock, LOCK_EX);
        }
        try {
            $run();
        } finally {
            if ($lock !== false) {
                fclose($lock);
            }
        }
    }

    /** Por qué falló la última petición; vacío si no falló o si está desactivado. */
    public function error(): string
    {
        return $this->error;
    }

    /** Procesos arrancados hasta ahora. */
    public function started(): int
    {
        return $this->started;
    }

    public function stop(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        $this->pipes = [];
        if (is_resource($this->process)) {
            // Sin stdin termina solo y borra sus fuentes temporales; se mata si sigue ocupado.
            $deadline = microtime(true) + self::STOP_TIMEOUT;
            while (proc_get_status($this->process)['running'] && microtime(true) < $deadline) {
                usleep(5000);
            }
            proc_terminate($this->process, 9);
            proc_close($this->process);
        }
        $this->process = null;
    }

    private function ask(array $job): ?array
    {
        $this->error = '';
        if (in_array(strtolower(trim((string) getenv('BEPLY_PDF_WORKER'))), ['0', 'false', 'no', 'off'], true)) {
            return null;
        }
        if ($this->unavailable) {
            $this->error = $this->timedOut ? 'timeout' : 'start';
            return null;
        }

        $job['batch'] = $this->documents >= self::BATCH_FROM;
        // Un proceso ya abierto puede haberse retirado por inactividad: se repite una vez con otro nuevo. Si lo
        // que pasa es que no contesta, no se repite ni se vuelve a usar en esta petición.
        $reused = $this->process !== null;
        $answer = $this->send($job);
        if ($answer === null && $reused && !$this->timedOut) {
            $answer = $this->send($job);
        }
        if (!empty($answer['ok'])) {
            return $answer;
        }
        $this->error = $this->reason($job['op'], $answer);
        return null;
    }

    private function reason(string $op, ?array $answer): string
    {
        if ($this->timedOut) {
            return $op . ' timeout';
        }
        if ($this->unavailable) {
            return 'start';
        }
        return $this->busy ? 'busy' : $op . ' ' . ($answer['error'] ?? 'process');
    }

    private function send(array $job): ?array
    {
        $this->timedOut = false;
        if ($this->process === null && !$this->start($job['batch'])) {
            return null;
        }

        $line = json_encode($job, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        $answer = @fwrite($this->pipes[0], $line) === strlen($line) ? $this->read($this->jobTimeout) : null;
        if ($this->timedOut) {
            $this->unavailable = true;
        }
        $this->busy = !empty($answer['busy']);
        if ($answer === null || $this->busy || !empty($answer['last'])) {
            $this->stop();
        }
        return $answer;
    }

    private function start(bool $batch): bool
    {
        // La espera por un sitio solo se paga una vez por petición.
        $wait = $this->busy ? 0 : ($batch ? self::BATCH_SLOT_WAIT : self::SLOT_WAIT);
        $this->busy = false;
        if (function_exists('proc_open')) {
            $process = @proc_open([...$this->command, $this->slotDir, (string) $wait, $batch ? 'batch' : 'single'], [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $this->pipes);
            if (is_resource($process)) {
                $this->process = $process;
                ++$this->started;
                stream_set_blocking($this->pipes[1], false);
                $answer = $this->read($wait + self::START_TIMEOUT);
                if (!empty($answer['ready'])) {
                    return true;
                }
                $this->busy = !empty($answer['busy']);
            }
        }
        $this->stop();
        $this->unavailable = !$this->busy;
        return false;
    }

    private function read(int $timeout): ?array
    {
        $this->timedOut = false;
        $line = '';
        $deadline = microtime(true) + $timeout;
        while (($left = $deadline - microtime(true)) > 0) {
            $read = [$this->pipes[1]];
            $write = $except = null;
            if (!@stream_select($read, $write, $except, (int) $left, (int) (fmod($left, 1) * 1e6))) {
                continue;
            }
            $line .= (string) fgets($this->pipes[1]);
            if (str_ends_with($line, "\n")) {
                $answer = json_decode($line, true);
                return is_array($answer) ? $answer : null;
            }
            if (feof($this->pipes[1])) {
                return null;
            }
        }
        $this->timedOut = true;
        return null;
    }
}
