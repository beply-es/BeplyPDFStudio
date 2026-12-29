<?php
/**
 * This file is part of BeplyPDFStudio plugin for FacturaScripts
 * Copyright (C) 2026 Beply Technologies S.L.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace FacturaScripts\Plugins\BeplyPDFStudio\Lib;

use FacturaScripts\Core\Where;

/**
 * Resuelve y precarga en lote miniaturas de productos (en líneas de documentos y
 * listados ListProducto) y familias (en ListFamilia de núcleos 2026.72+ con
 * familias.idattachedfile) como data URIs listas para el motor HTML/WeasyPrint.
 *
 * Evita consultas N+1 (máx. 2-3 consultas por lote en documentos/productos y 1
 * en familias) y redimensiona imágenes grandes en memoria para no engordar el PDF.
 */
class BeplyPdfProductImageService
{
    public const MIN_DIM = 16;
    public const MAX_DIM = 150;
    public const DEFAULT_DIM = 50;

    /** @var array<string, string> */
    private static array $seeded = [];

    public static function clearCache(): void
    {
        self::$seeded = [];
    }

    /** Solo para tests: inyecta un data URI para clave `product:<id>`, `ref:<ref>` o `family:<code>`. */
    public static function seed(string $key, string $dataUri): void
    {
        self::$seeded[$key] = $dataUri;
    }

    public static function clampDim(int $value, int $fallback = self::DEFAULT_DIM): int
    {
        if ($value <= 0) {
            return $fallback;
        }
        return max(self::MIN_DIM, min(self::MAX_DIM, $value));
    }

    /**
     * Precarga en lote las miniaturas para las líneas de un documento comercial.
     * Devuelve un mapa `[indiceLinea => dataUri]`.
     *
     * @param array<int, object> $lines
     * @return array<int, string>
     */
    public static function preloadLines(array $lines, int $width = self::DEFAULT_DIM, int $height = self::DEFAULT_DIM, bool $isSample = false): array
    {
        if ($lines === []) {
            return [];
        }

        $w = self::clampDim($width);
        $h = self::clampDim($height);
        $out = [];

        if ($isSample) {
            $sampleUri = self::sampleProductDataUri();
            foreach (array_keys($lines) as $idx) {
                $out[$idx] = $sampleUri;
            }
            return $out;
        }

        $productIdByLine = [];
        $refByLine = [];
        $missingIdRefs = [];

        foreach ($lines as $idx => $line) {
            $out[$idx] = '';
            if (!is_object($line)) {
                continue;
            }
            $prodId = (int) ($line->idproducto ?? 0);
            $ref = trim((string) ($line->referencia ?? ''));
            if ($prodId > 0 && isset(self::$seeded['product:' . $prodId])) {
                $out[$idx] = self::$seeded['product:' . $prodId];
                continue;
            }
            if ($ref !== '' && isset(self::$seeded['ref:' . $ref])) {
                $out[$idx] = self::$seeded['ref:' . $ref];
                continue;
            }
            if ($prodId > 0) {
                $productIdByLine[$idx] = $prodId;
            } elseif ($ref !== '') {
                $missingIdRefs[$ref] = $ref;
            }
            if ($ref !== '') {
                $refByLine[$idx] = $ref;
            }
        }

        // Resolver idproducto desde Variante para líneas que solo tengan referencia.
        if ($missingIdRefs !== []) {
            $refToProductId = self::resolveProductIdsByReferences(array_values($missingIdRefs));
            foreach ($refByLine as $idx => $ref) {
                if (!isset($productIdByLine[$idx]) && isset($refToProductId[$ref])) {
                    $productIdByLine[$idx] = $refToProductId[$ref];
                }
            }
        }

        if ($productIdByLine === []) {
            return $out;
        }

        $productIds = array_values(array_unique(array_values($productIdByLine)));
        $images = self::loadProductImagesByProductIds($productIds);
        if ($images === []) {
            return $out;
        }

        // Indexar: primera imagen por (idproducto, referencia) y primera imagen general por idproducto.
        $byProdAndRef = [];
        $byProdFirst = [];
        $neededFileIds = [];
        foreach ($images as $image) {
            $prodId = (int) ($image->idproducto ?? 0);
            $fileId = (int) ($image->idfile ?? 0);
            if ($prodId <= 0 || $fileId <= 0) {
                continue;
            }
            $imgRef = trim((string) ($image->referencia ?? ''));
            if ($imgRef !== '' && !isset($byProdAndRef[$prodId][$imgRef])) {
                $byProdAndRef[$prodId][$imgRef] = $fileId;
            }
            if (!isset($byProdFirst[$prodId])) {
                $byProdFirst[$prodId] = $fileId;
            }
        }

        $fileIdByLine = [];
        foreach ($productIdByLine as $idx => $prodId) {
            $ref = $refByLine[$idx] ?? '';
            $fileId = ($ref !== '' && isset($byProdAndRef[$prodId][$ref]))
                ? $byProdAndRef[$prodId][$ref]
                : ($byProdFirst[$prodId] ?? 0);
            if ($fileId > 0) {
                $fileIdByLine[$idx] = $fileId;
                $neededFileIds[$fileId] = $fileId;
            }
        }

        if ($neededFileIds === []) {
            return $out;
        }

        $filesById = self::loadAttachedFilesByIds(array_values($neededFileIds));
        $uriByFileId = [];
        $maxSide = max($w, $h) * 2;
        foreach ($filesById as $fileId => $file) {
            $uriByFileId[$fileId] = self::fileToDataUri($file, $maxSide);
        }

        foreach ($fileIdByLine as $idx => $fileId) {
            $out[$idx] = $uriByFileId[$fileId] ?? '';
        }

        return $out;
    }

