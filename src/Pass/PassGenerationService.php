<?php
declare(strict_types=1);

namespace Cvms\Pass;

use Cvms\Auth\RbacService;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Authoritative Backend Visitor Pass Generation, Lifecycle, and Delivery Service (M-6, M-26).
 * Enforces preconditions, idempotency, row locking, configurable validity/quotas,
 * non-PII QR token binding, revocation, and download auditing.
 */
final class PassGenerationService
{
    private const SESSION_AUTHORIZED_PASSES = '_cvms_authorized_passes';

    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private QrTokenService $qrTokens,
        private QrMatrixEncoder $qrEncoder,
        private PassPdfRenderer $pdfRenderer,
        private AuditLogger $audit
    ) {
    }

    /**
     * Generates a visitor pass inside a transaction after validating all eligibility rules.
     * Idempotent: if an ACTIVE pass already exists and allowReissue is false, returns the existing pass.
     */
    public function issuePassWithinTransaction(
        string $applicationId,
        string $issuanceMode,
        ?string $issuedByUserId = null,
        bool $allowReissue = false,
        ?string $reissueReason = null
    ): array {
        if (!in_array($issuanceMode, ['AUTO_VALIDATED', 'ADMIN_APPROVED', 'ADMIN_REISSUED'], true)) {
            throw new InvalidArgumentException('Invalid pass issuance mode.');
        }

        return $this->db->transaction(function (Database $db) use (
            $applicationId,
            $issuanceMode,
            $issuedByUserId,
            $allowReissue,
            $reissueReason
        ): array {
            $pdo = $db->pdo();

            // 1. Lock the application row to serialize concurrent pass generation attempts
            $appSql = sprintf(
                'SELECT a.*, vc.category_code, vc.display_name AS category_name,
                        vp.purpose_code, vp.display_name AS purpose_name,
                        holder.full_name AS pass_holder_name, holder.gov_id_masked_number AS holder_masked_id
                 FROM visitor_applications a
                 JOIN visitor_categories vc ON vc.category_id = a.category_id
                 JOIN visit_purposes vp ON vp.purpose_id = a.purpose_id
                 JOIN visitor_persons holder ON holder.person_id = a.pass_holder_person_id
                 WHERE a.application_id = %s%s',
                $db->castUuid(':aid'),
                $db->forUpdate()
            );
            $stmtApp = $pdo->prepare($appSql);
            $stmtApp->execute([':aid' => $applicationId]);
            $app = $stmtApp->fetch(PDO::FETCH_ASSOC);

            if (!$app) {
                throw new InvalidArgumentException('Visitor application not found for pass generation.');
            }

            if (empty($app['declaration_accepted'])) {
                throw new InvalidArgumentException('Visitor declaration was not accepted; pass cannot be issued.');
            }
            if ((string) $app['workflow_status'] === 'REJECTED') {
                throw new InvalidArgumentException('Cannot generate a visitor pass for a rejected application.');
            }

            // 2. Idempotent duplicate check (returns existing active pass unless explicit Admin Reissue)
            $existingSql = sprintf(
                "SELECT * FROM visitor_passes WHERE application_id = %s AND pass_status = 'ACTIVE' ORDER BY issued_at DESC LIMIT 1",
                $db->castUuid(':aid')
            );
            $stmtEx = $pdo->prepare($existingSql);
            $stmtEx->execute([':aid' => $applicationId]);
            $existingPass = $stmtEx->fetch(PDO::FETCH_ASSOC);

            if ($existingPass && !$allowReissue) {
                return [
                    'was_existing'    => true,
                    'pass_id'         => (string) $existingPass['pass_id'],
                    'pass_number'     => (string) $existingPass['pass_number'],
                    'pass_status'     => (string) $existingPass['pass_status'],
                    'application_id'  => $applicationId,
                    'valid_from_date' => (string) $existingPass['valid_from_date'],
                    'valid_until_date'=> (string) $existingPass['valid_until_date'],
                    'valid_from_time' => (string) $existingPass['valid_from_time'],
                    'valid_until_time'=> (string) $existingPass['valid_until_time'],
                    'qr_token_id'     => (string) $existingPass['qr_token_id'],
                    'qr_payload'      => $this->qrTokens->reconstructTokenPayload(
                        (string) $existingPass['qr_key_version'],
                        (string) $existingPass['qr_token_id']
                    ),
                ];
            }

            // 3. Verify Admin approval gating & mandatory Case Hearing official CNR check
            $requiresApproval = !empty($app['requires_admin_approval']);
            $currentStatus = (string) $app['workflow_status'];
            if ($requiresApproval) {
                if (!in_array($issuanceMode, ['ADMIN_APPROVED', 'ADMIN_REISSUED'], true)
                    || !in_array($currentStatus, ['APPROVED', 'PASS_GENERATED'], true)
                ) {
                    throw new InvalidArgumentException('This application requires Administrator approval before generating a pass.');
                }
            }

            $purposeCode = strtoupper((string) $app['purpose_code']);
            if ($purposeCode === 'CASE_HEARING') {
                $caseStmt = $pdo->prepare(sprintf(
                    'SELECT * FROM case_records WHERE application_id = %s',
                    $db->castUuid(':aid')
                ));
                $caseStmt->execute([':aid' => $applicationId]);
                $caseRow = $caseStmt->fetch(PDO::FETCH_ASSOC);

                if (!$caseRow
                    || empty($caseRow['is_officially_verified'])
                    || (string) $caseRow['lookup_outcome'] !== 'FOUND_VERIFIED'
                ) {
                    throw new InvalidArgumentException(
                        'Case Hearing pass generation blocked: hearing date must be verified from an authorized official court data source.'
                    );
                }
                if (strtoupper((string) ($caseRow['official_case_status'] ?? '')) === 'DISPOSED') {
                    throw new InvalidArgumentException('Case is DISPOSED; Case Hearing pass cannot be generated.');
                }
                if ((string) $caseRow['official_hearing_date'] !== (string) $app['requested_visit_date']) {
                    throw new InvalidArgumentException(
                        'Case Hearing visit date does not match officially scheduled hearing date.'
                    );
                }
            }

            // 4. Verify compulsory supporting document & visitor OCR review confirmation
            $docStmt = $pdo->prepare(sprintf(
                'SELECT COUNT(*) FROM documents WHERE application_id = %s AND is_purged = FALSE',
                $db->castUuid(':aid')
            ));
            $docStmt->execute([':aid' => $applicationId]);
            if ((int) $docStmt->fetchColumn() < 1) {
                throw new InvalidArgumentException('Compulsory supporting government ID document is missing; pass cannot be issued.');
            }

            $revStmt = $pdo->prepare(sprintf(
                'SELECT COUNT(*) FROM ocr_reviews WHERE application_id = %s AND reviewed_by_visitor = TRUE',
                $db->castUuid(':aid')
            ));
            $revStmt->execute([':aid' => $applicationId]);
            if ((int) $revStmt->fetchColumn() < 1) {
                throw new InvalidArgumentException('Document review confirmation is missing; pass cannot be issued.');
            }

            // 5. Compute configurable validity & quota rules (M-22)
            $validFromDate = (string) $app['requested_visit_date'];
            $validityDays = max(1, $this->settings->getInt('pass.validity_days_default', 1));
            $validUntilDate = (new \DateTimeImmutable($validFromDate))
                ->modify('+' . ($validityDays - 1) . ' days')
                ->format('Y-m-d');
            $todayLocal = date('Y-m-d');
            if ($validUntilDate < $todayLocal) {
                throw new InvalidArgumentException('Requested visit date is in the past; cannot issue an active pass.');
            }

            $openTime = $this->normalizeSqlTime($this->settings->getString('campus.open_time', '09:30'));
            $closeTime = $this->normalizeSqlTime($this->settings->getString('campus.close_time', '17:30'));
            if ($closeTime <= $openTime) {
                $openTime = '09:30:00';
                $closeTime = '17:30:00';
            }
            $graceMinutes = max(0, $this->settings->getInt('pass.entry_grace_minutes', 15));
            $allowReentry = $this->settings->getBool('pass.allow_same_day_reentry', false);
            $dailyQuota = max(0, $this->settings->getInt('pass.daily_campus_quota', 0));

            // Enforce configurable quota (only when creating a net-new active pass)
            if ($dailyQuota > 0 && !$existingPass) {
                $qStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM visitor_passes
                     WHERE valid_from_date = :vfd AND pass_status IN ('ACTIVE', 'USED', 'COMPLETED')"
                );
                $qStmt->execute([':vfd' => $validFromDate]);
                if ((int) $qStmt->fetchColumn() >= $dailyQuota) {
                    throw new InvalidArgumentException("Daily campus visitor pass quota ({$dailyQuota}) reached for {$validFromDate}.");
                }
            }

            // If explicit reissue requested while an active pass existed, cancel old pass first
            $now = Security::utcNow();
            if ($existingPass && $allowReissue) {
                $revReason = trim((string) $reissueReason) !== ''
                    ? trim((string) $reissueReason)
                    : 'Superseded by authorized Admin pass reissue';

                $cancelSql = sprintf(
                    "UPDATE visitor_passes
                     SET pass_status = 'CANCELLED', revoked_by_admin_id = %s, revoked_at = :rat, revocation_reason = :rreason
                     WHERE pass_id = %s",
                    $db->castUuid(':admin_id'),
                    $db->castUuid(':old_pid')
                );
                $pdo->prepare($cancelSql)->execute([
                    ':admin_id' => $issuedByUserId,
                    ':rat'      => $now,
                    ':rreason'  => $revReason,
                    ':old_pid'  => $existingPass['pass_id'],
                ]);
                $this->insertPassHistory(
                    (string) $existingPass['pass_id'],
                    (string) $existingPass['pass_status'],
                    'CANCELLED',
                    $issuedByUserId,
                    $revReason,
                    $now
                );
            }

            // 6. Mint unique pass number & zero-PII HMAC QR token
            $passId = Security::uuidV4();
            $passNumber = $this->nextPassNumber($pdo);
            $tokenBundle = $this->qrTokens->mintToken();

            $metaJson = json_encode([
                'validity_days'       => $validityDays,
                'entry_grace_minutes' => $graceMinutes,
                'allow_reentry'       => $allowReentry,
                'issuance_mode'       => $issuanceMode,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            $insPassSql = sprintf(
                "INSERT INTO visitor_passes (
                    pass_id, application_id, pass_holder_person_id, pass_number,
                    qr_token_id, qr_token_hash, qr_key_version, issuance_mode,
                    valid_from_date, valid_until_date, valid_from_time, valid_until_time,
                    allow_reentry, validity_metadata_jsonb, pass_status, issued_by_user_id, issued_at
                ) VALUES (
                    %s, %s, %s, :pno,
                    %s, :qhash, :qver, :imode,
                    :vfd, :vud, :vft, :vut,
                    :reentry, %s, 'ACTIVE', %s, :iat
                )",
                $db->castUuid(':pid'),
                $db->castUuid(':aid'),
                $db->castUuid(':holder_id'),
                $db->castUuid(':qtid'),
                $db->castJsonb(':vmeta'),
                $db->castUuid(':ibuid')
            );
            $stmtPass = $pdo->prepare($insPassSql);
            $stmtPass->bindValue(':pid', $passId);
            $stmtPass->bindValue(':aid', $applicationId);
            $stmtPass->bindValue(':holder_id', (string) $app['pass_holder_person_id']);
            $stmtPass->bindValue(':pno', $passNumber);
            $stmtPass->bindValue(':qtid', $tokenBundle['qr_token_id']);
            $stmtPass->bindValue(':qhash', $tokenBundle['qr_token_hash']);
            $stmtPass->bindValue(':qver', $tokenBundle['qr_key_version']);
            $stmtPass->bindValue(':imode', $issuanceMode);
            $stmtPass->bindValue(':vfd', $validFromDate);
            $stmtPass->bindValue(':vud', $validUntilDate);
            $stmtPass->bindValue(':vft', $openTime);
            $stmtPass->bindValue(':vut', $closeTime);
            $stmtPass->bindValue(':reentry', $allowReentry, PDO::PARAM_BOOL);
            $stmtPass->bindValue(':vmeta', $metaJson);
            $stmtPass->bindValue(':ibuid', $issuedByUserId);
            $stmtPass->bindValue(':iat', $now);
            $stmtPass->execute();

            $this->insertPassHistory($passId, null, 'ACTIVE', $issuedByUserId, 'Pass issued (' . $issuanceMode . ')', $now);

            // 7. Advance visitor_applications to PASS_GENERATED cleanly
            if ($currentStatus !== 'PASS_GENERATED') {
                $updAppSql = sprintf(
                    "UPDATE visitor_applications SET workflow_status = 'PASS_GENERATED', updated_at = :uat WHERE application_id = %s",
                    $db->castUuid(':aid')
                );
                $pdo->prepare($updAppSql)->execute([':uat' => $now, ':aid' => $applicationId]);

                $histSql = sprintf(
                    "INSERT INTO application_status_history (
                        status_history_id, application_id, from_status, to_status, changed_by_user_id, change_note, changed_at
                    ) VALUES (%s, %s, :from_s, 'PASS_GENERATED', %s, :note, :cat)",
                    $db->castUuid(':shid'),
                    $db->castUuid(':aid'),
                    $db->castUuid(':uid')
                );
                $pdo->prepare($histSql)->execute([
                    ':shid'   => Security::uuidV4(),
                    ':aid'    => $applicationId,
                    ':from_s' => $currentStatus,
                    ':uid'    => $issuedByUserId,
                    ':note'   => 'Visitor pass ' . $passNumber . ' generated (' . $issuanceMode . ')',
                    ':cat'    => $now,
                ]);
            }

            $actorRole = $issuedByUserId !== null ? RbacService::ROLE_ADMIN : RbacService::ROLE_PUBLIC_VISITOR;
            $this->audit->logTransactional(
                $issuedByUserId,
                $actorRole,
                $issuedByUserId ?? (string) $app['reference_number'],
                'VISITOR_PASS',
                $allowReissue ? 'VISITOR_PASS_REISSUED' : 'VISITOR_PASS_GENERATED',
                'visitor_passes',
                $passId,
                'SUCCESS',
                $reissueReason ?? ('Pass generated via ' . $issuanceMode),
                null,
                [
                    'pass_number'     => $passNumber,
                    'application_id'  => $applicationId,
                    'reference_number'=> $app['reference_number'],
                    'valid_from_date' => $validFromDate,
                    'valid_until_date'=> $validUntilDate,
                    'qr_token_id'     => $tokenBundle['qr_token_id'],
                ]
            );

            return [
                'was_existing'     => false,
                'pass_id'          => $passId,
                'pass_number'      => $passNumber,
                'pass_status'      => 'ACTIVE',
                'application_id'   => $applicationId,
                'valid_from_date'  => $validFromDate,
                'valid_until_date' => $validUntilDate,
                'valid_from_time'  => $openTime,
                'valid_until_time' => $closeTime,
                'qr_token_id'      => $tokenBundle['qr_token_id'],
                'qr_payload'       => $tokenBundle['qr_payload'],
            ];
        });
    }

    /**
     * Revokes/cancels an existing visitor pass (Admin-only, mandatory reason, audit logged).
     */
    public function revokePass(
        array $adminUser,
        string $passId,
        string $reason,
        string $targetStatus = 'CANCELLED'
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '' || mb_strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('A clear reason (at least 5 characters) is mandatory when revoking/cancelling a pass.');
        }
        $normalizedTarget = in_array(strtoupper($targetStatus), ['CANCELLED', 'REVOKED'], true)
            ? strtoupper($targetStatus)
            : 'CANCELLED';

        return $this->db->transaction(function (Database $db) use ($adminUser, $passId, $cleanReason, $normalizedTarget): array {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(sprintf(
                'SELECT vp.*, va.reference_number, holder.email AS holder_email, holder.mobile_number AS holder_mobile
                 FROM visitor_passes vp
                 JOIN visitor_applications va ON va.application_id = vp.application_id
                 JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
                 WHERE vp.pass_id = %s%s',
                $db->castUuid(':pid'),
                $db->forUpdate()
            ));
            $stmt->execute([':pid' => $passId]);
            $pass = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pass) {
                throw new InvalidArgumentException('Visitor pass not found.');
            }
            if (in_array((string) $pass['pass_status'], ['CANCELLED', 'REVOKED'], true)) {
                throw new InvalidArgumentException('Pass is already ' . $pass['pass_status'] . '.');
            }

            $now = Security::utcNow();
            $adminId = (string) $adminUser['user_id'];
            $prevStatus = (string) $pass['pass_status'];

            $updSql = sprintf(
                'UPDATE visitor_passes
                 SET pass_status = :nstat, revoked_by_admin_id = %s, revoked_at = :rat, revocation_reason = :rreason
                 WHERE pass_id = %s',
                $db->castUuid(':aid'),
                $db->castUuid(':pid')
            );
            $pdo->prepare($updSql)->execute([
                ':nstat'   => $normalizedTarget,
                ':aid'     => $adminId,
                ':rat'     => $now,
                ':rreason' => $cleanReason,
                ':pid'     => $passId,
            ]);

            $this->insertPassHistory($passId, $prevStatus, $normalizedTarget, $adminId, $cleanReason, $now);

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'VISITOR_PASS',
                'VISITOR_PASS_REVOKED',
                'visitor_passes',
                $passId,
                'SUCCESS',
                $cleanReason,
                ['pass_status' => $prevStatus],
                ['pass_status' => $normalizedTarget, 'pass_number' => $pass['pass_number']]
            );

            return [
                'pass_id'          => $passId,
                'pass_number'      => (string) $pass['pass_number'],
                'application_id'   => (string) $pass['application_id'],
                'reference_number' => (string) $pass['reference_number'],
                'pass_status'      => $normalizedTarget,
                'holder_email'     => $pass['holder_email'],
                'holder_mobile'    => $pass['holder_mobile'],
            ];
        });
    }

    /**
     * Loads complete formatted pass view details, computes effective status (including EXPIRY),
     * and reconstructs the original unchanged QR token + vector SVG.
     */
    public function getPassViewData(string $passId): array
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $passId)) {
            throw new InvalidArgumentException('Invalid visitor pass identifier.');
        }

        $pdo = $this->db->pdo();
        $sql = sprintf(
            'SELECT vp.*, va.reference_number, va.application_mode, va.purpose_description,
                    va.workflow_status, va.requires_admin_approval, va.requested_visit_date,
                    vc.category_code, vc.primary_group, vc.display_name AS category_name,
                    pur.purpose_code, pur.display_name AS purpose_name,
                    holder.full_name AS pass_holder_name, holder.gov_id_masked_number AS holder_masked_id,
                    dt.display_name AS holder_id_type_name,
                    cr.cnr_number, cr.lookup_outcome, cr.is_officially_verified,
                    cr.official_case_number, cr.official_case_status, cr.cnr_recheck_outcome,
                    cr.manual_case_number,
                    oad.observer_case_ref, oad.observer_court_name
             FROM visitor_passes vp
             JOIN visitor_applications va ON va.application_id = vp.application_id
             JOIN visitor_categories vc ON vc.category_id = va.category_id
             JOIN visit_purposes pur ON pur.purpose_id = va.purpose_id
             JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
             LEFT JOIN document_types dt ON dt.doc_type_id = holder.doc_type_id
             LEFT JOIN case_records cr ON cr.application_id = va.application_id
             LEFT JOIN others_application_details oad ON oad.application_id = va.application_id
             WHERE vp.pass_id = %s',
            $this->db->castUuid(':pid')
        );
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':pid' => $passId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('Visitor pass record not found.');
        }

        $effectiveStatus = $this->evaluateEffectiveStatus($row);
        if ($effectiveStatus === 'EXPIRED' && (string) $row['pass_status'] === 'ACTIVE') {
            $this->markPassExpired($passId);
        }

        $qrPayload = $this->qrTokens->reconstructTokenPayload(
            (string) $row['qr_key_version'],
            (string) $row['qr_token_id']
        );

        // Verify hash matches DB commitment strictly
        if (!hash_equals((string) $row['qr_token_hash'], $this->qrTokens->hashTokenDigest($qrPayload))) {
            throw new RuntimeException('Pass QR cryptographic verification mismatch.');
        }

        $caseClassifier = CaseVerificationClassifier::classify(
            $row['lookup_outcome'] !== null ? $row : null,
            (string) $row['purpose_code'],
            (string) $row['workflow_status']
        );

        $caseLine = 'Not Applicable';
        if (!empty($row['cnr_number'])) {
            $caseLine = (string) $row['cnr_number'];
            if (!empty($row['official_case_number'])) {
                $caseLine .= ' (' . $row['official_case_number'] . ')';
            } elseif (!empty($row['manual_case_number'])) {
                $caseLine .= ' (' . $row['manual_case_number'] . ')';
            }
        } elseif (!empty($row['observer_case_ref'])) {
            $caseLine = (string) $row['observer_case_ref'] . ' · ' . (string) ($row['observer_court_name'] ?? '');
        }

        $courtName = $this->settings->getString('campus.court_name', 'District & Sessions Court Campus');
        $allowedFormatsRaw = $this->settings->getString('pass.download_formats', '["PDF","PNG_QR","PRINT_HTML"]');
        $allowedFormats = json_decode($allowedFormatsRaw, true);
        if (!is_array($allowedFormats)) {
            $allowedFormats = ['PDF', 'PNG_QR', 'PRINT_HTML'];
        }

        $svgQr = ($effectiveStatus === 'ACTIVE') ? $this->qrEncoder->toSvg($qrPayload, 7, 4) : '';

        return [
            'pass_id'               => (string) $row['pass_id'],
            'application_id'        => (string) $row['application_id'],
            'pass_number'           => (string) $row['pass_number'],
            'reference_number'      => (string) $row['reference_number'],
            'court_name'            => $courtName,
            'pass_holder_name'      => (string) $row['pass_holder_name'],
            'category_code'         => (string) $row['category_code'],
            'category_name'         => (string) $row['category_name'],
            'purpose_code'          => (string) $row['purpose_code'],
            'purpose_name'          => (string) $row['purpose_name'],
            'masked_gov_id'         => (string) ($row['holder_masked_id'] ?: 'Verified on File'),
            'gov_id_type_name'      => (string) ($row['holder_id_type_name'] ?? 'Government ID'),
            'valid_from_date'       => (string) $row['valid_from_date'],
            'valid_until_date'      => (string) $row['valid_until_date'],
            'valid_from_time'       => (string) $row['valid_from_time'],
            'valid_until_time'      => (string) $row['valid_until_time'],
            'allow_reentry'         => !empty($row['allow_reentry']),
            'issuance_mode'         => (string) $row['issuance_mode'],
            'stored_status'         => (string) $row['pass_status'],
            'effective_status'      => $effectiveStatus,
            'revocation_reason'     => $row['revocation_reason'],
            'case_summary_line'     => $caseLine,
            'case_verification'     => $caseClassifier,
            'qr_payload'            => $qrPayload,
            'qr_svg'                => $svgQr,
            'allowed_formats'       => $allowedFormats,
            'issued_at'             => (string) $row['issued_at'],
        ];
    }

    public function evaluateEffectiveStatus(array $passRow): string
    {
        $stored = strtoupper((string) ($passRow['pass_status'] ?? 'ACTIVE'));
        if ($stored !== 'ACTIVE') {
            return $stored;
        }

        $todayLocal = date('Y-m-d');
        $nowTimeLocal = date('H:i:s');
        $validUntilDate = (string) ($passRow['valid_until_date'] ?? '');
        $validUntilTime = $this->normalizeSqlTime((string) ($passRow['valid_until_time'] ?? '23:59:59'));

        if ($validUntilDate !== '' && $todayLocal > $validUntilDate) {
            return 'EXPIRED';
        }
        if ($validUntilDate !== '' && $todayLocal === $validUntilDate && $nowTimeLocal > $validUntilTime) {
            return 'EXPIRED';
        }

        return 'ACTIVE';
    }

    public function renderPdfDownload(string $passId, string $channel = 'SUBMISSION_SESSION'): array
    {
        $data = $this->getPassViewData($passId);
        if (!in_array('PDF', $data['allowed_formats'], true)) {
            throw new InvalidArgumentException('PDF download is currently disabled in system settings.');
        }
        $binary = $this->pdfRenderer->renderPdfBinary($data);
        $this->recordDownload($passId, 'PDF', $channel);
        return [
            'filename' => $data['pass_number'] . '.pdf',
            'mime'     => 'application/pdf',
            'bytes'    => $binary,
        ];
    }

    public function renderQrPngDownload(string $passId, string $channel = 'SUBMISSION_SESSION'): array
    {
        $data = $this->getPassViewData($passId);
        if (!in_array('PNG_QR', $data['allowed_formats'], true)) {
            throw new InvalidArgumentException('PNG QR download is currently disabled in system settings.');
        }
        if ($data['effective_status'] !== 'ACTIVE') {
            throw new InvalidArgumentException('QR image cannot be downloaded for a ' . $data['effective_status'] . ' pass.');
        }
        $binary = $this->qrEncoder->toPngBinary((string) $data['qr_payload'], 8, 4);
        $this->recordDownload($passId, 'PNG_QR', $channel);
        return [
            'filename' => $data['pass_number'] . '-QR.png',
            'mime'     => 'image/png',
            'bytes'    => $binary,
        ];
    }

    public function recordDownload(string $passId, string $format, string $channel): void
    {
        $fmt = in_array($format, ['PDF', 'PNG_QR', 'PRINT_HTML'], true) ? $format : 'PRINT_HTML';
        $chn = in_array($channel, ['SUBMISSION_SESSION', 'TRACKING_M7', 'ADMIN_PORTAL', 'EMAIL_LINK'], true)
            ? $channel
            : 'SUBMISSION_SESSION';

        $sql = sprintf(
            'INSERT INTO pass_downloads (download_id, pass_id, download_format, access_channel, ip_address, downloaded_at)
             VALUES (%s, %s, :fmt, :chn, %s, :at)',
            $this->db->castUuid(':did'),
            $this->db->castUuid(':pid'),
            $this->db->castInet(':ip')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':did' => Security::uuidV4(),
            ':pid' => $passId,
            ':fmt' => $fmt,
            ':chn' => $chn,
            ':ip'  => Security::clientIp(),
            ':at'  => Security::utcNow(),
        ]);
    }

    public function authorizePassInSession(string $passId, string $applicationId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            $_SESSION[self::SESSION_AUTHORIZED_PASSES][$passId] = [
                'application_id' => $applicationId,
                'authorized_at'  => time(),
            ];
        }
    }

    public function isPassAuthorizedInSession(string $passId): bool
    {
        $entry = $_SESSION[self::SESSION_AUTHORIZED_PASSES][$passId] ?? null;
        if (!is_array($entry)) {
            return false;
        }
        return (time() - (int) ($entry['authorized_at'] ?? 0)) <= 7200;
    }

    public function revokePassSessionAuthorization(string $passId): void
    {
        unset($_SESSION[self::SESSION_AUTHORIZED_PASSES][$passId]);
    }

    private function markPassExpired(string $passId): void
    {
        $now = Security::utcNow();
        $upd = $this->db->pdo()->prepare(sprintf(
            "UPDATE visitor_passes SET pass_status = 'EXPIRED' WHERE pass_id = %s AND pass_status = 'ACTIVE'",
            $this->db->castUuid(':pid')
        ));
        $upd->execute([':pid' => $passId]);
        if ($upd->rowCount() > 0) {
            $this->insertPassHistory($passId, 'ACTIVE', 'EXPIRED', null, 'Pass validity window elapsed', $now);
        }
    }

    private function insertPassHistory(
        string $passId,
        ?string $fromStatus,
        string $toStatus,
        ?string $changedByUserId,
        string $reason,
        string $now
    ): void {
        $sql = sprintf(
            'INSERT INTO pass_status_history (
                pass_history_id, pass_id, from_status, to_status, changed_by_user_id, reason, changed_at
            ) VALUES (%s, %s, :from_s, :to_s, %s, :reason, :at)',
            $this->db->castUuid(':phid'),
            $this->db->castUuid(':pid'),
            $this->db->castUuid(':uid')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':phid'   => Security::uuidV4(),
            ':pid'    => $passId,
            ':from_s' => $fromStatus,
            ':to_s'   => $toStatus,
            ':uid'    => $changedByUserId,
            ':reason' => $reason,
            ':at'     => $now,
        ]);
    }

    private function nextPassNumber(PDO $pdo): string
    {
        $datePrefix = date('Ymd');
        $counterKey = 'CVP_' . $datePrefix;

        $pdo->prepare(
            'INSERT INTO daily_counters (counter_key, last_val) VALUES (:k, 0) ON CONFLICT (counter_key) DO NOTHING'
        )->execute([':k' => $counterKey]);

        $pdo->prepare(
            'UPDATE daily_counters SET last_val = last_val + 1 WHERE counter_key = :k'
        )->execute([':k' => $counterKey]);

        $stmt = $pdo->prepare('SELECT last_val FROM daily_counters WHERE counter_key = :k');
        $stmt->execute([':k' => $counterKey]);
        $seq = (int) $stmt->fetchColumn();

        return sprintf('CVP-%s-%06d', $datePrefix, $seq);
    }

    private function normalizeSqlTime(string $timeStr): string
    {
        $clean = trim($timeStr);
        if (preg_match('/^\d{2}:\d{2}$/', $clean)) {
            return $clean . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $clean)) {
            return $clean;
        }
        return '17:30:00';
    }
}
