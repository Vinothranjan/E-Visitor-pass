<?php
declare(strict_types=1);

namespace Cvms\Admin;

use Cvms\Auth\RbacService;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use Cvms\Integration\CaseLookupResult;
use Cvms\Integration\CaseVerificationService;
use Cvms\Notification\NotificationService;
use Cvms\Pass\CaseVerificationClassifier;
use Cvms\Pass\PassGenerationService;
use InvalidArgumentException;
use PDO;

/**
 * Admin Visitor Application Verification, Approval, Pass Oversight & Revocation Service (M-14).
 * Integrates M-6 pass generation, M-7 status tracking, M-24 CNR re-verification, and M-21 audit logs.
 */
final class VisitorApprovalService
{
    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private PassGenerationService $passService,
        private CaseVerificationService $caseService,
        private NotificationService $notifications,
        private AuditLogger $audit
    ) {
    }

    public function listApplications(string $filter = 'PENDING_APPROVALS', string $search = '', int $limit = 100): array
    {
        $pdo = $this->db->pdo();
        $where = [];
        $params = [];

        if ($filter === 'PENDING_APPROVALS') {
            $where[] = "a.requires_admin_approval = TRUE AND a.workflow_status IN ('SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED')";
        } elseif ($filter === 'PASSES') {
            $where[] = 'vp.pass_id IS NOT NULL';
        } elseif ($filter === 'APPROVAL_HISTORY') {
            $where[] = 'a.requires_admin_approval = TRUE';
        }

        $q = trim($search);
        if ($q !== '') {
            $where[] = '(upper(a.reference_number) LIKE :q OR upper(coalesce(vp.pass_number, \'\')) LIKE :q OR lower(act_p.full_name) LIKE :ql OR lower(coalesce(cr.cnr_number, \'\')) LIKE :ql)';
            $params[':q'] = '%' . strtoupper($q) . '%';
            $params[':ql'] = '%' . mb_strtolower($q) . '%';
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "SELECT a.application_id, a.reference_number, a.application_mode, a.requested_visit_date,
                       a.requires_admin_approval, a.workflow_status, a.submitted_at,
                       vc.category_code, vc.display_name AS category_name,
                       pur.purpose_code, pur.display_name AS purpose_name,
                       act_p.full_name AS visitor_name, act_p.mobile_number AS visitor_mobile,
                       app_p.full_name AS applicant_name,
                       cr.cnr_number, cr.lookup_outcome, cr.is_officially_verified, cr.official_case_status, cr.cnr_recheck_outcome,
                       vp.pass_id, vp.pass_number, vp.pass_status, vp.valid_from_date, vp.valid_until_date, vp.valid_until_time
                FROM visitor_applications a
                JOIN visitor_categories vc ON vc.category_id = a.category_id
                JOIN visit_purposes pur ON pur.purpose_id = a.purpose_id
                JOIN visitor_persons act_p ON act_p.person_id = a.actual_visitor_person_id
                JOIN visitor_persons app_p ON app_p.person_id = a.applicant_person_id
                LEFT JOIN case_records cr ON cr.application_id = a.application_id
                LEFT JOIN visitor_passes vp ON vp.pass_id = (
                    SELECT p2.pass_id FROM visitor_passes p2
                    WHERE p2.application_id = a.application_id
                    ORDER BY p2.issued_at DESC LIMIT 1
                )
                {$whereSql}
                ORDER BY a.submitted_at DESC
                LIMIT :lim";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['case_verification'] = CaseVerificationClassifier::classify(
                $r['lookup_outcome'] !== null ? $r : null,
                (string) $r['purpose_code'],
                (string) $r['workflow_status']
            );
            $r['effective_pass_status'] = $r['pass_id'] !== null
                ? $this->passService->evaluateEffectiveStatus($r)
                : null;
        }

        return $rows;
    }

    public function getApplicationDetail(string $applicationId): array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $applicationId)) {
            throw new InvalidArgumentException('Invalid visitor application identifier.');
        }

        $pdo = $this->db->pdo();
        $sql = sprintf(
            'SELECT a.*,
                    vc.category_code, vc.primary_group, vc.display_name AS category_name,
                    pur.purpose_code, pur.display_name AS purpose_name,
                    app_p.full_name AS applicant_name, app_p.mobile_number AS applicant_mobile, app_p.email AS applicant_email,
                    app_p.gov_id_masked_number AS applicant_masked_id,
                    act_p.full_name AS visitor_name, act_p.mobile_number AS visitor_mobile, act_p.email AS visitor_email,
                    act_p.gender AS visitor_gender, act_p.date_of_birth AS visitor_dob, act_p.address_text AS visitor_address,
                    act_p.gov_id_masked_number AS visitor_masked_id,
                    hold_p.full_name AS pass_holder_name, hold_p.mobile_number AS pass_holder_mobile,
                    hold_p.gov_id_masked_number AS pass_holder_masked_id
             FROM visitor_applications a
             JOIN visitor_categories vc ON vc.category_id = a.category_id
             JOIN visit_purposes pur ON pur.purpose_id = a.purpose_id
             JOIN visitor_persons app_p ON app_p.person_id = a.applicant_person_id
             JOIN visitor_persons act_p ON act_p.person_id = a.actual_visitor_person_id
             JOIN visitor_persons hold_p ON hold_p.person_id = a.pass_holder_person_id
             WHERE a.application_id = %s',
            $this->db->castUuid(':aid')
        );
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':aid' => $applicationId]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            throw new InvalidArgumentException('Visitor application not found.');
        }

        $litStmt = $pdo->prepare(sprintf('SELECT * FROM litigant_application_details WHERE application_id = %s', $this->db->castUuid(':aid')));
        $litStmt->execute([':aid' => $applicationId]);
        $litDetails = $litStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $othStmt = $pdo->prepare(sprintf('SELECT * FROM others_application_details WHERE application_id = %s', $this->db->castUuid(':aid')));
        $othStmt->execute([':aid' => $applicationId]);
        $othDetails = $othStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $caseStmt = $pdo->prepare(sprintf('SELECT * FROM case_records WHERE application_id = %s', $this->db->castUuid(':aid')));
        $caseStmt->execute([':aid' => $applicationId]);
        $caseRow = $caseStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $docStmt = $pdo->prepare(sprintf(
            'SELECT d.*, dt.doc_type_code, dt.display_name AS doc_type_name,
                    oj.ocr_status, oj.engine_name, oj.is_authenticity_proof, oj.extracted_name, oj.extracted_masked_id,
                    orec.was_manually_corrected, orec.corrected_fields_jsonb, orec.final_confirmed_values_jsonb
             FROM documents d
             JOIN document_types dt ON dt.doc_type_id = d.doc_type_id
             LEFT JOIN ocr_jobs oj ON oj.document_id = d.document_id
             LEFT JOIN ocr_reviews orec ON orec.application_id = d.application_id
             WHERE d.application_id = %s
             ORDER BY d.uploaded_at DESC',
            $this->db->castUuid(':aid')
        ));
        $docStmt->execute([':aid' => $applicationId]);
        $documents = $docStmt->fetchAll(PDO::FETCH_ASSOC);

        $histStmt = $pdo->prepare(sprintf(
            'SELECT * FROM application_status_history WHERE application_id = %s ORDER BY changed_at ASC',
            $this->db->castUuid(':aid')
        ));
        $histStmt->execute([':aid' => $applicationId]);
        $statusHistory = $histStmt->fetchAll(PDO::FETCH_ASSOC);

        $passStmt = $pdo->prepare(sprintf(
            'SELECT * FROM visitor_passes WHERE application_id = %s ORDER BY issued_at DESC',
            $this->db->castUuid(':aid')
        ));
        $passStmt->execute([':aid' => $applicationId]);
        $passes = $passStmt->fetchAll(PDO::FETCH_ASSOC);

        $downloads = [];
        $passHistory = [];
        foreach ($passes as &$p) {
            $p['effective_status'] = $this->passService->evaluateEffectiveStatus($p);

            $dlStmt = $pdo->prepare(sprintf(
                'SELECT * FROM pass_downloads WHERE pass_id = %s ORDER BY downloaded_at DESC',
                $this->db->castUuid(':pid')
            ));
            $dlStmt->execute([':pid' => $p['pass_id']]);
            $downloads = array_merge($downloads, $dlStmt->fetchAll(PDO::FETCH_ASSOC));

            $phStmt = $pdo->prepare(sprintf(
                'SELECT * FROM pass_status_history WHERE pass_id = %s ORDER BY changed_at ASC',
                $this->db->castUuid(':pid')
            ));
            $phStmt->execute([':pid' => $p['pass_id']]);
            $passHistory = array_merge($passHistory, $phStmt->fetchAll(PDO::FETCH_ASSOC));
        }

        $auditStmt = $pdo->prepare(
            "SELECT * FROM audit_logs
             WHERE (target_entity_type = 'visitor_applications' AND target_entity_id = :aid)
                OR (target_entity_type = 'visitor_passes' AND target_entity_id IN (
                    SELECT CAST(pass_id AS TEXT) FROM visitor_passes WHERE application_id = " . $this->db->castUuid(':aid2') . "
                ))
             ORDER BY occurred_at DESC
             LIMIT 30"
        );
        $auditStmt->execute([':aid' => $applicationId, ':aid2' => $applicationId]);
        $audits = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'application'       => $app,
            'litigant_details'  => $litDetails,
            'others_details'    => $othDetails,
            'case_record'       => $caseRow,
            'case_verification' => CaseVerificationClassifier::classify(
                $caseRow,
                (string) $app['purpose_code'],
                (string) $app['workflow_status']
            ),
            'documents'         => $documents,
            'status_history'    => $statusHistory,
            'passes'            => $passes,
            'pass_history'      => $passHistory,
            'downloads'         => $downloads,
            'audit_logs'        => $audits,
        ];
    }

    public function markUnderVerification(array $adminUser, string $applicationId, string $notes = ''): void
    {
        $this->db->transaction(function (Database $db) use ($adminUser, $applicationId, $notes): void {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(sprintf(
                'SELECT application_id, reference_number, workflow_status, requires_admin_approval FROM visitor_applications WHERE application_id = %s%s',
                $db->castUuid(':aid'),
                $db->forUpdate()
            ));
            $stmt->execute([':aid' => $applicationId]);
            $app = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$app) {
                throw new InvalidArgumentException('Application not found.');
            }
            if ((string) $app['workflow_status'] !== 'SUBMITTED') {
                throw new InvalidArgumentException('Only SUBMITTED applications can move to UNDER_VERIFICATION (current: ' . $app['workflow_status'] . ').');
            }

            $now = Security::utcNow();
            $adminId = (string) $adminUser['user_id'];
            $pdo->prepare(sprintf(
                "UPDATE visitor_applications SET workflow_status = 'UNDER_VERIFICATION', updated_at = :uat WHERE application_id = %s",
                $db->castUuid(':aid')
            ))->execute([':uat' => $now, ':aid' => $applicationId]);

            $this->insertAppHistory(
                $applicationId,
                'SUBMITTED',
                'UNDER_VERIFICATION',
                $adminId,
                trim($notes) !== '' ? trim($notes) : 'Picked up for Administrator verification',
                $now
            );

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'VISITOR_APPLICATION',
                'VISITOR_APPLICATION_UNDER_VERIFICATION',
                'visitor_applications',
                $applicationId,
                'SUCCESS',
                trim($notes) ?: 'Status moved to UNDER_VERIFICATION',
                ['workflow_status' => 'SUBMITTED'],
                ['workflow_status' => 'UNDER_VERIFICATION', 'reference_number' => $app['reference_number']]
            );
        });
    }

    /**
     * Triggers live M-24 CNR lookup for an existing application without ever inventing data.
     */
    public function reverifyCnrForApplication(array $adminUser, string $applicationId): CaseLookupResult
    {
        $pdo = $this->db->pdo();
        $stmt = $pdo->prepare(sprintf(
            'SELECT cr.case_record_id, cr.cnr_number, cr.is_officially_verified
             FROM case_records cr
             WHERE cr.application_id = %s',
            $this->db->castUuid(':aid')
        ));
        $stmt->execute([':aid' => $applicationId]);
        $caseRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$caseRow || empty($caseRow['cnr_number'])) {
            throw new InvalidArgumentException('No CNR number is recorded for this application.');
        }

        $result = $this->caseService->lookupAndCache((string) $caseRow['cnr_number']);
        $now = Security::utcNow();
        $adminId = (string) $adminUser['user_id'];

        $this->db->transaction(function (Database $db) use ($adminUser, $adminId, $applicationId, $result, $now): void {
            $p = $db->pdo();
            if ($result->status === CaseLookupResult::STATUS_FOUND_VERIFIED && $result->isOfficiallyVerified) {
                $snap = json_encode($result->rawSnapshot ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $upd = sprintf(
                    "UPDATE case_records
                     SET lookup_outcome = 'FOUND_VERIFIED', is_officially_verified = TRUE,
                         official_case_number = :ocn, official_case_title = :oct, official_court_name = :ocourt,
                         official_petitioner = :opet, official_respondent = :ores,
                         official_case_stage = :ostg, official_case_status = :ocstat,
                         official_hearing_date = :ohd, official_snapshot_jsonb = %s,
                         official_fetched_at = :ofetch,
                         cnr_recheck_outcome = 'FOUND_VERIFIED', cnr_last_rechecked_at = :rcat
                     WHERE application_id = %s",
                    $db->castJsonb(':osnap'),
                    $db->castUuid(':aid')
                );
                $p->prepare($upd)->execute([
                    ':ocn'    => $result->caseNumber,
                    ':oct'    => $result->caseTitle,
                    ':ocourt' => $result->courtName,
                    ':opet'   => $result->petitioner,
                    ':ores'   => $result->respondent,
                    ':ostg'   => $result->caseStage,
                    ':ocstat' => $result->caseStatus,
                    ':ohd'    => $result->officialHearingDate,
                    ':osnap'  => $snap,
                    ':ofetch' => $now,
                    ':rcat'   => $now,
                    ':aid'    => $applicationId,
                ]);
            } else {
                // Never upgrade is_officially_verified when official lookup did not succeed
                $upd = sprintf(
                    'UPDATE case_records
                     SET cnr_recheck_outcome = :rco, cnr_last_rechecked_at = :rcat
                     WHERE application_id = %s',
                    $db->castUuid(':aid')
                );
                $p->prepare($upd)->execute([
                    ':rco'  => $result->status,
                    ':rcat' => $now,
                    ':aid'  => $applicationId,
                ]);
            }

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'CNR_INTEGRATION',
                'ADMIN_CNR_RECHECK',
                'case_records',
                $applicationId,
                $result->isOfficiallyVerified ? 'SUCCESS' : 'FAILURE',
                'CNR re-check result: ' . $result->status
            );
        });

        return $result;
    }

    /**
     * Approves an eligible approval-gated application and invokes M-6 pass generation
     * when pass.auto_issue_after_admin_approve is enabled.
     * Rejects bypassing official hearing-date validation on CASE_HEARING applications.
     */
    public function approveApplication(array $adminUser, string $applicationId, string $internalNotes = ''): array
    {
        $res = $this->db->transaction(function (Database $db) use ($adminUser, $applicationId, $internalNotes): array {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(sprintf(
                'SELECT a.*, pur.purpose_code,
                        app_p.email AS applicant_email, app_p.mobile_number AS applicant_mobile,
                        hold_p.email AS holder_email, hold_p.mobile_number AS holder_mobile
                 FROM visitor_applications a
                 JOIN visit_purposes pur ON pur.purpose_id = a.purpose_id
                 JOIN visitor_persons app_p ON app_p.person_id = a.applicant_person_id
                 JOIN visitor_persons hold_p ON hold_p.person_id = a.pass_holder_person_id
                 WHERE a.application_id = %s%s',
                $db->castUuid(':aid'),
                $db->forUpdate()
            ));
            $stmt->execute([':aid' => $applicationId]);
            $app = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$app) {
                throw new InvalidArgumentException('Visitor application not found.');
            }
            if (!in_array((string) $app['workflow_status'], ['SUBMITTED', 'UNDER_VERIFICATION'], true)) {
                throw new InvalidArgumentException('Application has already been processed (current status: ' . $app['workflow_status'] . ').');
            }

            // Enforce Phase 6 Sec 4: Admin approval MUST NOT bypass official hearing-date validation
            if (strtoupper((string) $app['purpose_code']) === 'CASE_HEARING') {
                $caseStmt = $pdo->prepare(sprintf('SELECT * FROM case_records WHERE application_id = %s', $db->castUuid(':aid')));
                $caseStmt->execute([':aid' => $applicationId]);
                $caseRow = $caseStmt->fetch(PDO::FETCH_ASSOC);
                if (!$caseRow || empty($caseRow['is_officially_verified']) || (string) $caseRow['lookup_outcome'] !== 'FOUND_VERIFIED') {
                    throw new InvalidArgumentException(
                        'Cannot approve a Case Hearing application without an officially verified CNR hearing date from M-24.'
                    );
                }
                if (strtoupper((string) ($caseRow['official_case_status'] ?? '')) === 'DISPOSED') {
                    throw new InvalidArgumentException('Case is DISPOSED in official court records.');
                }
                if ((string) $caseRow['official_hearing_date'] !== (string) $app['requested_visit_date']) {
                    throw new InvalidArgumentException('Requested visit date does not match official court hearing date.');
                }
            }

            $now = Security::utcNow();
            $adminId = (string) $adminUser['user_id'];
            $prevStatus = (string) $app['workflow_status'];

            $updSql = sprintf(
                "UPDATE visitor_applications
                 SET workflow_status = 'APPROVED', reviewed_by_admin_id = %s, reviewed_at = :rat,
                     internal_admin_notes = :notes, updated_at = :uat
                 WHERE application_id = %s",
                $db->castUuid(':admin_id'),
                $db->castUuid(':aid')
            );
            $pdo->prepare($updSql)->execute([
                ':admin_id' => $adminId,
                ':rat'      => $now,
                ':notes'    => trim($internalNotes) !== '' ? trim($internalNotes) : null,
                ':uat'      => $now,
                ':aid'      => $applicationId,
            ]);

            $this->insertAppHistory(
                $applicationId,
                $prevStatus,
                'APPROVED',
                $adminId,
                trim($internalNotes) !== '' ? trim($internalNotes) : 'Application approved by Administrator',
                $now
            );

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'VISITOR_APPLICATION',
                'VISITOR_APPLICATION_APPROVED',
                'visitor_applications',
                $applicationId,
                'SUCCESS',
                trim($internalNotes) ?: 'Approved by Administrator',
                ['workflow_status' => $prevStatus],
                ['workflow_status' => 'APPROVED', 'reference_number' => $app['reference_number']]
            );

            $issuedPass = null;
            $finalStatus = 'APPROVED';
            if ($this->settings->getBool('pass.auto_issue_after_admin_approve', true)) {
                $issuedPass = $this->passService->issuePassWithinTransaction($applicationId, 'ADMIN_APPROVED', $adminId);
                $finalStatus = 'PASS_GENERATED';
            }

            return [
                'application_id'   => $applicationId,
                'reference_number' => (string) $app['reference_number'],
                'workflow_status'  => $finalStatus,
                'requested_date'   => (string) $app['requested_visit_date'],
                'notify_email'     => $app['holder_email'] ?? $app['applicant_email'],
                'notify_mobile'    => $app['holder_mobile'] ?? $app['applicant_mobile'],
                'pass'             => $issuedPass,
            ];
        });

        if (!empty($res['pass']['pass_number'])) {
            $this->notifications->notifyPassGenerated(
                $res['application_id'],
                $res['reference_number'],
                (string) $res['pass']['pass_number'],
                $res['notify_email'],
                $res['notify_mobile'],
                $res['requested_date']
            );
        }

        return $res;
    }

    /**
     * Triggers pass generation manually for an APPROVED application when auto-issue-after-approve is disabled.
     */
    public function issuePassForApprovedApplication(array $adminUser, string $applicationId): array
    {
        $res = $this->passService->issuePassWithinTransaction(
            $applicationId,
            'ADMIN_APPROVED',
            (string) $adminUser['user_id']
        );
        $detail = $this->getApplicationDetail($applicationId);
        $app = $detail['application'];
        $this->notifications->notifyPassGenerated(
            $applicationId,
            (string) $app['reference_number'],
            (string) $res['pass_number'],
            $app['applicant_email'] ?? $app['visitor_email'],
            $app['applicant_mobile'] ?? $app['visitor_mobile'],
            (string) $app['requested_visit_date']
        );
        return $res;
    }

    public function reissuePass(array $adminUser, string $applicationId, string $reason): array
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('A valid reason (at least 5 characters) is mandatory for reissuing a pass.');
        }

        $res = $this->passService->issuePassWithinTransaction(
            $applicationId,
            'ADMIN_REISSUED',
            (string) $adminUser['user_id'],
            true,
            $cleanReason
        );

        $detail = $this->getApplicationDetail($applicationId);
        $app = $detail['application'];
        $this->notifications->notifyPassGenerated(
            $applicationId,
            (string) $app['reference_number'],
            (string) $res['pass_number'],
            $app['applicant_email'] ?? $app['visitor_email'],
            $app['applicant_mobile'] ?? $app['visitor_mobile'],
            (string) $app['requested_visit_date']
        );
        return $res;
    }

    public function revokePass(array $adminUser, string $passId, string $reason): array
    {
        $res = $this->passService->revokePass($adminUser, $passId, $reason, 'CANCELLED');
        $this->notifications->notifyPassRevoked(
            $res['application_id'],
            $res['pass_number'],
            $reason,
            $res['holder_email'],
            $res['holder_mobile']
        );
        return $res;
    }

    public function rejectApplication(array $adminUser, string $applicationId, string $publicReason, string $internalNotes = ''): void
    {
        $cleanPublicReason = trim($publicReason);
        if ($cleanPublicReason === '' || mb_strlen($cleanPublicReason) < 5) {
            throw new InvalidArgumentException('A public rejection reason (at least 5 characters) is mandatory.');
        }

        $res = $this->db->transaction(function (Database $db) use ($adminUser, $applicationId, $cleanPublicReason, $internalNotes): array {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(sprintf(
                'SELECT a.*, app_p.email AS applicant_email, app_p.mobile_number AS applicant_mobile
                 FROM visitor_applications a
                 JOIN visitor_persons app_p ON app_p.person_id = a.applicant_person_id
                 WHERE a.application_id = %s%s',
                $db->castUuid(':aid'),
                $db->forUpdate()
            ));
            $stmt->execute([':aid' => $applicationId]);
            $app = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$app) {
                throw new InvalidArgumentException('Visitor application not found.');
            }
            if (!in_array((string) $app['workflow_status'], ['SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED'], true)) {
                throw new InvalidArgumentException('Cannot reject application in status ' . $app['workflow_status'] . '.');
            }

            $now = Security::utcNow();
            $adminId = (string) $adminUser['user_id'];
            $prevStatus = (string) $app['workflow_status'];

            $updSql = sprintf(
                "UPDATE visitor_applications
                 SET workflow_status = 'REJECTED', reviewed_by_admin_id = %s, reviewed_at = :rat,
                     public_rejection_reason = :prr, internal_admin_notes = :notes, updated_at = :uat
                 WHERE application_id = %s",
                $db->castUuid(':admin_id'),
                $db->castUuid(':aid')
            );
            $pdo->prepare($updSql)->execute([
                ':admin_id' => $adminId,
                ':rat'      => $now,
                ':prr'      => $cleanPublicReason,
                ':notes'    => trim($internalNotes) !== '' ? trim($internalNotes) : null,
                ':uat'      => $now,
                ':aid'      => $applicationId,
            ]);

            $this->insertAppHistory($applicationId, $prevStatus, 'REJECTED', $adminId, $cleanPublicReason, $now);

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'VISITOR_APPLICATION',
                'VISITOR_APPLICATION_REJECTED',
                'visitor_applications',
                $applicationId,
                'SUCCESS',
                $cleanPublicReason,
                ['workflow_status' => $prevStatus],
                ['workflow_status' => 'REJECTED', 'reference_number' => $app['reference_number']]
            );

            return [
                'application_id'   => $applicationId,
                'reference_number' => (string) $app['reference_number'],
                'email'            => $app['applicant_email'],
                'mobile'           => $app['applicant_mobile'],
            ];
        });

        $this->notifications->notifyApplicationRejected(
            $res['application_id'],
            $res['reference_number'],
            $cleanPublicReason,
            $res['email'],
            $res['mobile']
        );
    }

    private function insertAppHistory(
        string $appId,
        ?string $fromStatus,
        string $toStatus,
        ?string $changedByUserId,
        string $note,
        string $now
    ): void {
        $sql = sprintf(
            'INSERT INTO application_status_history (
                status_history_id, application_id, from_status, to_status, changed_by_user_id, change_note, changed_at
            ) VALUES (%s, %s, :from_s, :to_s, %s, :note, :at)',
            $this->db->castUuid(':shid'),
            $this->db->castUuid(':aid'),
            $this->db->castUuid(':uid')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':shid'   => Security::uuidV4(),
            ':aid'    => $appId,
            ':from_s' => $fromStatus,
            ':to_s'   => $toStatus,
            ':uid'    => $changedByUserId,
            ':note'   => $note,
            ':at'     => $now,
        ]);
    }
}
