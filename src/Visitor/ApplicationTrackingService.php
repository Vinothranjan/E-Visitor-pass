<?php
declare(strict_types=1);

namespace Cvms\Visitor;

use Cvms\Core\Database;
use Cvms\Core\RateLimiter;
use Cvms\Core\Security;
use Cvms\Pass\CaseVerificationClassifier;
use Cvms\Pass\PassGenerationService;
use InvalidArgumentException;
use PDO;

/**
 * Selective Application Tracking Service (M-7).
 * Applies strictly to applications requiring the Admin verification/approval process.
 * Protects against enumeration/IDOR via Reference Number + Registered Mobile check & rate limiting.
 */
final class ApplicationTrackingService
{
    public function __construct(
        private Database $db,
        private RateLimiter $rateLimiter,
        private ?PassGenerationService $passService = null
    ) {
    }

    public function trackApplication(string $referenceNumber, string $mobileNumber): array
    {
        $ref = strtoupper(trim($referenceNumber));
        $mob = preg_replace('/\D+/', '', trim($mobileNumber)) ?? '';

        if ($ref === '' || mb_strlen($mob) < 7) {
            throw new InvalidArgumentException('Reference number and registered mobile number are required.');
        }

        $bucket = 'track_m7:ip:' . Security::clientIp();
        if ($this->rateLimiter->checkBlockedSeconds($bucket) > 0) {
            throw new InvalidArgumentException('Too many tracking attempts. Please wait a few minutes before retrying.');
        }
        $this->rateLimiter->recordHit($bucket, 'TRACKING_M7', 25, 300, 300);

        // NOTE: Never select or expose internal_admin_notes on public tracking (M-7 Sec 6.6)
        $sql = 'SELECT a.application_id, a.reference_number, a.application_mode, a.requested_visit_date,
                       a.requires_admin_approval, a.workflow_status, a.public_rejection_reason,
                       a.submitted_at, a.updated_at,
                       vc.category_code, vc.display_name AS category_name,
                       vp.purpose_code, vp.display_name AS purpose_name,
                       app_p.mobile_number AS applicant_mobile,
                       act_p.mobile_number AS visitor_mobile,
                       act_p.full_name AS visitor_name,
                       holder.full_name AS pass_holder_name
                FROM visitor_applications a
                JOIN visitor_categories vc ON vc.category_id = a.category_id
                JOIN visit_purposes vp ON vp.purpose_id = a.purpose_id
                JOIN visitor_persons app_p ON app_p.person_id = a.applicant_person_id
                JOIN visitor_persons act_p ON act_p.person_id = a.actual_visitor_person_id
                JOIN visitor_persons holder ON holder.person_id = a.pass_holder_person_id
                WHERE upper(a.reference_number) = :ref';

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':ref' => $ref]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('No matching application found for the provided Reference Number and mobile.');
        }

        $appMobDigits = preg_replace('/\D+/', '', (string) ($row['applicant_mobile'] ?? '')) ?? '';
        $visMobDigits = preg_replace('/\D+/', '', (string) ($row['visitor_mobile'] ?? '')) ?? '';
        if ($mob !== $appMobDigits && $mob !== $visMobDigits) {
            throw new InvalidArgumentException('No matching application found for the provided Reference Number and mobile.');
        }

        if (empty($row['requires_admin_approval'])) {
            throw new InvalidArgumentException(
                'Application tracking (M-7) applies only to applications requiring Admin verification/approval. This standard application did not enter Admin approval.'
            );
        }

        $pdo = $this->db->pdo();

        // Status history timeline
        $histSql = sprintf(
            'SELECT from_status, to_status, change_note, changed_at
             FROM application_status_history
             WHERE application_id = %s
             ORDER BY changed_at ASC',
            $this->db->castUuid(':aid')
        );
        $hStmt = $pdo->prepare($histSql);
        $hStmt->execute([':aid' => $row['application_id']]);
        $timeline = $hStmt->fetchAll(PDO::FETCH_ASSOC);

        // Case verification status summary (non-sensitive)
        $caseStmt = $pdo->prepare(sprintf(
            'SELECT cnr_number, lookup_outcome, is_officially_verified, official_case_status, cnr_recheck_outcome
             FROM case_records WHERE application_id = %s',
            $this->db->castUuid(':aid')
        ));
        $caseStmt->execute([':aid' => $row['application_id']]);
        $caseRow = $caseStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $caseVerification = CaseVerificationClassifier::classify(
            $caseRow,
            (string) $row['purpose_code'],
            (string) $row['workflow_status']
        );

        // Associated Pass metadata (latest issued pass for this application)
        $passStmt = $pdo->prepare(sprintf(
            'SELECT pass_id, pass_number, pass_status, valid_from_date, valid_until_date, valid_from_time, valid_until_time, revocation_reason, issued_at
             FROM visitor_passes
             WHERE application_id = %s
             ORDER BY issued_at DESC
             LIMIT 1',
            $this->db->castUuid(':aid')
        ));
        $passStmt->execute([':aid' => $row['application_id']]);
        $passRow = $passStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $passInfo = null;
        if ($passRow !== null) {
            $effStatus = $this->passService !== null
                ? $this->passService->evaluateEffectiveStatus($passRow)
                : (string) $passRow['pass_status'];

            $isEligibleDownload = ((string) $row['workflow_status'] === 'PASS_GENERATED') && ($effStatus === 'ACTIVE');

            if ($this->passService !== null && $row['workflow_status'] === 'PASS_GENERATED') {
                // Authorize verified M-7 session to view pass status / download
                $this->passService->authorizePassInSession((string) $passRow['pass_id'], (string) $row['application_id']);
            }

            $passInfo = [
                'pass_id'            => (string) $passRow['pass_id'],
                'pass_number'        => (string) $passRow['pass_number'],
                'pass_status'        => $effStatus,
                'valid_from_date'    => (string) $passRow['valid_from_date'],
                'valid_until_date'   => (string) $passRow['valid_until_date'],
                'revocation_reason'  => $passRow['revocation_reason'],
                'download_eligible'  => $isEligibleDownload,
            ];
        }

        $latestNote = null;
        if ($timeline !== []) {
            $last = $timeline[count($timeline) - 1];
            $latestNote = $last['change_note'] ?? null;
        }

        return [
            'application_id'          => (string) $row['application_id'],
            'reference_number'        => (string) $row['reference_number'],
            'category_code'           => (string) $row['category_code'],
            'category_name'           => (string) $row['category_name'],
            'purpose_code'            => (string) $row['purpose_code'],
            'purpose_name'            => (string) $row['purpose_name'],
            'visitor_name'            => (string) $row['visitor_name'],
            'pass_holder_name'        => (string) $row['pass_holder_name'],
            'requested_visit_date'    => (string) $row['requested_visit_date'],
            'workflow_status'         => (string) $row['workflow_status'],
            'latest_update_note'      => $latestNote,
            'public_rejection_reason' => $row['public_rejection_reason'],
            'submitted_at'            => (string) $row['submitted_at'],
            'updated_at'              => (string) $row['updated_at'],
            'case_verification'       => $caseVerification,
            'pass'                    => $passInfo,
            'timeline'                => $timeline,
        ];
    }
}