    /**
     * Precarga en lote miniaturas para un cursor de listado (`product` o `family`).
     * Devuelve `[indiceCursor => dataUri]`.
     *
     * @param array<int, object> $cursor
     * @return array<int, string>
     */
    public static function preloadListCursor(array $cursor, string $entity, int $width = 36, int $height = 36): array
    {
        if ($cursor === []) {
            return [];
        }

        $maxSide = max(self::clampDim($width, 36), self::clampDim($height, 36)) * 2;
        if ($entity === 'family') {
            $out = [];
            $fileIdByRow = [];
            foreach ($cursor as $idx => $model) {
                $out[$idx] = '';
                if (!is_object($model)) {
                    continue;
                }
                $code = trim((string) ($model->codfamilia ?? ''));
                if ($code !== '' && isset(self::$seeded['family:' . $code])) {
                    $out[$idx] = self::$seeded['family:' . $code];
                    continue;
                }
                $fileId = (int) ($model->idattachedfile ?? 0);
                if ($fileId > 0) {
                    $fileIdByRow[$idx] = $fileId;
                }
            }
            if ($fileIdByRow === []) {
                return $out;
            }
            $filesById = self::loadAttachedFilesByIds(array_values(array_unique(array_values($fileIdByRow))));
            $uriByFileId = [];
            foreach ($filesById as $fileId => $file) {
                $uriByFileId[$fileId] = self::fileToDataUri($file, $maxSide);
            }
            foreach ($fileIdByRow as $idx => $fileId) {
                $out[$idx] = $uriByFileId[$fileId] ?? '';
            }
            return $out;
        }

        return self::preloadLines($cursor, $width, $height, false);
    }

