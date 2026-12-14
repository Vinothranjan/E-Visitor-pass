<?php
declare(strict_types=1);

namespace Cvms\Ocr;

/**
 * Immutable OCR Extraction Result DTO (M-25).
 * isAuthenticityProof is unconditionally FALSE (BR-015).
 */
final class OcrExtractionResult
{
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUS_PARTIAL = 'PARTIAL';
    public const STATUS_FAILED  = 'FAILED';
    public const STATUS_SKIPPED = 'SKIPPED';

    public function __construct(
        public readonly string $ocrStatus,
        public readonly string $engineName,
        public readonly ?float $confidenceScore = null,
        public readonly bool $unmaskedAadhaarDetected = false,
        public readonly ?string $extractedName = null,
        public readonly ?string $extractedMaskedId = null,
        public readonly ?string $extractedDobOrYob = null,
        public readonly ?string $extractedGender = null,
        public readonly ?string $extractedAddress = null,
        public readonly ?array $sanitizedPayload = null,
        public readonly int $processingDurationMs = 0,
        public readonly ?string $errorMessage = null
    ) {
    }

    public function isAuthenticityProof(): bool
    {
        return false;
    }

    public function toPublicArray(): array
    {
        return [
            'ocr_status'                => $this->ocrStatus,
            'engine_name'               => $this->engineName,
            'confidence_score'          => $this->confidenceScore,
            'unmasked_aadhaar_detected' => $this->unmaskedAadhaarDetected,
            'is_authenticity_proof'     => false,
            'extracted_fields'          => [
                'full_name' => $this->extractedName,
                'masked_id' => $this->extractedMaskedId,
                'dob_or_yob'=> $this->extractedDobOrYob,
                'gender'    => $this->extractedGender,
                'address'   => $this->extractedAddress,
            ],
            'processing_duration_ms'    => $this->processingDurationMs,
            'error_message'             => $this->errorMessage,
        ];
    }
}
