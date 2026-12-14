<?php
declare(strict_types=1);

namespace Cvms\Ocr;

use Cvms\Core\Database;
use Cvms\Core\DocumentVault;
use Cvms\Core\RateLimiter;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use InvalidArgumentException;
use PDO;

/**
 * Orchestrates Visitor document upload staging, OCR extraction, Aadhaar privacy rules,
 * user review comparison, and vault persistence (M-5, M-25).
 */
final class VisitorDocumentService
{
    private const SESSION_STAGED_KEY = '_cvms_staged_visitor_docs';

    public function __construct(
        private Database $db,
        private DocumentVault $vault,
        private OcrEngineInterface $ocrEngine,
        private AadhaarPrivacyParser $privacyParser,
        private RateLimiter $rateLimiter,
        private SettingsRepository $settings
    ) {
    }

    /**
     * Stages document upload, runs OCR if supported, enforces unmasked Aadhaar policy,
     * and returns masked extraction fields for visitor review.
     */
    public function uploadAndExtract(
        array $uploadedFile,
        string $docTypeCode,
        bool $isUploadedPhpFile = true
    ): array {
        $bucket = 'doc_upload:ip:' . Security::clientIp();
        if ($this->rateLimiter->checkBlockedSeconds($bucket) > 0) {
            throw new InvalidArgumentException('Too many document upload attempts. Please wait before trying again.');
        }
        $this->rateLimiter->recordHit($bucket, 'DOC_UPLOAD', 25, 300, 300);

        $staged = $this->vault->stageVisitorDocument($uploadedFile, $docTypeCode, $isUploadedPhpFile);

        $supportsOcr = $this->docTypeSupportsOcr($docTypeCode);
        $ocrResult = $supportsOcr
            ? $this->ocrEngine->extract($staged['staging_absolute_path'], $staged['mime_type'], $docTypeCode)
            : new OcrExtractionResult(
                ocrStatus: OcrExtractionResult::STATUS_SKIPPED,
                engineName: 'NONE',
                errorMessage: 'OCR skipped for selected document type; please enter details manually.'
            );

        if ($ocrResult->unmaskedAadhaarDetected) {
            $policy = $this->settings->getString('doc.unmasked_aadhaar_policy', 'REJECT_UNMASKED');
            if ($policy === 'REJECT_UNMASKED') {
                $this->vault->deleteStagedFile($staged['staging_absolute_path']);
                throw new InvalidArgumentException(
                    'Unmasked 12-digit Aadhaar number detected. Please mask the first 8 digits (e.g., XXXX-XXXX-1234) and re-upload.'
                );
            }
        }

        $token = (string) $staged['staged_token'];
        $_SESSION[self::SESSION_STAGED_KEY][$token] = [
            'staged'     => $staged,
            'ocr_result' => [
                'ocr_status'                => $ocrResult->ocrStatus,
                'engine_name'               => $ocrResult->engineName,
                'confidence_score'          => $ocrResult->confidenceScore,
                'unmasked_aadhaar_detected' => $ocrResult->unmaskedAadhaarDetected,
                'extracted_name'            => $ocrResult->extractedName,
                'extracted_masked_id'       => $ocrResult->extractedMaskedId,
                'extracted_dob_or_yob'      => $ocrResult->extractedDobOrYob,
                'extracted_gender'          => $ocrResult->extractedGender,
                'extracted_address'         => $ocrResult->extractedAddress,
                'sanitized_payload'         => $ocrResult->sanitizedPayload,
                'processing_duration_ms'    => $ocrResult->processingDurationMs,
                'error_message'             => $ocrResult->errorMessage,
            ],
            'staged_at'  => time(),
        ];

        return [
            'staged_token'      => $token,
            'doc_type_code'     => $docTypeCode,
            'original_filename' => $staged['original_filename_sanitized'],
            'file_size_bytes'   => $staged['file_size_bytes'],
            'mime_type'         => $staged['mime_type'],
            'ocr'               => $ocrResult->toPublicArray(),
        ];
    }

    public function getStagedDocumentForSession(string $stagedToken): ?array
    {
        $entry = $_SESSION[self::SESSION_STAGED_KEY][$stagedToken] ?? null;
        if (!is_array($entry) || empty($entry['staged']['staging_absolute_path'])) {
            return null;
        }
        if ((time() - (int) ($entry['staged_at'] ?? 0)) > 3600) {
            return null;
        }
        return $entry;
    }

