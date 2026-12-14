<?php
declare(strict_types=1);

namespace Cvms\Admin;

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Auth\SessionManager;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\Security;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Administrative approval, rejection, and lifecycle management for Police (M-19)
 * and Employee (M-18) registrations, with strict RBAC and audit trail (M-21).
 */
final class StaffApprovalService
{
    public function __construct(
        private Database $db,
        private RbacService $rbac,
        private SessionManager $sessions,
        private AuditLogger $audit
    ) {
    }

    public function listPoliceRequests(): array
    {
        $sql = 'SELECT u.user_id, u.full_name, u.email, u.mobile_number, u.account_status, u.created_at,
                       p.police_profile_id, p.service_badge_number, p.rank_title, p.station_or_unit,
                       p.assigned_gate_id, p.service_doc_id, p.verification_status, p.verified_at
                FROM police_profiles p
                JOIN users u ON u.user_id = p.user_id
                ORDER BY CASE WHEN p.verification_status = \'PENDING_VERIFICATION\' THEN 0 ELSE 1 END, u.created_at DESC';
        return $this->db->pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listEmployeeRequests(): array
    {
        $sql = 'SELECT u.user_id, u.full_name, u.email, u.mobile_number, u.account_status, u.created_at,
                       e.employee_profile_id, e.employee_code, e.designation, e.department_unit,
                       e.auth_doc_ref_number, e.auth_document_id, e.original_doc_verified,
                       e.verification_status, e.verified_at,
                       d.original_filename_sanitized, d.verification_status AS doc_verification_status
                FROM employee_profiles e
                JOIN users u ON u.user_id = e.user_id
                JOIN documents d ON d.document_id = e.auth_document_id
                ORDER BY CASE WHEN e.verification_status = \'PENDING_VERIFICATION\' THEN 0 ELSE 1 END, u.created_at DESC';
        return $this->db->pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function reviewPoliceAccount(
        array $adminCtx,
        string $targetUserId,
        string $decision,
        string $reason = '',
        ?int $assignedGateId = null
    ): void {
        $this->assertAdminPermission($adminCtx, 'admin.police.manage');

        $decision = strtoupper(trim($decision));
        if (!in_array($decision, ['APPROVE', 'REJECT', 'SUSPEND', 'REACTIVATE'], true)) {
            throw new InvalidArgumentException('Invalid Police account review decision.');
        }
        if (in_array($decision, ['REJECT', 'SUSPEND'], true) && trim($reason) === '') {
            throw new InvalidArgumentException('A mandatory reason is required to reject or suspend a Police account.');
        }

        $adminId = (string) $adminCtx['user_id'];
        $adminRole = (string) ($adminCtx['roles'][0] ?? 'ADMIN');
        $adminEmail = (string) ($adminCtx['email'] ?? '');

        $this->db->transaction(function (Database $db) use (
            $targetUserId,
            $decision,
            $reason,
            $assignedGateId,
            $adminId,
            $adminRole,
            $adminEmail
        ): void {
            $sql = sprintf(
                'SELECT u.user_id, u.account_status, p.police_profile_id, p.verification_status, p.service_badge_number
                 FROM users u
                 JOIN police_profiles p ON p.user_id = u.user_id
                 WHERE u.user_id = %s' . $db->forUpdate(),
                $db->castUuid(':uid')
            );
            $stmt = $db->pdo()->prepare($sql);
            $stmt->execute([':uid' => $targetUserId]);
            $target = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                throw new InvalidArgumentException('Police account not found.');
            }

            $oldStatus = (string) $target['account_status'];
            $now = Security::utcNow();

            [$newUserStatus, $newProfStatus, $verDecision, $auditAction] = match ($decision) {
                'APPROVE' => ['ACTIVE', 'APPROVED', 'APPROVED', 'POLICE_ACCOUNT_APPROVED'],
                'REJECT'  => ['REJECTED', 'REJECTED', 'REJECTED', 'POLICE_ACCOUNT_REJECTED'],
                'SUSPEND' => ['SUSPENDED', (string) $target['verification_status'], 'SUSPENDED', 'POLICE_ACCOUNT_SUSPENDED'],
                'REACTIVATE' => ['ACTIVE', 'APPROVED', 'REACTIVATED', 'POLICE_ACCOUNT_REACTIVATED'],
            };

            if ($decision === 'APPROVE' && $oldStatus !== 'PENDING_VERIFICATION') {
                throw new RuntimeException('Police request is not in pending verification state (current: ' . $oldStatus . ').');
            }
            if ($decision === 'REJECT' && $oldStatus !== 'PENDING_VERIFICATION') {
                throw new RuntimeException('Only pending Police requests can be rejected.');
            }

            $updUser = sprintf(
                'UPDATE users SET account_status = :status WHERE user_id = %s',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($updUser)->execute([':status' => $newUserStatus, ':uid' => $targetUserId]);

            $updProf = sprintf(
                'UPDATE police_profiles
                 SET verification_status = :pstat,
                     assigned_gate_id = COALESCE(:gid, assigned_gate_id),
                     verified_by_admin_id = %s,
                     verified_at = :vat
                 WHERE user_id = %s',
                $db->castUuid(':aid'),
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($updProf)->execute([
                ':pstat' => $newProfStatus,
                ':gid'   => $assignedGateId,
                ':aid'   => $adminId,
                ':vat'   => $now,
                ':uid'   => $targetUserId,
            ]);

            if ($decision === 'SUSPEND') {
                $this->sessions->revokeAllUserSessions($targetUserId, 'ADMIN_SUSPENDED');
            }

            $verSql = sprintf(
                'INSERT INTO account_verifications (
                    verification_id, target_user_id, account_type, decision_status,
                    reviewed_by_admin_id, original_doc_verified, decision_reason, decided_at
                ) VALUES (%s, %s, \'POLICE\', :dstat, %s, FALSE, :reason, :dat)',
                $db->castUuid(':vid'),
                $db->castUuid(':tuid'),
                $db->castUuid(':aid')
            );
            $db->pdo()->prepare($verSql)->execute([
                ':vid'    => Security::uuidV4(),
                ':tuid'   => $targetUserId,
                ':dstat'  => $verDecision,
                ':aid'    => $adminId,
                ':reason' => trim($reason) !== '' ? trim($reason) : null,
                ':dat'    => $now,
            ]);

            $this->audit->logTransactional(
                $adminId,
                $adminRole,
                $adminEmail,
                'ACCOUNT_GOVERNANCE',
                $auditAction,
                'police_profiles',
                (string) $target['police_profile_id'],
                'SUCCESS',
                trim($reason) !== '' ? trim($reason) : 'Admin review action: ' . $decision,
                ['account_status' => $oldStatus],
                ['account_status' => $newUserStatus, 'badge' => $target['service_badge_number']]
            );
        });
    }

    public function reviewEmployeeAccount(
        array $adminCtx,
        string $targetUserId,
        string $decision,
        bool $originalDocVerified,
        string $reason = ''
    ): void {
        $this->assertAdminPermission($adminCtx, 'admin.employee.manage');

        $decision = strtoupper(trim($decision));
        if (!in_array($decision, ['APPROVE', 'REJECT', 'SUSPEND', 'REACTIVATE'], true)) {
            throw new InvalidArgumentException('Invalid Employee account review decision.');
        }
        if ($decision === 'APPROVE' && !$originalDocVerified) {
            throw new InvalidArgumentException('Cannot approve Employee registration without confirming manual verification of the original organizational authorization document.');
        }
        if (in_array($decision, ['REJECT', 'SUSPEND'], true) && trim($reason) === '') {
            throw new InvalidArgumentException('A mandatory reason is required to reject or suspend an Employee account.');
        }

        $adminId = (string) $adminCtx['user_id'];
        $adminRole = (string) ($adminCtx['roles'][0] ?? 'ADMIN');
        $adminEmail = (string) ($adminCtx['email'] ?? '');

        $this->db->transaction(function (Database $db) use (
            $targetUserId,
            $decision,
            $originalDocVerified,
            $reason,
            $adminId,
            $adminRole,
            $adminEmail
        ): void {
            $sql = sprintf(
                'SELECT u.user_id, u.account_status, e.employee_profile_id, e.verification_status,
                        e.employee_code, e.auth_document_id
                 FROM users u
                 JOIN employee_profiles e ON e.user_id = u.user_id
                 WHERE u.user_id = %s' . $db->forUpdate(),
                $db->castUuid(':uid')
            );
            $stmt = $db->pdo()->prepare($sql);
            $stmt->execute([':uid' => $targetUserId]);
            $target = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                throw new InvalidArgumentException('Employee account not found.');
            }

            $oldStatus = (string) $target['account_status'];
            $now = Security::utcNow();

            [$newUserStatus, $newProfStatus, $verDecision, $docStatus, $auditAction] = match ($decision) {
                'APPROVE'    => ['ACTIVE', 'APPROVED', 'APPROVED', 'VERIFIED', 'EMPLOYEE_ACCOUNT_APPROVED'],
                'REJECT'     => ['REJECTED', 'REJECTED', 'REJECTED', 'REJECTED_UNCLEAR', 'EMPLOYEE_ACCOUNT_REJECTED'],
                'SUSPEND'    => ['SUSPENDED', (string) $target['verification_status'], 'SUSPENDED', null, 'EMPLOYEE_ACCOUNT_SUSPENDED'],
                'REACTIVATE' => ['ACTIVE', 'APPROVED', 'REACTIVATED', 'VERIFIED', 'EMPLOYEE_ACCOUNT_REACTIVATED'],
            };

            if ($decision === 'APPROVE' && $oldStatus !== 'PENDING_VERIFICATION') {
                throw new RuntimeException('Employee request is not in pending verification state (current: ' . $oldStatus . ').');
            }
            if ($decision === 'REJECT' && $oldStatus !== 'PENDING_VERIFICATION') {
                throw new RuntimeException('Only pending Employee requests can be rejected.');
            }

            $updUser = sprintf(
                'UPDATE users SET account_status = :status WHERE user_id = %s',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($updUser)->execute([':status' => $newUserStatus, ':uid' => $targetUserId]);

            $updProf = sprintf(
                'UPDATE employee_profiles
                 SET verification_status = :pstat,
                     original_doc_verified = :odv,
                     verified_by_admin_id = %s,
                     verified_at = :vat
                 WHERE user_id = %s',
                $db->castUuid(':aid'),
                $db->castUuid(':uid')
            );
            $stmtProf = $db->pdo()->prepare($updProf);
            $stmtProf->bindValue(':pstat', $newProfStatus);
            $stmtProf->bindValue(':odv', $originalDocVerified, PDO::PARAM_BOOL);
            $stmtProf->bindValue(':aid', $adminId);
            $stmtProf->bindValue(':vat', $now);
            $stmtProf->bindValue(':uid', $targetUserId);
            $stmtProf->execute();

            if ($docStatus !== null) {
                $updDoc = sprintf(
                    'UPDATE documents
                     SET verification_status = :dstat,
                         verified_by_admin_id = %s,
                         verified_at = :vat,
                         verification_notes = :notes
                     WHERE document_id = %s',
                    $db->castUuid(':aid'),
                    $db->castUuid(':did')
                );
                $db->pdo()->prepare($updDoc)->execute([
                    ':dstat' => $docStatus,
                    ':aid'   => $adminId,
                    ':vat'   => $now,
                    ':notes' => trim($reason) !== '' ? trim($reason) : 'Manual verification status: ' . $docStatus,
                    ':did'   => $target['auth_document_id'],
                ]);
            }

            if ($decision === 'SUSPEND') {
                $this->sessions->revokeAllUserSessions($targetUserId, 'ADMIN_SUSPENDED');
            }

            $verSql = sprintf(
                'INSERT INTO account_verifications (
                    verification_id, target_user_id, account_type, decision_status,
                    reviewed_by_admin_id, original_doc_verified, decision_reason, decided_at
                ) VALUES (%s, %s, \'EMPLOYEE\', :dstat, %s, :odv, :reason, :dat)',
                $db->castUuid(':vid'),
                $db->castUuid(':tuid'),
                $db->castUuid(':aid')
            );
            $stmtVer = $db->pdo()->prepare($verSql);
            $stmtVer->bindValue(':vid', Security::uuidV4());
            $stmtVer->bindValue(':tuid', $targetUserId);
            $stmtVer->bindValue(':dstat', $verDecision);
            $stmtVer->bindValue(':aid', $adminId);
            $stmtVer->bindValue(':odv', $originalDocVerified, PDO::PARAM_BOOL);
            $stmtVer->bindValue(':reason', trim($reason) !== '' ? trim($reason) : null, trim($reason) !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtVer->bindValue(':dat', $now);
            $stmtVer->execute();

            $this->audit->logTransactional(
                $adminId,
                $adminRole,
                $adminEmail,
                'ACCOUNT_GOVERNANCE',
                $auditAction,
                'employee_profiles',
                (string) $target['employee_profile_id'],
                'SUCCESS',
                trim($reason) !== '' ? trim($reason) : 'Manual employee document review: ' . $decision,
                ['account_status' => $oldStatus],
                ['account_status' => $newUserStatus, 'employee_code' => $target['employee_code'], 'original_doc_verified' => $originalDocVerified]
            );
        });
    }

    private function assertAdminPermission(array $adminCtx, string $permission): void
    {
        if (empty($adminCtx['is_authenticated'])
            || !$this->rbac->hasAnyRole($adminCtx, [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN])
            || !$this->rbac->hasPermission($adminCtx, $permission)) {
            throw new AuthException('Access denied: administrator permission ' . $permission . ' is required.', 403);
        }
    }
}
