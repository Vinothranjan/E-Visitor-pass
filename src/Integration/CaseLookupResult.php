<?php
declare(strict_types=1);

namespace Cvms\Integration;

/**
 * Standardized Data Transfer Object returned by CaseLookupInterface adapters (M-24).
 */
final class CaseLookupResult
{
    public const STATUS_FOUND_VERIFIED    = 'FOUND_VERIFIED';
    public const STATUS_NOT_FOUND         = 'NOT_FOUND';
    public const STATUS_UNAVAILABLE       = 'SERVICE_UNAVAILABLE';
    public const STATUS_INVALID_FORMAT    = 'INVALID_FORMAT';

    public function __construct(
        public readonly string $status,
        public readonly string $cnrNumber,
        public readonly bool $isOfficiallyVerified,
        public readonly ?string $caseNumber = null,
        public readonly ?string $caseTitle = null,
        public readonly ?string $courtName = null,
        public readonly ?string $petitioner = null,
        public readonly ?string $respondent = null,
        public readonly ?string $caseStage = null,
        public readonly ?string $caseStatus = null,
        public readonly ?string $officialHearingDate = null,
        public readonly ?array $rawSnapshot = null,
        public readonly ?string $message = null
    ) {
    }

    public function toPublicArray(): array
    {
        return [
            'status'                 => $this->status,
            'cnr_number'             => $this->cnrNumber,
            'is_officially_verified' => $this->isOfficiallyVerified,
            'case_number'            => $this->caseNumber,
            'case_title'             => $this->caseTitle,
            'court_name'             => $this->courtName,
            'petitioner'             => $this->petitioner,
            'respondent'             => $this->respondent,
            'case_stage'             => $this->caseStage,
            'case_status'            => $this->caseStatus,
            'official_hearing_date'  => $this->officialHearingDate,
            'message'                => $this->message,
        ];
    }

    public function toSessionCache(): array
    {
        return $this->toPublicArray() + ['raw_snapshot' => $this->rawSnapshot];
    }
}