    /**
     * Construye el HTML seguro del <img> para PDF (o '' si no hay imagen).
     */
    public static function renderImgHtml(
        string $dataUri,
        int $width = self::DEFAULT_DIM,
        int $height = self::DEFAULT_DIM,
        string $className = 'beply-pdf-prod-thumb'
    ): string {
        $uri = trim($dataUri);
        if ($uri === '' || !str_starts_with($uri, 'data:image/')) {
            return '';
        }

        $w = self::clampDim($width);
        $h = self::clampDim($height);
        $safeSrc = htmlspecialchars($uri, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeClass = htmlspecialchars($className, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<img class="' . $safeClass . '" src="' . $safeSrc . '" alt="" width="' . $w . '" height="' . $h . '" />';
    }

    /**
     * Convierte un AttachedFile de imagen a data URI redimensionado en memoria para
     * no hinchar el PDF con fotografías de varios megabytes.
     */
    public static function fileToDataUri(object $file, int $maxSide = 120): string
    {
        try {
            if (method_exists($file, 'exists') && false === $file->exists()) {
                return '';
            }
            if (method_exists($file, 'isImage') && false === $file->isImage()) {
                return '';
            }
            $fullPath = method_exists($file, 'getFullPath') ? (string) $file->getFullPath() : '';
            if ($fullPath === '' || !is_file($fullPath) || !is_readable($fullPath)) {
                return '';
            }

            $bytes = @file_get_contents($fullPath);
            if ($bytes === false || $bytes === '') {
                return '';
            }

            $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            $maxSide = max(32, min(400, $maxSide));

            if (
                function_exists('imagecreatefromstring')
                && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
            ) {
                $resized = self::resizeBytes($bytes, $ext, $maxSide);
                if ($resized !== null) {
                    return 'data:' . $resized['mime'] . ';base64,' . base64_encode($resized['bytes']);
                }
            }

            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml',
                default => 'image/png',
            };

            return 'data:' . $mime . ';base64,' . base64_encode($bytes);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Miniatura SVG neutra para la vista previa de estilos (BeplyPdfSampleDoc).
     */
    public static function sampleProductDataUri(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">'
            . '<rect width="80" height="80" fill="#f3f4f6" stroke="#d1d5db" stroke-width="2"/>'
            . '<path d="M18 56 L33 38 L46 51 L55 41 L64 56 Z" fill="#9ca3af"/>'
            . '<circle cx="52" cy="27" r="6" fill="#9ca3af"/>'
            . '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * @return array{mime: string, bytes: string}|null
     */
    private static function resizeBytes(string $bytes, string $ext, int $maxSide): ?array
    {
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        if ($srcW <= 0 || $srcH <= 0) {
            return null;
        }

        if ($srcW <= $maxSide && $srcH <= $maxSide && in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            return [
                'mime' => ($ext === 'png') ? 'image/png' : 'image/jpeg',
                'bytes' => $bytes,
            ];
        }

        $scale = min(1.0, $maxSide / max($srcW, $srcH));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $thumb = imagecreatetruecolor($dstW, $dstH);
        if ($thumb === false) {
            return null;
        }

        $keepAlpha = in_array($ext, ['png', 'gif', 'webp'], true);
        if ($keepAlpha) {
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($thumb, 0, 0, $dstW, $dstH, $transparent);
            }
        }

        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        if ($keepAlpha) {
            imagepng($thumb, null, 6);
            $mime = 'image/png';
        } else {
            imagejpeg($thumb, null, 85);
            $mime = 'image/jpeg';
        }
        $out = ob_get_clean();

        if (!is_string($out) || $out === '') {
            return null;
        }

        return ['mime' => $mime, 'bytes' => $out];
    }

    /**
     * @param list<string> $refs
     * @return array<string, int>
     */
    private static function resolveProductIdsByReferences(array $refs): array
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\Variante';
        if ($refs === [] || !class_exists($class) || !class_exists(Where::class)) {
            return [];
        }

        try {
            $variants = $class::all([Where::in('referencia', $refs)], [], 0, 0);
        } catch (\Throwable $e) {
            return [];
        }

        $map = [];
        foreach ($variants as $variant) {
            $ref = trim((string) ($variant->referencia ?? ''));
            $prodId = (int) ($variant->idproducto ?? 0);
            if ($ref !== '' && $prodId > 0) {
                $map[$ref] = $prodId;
            }
        }

        return $map;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, object>
     */
    private static function loadProductImagesByProductIds(array $productIds): array
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\ProductoImagen';
        if ($productIds === [] || !class_exists($class) || !class_exists(Where::class)) {
            return [];
        }

        try {
            return $class::all(
                [Where::in('idproducto', $productIds)],
                ['idproducto' => 'ASC', 'orden' => 'ASC', 'id' => 'ASC'],
                0,
                0
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<int> $fileIds
     * @return array<int, object>
     */
    private static function loadAttachedFilesByIds(array $fileIds): array
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\AttachedFile';
        if ($fileIds === [] || !class_exists($class) || !class_exists(Where::class)) {
            return [];
        }

        try {
            $files = $class::all([Where::in('idfile', $fileIds)], [], 0, 0);
        } catch (\Throwable $e) {
            return [];
        }

        $byId = [];
        foreach ($files as $file) {
            $id = (int) ($file->idfile ?? 0);
            if ($id > 0) {
                $byId[$id] = $file;
            }
        }

        return $byId;
    }
}
