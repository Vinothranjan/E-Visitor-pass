<?php
declare(strict_types=1);

namespace Cvms\Gate;

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use InvalidArgumentException;
use PDO;

/**
 * Provides strictly scoped M-12 Police Scan History, M-15 Live Campus Occupancy,
 * Audited Occupancy Corrections, and M-16 Admin All-Officer Scan & Movement Records.
 */
final class ScanHistoryService
{
    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private AuditLogger $audit
    ) {
    }

    /**
     * M-12 Police Scan History: Strictly limited to the logged-in Police officer's own scans.
     */
    public function getOfficerScanHistory(array $officerUser, array $filters = []): array
    {
        $officerId = (string) ($officerUser['user_id'] ?? '');
        if ($officerId === '') {
            throw new AuthException('Authentication required.', 401);
        }

        // Enforce horizontal access control: reject peer ID tampering explicitly
        $requestedPeer = trim((string) ($filters['officer_id'] ?? ''));
        if ($requestedPeer !== '' && $requestedPeer !== $officerId) {
            $this->audit->logStandalone(
                $officerId,
                RbacService::ROLE_POLICE,
                (string) ($officerUser['login_identifier'] ?? $officerId),
                'SECURITY_EVENT',
                'IDOR_SCAN_HISTORY_ATTEMPT',
                'scan_logs',
                $requestedPeer,
                'DENIED',
                'Police attempted to query another officer scan history'
            );
            throw new AuthException('Access denied: Police officers can view only their own scan history.', 403);
        }

        return $this->queryScanLogs($officerId, $filters);
    }

    /**
     * M-16 Admin All-Officer Scan History: Inspect scans across all officers or filtered by one officer.
     */
    public function getAdminAllScanHistories(array $filters = []): array
    {
        $selectedOfficer = trim((string) ($filters['officer_user_id'] ?? ''));
        return $this->queryScanLogs($selectedOfficer !== '' ? $selectedOfficer : null, $filters);
    }

    public function listPoliceOfficersForFilter(): array
    {
        return $this->db->pdo()
            ->query(
                "SELECT u.user_id, u.full_name, u.login_identifier, pp.service_badge_number
                 FROM users u
                 JOIN police_profiles pp ON pp.user_id = u.user_id
                 ORDER BY u.full_name ASC"
            )
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listActiveGates(): array
    {
        return $this->db->pdo()
            ->query('SELECT gate_id, gate_code, gate_name FROM campus_gates WHERE is_active = TRUE ORDER BY gate_name ASC')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * M-13 / M-15 Live Campus Occupancy: Visitors inside campus iff IN exists without matching OUT.
     */
    public function getLiveCampusOccupancy(array $filters = []): array
    {
        $pdo = $this->db->pdo();
        $where = ["cm.exit_at IS NULL", "cm.movement_status = 'INSIDE'"];
        $params = [];

        $gateId = (int) ($filters['gate_id'] ?? 0);
        if ($gateId > 0) {
            $where[] = 'cm.entry_gate_id = :gid';
            $params[':gid'] = $gateId;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(upper(vp.pass_number) LIKE :q OR lower(holder.full_name) LIKE :ql OR upper(va.reference_number) LIKE :q)';
            $params[':q'] = '%' . strtoupper($q) . '%';
            $params[':ql'] = '%' . mb_strtolower($q) . '%';
        }

        $sql = 'SELECT cm.movement_id, cm.pass_id, cm.entry_at, cm.entry_gate_id, cm.entry_remarks,
                       vp.pass_number, vp.valid_from_date, vp.valid_until_date, vp.valid_until_time,
                       va.reference_number, va.application_id,
                       vc.display_name AS category_name,
                       holder.full_name AS visitor_name, holder.mobile_number AS visitor_mobile,
                       holder.gov_id_masked_number AS masked_gov_id,
                       cg.gate_name AS entry_gate_name,
                       off_u.full_name AS entry_officer_name, off_u.login_identifier AS entry_officer_badge
                FROM campus_movements cm
                JOIN visitor_passes vp ON vp.pass_id = cm.pass_id
                JOIN visitor_applications va ON va.application_id = cm.application_id
                JOIN visitor_categories vc ON vc.category_id = va.category_id
                JOIN visitor_persons holder ON holder.person_id = cm.pass_holder_person_id
                JOIN campus_gates cg ON cg.gate_id = cm.entry_gate_id
                JOIN users off_u ON off_u.user_id = cm.entry_officer_user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY cm.entry_at ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $today = date('Y-m-d');
        $nowTs = time();
        $overstayGrace = max(0, $this->settings->getInt('campus.overstay_alert_minutes', 30));

        foreach ($rows as &$r) {
            $entryTs = strtotime((string) $r['entry_at']) ?: $nowTs;
            $mins = max(0, intdiv($nowTs - $entryTs, 60));
            $r['stay_duration'] = intdiv($mins, 60) > 0
                ? sprintf('%dh %02dm', intdiv($mins, 60), $mins % 60)
                : sprintf('%dm', $mins);

            // Flag potential overstay cleanly without ever auto-closing!
            $validEndDt = strtotime((string) $r['valid_until_date'] . ' ' . (string) $r['valid_until_time']) ?: $nowTs;
            $r['is_overstay'] = ($today > (string) $r['valid_until_date']) || ($nowTs > ($validEndDt + ($overstayGrace * 60)));
        }

        return $rows;
    }

    /**
     * M-15 Authorized Manual Exit Correction: Requires justification, preserves original entry,
     * creates occupancy_corrections row, and writes immutable audit log.
     */
    public function recordAuthorizedExitCorrection(
        array $adminUser,
        string $movementId,
        string $reasonCode,
        string $justification,
        string $correctedExitIso
    ): array {
        if (!in_array($reasonCode, ['VISITOR_LEFT_WITHOUT_SCAN', 'GATE_POWER_OUTAGE', 'SCANNER_MALFUNCTION', 'EMERGENCY_EVACUATION', 'OTHER'], true)) {
            throw new InvalidArgumentException('Invalid occupancy correction reason code.');
        }
        $cleanJust = trim($justification);
        if (mb_strlen($cleanJust) < 8) {
            throw new InvalidArgumentException('Detailed justification notes (at least 8 characters) are mandatory for occupancy corrections.');
        }

        $parsedExit = strtotime(trim($correctedExitIso));
        if ($parsedExit === false) {
            throw new InvalidArgumentException('Valid exit timestamp is required.');
        }
        if ($parsedExit > (time() + 120)) {
            throw new InvalidArgumentException('Corrected exit timestamp cannot be in the future.');
        }
        $correctedExitUtc = gmdate('Y-m-d H:i:sP', $parsedExit);

        return $this->db->transaction(function (Database $db) use (
            $adminUser,
            $movementId,
            $reasonCode,
            $cleanJust,
            $correctedExitUtc,
            $parsedExit
        ): array {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(sprintf(
                'SELECT * FROM campus_movements WHERE movement_id = %s%s',
                $db->castUuid(':mid'),
                $db->forUpdate()
            ));
            $stmt->execute([':mid' => $movementId]);
            $mov = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$mov) {
                throw new InvalidArgumentException('Campus movement record not found.');
            }
            if ($mov['exit_at'] !== null || (string) $mov['movement_status'] !== 'INSIDE') {
                throw new InvalidArgumentException('Conflict: visitor movement was already closed (' . $mov['movement_status'] . ').');
            }

            $entryTs = strtotime((string) $mov['entry_at']);
            if ($entryTs !== false && $parsedExit < $entryTs) {
                throw new InvalidArgumentException('Corrected exit time cannot be earlier than entry timestamp (' . $mov['entry_at'] . ').');
            }

            $adminId = (string) $adminUser['user_id'];
            $nowUtc = Security::utcNow();
            $prevStatus = (string) $mov['movement_status'];

            $pdo->prepare(sprintf(
                "UPDATE campus_movements
                 SET movement_status = 'MANUALLY_CLOSED', exit_at = :cexit,
                     exit_remarks = :rem, updated_at = :uat
                 WHERE movement_id = %s",
                $db->castUuid(':mid')
            ))->execute([
                ':cexit' => $correctedExitUtc,
                ':rem'   => 'Admin Manual Exit Correction (' . $reasonCode . '): ' . $cleanJust,
                ':uat'   => $nowUtc,
                ':mid'   => $movementId,
            ]);

            $corrId = Security::uuidV4();
            $insCorr = sprintf(
                'INSERT INTO occupancy_corrections (
                    correction_id, movement_id, corrected_by_admin_id, reason_code,
                    justification_notes, corrected_exit_at, previous_movement_status, corrected_at
                ) VALUES (%s, %s, %s, :rc, :jn, :cexit, :prev, :cat)',
                $db->castUuid(':cid'),
                $db->castUuid(':mid'),
                $db->castUuid(':auid')
            );
            $pdo->prepare($insCorr)->execute([
                ':cid'   => $corrId,
                ':mid'   => $movementId,
                ':auid'  => $adminId,
                ':rc'    => $reasonCode,
                ':jn'    => $cleanJust,
                ':cexit' => $correctedExitUtc,
                ':prev'  => $prevStatus,
                ':cat'   => $nowUtc,
            ]);

            // Close active single-visit pass so it cannot be misused after manual closure
            $pdo->prepare(sprintf(
                "UPDATE visitor_passes SET pass_status = 'COMPLETED'
                 WHERE pass_id = %s AND pass_status = 'ACTIVE' AND allow_reentry = FALSE",
                $db->castUuid(':pid')
            ))->execute([':pid' => (string) $mov['pass_id']]);

            $this->audit->logTransactional(
                $adminId,
                (string) ($adminUser['roles'][0] ?? RbacService::ROLE_ADMIN),
                (string) ($adminUser['email'] ?? $adminId),
                'OCCUPANCY_CORRECTION',
                'MANUAL_OCCUPANCY_EXIT_CORRECTION',
                'campus_movements',
                $movementId,
                'SUCCESS',
                $cleanJust,
                ['movement_status' => $prevStatus, 'exit_at' => null],
                ['movement_status' => 'MANUALLY_CLOSED', 'exit_at' => $correctedExitUtc, 'reason_code' => $reasonCode]
            );

            return [
                'correction_id'     => $corrId,
                'movement_id'       => $movementId,
                'movement_status'   => 'MANUALLY_CLOSED',
                'corrected_exit_at' => $correctedExitUtc,
            ];
        });
    }

    /**
     * M-16 Movement Records Ledger.
     */
    public function getMovementLedger(array $filters = []): array
    {
        $pdo = $this->db->pdo();
        $where = ['1=1'];
        $params = [];

        $status = strtoupper(trim((string) ($filters['movement_status'] ?? '')));
        if (in_array($status, ['INSIDE', 'EXITED', 'MANUALLY_CLOSED'], true)) {
            $where[] = 'cm.movement_status = :mstat';
            $params[':mstat'] = $status;
        }
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('Start date cannot be after end date.');
        }
        if ($dateFrom !== '') {
            $where[] = 'cm.entry_at >= :df';
            $params[':df'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== '') {
            $where[] = 'cm.entry_at <= :dt';
            $params[':dt'] = $dateTo . ' 23:59:59';
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(upper(vp.pass_number) LIKE :q OR lower(holder.full_name) LIKE :ql)';
            $params[':q'] = '%' . strtoupper($q) . '%';
            $params[':ql'] = '%' . mb_strtolower($q) . '%';
        }

        $sql = 'SELECT cm.*, vp.pass_number, va.reference_number,
                       holder.full_name AS visitor_name,
                       eg.gate_name AS entry_gate_name, xg.gate_name AS exit_gate_name,
                       eo.full_name AS entry_officer_name, xo.full_name AS exit_officer_name,
                       oc.reason_code AS correction_reason_code, oc.justification_notes AS correction_notes
                FROM campus_movements cm
                JOIN visitor_passes vp ON vp.pass_id = cm.pass_id
                JOIN visitor_applications va ON va.application_id = cm.application_id
                JOIN visitor_persons holder ON holder.person_id = cm.pass_holder_person_id
                JOIN campus_gates eg ON eg.gate_id = cm.entry_gate_id
                JOIN users eo ON eo.user_id = cm.entry_officer_user_id
                LEFT JOIN campus_gates xg ON xg.gate_id = cm.exit_gate_id
                LEFT JOIN users xo ON xo.user_id = cm.exit_officer_user_id
                LEFT JOIN occupancy_corrections oc ON oc.movement_id = cm.movement_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY cm.entry_at DESC
                LIMIT :lim';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', 200, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Dashboard KPIs for M-13 & M-8.
     */
    public function getGateDashboardStats(?string $scopedOfficerId = null): array
    {
        $pdo = $this->db->pdo();
        $liveInside = (int) $pdo->query("SELECT COUNT(*) FROM campus_movements WHERE exit_at IS NULL AND movement_status = 'INSIDE'")->fetchColumn();

        $scanWhere = $scopedOfficerId !== null ? sprintf('officer_user_id = %s', $this->db->castUuid(':oid')) : '1=1';
        $sql = "SELECT
                    COUNT(*) AS total_scans,
                    SUM(CASE WHEN attempted_action = 'ENTRY_IN' AND scan_outcome = 'SUCCESS' THEN 1 ELSE 0 END) AS total_in,
                    SUM(CASE WHEN attempted_action = 'EXIT_OUT' AND scan_outcome = 'SUCCESS' THEN 1 ELSE 0 END) AS total_out,
                    SUM(CASE WHEN scan_outcome = 'FAILED' THEN 1 ELSE 0 END) AS total_failed
                FROM scan_logs
                WHERE {$scanWhere}";
        $stmt = $pdo->prepare($sql);
        if ($scopedOfficerId !== null) {
            $stmt->bindValue(':oid', $scopedOfficerId);
        }
        $stmt->execute();
        $agg = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'live_campus_occupancy' => $liveInside,
            'total_scans'           => (int) ($agg['total_scans'] ?? 0),
            'total_in'              => (int) ($agg['total_in'] ?? 0),
            'total_out'             => (int) ($agg['total_out'] ?? 0),
            'total_failed'          => (int) ($agg['total_failed'] ?? 0),
        ];
    }

    private function queryScanLogs(?string $officerId, array $filters): array
    {
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            throw new InvalidArgumentException('Date From cannot be later than Date To.');
        }

        $where = ['1=1'];
        $params = [];

        if ($officerId !== null) {
            $where[] = 'sl.officer_user_id = ' . $this->db->castUuid(':oid');
            $params[':oid'] = $officerId;
        }

        $outcome = strtoupper(trim((string) ($filters['outcome'] ?? '')));
        if (in_array($outcome, ['SUCCESS', 'FAILED'], true)) {
            $where[] = 'sl.scan_outcome = :sout';
            $params[':sout'] = $outcome;
        }

        $action = strtoupper(trim((string) ($filters['action'] ?? '')));
        if (in_array($action, ['ENTRY_IN', 'EXIT_OUT', 'INSPECT', 'IDENTITY_REJECT', 'EXIT_DISCREPANCY'], true)) {
            $where[] = 'sl.attempted_action = :sact';
            $params[':sact'] = $action;
        }

        $gateId = (int) ($filters['gate_id'] ?? 0);
        if ($gateId > 0) {
            $where[] = 'sl.gate_id = :gid';
            $params[':gid'] = $gateId;
        }

        if ($dateFrom !== '') {
            $where[] = 'sl.scanned_at >= :df';
            $params[':df'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== '') {
            $where[] = 'sl.scanned_at <= :dt';
            $params[':dt'] = $dateTo . ' 23:59:59';
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(upper(coalesce(vp.pass_number, \'\')) LIKE :q OR lower(coalesce(holder.full_name, \'\')) LIKE :ql OR upper(coalesce(sl.failure_reason_code, \'\')) LIKE :q)';
            $params[':q'] = '%' . strtoupper($q) . '%';
            $params[':ql'] = '%' . mb_strtolower($q) . '%';
        }

        $sql = 'SELECT sl.*, cg.gate_name,
                       off_u.full_name AS officer_name, off_u.login_identifier AS officer_badge,
                       vp.pass_number, va.reference_number,
                       holder.person_id AS visitor_person_id, holder.full_name AS visitor_name
                FROM scan_logs sl
                JOIN campus_gates cg ON cg.gate_id = sl.gate_id
                JOIN users off_u ON off_u.user_id = sl.officer_user_id
                LEFT JOIN visitor_passes vp ON vp.pass_id = sl.pass_id
                LEFT JOIN visitor_applications va ON va.application_id = vp.application_id
                LEFT JOIN visitor_persons holder ON holder.person_id = vp.pass_holder_person_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY sl.scanned_at DESC
                LIMIT :lim';

        $stmt = $this->db->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(300, (int) ($filters['limit'] ?? 150))), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
