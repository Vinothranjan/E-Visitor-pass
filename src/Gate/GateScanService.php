<?php
declare(strict_types=1);

namespace Cvms\Gate;

use Cvms\Auth\RbacService;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use Cvms\Pass\CaseVerificationClassifier;
use Cvms\Pass\PassGenerationService;
use Cvms\Pass\QrTokenService;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Authoritative Police Gate QR Validation, Entry (M-10) & Exit (M-11) Verification Engine (M-9, M-26).
 * Enforces server-side HMAC verification, identity confirmation gating, transactional row locking,
 * duplicate/concurrent scan rejection, and guaranteed scan_logs persistence for both valid & failed scans.
 */
final class GateScanService
{
    private const SESSION_INSPECTIONS_KEY = '_cvms_gate_inspections';

    public function __construct(
        private Database $db,
        private QrTokenService $qrTokens,
        private PassGenerationService $passService,
        private SettingsRepository $settings,
        private AuditLogger $audit
    ) {
    }

    /**
     * Validates a scanned QR payload (or authorized manual Pass Number), records failed scans
     * immediately in scan_logs, and returns visitor details + single-use inspection nonce when valid.
     */
    public function inspectScan(array $officerUser, string $rawTokenOrPassNo, string $inputMode = 'CAMERA'): array
    {
        $officerId = (string) ($officerUser['user_id'] ?? '');
        if ($officerId === '') {
            throw new RuntimeException('Authenticated Police officer context required.', 401);
        }

        $gate = $this->resolveActiveGate($officerUser);
        $gateId = (int) $gate['gate_id'];
        $cleanInput = trim($rawTokenOrPassNo);
        $mode = in_array($inputMode, ['CAMERA', 'USB_SCANNER', 'MANUAL_PASS_NO'], true) ? $inputMode : 'CAMERA';
        $digest = hash('sha256', $cleanInput !== '' ? $cleanInput : 'EMPTY_INPUT');

        if ($cleanInput === '') {
            $this->recordScanLog(null, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'EMPTY_QR', 'Empty scan payload submitted');
            return $this->rejectedResponse('EMPTY_QR', 'No QR token or pass number was detected.');
        }

        $pdo = $this->db->pdo();
        $passRow = null;

        if ($mode === 'MANUAL_PASS_NO' || preg_match('/^CVP-\d{8}-\d{6}$/i', $cleanInput)) {
            $mode = 'MANUAL_PASS_NO';
            $passRow = $this->loadPassDossierByPassNumber(strtoupper($cleanInput));
            if ($passRow === null) {
                $this->recordScanLog(null, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'PASS_NOT_FOUND', 'Manual Pass Number not found: ' . strtoupper($cleanInput));
                return $this->rejectedResponse('PASS_NOT_FOUND', 'No visitor pass exists for Pass Number ' . strtoupper($cleanInput) . '.');
            }
        } else {
            $verified = $this->qrTokens->verifyTokenPayload($cleanInput);
            if ($verified === null) {
                $this->recordScanLog(null, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'INVALID_QR_SIGNATURE', 'Malformed or tampered QR token');
                return $this->rejectedResponse('INVALID_QR_SIGNATURE', 'Invalid or tampered QR code. Reject entry/exit and inspect physical documents.');
            }
            $digest = $verified['token_digest'];
            $passRow = $this->loadPassDossierByToken($verified['token_digest'], $verified['qr_token_id']);
            if ($passRow === null) {
                $this->recordScanLog(null, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'PASS_NOT_FOUND', 'Signed QR token does not match any issued pass record');
                return $this->rejectedResponse('PASS_NOT_FOUND', 'Unrecognized QR pass record.');
            }
        }

        $passId = (string) $passRow['pass_id'];
        $storedStatus = strtoupper((string) $passRow['pass_status']);

        if (in_array($storedStatus, ['CANCELLED', 'REVOKED'], true)) {
            $detail = 'Pass ' . $passRow['pass_number'] . ' was ' . $storedStatus . (!empty($passRow['revocation_reason']) ? (': ' . $passRow['revocation_reason']) : '');
            $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'PASS_CANCELLED', $detail);
            return $this->rejectedResponse('PASS_CANCELLED', $detail, $this->formatPassSummary($passRow));
        }