    /**
     * Commits staged document to permanent vault, creates ocr_jobs & ocr_reviews rows
     * inside the active registration transaction.
     */
    public function commitDocumentAndOcrReview(
        string $stagedToken,
        string $applicationId,
        string $personId,
        array $reviewedFields
    ): array {
        $entry = $this->getStagedDocumentForSession($stagedToken);
        if ($entry === null) {
            throw new InvalidArgumentException('Uploaded supporting document is missing or expired. Please upload again.');
        }

        $staged = $entry['staged'];
        $ocr = $entry['ocr_result'];

        $maskedReviewed = [
            'full_name'  => trim((string) ($reviewedFields['full_name'] ?? '')),
            'masked_id'  => $this->privacyParser->maskAadhaarText(trim((string) ($reviewedFields['masked_id'] ?? ''))),
            'dob_or_yob' => trim((string) ($reviewedFields['dob_or_yob'] ?? '')),
            'gender'     => trim((string) ($reviewedFields['gender'] ?? '')),
            'address'    => $this->privacyParser->maskAadhaarText(trim((string) ($reviewedFields['address'] ?? ''))),
        ];

        if ($this->privacyParser->containsUnmasked12DigitAadhaar((string) ($reviewedFields['masked_id'] ?? ''))
            && $this->docTypeRequiresMasking((string) $staged['doc_type_code'])) {
            throw new InvalidArgumentException('Full 12-digit unmasked Aadhaar numbers cannot be stored. Provide masked format (XXXX-XXXX-1234).');
        }

        $documentId = $this->vault->commitStagedVisitorDocument($staged, $applicationId, $personId);
        $ocrJobId = Security::uuidV4();
        $now = Security::utcNow();

        $payloadJson = $ocr['sanitized_payload'] !== null
            ? json_encode($ocr['sanitized_payload'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;

        $jobSql = sprintf(
            'INSERT INTO ocr_jobs (
                ocr_job_id, document_id, engine_name, ocr_status, confidence_score,
                unmasked_aadhaar_detected, is_authenticity_proof,
                extracted_name, extracted_masked_id, extracted_dob_or_yob, extracted_gender, extracted_address,
                extracted_payload_jsonb, processing_duration_ms, error_message, processed_at
            ) VALUES (
                %s, %s, :eng, :stat, :conf,
                :unmasked, FALSE,
                :ename, :emasked, :edob, :egender, :eaddr,
                %s, :dur, :err, :pat
            )',
            $this->db->castUuid(':jid'),
            $this->db->castUuid(':did'),
            $this->db->castJsonb(':pjson')
        );

        $stmtJob = $this->db->pdo()->prepare($jobSql);
        $stmtJob->bindValue(':jid', $ocrJobId);
        $stmtJob->bindValue(':did', $documentId);
        $stmtJob->bindValue(':eng', (string) $ocr['engine_name']);
        $stmtJob->bindValue(':stat', (string) $ocr['ocr_status']);
        $stmtJob->bindValue(':conf', $ocr['confidence_score']);
        $stmtJob->bindValue(':unmasked', (bool) $ocr['unmasked_aadhaar_detected'], PDO::PARAM_BOOL);
        $stmtJob->bindValue(':ename', $ocr['extracted_name']);
        $stmtJob->bindValue(':emasked', $ocr['extracted_masked_id']);
        $stmtJob->bindValue(':edob', $ocr['extracted_dob_or_yob']);
        $stmtJob->bindValue(':egender', $ocr['extracted_gender']);
        $stmtJob->bindValue(':eaddr', $ocr['extracted_address']);
        $stmtJob->bindValue(':pjson', $payloadJson);
        $stmtJob->bindValue(':dur', (int) ($ocr['processing_duration_ms'] ?? 0), PDO::PARAM_INT);
        $stmtJob->bindValue(':err', $ocr['error_message']);
        $stmtJob->bindValue(':pat', $now);
        $stmtJob->execute();

        $correctedFields = [];
        $compareMap = [
            'full_name'  => 'extracted_name',
            'masked_id'  => 'extracted_masked_id',
            'dob_or_yob' => 'extracted_dob_or_yob',
            'gender'     => 'extracted_gender',
            'address'    => 'extracted_address',
        ];
        foreach ($compareMap as $userKey => $ocrKey) {
            $ocrVal = trim((string) ($ocr[$ocrKey] ?? ''));
            $usrVal = trim((string) ($maskedReviewed[$userKey] ?? ''));
            if ($ocrVal !== '' && strcasecmp($ocrVal, $usrVal) !== 0) {
                $correctedFields[] = $userKey;
            }
        }
        $wasCorrected = $correctedFields !== [];

        $revSql = sprintf(
            'INSERT INTO ocr_reviews (
                ocr_review_id, ocr_job_id, application_id, reviewed_by_visitor,
                was_manually_corrected, corrected_fields_jsonb, final_confirmed_values_jsonb, reviewed_at
            ) VALUES (%s, %s, %s, TRUE, :wcorr, %s, %s, :rat)',
            $this->db->castUuid(':rid'),
            $this->db->castUuid(':jid'),
            $this->db->castUuid(':aid'),
            $this->db->castJsonb(':cfields'),
            $this->db->castJsonb(':fvals')
        );
        $stmtRev = $this->db->pdo()->prepare($revSql);
        $stmtRev->bindValue(':rid', Security::uuidV4());
        $stmtRev->bindValue(':jid', $ocrJobId);
        $stmtRev->bindValue(':aid', $applicationId);
        $stmtRev->bindValue(':wcorr', $wasCorrected, PDO::PARAM_BOOL);
        $stmtRev->bindValue(':cfields', json_encode($correctedFields, JSON_THROW_ON_ERROR));
        $stmtRev->bindValue(':fvals', json_encode($maskedReviewed, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $stmtRev->bindValue(':rat', $now);
        $stmtRev->execute();

        unset($_SESSION[self::SESSION_STAGED_KEY][$stagedToken]);

        return [
            'document_id'            => $documentId,
            'ocr_job_id'             => $ocrJobId,
            'was_manually_corrected' => $wasCorrected,
        ];
    }

    private function docTypeSupportsOcr(string $docTypeCode): bool
    {
        $stmt = $this->db->pdo()->prepare('SELECT supports_ocr FROM document_types WHERE doc_type_code = :c');
        $stmt->execute([':c' => $docTypeCode]);
        return (bool) $stmt->fetchColumn();
    }

    private function docTypeRequiresMasking(string $docTypeCode): bool
    {
        $stmt = $this->db->pdo()->prepare('SELECT aadhaar_masking_required FROM document_types WHERE doc_type_code = :c');
        $stmt->execute([':c' => $docTypeCode]);
        return (bool) $stmt->fetchColumn();
    }
}
