<?php
declare(strict_types=1);

namespace Cvms\Admin;

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Auth\SessionManager;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\PasswordHasher;
use Cvms\Core\Security;
use InvalidArgumentException;
use PDO;

/**
 * Super Admin exclusive user management (M-23).
 * Creates and manages operational ADMIN accounts and monitors role privileges.
 */
final class SuperAdminService
{
    public function __construct(
        private Database $db,
        private PasswordHasher $hasher,
        private RbacService $rbac,
        private SessionManager $sessions,
        private AuditLogger $audit
    ) {
    }

    public function listAdminAccounts(array $actorCtx): array
    {
        $this->assertSuperAdmin($actorCtx);

        $sql = "SELECT u.user_id, u.full_name, u.email, u.login_identifier, u.account_status, u.last_login_at, r.role_code
                FROM users u
                JOIN user_roles ur ON ur.user_id = u.user_id
                JOIN roles r ON r.role_id = ur.role_id
                WHERE r.role_code IN ('SUPER_ADMIN', 'ADMIN')
                ORDER BY r.role_code DESC, u.created_at DESC";
        return $this->db->pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createAdminAccount(
        array $actorCtx,
        string $fullName,
        string $email,
        string $loginIdentifier,
        string $password,
        string $roleCode = RbacService::ROLE_ADMIN
    ): string {
        $this->assertSuperAdmin($actorCtx);

        if (!in_array($roleCode, [RbacService::ROLE_ADMIN, RbacService::ROLE_SUPER_ADMIN], true)) {
            throw new InvalidArgumentException('Invalid admin role specified.');
        }

        $cleanName = trim($fullName);
        $cleanEmail = Security::normalizeEmail($email);
        $cleanId = Security::normalizeIdentifier($loginIdentifier);

        if ($cleanName === '' || $cleanId === '' || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Valid name, identifier, and email are required.');
        }

        $pwHash = $this->hasher->hash($password);

        $existsStmt = $this->db->pdo()->prepare(
            'SELECT 1 FROM users WHERE lower(email) = :email OR upper(login_identifier) = :lid'
        );
        $existsStmt->execute([':email' => $cleanEmail, ':lid' => $cleanId]);
        if ($existsStmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('Email or login identifier is already registered.');
        }

        $actorId = (string) $actorCtx['user_id'];
        $actorEmail = (string) ($actorCtx['email'] ?? '');

        return $this->db->transaction(function (Database $db) use (
            $cleanName,
            $cleanEmail,
            $cleanId,
            $pwHash,
            $roleCode,
            $actorId,
            $actorEmail
        ): string {
            $newUserId = Security::uuidV4();
            $now = Security::utcNow();

            $uSql = sprintf(
                'INSERT INTO users (
                    user_id, email, login_identifier, password_hash, full_name,
                    account_status, created_at, updated_at
                ) VALUES (%s, :email, :lid, :hash, :fname, \'ACTIVE\', :cat, :uat)',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($uSql)->execute([
                ':uid'   => $newUserId,
                ':email' => $cleanEmail,
                ':lid'   => $cleanId,
                ':hash'  => $pwHash,
                ':fname' => $cleanName,
                ':cat'   => $now,
                ':uat'   => $now,
            ]);

            $rStmt = $db->pdo()->prepare('SELECT role_id FROM roles WHERE role_code = :code');
            $rStmt->execute([':code' => $roleCode]);
            $roleId = $rStmt->fetchColumn();
            if ($roleId === false) {
                throw new \RuntimeException('Role missing: ' . $roleCode);
            }

            $urSql = sprintf(
                'INSERT INTO user_roles (user_id, role_id, is_primary, assigned_by_user_id, assigned_at)
                 VALUES (%s, :rid, TRUE, %s, :at)',
                $db->castUuid(':uid'),
                $db->castUuid(':aid')
            );
            $db->pdo()->prepare($urSql)->execute([
                ':uid' => $newUserId,
                ':rid' => (int) $roleId,
                ':aid' => $actorId,
                ':at'  => $now,
            ]);

            $this->audit->logTransactional(
                $actorId,
                RbacService::ROLE_SUPER_ADMIN,
                $actorEmail,
                'ACCOUNT_GOVERNANCE',
                'ADMIN_ACCOUNT_CREATED',
                'users',
                $newUserId,
                'SUCCESS',
                'Created ' . $roleCode . ' account',
                null,
                ['email' => $cleanEmail, 'role_code' => $roleCode]
            );

            return $newUserId;
        });
    }

    public function setAdminStatus(array $actorCtx, string $targetUserId, string $newStatus, string $reason): void
    {
        $this->assertSuperAdmin($actorCtx);

        if ($targetUserId === (string) $actorCtx['user_id'] && $newStatus !== 'ACTIVE') {
            throw new InvalidArgumentException('Super Admin cannot suspend or deactivate their own active account.');
        }
        if (!in_array($newStatus, ['ACTIVE', 'SUSPENDED', 'DEACTIVATED'], true)) {
            throw new InvalidArgumentException('Invalid admin status.');
        }

        $actorId = (string) $actorCtx['user_id'];
        $actorEmail = (string) ($actorCtx['email'] ?? '');

        $this->db->transaction(function (Database $db) use ($targetUserId, $newStatus, $reason, $actorId, $actorEmail): void {
            $sql = sprintf(
                'UPDATE users SET account_status = :status WHERE user_id = %s',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($sql)->execute([':status' => $newStatus, ':uid' => $targetUserId]);

            if ($newStatus !== 'ACTIVE') {
                $this->sessions->revokeAllUserSessions($targetUserId, 'SUPER_ADMIN_STATUS_' . $newStatus);
            }

            $this->audit->logTransactional(
                $actorId,
                RbacService::ROLE_SUPER_ADMIN,
                $actorEmail,
                'ACCOUNT_GOVERNANCE',
                'ADMIN_STATUS_CHANGED',
                'users',
                $targetUserId,
                'SUCCESS',
                trim($reason) !== '' ? trim($reason) : 'Updated by Super Admin',
                null,
                ['account_status' => $newStatus]
            );
        });
    }

    private function assertSuperAdmin(array $ctx): void
    {
        if (empty($ctx['is_authenticated'])
            || !$this->rbac->hasAnyRole($ctx, [RbacService::ROLE_SUPER_ADMIN])
            || !$this->rbac->hasPermission($ctx, 'admin.accounts.manage')) {
            throw new AuthException('Super Admin privileges required.', 403);
        }
    }
}