        if (in_array($storedStatus, ['USED', 'COMPLETED'], true)) {
            $detail = 'Pass ' . $passRow['pass_number'] . ' already completed its permitted campus visit.';
            $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'ALREADY_EXITED', $detail);
            return $this->rejectedResponse('ALREADY_EXITED', $detail, $this->formatPassSummary($passRow));
        }

        if ($storedStatus === 'EXPIRED') {
            $detail = 'Pass ' . $passRow['pass_number'] . ' is marked EXPIRED.';
            $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'PASS_EXPIRED', $detail);
            return $this->rejectedResponse('PASS_EXPIRED', $detail, $this->formatPassSummary($passRow));
        }

        if ($storedStatus !== 'ACTIVE' || (string) $passRow['workflow_status'] !== 'PASS_GENERATED') {
            $detail = 'Pass is not active (status=' . $storedStatus . ').';
            $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'PASS_NOT_ACTIVE', $detail);
            return $this->rejectedResponse('PASS_NOT_ACTIVE', $detail, $this->formatPassSummary($passRow));
        }

        // Evaluate calendar date & operating window validity
        $windowCheck = $this->evaluateValidityWindow($passRow);
        if (!$windowCheck['valid']) {
            $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', $windowCheck['code'], $windowCheck['reason']);
            return $this->rejectedResponse($windowCheck['code'], $windowCheck['reason'], $this->formatPassSummary($passRow));
        }

        // Derive IN vs OUT strictly from current open campus_movements row (exit_at IS NULL)
        $openMovement = $this->findOpenMovementForPass($passId);
        if ($openMovement === null) {
            // Check person-level concurrency rule (uq_open_campus_movement_per_person)
            $openForPerson = $this->findOpenMovementForPerson((string) $passRow['pass_holder_person_id']);
            if ($openForPerson !== null) {
                $detail = 'Visitor already has an active open entry inside campus under pass ' . $openForPerson['pass_number'] . '.';
                $this->recordScanLog($passId, (string) $openForPerson['movement_id'], $officerId, $gateId, $mode, $digest, 'INSPECT', 'FAILED', 'VISITOR_ALREADY_INSIDE', $detail);
                return $this->rejectedResponse('VISITOR_ALREADY_INSIDE', $detail, $this->formatPassSummary($passRow));
            }
            $direction = 'IN';
        } else {
            $direction = 'OUT';
        }

        // Issue single-use inspection nonce bound to authenticated officer + pass + derived direction
        $nonce = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION_INSPECTIONS_KEY][$nonce] = [
            'pass_id'         => $passId,
            'direction'       => $direction,
            'officer_user_id' => $officerId,
            'gate_id'         => $gateId,
            'gate_name'       => $gate['gate_name'],
            'input_mode'      => $mode,
            'token_digest'    => $digest,
            'issued_at'       => time(),
        ];

        return [
            'ok'               => true,
            'status'           => $direction === 'IN' ? 'ELIGIBLE_FOR_IN' : 'ELIGIBLE_FOR_OUT',
            'direction'        => $direction,
            'inspection_nonce' => $nonce,
            'active_gate'      => $gate,
            'pass'             => $this->formatPassSummary($passRow),
            'open_movement'    => $openMovement !== null ? [
                'movement_id' => (string) $openMovement['movement_id'],
                'entry_at'    => (string) $openMovement['entry_at'],
                'entry_gate'  => (string) ($openMovement['entry_gate_name'] ?? 'Campus Gate'),
                'duration'    => $this->formatDuration((string) $openMovement['entry_at'], Security::utcNow()),
            ] : null,
        ];
    }

    /**
     * M-10 Entry Verification: Physically verifies visitor identity and atomically inserts open IN row.
     */
    public function confirmEntry(
        array $officerUser,
        string $inspectionNonce,
        bool $identityVerified,
        string $remarks = ''
    ): array {
        if (!$identityVerified) {
            throw new InvalidArgumentException('Physical identity verification must be confirmed before admitting visitor.');
        }

        $inspection = $this->consumeInspectionNonce($inspectionNonce, (string) $officerUser['user_id'], 'IN');
        $passId = (string) $inspection['pass_id'];
        $officerId = (string) $officerUser['user_id'];
        $gateId = (int) $inspection['gate_id'];
        $mode = (string) $inspection['input_mode'];
        $digest = (string) $inspection['token_digest'];

        $failureCode = null;
        $failureMsg = null;

        try {
            return $this->db->transaction(function (Database $db) use (
                $passId,
                $officerId,
                $officerUser,
                $gateId,
                $inspection,
                $mode,
                $digest,
                $remarks,
                &$failureCode,
                &$failureMsg
            ): array {
                $pdo = $db->pdo();

                // Serialize simultaneous gate confirmations against the same pass
                $stmtPass = $pdo->prepare(sprintf(
                    'SELECT vp.*, va.reference_number, va.workflow_status, holder.full_name AS pass_holder_name
                     FROM visitor_passes vp
                     JOIN visitor_applications va ON va.application_id = vp.application_id
                     JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
                     WHERE vp.pass_id = %s%s',
                    $db->castUuid(':pid'),
                    $db->forUpdate()
                ));
                $stmtPass->execute([':pid' => $passId]);
                $pass = $stmtPass->fetch(PDO::FETCH_ASSOC);

                if (!$pass) {
                    $failureCode = 'PASS_NOT_FOUND';
                    $failureMsg = 'Pass record missing during confirmation.';
                    throw new RuntimeException($failureMsg, 404);
                }

                $status = strtoupper((string) $pass['pass_status']);
                if ($status !== 'ACTIVE' || (string) $pass['workflow_status'] !== 'PASS_GENERATED') {
                    $failureCode = in_array($status, ['CANCELLED', 'REVOKED'], true) ? 'PASS_CANCELLED' : 'PASS_NOT_ACTIVE';
                    $failureMsg = 'Entry blocked: pass status changed to ' . $status . '.';
                    throw new RuntimeException($failureMsg, 409);
                }

                $windowCheck = $this->evaluateValidityWindow($pass);
                if (!$windowCheck['valid']) {
                    $failureCode = $windowCheck['code'];
                    $failureMsg = $windowCheck['reason'];
                    throw new RuntimeException($failureMsg, 409);
                }

                // Concurrent/Duplicate IN protection
                $existingOpen = $this->findOpenMovementForPass($passId);
                if ($existingOpen !== null) {
                    $failureCode = 'DUPLICATE_IN_PREVENTED';
                    $failureMsg = 'Duplicate IN prevented: visitor already entered campus at ' . $existingOpen['entry_at'] . '.';
                    throw new RuntimeException($failureMsg, 409);
                }

                $existingPersonOpen = $this->findOpenMovementForPerson((string) $pass['pass_holder_person_id']);
                if ($existingPersonOpen !== null) {
                    $failureCode = 'DUPLICATE_IN_PREVENTED';
                    $failureMsg = 'Duplicate IN prevented: visitor is already recorded inside campus.';
                    throw new RuntimeException($failureMsg, 409);
                }

                $movementId = Security::uuidV4();
                $nowUtc = Security::utcNow();
                $cleanRemarks = trim($remarks) !== '' ? trim($remarks) : null;

                $insMov = sprintf(
                    "INSERT INTO campus_movements (
                        movement_id, pass_id, application_id, pass_holder_person_id,
                        movement_status, entry_at, entry_gate_id, entry_officer_user_id,
                        entry_identity_verified, entry_remarks, is_late_exit, created_at, updated_at
                    ) VALUES (
                        %s, %s, %s, %s,
                        'INSIDE', :eat, :egate, %s,
                        TRUE, :erem, FALSE, :cat, :uat
                    )",
                    $db->castUuid(':mid'),
                    $db->castUuid(':pid'),
                    $db->castUuid(':aid'),
                    $db->castUuid(':hpid'),
                    $db->castUuid(':ouid')
                );
                $stmtMov = $pdo->prepare($insMov);
                $stmtMov->execute([
                    ':mid'   => $movementId,
                    ':pid'   => $passId,
                    ':aid'   => (string) $pass['application_id'],
                    ':hpid'  => (string) $pass['pass_holder_person_id'],
                    ':eat'   => $nowUtc,
                    ':egate' => $gateId,
                    ':ouid'  => $officerId,
                    ':erem'  => $cleanRemarks,
                    ':cat'   => $nowUtc,
                    ':uat'   => $nowUtc,
                ]);

                $this->recordScanLog($passId, $movementId, $officerId, $gateId, $mode, $digest, 'ENTRY_IN', 'SUCCESS', null, 'Entry confirmed after physical ID check');

                $this->audit->logTransactional(
                    $officerId,
                    RbacService::ROLE_POLICE,
                    (string) ($officerUser['login_identifier'] ?? $officerId),
                    'GATE_MOVEMENT',
                    'GATE_ENTRY_CONFIRMED',
                    'campus_movements',
                    $movementId,
                    'SUCCESS',
                    'Visitor entered gate ' . $inspection['gate_name'],
                    null,
                    [
                        'pass_number' => $pass['pass_number'],
                        'gate_id'     => $gateId,
                        'entry_at'    => $nowUtc,
                    ]
                );

                return [
                    'ok'           => true,
                    'action'       => 'ENTRY_CONFIRMED',
                    'movement_id'  => $movementId,
                    'pass_id'      => $passId,
                    'pass_number'  => (string) $pass['pass_number'],
                    'visitor_name' => (string) $pass['pass_holder_name'],
                    'gate_name'    => (string) $inspection['gate_name'],
                    'entry_at'     => $nowUtc,
                ];
            });
        } catch (Throwable $e) {
            // Preserve failed scan telemetry cleanly outside the rolled-back movement attempt
            if ($failureCode !== null) {
                $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'ENTRY_IN', 'FAILED', $failureCode, $failureMsg);
            }
            throw $e;
        }
    }

    /**
     * M-10 Identity Mismatch Rejection: Blocks admission and logs denial without creating IN record.
     */
    public function rejectEntryIdentityMismatch(array $officerUser, string $inspectionNonce, string $reason): array
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('A clear rejection reason (at least 5 characters) is mandatory when denying entry.');
        }

        $inspection = $this->consumeInspectionNonce($inspectionNonce, (string) $officerUser['user_id'], 'IN');
        $passId = (string) $inspection['pass_id'];
        $officerId = (string) $officerUser['user_id'];
        $gateId = (int) $inspection['gate_id'];

        $this->db->transaction(function (Database $db) use ($passId, $officerId, $officerUser, $gateId, $inspection, $cleanReason): void {
            $this->recordScanLog(
                $passId,
                null,
                $officerId,
                $gateId,
                (string) $inspection['input_mode'],
                (string) $inspection['token_digest'],
                'IDENTITY_REJECT',
                'FAILED',
                'IDENTITY_MISMATCH',
                $cleanReason
            );

            $this->audit->logTransactional(
                $officerId,
                RbacService::ROLE_POLICE,
                (string) ($officerUser['login_identifier'] ?? $officerId),
                'GATE_SECURITY',
                'GATE_ENTRY_IDENTITY_REJECTED',
                'visitor_passes',
                $passId,
                'DENIED',
                $cleanReason
            );
        });

        return [
            'ok'     => true,
            'action' => 'ENTRY_REJECTED_IDENTITY',
            'reason' => $cleanReason,
        ];
    }

    /**
     * M-11 Exit Verification: Verifies departing visitor and atomically closes matching open IN record.
     */
    public function confirmExit(
        array $officerUser,
        string $inspectionNonce,
        bool $identityVerified,
        string $remarks = ''
    ): array {
        if (!$identityVerified) {
            throw new InvalidArgumentException('Physical identity verification must be confirmed before recording exit.');
        }

        $inspection = $this->consumeInspectionNonce($inspectionNonce, (string) $officerUser['user_id'], 'OUT');
        $passId = (string) $inspection['pass_id'];
        $officerId = (string) $officerUser['user_id'];
        $gateId = (int) $inspection['gate_id'];
        $mode = (string) $inspection['input_mode'];
        $digest = (string) $inspection['token_digest'];

        $failureCode = null;
        $failureMsg = null;

        try {
            return $this->db->transaction(function (Database $db) use (
                $passId,
                $officerId,
                $officerUser,
                $gateId,
                $inspection,
                $mode,
                $digest,
                $remarks,
                &$failureCode,
                &$failureMsg
            ): array {
                $pdo = $db->pdo();

                $stmtPass = $pdo->prepare(sprintf(
                    'SELECT vp.*, va.workflow_status, holder.full_name AS pass_holder_name
                     FROM visitor_passes vp
                     JOIN visitor_applications va ON va.application_id = vp.application_id
                     JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
                     WHERE vp.pass_id = %s%s',
                    $db->castUuid(':pid'),
                    $db->forUpdate()
                ));
                $stmtPass->execute([':pid' => $passId]);
                $pass = $stmtPass->fetch(PDO::FETCH_ASSOC);

                if (!$pass) {
                    $failureCode = 'PASS_NOT_FOUND';
                    $failureMsg = 'Pass not found during exit confirmation.';
                    throw new RuntimeException($failureMsg, 404);
                }

                $status = strtoupper((string) $pass['pass_status']);
                if (in_array($status, ['CANCELLED', 'REVOKED'], true)) {
                    $failureCode = 'PASS_CANCELLED';
                    $failureMsg = 'Exit blocked: pass has been ' . $status . ' by Administration; retain for Admin clearance.';
                    throw new RuntimeException($failureMsg, 409);
                }

                $windowCheck = $this->evaluateValidityWindow($pass);
                if (!$windowCheck['valid']) {
                    $failureCode = $windowCheck['code'];
                    $failureMsg = $windowCheck['reason'];
                    throw new RuntimeException($failureMsg, 409);
                }

                // Lock matching open IN movement
                $movStmt = $pdo->prepare(sprintf(
                    "SELECT * FROM campus_movements WHERE pass_id = %s AND exit_at IS NULL%s",
                    $db->castUuid(':pid'),
                    $db->forUpdate()
                ));
                $movStmt->execute([':pid' => $passId]);
                $openMov = $movStmt->fetch(PDO::FETCH_ASSOC);

                if (!$openMov) {
                    $failureCode = 'DUPLICATE_OUT_PREVENTED';
                    $failureMsg = 'Duplicate OUT prevented: no open IN record exists (visitor already exited or movement manually closed).';
                    throw new RuntimeException($failureMsg, 409);
                }

                $nowUtc = Security::utcNow();
                $movementId = (string) $openMov['movement_id'];
                $cleanRemarks = trim($remarks) !== '' ? trim($remarks) : null;

                $updMov = sprintf(
                    "UPDATE campus_movements
                     SET movement_status = 'EXITED', exit_at = :eat, exit_gate_id = :egid,
                         exit_officer_user_id = %s, exit_identity_verified = TRUE, exit_remarks = :erem,
                         updated_at = :uat
                     WHERE movement_id = %s",
                    $db->castUuid(':euid'),
                    $db->castUuid(':mid')
                );
                $pdo->prepare($updMov)->execute([
                    ':eat'  => $nowUtc,
                    ':egid' => $gateId,
                    ':euid' => $officerId,
                    ':erem' => $cleanRemarks,
                    ':uat'  => $nowUtc,
                    ':mid'  => $movementId,
                ]);

                // Re-entry rule (PM-003): default single visit marks pass COMPLETED on OUT
                $allowReentry = !empty($pass['allow_reentry']);
                $nextPassStatus = $allowReentry ? 'ACTIVE' : 'COMPLETED';
                if (!$allowReentry) {
                    $pdo->prepare(sprintf(
                        "UPDATE visitor_passes SET pass_status = 'COMPLETED' WHERE pass_id = %s",
                        $db->castUuid(':pid')
                    ))->execute([':pid' => $passId]);

                    $pdo->prepare(sprintf(
                        "INSERT INTO pass_status_history (
                            pass_history_id, pass_id, from_status, to_status, changed_by_user_id, reason, changed_at
                        ) VALUES (%s, %s, :fs, 'COMPLETED', %s, :rsn, :at)",
                        $db->castUuid(':phid'),
                        $db->castUuid(':pid'),
                        $db->castUuid(':uid')
                    ))->execute([
                        ':phid' => Security::uuidV4(),
                        ':pid'  => $passId,
                        ':fs'   => $status,
                        ':uid'  => $officerId,
                        ':rsn'  => 'Single campus entry/exit visit completed',
                        ':at'   => $nowUtc,
                    ]);
                }

                $this->recordScanLog($passId, $movementId, $officerId, $gateId, $mode, $digest, 'EXIT_OUT', 'SUCCESS', null, 'Exit confirmed after physical ID check');

                $duration = $this->formatDuration((string) $openMov['entry_at'], $nowUtc);
                $this->audit->logTransactional(
                    $officerId,
                    RbacService::ROLE_POLICE,
                    (string) ($officerUser['login_identifier'] ?? $officerId),
                    'GATE_MOVEMENT',
                    'GATE_EXIT_CONFIRMED',
                    'campus_movements',
                    $movementId,
                    'SUCCESS',
                    'Visitor exited gate ' . $inspection['gate_name'],
                    ['movement_status' => 'INSIDE', 'pass_status' => $status],
                    ['movement_status' => 'EXITED', 'pass_status' => $nextPassStatus, 'exit_at' => $nowUtc]
                );

                return [
                    'ok'               => true,
                    'action'           => 'EXIT_CONFIRMED',
                    'movement_id'      => $movementId,
                    'pass_id'          => $passId,
                    'pass_number'      => (string) $pass['pass_number'],
                    'visitor_name'     => (string) $pass['pass_holder_name'],
                    'gate_name'        => (string) $inspection['gate_name'],
                    'entry_at'         => (string) $openMov['entry_at'],
                    'exit_at'          => $nowUtc,
                    'duration'         => $duration,
                    'allow_reentry'    => $allowReentry,
                    'next_pass_status' => $nextPassStatus,
                ];
            });
        } catch (Throwable $e) {
            if ($failureCode !== null) {
                $this->recordScanLog($passId, null, $officerId, $gateId, $mode, $digest, 'EXIT_OUT', 'FAILED', $failureCode, $failureMsg);
            }
            throw $e;
        }
    }

    /**
     * M-11 Exit Discrepancy Flagging (wrong person presenting exit QR): keeps visitor INSIDE and alerts audit trail.
     */
    public function flagExitDiscrepancy(array $officerUser, string $inspectionNonce, string $reason): array
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('A clear discrepancy explanation (at least 5 characters) is required.');
        }

        $inspection = $this->consumeInspectionNonce($inspectionNonce, (string) $officerUser['user_id'], 'OUT');
        $passId = (string) $inspection['pass_id'];
        $officerId = (string) $officerUser['user_id'];
        $gateId = (int) $inspection['gate_id'];

        $this->db->transaction(function (Database $db) use ($passId, $officerId, $officerUser, $gateId, $inspection, $cleanReason): void {
            $openMov = $this->findOpenMovementForPass($passId);
            $movId = $openMov ? (string) $openMov['movement_id'] : null;

            $this->recordScanLog(
                $passId,
                $movId,
                $officerId,
                $gateId,
                (string) $inspection['input_mode'],
                (string) $inspection['token_digest'],
                'EXIT_DISCREPANCY',
                'FAILED',
                'EXIT_IDENTITY_DISCREPANCY',
                $cleanReason
            );

            $this->audit->logTransactional(
                $officerId,
                RbacService::ROLE_POLICE,
                (string) ($officerUser['login_identifier'] ?? $officerId),
                'GATE_SECURITY',
                'GATE_EXIT_DISCREPANCY_FLAGGED',
                'visitor_passes',
                $passId,
                'DENIED',
                $cleanReason
            );
        });

        return [
            'ok'     => true,
            'action' => 'EXIT_DISCREPANCY_LOGGED',
            'reason' => $cleanReason,
        ];
    }

    private function resolveActiveGate(array $officerUser): array
    {
        $pdo = $this->db->pdo();
        $gid = (int) ($officerUser['active_gate_id'] ?? 0);
        if ($gid > 0) {
            $stmt = $pdo->prepare('SELECT gate_id, gate_code, gate_name FROM campus_gates WHERE gate_id = :gid AND is_active = TRUE');
            $stmt->execute([':gid' => $gid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        }

        $fallback = $pdo->query('SELECT gate_id, gate_code, gate_name FROM campus_gates WHERE is_active = TRUE ORDER BY gate_id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if (!$fallback) {
            throw new RuntimeException('No active campus gate is configured in the system.');
        }
        return $fallback;
    }

    private function consumeInspectionNonce(string $nonce, string $officerId, string $expectedDirection): array
    {
        $clean = trim($nonce);
        $entry = $_SESSION[self::SESSION_INSPECTIONS_KEY][$clean] ?? null;
        if (!is_array($entry)) {
            throw new RuntimeException('Scan inspection session expired or already confirmed. Please re-scan the visitor QR pass.', 409);
        }
        if ((time() - (int) ($entry['issued_at'] ?? 0)) > 600) {
            unset($_SESSION[self::SESSION_INSPECTIONS_KEY][$clean]);
            throw new RuntimeException('Scan verification timed out. Please re-scan the pass.', 409);
        }
        if ((string) $entry['officer_user_id'] !== $officerId) {
            throw new RuntimeException('Inspection token belongs to a different officer session.', 403);
        }
        if ((string) $entry['direction'] !== $expectedDirection) {
            throw new RuntimeException('Direction mismatch for this gate confirmation.', 409);
        }

        unset($_SESSION[self::SESSION_INSPECTIONS_KEY][$clean]);
        return $entry;
    }

    private function evaluateValidityWindow(array $passRow): array
    {
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $vFromDate = (string) $passRow['valid_from_date'];
        $vUntilDate = (string) $passRow['valid_until_date'];

        if ($today < $vFromDate) {
            return [
                'valid'  => false,
                'code'   => 'INVALID_VISIT_DATE',
                'reason' => "Pass is valid only from {$vFromDate} (cannot enter before scheduled visit date).",
            ];
        }
        if ($today > $vUntilDate) {
            return [
                'valid'  => false,
                'code'   => 'PASS_EXPIRED',
                'reason' => "Pass expired after {$vUntilDate}.",
            ];
        }

        $graceMins = max(0, $this->settings->getInt('pass.entry_grace_minutes', 15));
        $vFromTime = $this->normalizeTime((string) $passRow['valid_from_time']);
        $vUntilTime = $this->normalizeTime((string) $passRow['valid_until_time']);
        $nowDt = new \DateTimeImmutable('now');
        $startDt = new \DateTimeImmutable($vFromDate . ' ' . $vFromTime);
        $earliestDt = $startDt->modify("-{$graceMins} minutes");
        $endDt = new \DateTimeImmutable($vUntilDate . ' ' . $vUntilTime);

        if ($today === $vFromDate && $nowDt < $earliestDt) {
            return [
                'valid'  => false,
                'code'   => 'OUTSIDE_VALID_HOURS',
                'reason' => "Campus gate opens at " . substr($vFromTime, 0, 5) . " (with {$graceMins}m grace).",
            ];
        }
        if ($nowDt > $endDt) {
            return [
                'valid'  => false,
                'code'   => 'PASS_EXPIRED',
                'reason' => 'Pass validity hours ended at ' . substr($vUntilTime, 0, 5) . '.',
            ];
        }

        return ['valid' => true, 'code' => 'OK', 'reason' => ''];
    }

    private function loadPassDossierByToken(string $tokenDigest, string $qrTokenId): ?array
    {
        $sql = sprintf(
            $this->dossierBaseSelect() . ' WHERE vp.qr_token_hash = :hash AND vp.qr_token_id = %s',
            $this->db->castUuid(':qtid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':hash' => $tokenDigest, ':qtid' => $qrTokenId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function loadPassDossierByPassNumber(string $passNumber): ?array
    {
        $sql = $this->dossierBaseSelect() . ' WHERE upper(vp.pass_number) = :pno';
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':pno' => $passNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function dossierBaseSelect(): string
    {
        return 'SELECT vp.*, va.reference_number, va.application_mode, va.workflow_status,
                       va.requested_visit_date, va.purpose_description,
                       vc.category_code, vc.display_name AS category_name,
                       pur.purpose_code, pur.display_name AS purpose_name,
                       holder.full_name AS pass_holder_name, holder.gender AS holder_gender,
                       holder.date_of_birth AS holder_dob, holder.age_years AS holder_age,
                       holder.gov_id_masked_number AS holder_masked_id,
                       dt.display_name AS holder_id_type_name,
                       act.full_name AS actual_visitor_name,
                       app_p.full_name AS applicant_name,
                       cr.cnr_number, cr.lookup_outcome, cr.is_officially_verified,
                       cr.official_case_number, cr.official_case_status, cr.cnr_recheck_outcome,
                       cr.manual_case_number,
                       oad.observer_case_ref, oad.observer_court_name
                FROM visitor_passes vp
                JOIN visitor_applications va ON va.application_id = vp.application_id
                JOIN visitor_categories vc ON vc.category_id = va.category_id
                JOIN visit_purposes pur ON pur.purpose_id = va.purpose_id
                JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
                JOIN visitor_persons act ON act.person_id = va.actual_visitor_person_id
                JOIN visitor_persons app_p ON app_p.person_id = va.applicant_person_id
                LEFT JOIN document_types dt ON dt.doc_type_id = holder.doc_type_id
                LEFT JOIN case_records cr ON cr.application_id = va.application_id
                LEFT JOIN others_application_details oad ON oad.application_id = va.application_id';
    }

    private function findOpenMovementForPass(string $passId): ?array
    {
        $sql = sprintf(
            'SELECT cm.*, cg.gate_name AS entry_gate_name
             FROM campus_movements cm
             LEFT JOIN campus_gates cg ON cg.gate_id = cm.entry_gate_id
             WHERE cm.pass_id = %s AND cm.exit_at IS NULL',
            $this->db->castUuid(':pid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':pid' => $passId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function findOpenMovementForPerson(string $personId): ?array
    {
        $sql = sprintf(
            'SELECT cm.movement_id, vp.pass_number
             FROM campus_movements cm
             JOIN visitor_passes vp ON vp.pass_id = cm.pass_id
             WHERE cm.pass_holder_person_id = %s AND cm.exit_at IS NULL',
            $this->db->castUuid(':hpid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':hpid' => $personId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function recordScanLog(
        ?string $passId,
        ?string $movementId,
        string $officerId,
        int $gateId,
        string $inputMode,
        string $tokenDigest,
        string $attemptedAction,
        string $outcome,
        ?string $failureReasonCode,
        ?string $failureDetail
    ): void {
        $sql = sprintf(
            'INSERT INTO scan_logs (
                scan_id, pass_id, movement_id, officer_user_id, gate_id,
                scan_input_mode, scanned_token_digest, attempted_action, scan_outcome,
                failure_reason_code, failure_detail, scanned_at
            ) VALUES (
                %s, %s, %s, %s, :gid,
                :mode, :dig, :act, :out,
                :fcode, :fdet, :sat
            )',
            $this->db->castUuid(':sid'),
            $this->db->castUuid(':pid'),
            $this->db->castUuid(':mid'),
            $this->db->castUuid(':ouid')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':sid'   => Security::uuidV4(),
            ':pid'   => $passId,
            ':mid'   => $movementId,
            ':ouid'  => $officerId,
            ':gid'   => $gateId,
            ':mode'  => $inputMode,
            ':dig'   => $tokenDigest,
            ':act'   => $attemptedAction,
            ':out'   => $outcome,
            ':fcode' => $failureReasonCode,
            ':fdet'  => $failureDetail,
            ':sat'   => Security::utcNow(),
        ]);
    }

    private function formatPassSummary(array $row): array
    {
        $caseVer = CaseVerificationClassifier::classify(
            $row['lookup_outcome'] !== null ? $row : null,
            (string) $row['purpose_code'],
            (string) $row['workflow_status']
        );

        $caseLine = 'Not Applicable';
        if (!empty($row['cnr_number'])) {
            $caseLine = (string) $row['cnr_number'];
        } elseif (!empty($row['observer_case_ref'])) {
            $caseLine = (string) $row['observer_case_ref'] . ' · ' . (string) ($row['observer_court_name'] ?? '');
        }

        return [
            'pass_id'              => (string) $row['pass_id'],
            'pass_number'          => (string) $row['pass_number'],
            'reference_number'     => (string) $row['reference_number'],
            'pass_status'          => (string) $row['pass_status'],
            'visitor_name'         => (string) $row['pass_holder_name'],
            'actual_visitor_name'  => (string) $row['actual_visitor_name'],
            'applicant_name'       => (string) $row['applicant_name'],
            'application_mode'     => (string) $row['application_mode'],
            'gender'               => (string) ($row['holder_gender'] ?? '—'),
            'dob_or_age'           => (string) ($row['holder_dob'] ?? ($row['holder_age'] !== null ? $row['holder_age'] . ' yrs' : '—')),
            'category_name'        => (string) $row['category_name'],
            'purpose_name'         => (string) $row['purpose_name'],
            'masked_gov_id'        => (string) ($row['holder_masked_id'] ?: 'Verify Physical ID'),
            'gov_id_type'          => (string) ($row['holder_id_type_name'] ?? 'Government ID'),
            'valid_from_date'      => (string) $row['valid_from_date'],
            'valid_until_date'     => (string) $row['valid_until_date'],
            'valid_window'         => substr((string) $row['valid_from_time'], 0, 5) . ' – ' . substr((string) $row['valid_until_time'], 0, 5),
            'allow_reentry'        => !empty($row['allow_reentry']),
            'case_line'            => $caseLine,
            'case_verification'    => $caseVer,
        ];
    }

    private function rejectedResponse(string $code, string $reason, ?array $passSummary = null): array
    {
        return [
            'ok'             => false,
            'status'         => 'REJECTED',
            'rejection_code' => $code,
            'reason'         => $reason,
            'pass'           => $passSummary,
        ];
    }

    private function normalizeTime(string $t): string
    {
        $clean = trim($t);
        if (preg_match('/^\d{2}:\d{2}$/', $clean)) {
            return $clean . ':00';
        }
        return preg_match('/^\d{2}:\d{2}:\d{2}$/', $clean) ? $clean : '17:30:00';
    }

    private function formatDuration(string $startUtc, string $endUtc): string
    {
        $t1 = strtotime($startUtc);
        $t2 = strtotime($endUtc);
        if ($t1 === false || $t2 === false || $t2 < $t1) {
            return '0m';
        }
        $mins = intdiv($t2 - $t1, 60);
        $hrs = intdiv($mins, 60);
        $rem = $mins % 60;
        return $hrs > 0 ? sprintf('%dh %02dm', $hrs, $rem) : sprintf('%dm', $rem);
    }
}
