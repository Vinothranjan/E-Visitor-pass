<?php
declare(strict_types=1);

namespace Cvms\Ocr;

/**
 * Pluggable OCR Processing Engine Contract (M-25).
 */
interface OcrEngineInterface
{
    public function extract(string $filePath, string $mimeType, string $docTypeCode): OcrExtractionResult;
}
